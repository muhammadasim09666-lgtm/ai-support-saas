<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderException;
use App\Services\Ai\AiProviderTimeoutException;
use App\Services\Ai\ChatClient;
use App\Services\Ai\MockAiProvider;
use App\Services\Ai\OllamaAiProvider;
use App\Services\Ai\OpenAiAiProvider;
use App\Services\Ai\TokenUsage;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\OrganizationContext;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 23 — error handling and resilience.
 *
 * Friendly error pages (Inertia + Blade), rate limits, provider
 * timeouts, invalid AI output, missing files, failed processing
 * and queue failures, plain-language validation messages, and a
 * 500 page that never leaks internals. No real AI calls happen:
 * timeouts and empty output are faked through provider stubs.
 */
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name, string $role = 'owner'): Organization
    {
        return OrganizationContext::createFor($user, $name, $role);
    }

    private function embed(string $text): array
    {
        return app(EmbeddingProvider::class)->embed($text);
    }

    private function makeDocument(Organization $org, string $title, string $status = 'ready'): Document
    {
        return Document::factory()->create([
            'organization_id' => $org->id,
            'title' => $title,
            'status' => $status,
        ]);
    }

    private function makeChunk(Document $document, int $index, string $content): DocumentChunk
    {
        return DocumentChunk::factory()->create([
            'document_id' => $document->id,
            'chunk_index' => $index,
            'content' => $content,
            'embedding' => $this->embed($content),
            'metadata' => ['embedding_model' => 'mock-bow-384', 'embedding_dimensions' => 384],
        ]);
    }

    private function seedWorld(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');

        $refundDoc = $this->makeDocument($orgA, 'Refund policy');
        $this->makeChunk($refundDoc, 0, 'refund refund refund money back purchase return');

        return compact('userA', 'userB', 'orgA', 'orgB');
    }

    private function makeConversation(Organization $org, User $user): Conversation
    {
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);
    }

    private function parseEvents(string $content): array
    {
        $events = [];

        foreach (explode("\n\n", trim($content)) as $block) {
            if (trim($block) === '') {
                continue;
            }

            foreach (explode("\n", $block) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $events[] = json_decode(trim(substr($line, 5)), true);
                }
            }
        }

        return $events;
    }

    // --- Friendly error pages -------------------------------------------

    public function test_unknown_route_renders_the_friendly_404_inertia_page(): void
    {
        $user = User::factory()->create();

        // An X-Inertia request gets the JSON page (assertInertia
        // cannot read a JSON response — it needs the rendered
        // HTML — so the component is asserted from the body).
        $response = $this->actingAs($user)
            ->get('/definitely-not-a-page', ['X-Inertia' => 'true']);

        $response->assertNotFound();
        $this->assertSame('Errors/404', json_decode($response->getContent(), true)['component']);
    }

    public function test_unknown_route_renders_the_blade_404_for_a_plain_browser_request(): void
    {
        $this->get('/definitely-not-a-page')
            ->assertNotFound()
            ->assertSee('Page not found');
    }

    public function test_cross_org_conversation_show_renders_the_friendly_403_page(): void
    {
        ['userA' => $userA, 'userB' => $userB, 'orgB' => $orgB] = $this->seedWorld();

        $conversation = $this->makeConversation($orgB, $userB);

        // X-Inertia request, with the current asset version —
        // without the version the Inertia middleware answers
        // 409 before the controller ever runs.
        $version = file_exists(public_path('build/manifest.json'))
            ? hash_file('xxh128', public_path('build/manifest.json'))
            : null;

        $response = $this->actingAs($userA)
            ->get(route('conversations.show', $conversation), array_filter([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $version,
            ]));

        $response->assertForbidden();
        $this->assertSame('Errors/403', json_decode($response->getContent(), true)['component']);
    }

    public function test_500_page_never_leaks_the_exception_message(): void
    {
        // The handler itself, driven directly: a RuntimeException
        // with a distinctive marker must never reach the body —
        // not as an Inertia page, not as JSON, not as Blade.
        $handler = app(ExceptionHandler::class);

        $inertiaRequest = Request::create('/_boom', 'GET', [], [], [], ['HTTP_X-Inertia' => 'true']);
        $inertiaResponse = $handler->render($inertiaRequest, new \RuntimeException('TOP-SECRET-MARKER-500'));

        $this->assertSame(500, $inertiaResponse->getStatusCode());
        $this->assertStringNotContainsString('TOP-SECRET-MARKER-500', $inertiaResponse->getContent());
        // The JSON body escapes the slash: "component":"Errors\/500".
        $this->assertStringContainsString('Errors\\/500', $inertiaResponse->getContent());

        $jsonRequest = Request::create('/_boom', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $jsonResponse = $handler->render($jsonRequest, new \RuntimeException('TOP-SECRET-MARKER-500'));

        $this->assertSame(500, $jsonResponse->getStatusCode());
        $this->assertStringNotContainsString('TOP-SECRET-MARKER-500', $jsonResponse->getContent());
        $this->assertStringContainsString('Something went wrong on our side', $jsonResponse->getContent());

        $blade = view('errors.500')->render();

        $this->assertStringContainsString('Something went wrong on our side', $blade);
        $this->assertStringNotContainsString('TOP-SECRET-MARKER-500', $blade);
    }

    // --- Rate limits ------------------------------------------------------

    public function test_ask_endpoint_returns_429_after_exceeding_the_limit(): void
    {
        config(['rate_limits.ask_per_minute' => 2]);

        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        $ask = fn () => $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $ask()->assertCreated();
        $ask()->assertCreated();

        // Third ask inside the same minute: 429, JSON body, and
        // no message saved at all — the throttle runs before the
        // controller, so no user message and no assistant message.
        $ask()->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests — please wait a moment and try again.');

        $this->assertSame(4, Message::count());
        $this->assertSame(2, Message::where('role', 'assistant')->count());
    }

    public function test_stream_endpoint_returns_429_before_any_stream_bytes(): void
    {
        config(['rate_limits.ask_per_minute' => 1]);

        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])->assertCreated();

        // The one ask used the shared 'ask' bucket, so the
        // stream endpoint is already limited — and the 429 is a
        // plain JSON body, not a half-started SSE stream.
        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ], ['Accept' => 'text/event-stream']);

        $response->assertStatus(429);
        $this->assertStringContainsString('Too many requests', $response->getContent());
        $this->assertStringNotContainsString('data:', $response->getContent());
    }

    public function test_upload_endpoint_is_rate_limited(): void
    {
        config(['rate_limits.upload_per_minute' => 1]);

        // Day 25 — fake storage AND the queue: the first upload
        // succeeds and would otherwise write a real file to the dev
        // disk (and the sync test queue would run the job inline).
        Storage::fake('local');
        Queue::fake();

        ['userA' => $user] = $this->seedWorld();

        $upload = fn () => $this->actingAs($user)->post(route('documents.store'), [
            'title' => 'Refund policy',
            'file' => UploadedFile::fake()->createWithContent('refund.txt', "Refund policy\n\nWe refund within 30 days.\n"),
        ]);

        $upload()->assertRedirect(route('documents'));
        $upload()->assertStatus(429);
    }

    // --- Provider timeouts --------------------------------------------------

    public function test_provider_timeout_returns_the_timeout_message(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        $timingOut = new class extends MockAiProvider
        {
            public function chat(string $systemPrompt, string $userPrompt): string
            {
                throw new AiProviderTimeoutException(
                    "Ollama request to '/api/chat' timed out after 60s. Is Ollama running at http://127.0.0.1:11434?"
                );
            }
        };

        $this->app->instance(AiProvider::class, $timingOut);

        Log::spy();
        Log::shouldReceive('warning')->withArgs(
            fn (string $message, array $context) => $message === 'RAG answer failed for conversation.'
                && ($context['timeout'] ?? false) === true
                && $context['user_id'] === $user->id
                && $context['provider'] === 'mock'
                && $context['request_type'] === 'chat'
        );

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertStatus(502)
            ->assertJsonPath('message', 'The AI service took too long to answer — please try again.');

        // The question survives; nothing else was recorded.
        $this->assertSame(1, Message::count());
        $this->assertSame(0, AiUsage::count());
    }

    public function test_stream_timeout_sends_a_timeout_error_event(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        $timingOut = new class extends MockAiProvider
        {
            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                throw new AiProviderTimeoutException("Ollama request to '/api/chat' timed out after 60s.");
            }
        };

        $this->app->instance(AiProvider::class, $timingOut);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $events = $this->parseEvents($response->streamedContent());

        $this->assertCount(1, $events);
        $this->assertSame('error', $events[0]['type']);
        $this->assertSame('The AI service took too long to answer — please try again.', $events[0]['message']);

        $this->assertSame(1, Message::count());
        $this->assertSame(0, AiUsage::count());
    }

    public function test_http_timeout_is_detected_as_a_timeout_not_a_generic_failure(): void
    {
        // A real transport timeout (Guzzle ConnectionException
        // with a "timed out" message) must surface as the
        // timeout type, while a refused connection must not.
        $this->assertTrue(AiProviderTimeoutException::isTimeout(
            new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds')
        ));

        $this->assertFalse(AiProviderTimeoutException::isTimeout(
            new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1')
        ));
    }

    // --- Invalid AI output --------------------------------------------------

    public function test_empty_provider_output_is_a_502_with_nothing_saved(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        // A chat client that returns whitespace only — the
        // RagService guard must turn it into a provider
        // failure, never an empty assistant message.
        $empty = new class implements ChatClient
        {
            public function complete(string $systemPrompt, string $userPrompt): string
            {
                return "   \n  ";
            }

            public function completeStream(string $systemPrompt, string $userPrompt): iterable
            {
                yield "   \n  ";
            }

            public function lastUsage(): ?TokenUsage
            {
                return null;
            }
        };

        $this->app->instance(ChatClient::class, $empty);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertStatus(502);

        $this->assertSame(1, Message::count());
        $this->assertDatabaseMissing('messages', ['role' => 'assistant']);
        $this->assertSame(0, AiUsage::count());
    }

    public function test_empty_streamed_output_sends_an_error_event_and_saves_nothing(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        $empty = new class implements ChatClient
        {
            public function complete(string $systemPrompt, string $userPrompt): string
            {
                return 'x';
            }

            public function completeStream(string $systemPrompt, string $userPrompt): iterable
            {
                yield '   ';
            }

            public function lastUsage(): ?TokenUsage
            {
                return null;
            }
        };

        $this->app->instance(ChatClient::class, $empty);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $events = $this->parseEvents($response->streamedContent());

        // The whitespace-only chunk is yielded as a delta first
        // (invisible in the UI), then the empty-output guard fires
        // and sends the error event. No non-whitespace content
        // ever reaches the user.
        $this->assertCount(2, $events);
        $this->assertSame('delta', $events[0]['type']);
        $this->assertSame('', trim($events[0]['content']));
        $this->assertSame('error', $events[1]['type']);

        $this->assertSame(1, Message::count());
        $this->assertDatabaseMissing('messages', ['role' => 'assistant']);
        $this->assertSame(0, AiUsage::count());
    }

    public function test_structured_generation_rejects_json_missing_a_property(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => '{"answer":"Refunds take 5 days."}'],
                'done' => true,
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        try {
            $provider->generateStructured('System.', 'When is my refund?', [
                'type' => 'object',
                'properties' => [
                    'answer' => ['type' => 'string'],
                    'confidence' => ['type' => 'number'],
                ],
            ]);

            $this->fail('Expected an AiProviderException for the missing confidence property.');
        } catch (AiProviderException $e) {
            $this->assertStringContainsString("missing the 'confidence' property", $e->getMessage());
        }

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => '{"answer":"Refunds take 5 days."}']]],
            ], 200),
        ]);

        $openAi = new OpenAiAiProvider('test-key');

        try {
            $openAi->generateStructured('System.', 'When is my refund?', [
                'type' => 'object',
                'properties' => [
                    'answer' => ['type' => 'string'],
                    'confidence' => ['type' => 'number'],
                ],
            ]);

            $this->fail('Expected an AiProviderException for the missing confidence property.');
        } catch (AiProviderException $e) {
            $this->assertStringContainsString("missing the 'confidence' property", $e->getMessage());
        }
    }

    // --- Missing documents, failed processing, queue failures --------------

    public function test_missing_stored_file_marks_the_document_failed_and_shows_the_reason(): void
    {
        Storage::fake('local');
        config()->set('queue.default', 'database');

        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        // No file stored: the verify step must fail. created_at
        // is pushed a minute ahead so this is unambiguously the
        // newest document in the list (same-second ties would
        // leave the order to the database).
        $document = Document::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
            'storage_path' => 'documents/1/verify.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'pending',
            'created_at' => now()->addMinute(),
        ]);

        $job = new ProcessDocument($document);
        $job->tries = 1;
        dispatch($job);
        Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);

        // Permanently failed: one failed_jobs row, the document
        // failed, and the reason names the missing file.
        $this->assertEquals(1, DB::table('failed_jobs')->count());
        $this->assertEquals('failed', $document->fresh()->status);
        $this->assertStringContainsString('not found', $document->fresh()->failure_reason ?? '');

        // And the reason is visible to the user, in the list and
        // on the document page — not only in the database. The
        // list holds two documents (the seeded ready one plus
        // this failed one, newest first).
        $this->actingAs($user)
            ->get(route('documents'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('documents.data', 2)
                ->where('documents.data.0.failure_reason', $document->fresh()->failure_reason)
                ->where('documents.data.1.failure_reason', null)
            );

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('document.failure_reason', $document->fresh()->failure_reason)
            );
    }

    public function test_rag_retrieve_command_errors_cleanly_for_an_unknown_org(): void
    {
        $exitCode = Artisan::call('rag:retrieve', [
            'organization' => 'no-such-org',
            'query' => 'how do I get a refund',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Organization not found: no-such-org', Artisan::output());
    }

    // --- Plain-language validation ------------------------------------------

    public function test_validation_messages_are_plain_language(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();
        $conversation = $this->makeConversation($orgA, $user);

        // Oversized upload: a 3 MB .txt (limit 2 MB).
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Big file',
                'file' => UploadedFile::fake()->create('big.txt', 3072, 'text/plain'),
            ])
            ->assertSessionHasErrors([
                'file' => 'The file must not be larger than 2 MB.',
            ]);

        // Missing title on upload.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'file' => UploadedFile::fake()->create('refund.txt', 1, 'text/plain'),
            ])
            ->assertSessionHasErrors([
                'title' => 'Please give the document a title.',
            ]);

        // Overlong ask message (limit 4,000 chars).
        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => str_repeat('a', 4001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'message' => 'Please keep your message under 4,000 characters.',
            ]);

        // Missing ask message.
        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'message' => 'Please type a message before sending.',
            ]);

        // Overlong conversation title (limit 255 chars).
        $this->actingAs($user)
            ->postJson(route('conversations.store'), [
                'title' => str_repeat('a', 256),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title' => 'Keep the title under 255 characters.',
            ]);
    }
}
