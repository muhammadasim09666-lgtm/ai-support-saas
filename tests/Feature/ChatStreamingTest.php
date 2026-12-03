<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderException;
use App\Services\Ai\MockAiProvider;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\OrganizationContext;
use App\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Day 20 — streamed ask endpoint (SSE).
 *
 * The stream endpoint (POST /conversations/{id}/messages/stream)
 * must behave like the Day 18 non-streaming ask, except the
 * answer arrives as SSE delta events: same authorization, org
 * scoping, validation, persistence (user + assistant messages,
 * sources in metadata, usage row, auto-title) and the same
 * failure rule (provider failure → error event, user message
 * kept, nothing else recorded). Runs against the default mock
 * provider — no real AI calls happen.
 */
class ChatStreamingTest extends TestCase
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

    /**
     * @param  array|null|false  $embedding  array = use as-is, null = store null, false = embed the content
     */
    private function makeChunk(Document $document, int $index, string $content, array|false|null $embedding = false): DocumentChunk
    {
        return DocumentChunk::factory()->create([
            'document_id' => $document->id,
            'chunk_index' => $index,
            'content' => $content,
            'embedding' => $embedding === false ? $this->embed($content) : $embedding,
            'metadata' => ['embedding_model' => 'mock-bow-384', 'embedding_dimensions' => 384],
        ]);
    }

    /**
     * Org A: a refund doc and a password doc (both ready).
     * Org B: a ready refund doc with the strongest possible
     * refund signal — it must never appear in Org A answers.
     */
    private function seedWorld(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');

        $refundDoc = $this->makeDocument($orgA, 'Refund policy');
        $this->makeChunk($refundDoc, 0, 'refund refund refund money back purchase return');
        $this->makeChunk($refundDoc, 1, 'refunds are processed within fourteen days of approval');

        $passwordDoc = $this->makeDocument($orgA, 'Password reset');
        $this->makeChunk($passwordDoc, 0, 'reset password account email link forgot');

        $orgBRefund = $this->makeDocument($orgB, 'Refund policy');
        $this->makeChunk($orgBRefund, 0, 'refund refund refund refund refund refund refund refund');

        return compact('userA', 'userB', 'orgA', 'orgB');
    }

    private function makeConversation(Organization $org, User $user): Conversation
    {
        // Title null on purpose: the factory generates a random
        // title, which would hide the auto-title behaviour.
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => null,
        ]);
    }

    /** Parse streamed SSE content into a list of decoded event arrays. */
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

    public function test_stream_returns_sse_whose_deltas_concatenate_to_the_full_answer(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($orgA, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertOk();
        $this->assertStringContainsString('text/event-stream', $response->headers->get('Content-Type'));

        $events = $this->parseEvents($response->streamedContent());

        // Deltas first, then exactly one done event.
        $deltas = array_values(array_filter($events, fn (array $event) => $event['type'] === 'delta'));
        $this->assertNotEmpty($deltas);

        $fullAnswer = implode('', array_column($deltas, 'content'));

        // The streamed answer is exactly the non-streaming
        // answer for the same question (mock determinism).
        $expected = app(RagService::class)->answer($orgA, 'how do I get a refund')->answer;
        $this->assertSame($expected, $fullAnswer);
        $this->assertStringContainsString('refund refund refund money back purchase return', $fullAnswer);

        $done = $events[array_key_last($events)];
        $this->assertSame('done', $done['type']);
        $this->assertSame('Refund policy', $done['sources'][0]['document_title']);
        $this->assertSame($fullAnswer, $done['assistant_message']['content']);
        $this->assertSame('how do I get a refund', $done['user_message']['content']);
    }

    public function test_stream_persists_messages_usage_and_auto_title(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($orgA, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        // Consuming the stream runs the callback that saves the
        // answer — without this, only the user message exists.
        $response->streamedContent();

        $this->assertSame(2, Message::count());
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'how do I get a refund',
        ]);

        $assistant = Message::where('conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->firstOrFail();

        $this->assertStringContainsString('refund refund refund money back purchase return', $assistant->content);
        $this->assertSame('Refund policy', $assistant->metadata['sources'][0]['document_title']);

        // Same write set as the non-streaming ask.
        $this->assertSame('how do I get a refund', $conversation->fresh()->title);

        $usage = AiUsage::firstOrFail();
        $this->assertSame('mock', $usage->provider);
        $this->assertSame('mock', $usage->model);
        $this->assertSame('chat', $usage->request_type);
        $this->assertSame(0.0, (float) $usage->estimated_cost);
        $this->assertGreaterThan(0, $usage->input_tokens);
        $this->assertGreaterThan(0, $usage->output_tokens);
        $this->assertSame($usage->input_tokens + $usage->output_tokens, $usage->total_tokens);
        // Day 21: the mock reports no counts, so the streamed
        // answer's row is an estimate — flagged as such.
        $this->assertTrue((bool) $usage->is_estimated);
    }

    public function test_stream_is_deterministic(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $deltasFor = function () use ($user, $orgA) {
            $conversation = $this->makeConversation($orgA, $user);

            $response = $this->actingAs($user)
                ->post(route('conversations.messages.stream', $conversation), [
                    'message' => 'how do I get a refund',
                ]);

            $events = $this->parseEvents($response->streamedContent());

            return array_column(
                array_filter($events, fn (array $event) => $event['type'] === 'delta'),
                'content'
            );
        };

        $this->assertSame($deltasFor(), $deltasFor());
    }

    public function test_stream_dont_know_yields_a_single_chunk(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Empty Org');

        $conversation = $this->makeConversation($org, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $events = $this->parseEvents($response->streamedContent());

        $this->assertCount(2, $events);
        $this->assertSame('delta', $events[0]['type']);
        $this->assertSame(RagService::DONT_KNOW, $events[0]['content']);
        $this->assertSame('done', $events[1]['type']);
        $this->assertSame([], $events[1]['sources']);

        // A don't-know answer is still a successful answer:
        // it is saved, with a usage row.
        $this->assertSame(2, Message::count());
        $this->assertSame(1, AiUsage::count());
    }

    public function test_stream_cross_org_is_forbidden(): void
    {
        ['userA' => $userA, 'userB' => $userB, 'orgB' => $orgB] = $this->seedWorld();

        $conversation = $this->makeConversation($orgB, $userB);

        $this->actingAs($userA)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertForbidden();

        $this->assertSame(0, Message::count());
    }

    public function test_stream_guest_is_redirected_before_any_stream_bytes(): void
    {
        $conversation = Conversation::factory()->create();

        $this->post(route('conversations.messages.stream', $conversation), [
            'message' => 'hello',
        ])->assertRedirect(route('login'));
    }

    public function test_stream_validation_errors_save_nothing(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($orgA, $user);

        foreach (['' => 'empty', '   ' => 'whitespace-only', str_repeat('a', 4001) => 'too long'] as $message => $label) {
            $this->actingAs($user)
                ->postJson(route('conversations.messages.stream', $conversation), [
                    'message' => $message,
                ])
                ->assertStatus(422);
        }

        $this->assertSame(0, Message::count());
    }

    public function test_stream_provider_failure_before_first_delta_sends_error_event_and_records_nothing(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $throwing = new class extends MockAiProvider
        {
            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                throw new AiProviderException('mock provider down for this test');
            }
        };

        $this->app->instance(AiProvider::class, $throwing);

        $conversation = $this->makeConversation($orgA, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertOk();

        $events = $this->parseEvents($response->streamedContent());

        // No deltas, no done — exactly one error event.
        $this->assertCount(1, $events);
        $this->assertSame('error', $events[0]['type']);
        $this->assertSame(
            'The AI assistant could not answer right now. Your message was saved — please try again.',
            $events[0]['message']
        );

        // The question survives; nothing else was recorded.
        $this->assertSame(1, Message::count());
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'how do I get a refund',
        ]);
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
        ]);
        $this->assertSame(0, AiUsage::count());
    }

    public function test_stream_provider_failure_mid_stream_saves_nothing_despite_the_partial_delta(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $throwing = new class extends MockAiProvider
        {
            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                yield 'partial ';

                throw new AiProviderException('mock provider died mid-stream');
            }
        };

        $this->app->instance(AiProvider::class, $throwing);

        $conversation = $this->makeConversation($orgA, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $events = $this->parseEvents($response->streamedContent());

        // The partial delta went out, then the error — and the
        // partial text is NOT saved (the error rule: a failed
        // answer saves no assistant message).
        $this->assertSame(['delta', 'error'], array_column($events, 'type'));
        $this->assertSame('partial ', $events[0]['content']);

        $this->assertSame(1, Message::count());
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
        ]);
        $this->assertSame(0, AiUsage::count());
    }
}
