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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Day 39 — safe chat retry: re-answering a saved question that
 * never got an answer must create exactly one assistant message
 * and NO new user message. The old retry path re-posted the same
 * text and left two copies of the question in the thread.
 *
 * Runs against the default mock provider (quoting, not
 * reasoning). No real AI calls happen.
 */
class ChatRetryTest extends TestCase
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
        $this->makeChunk($refundDoc, 1, 'refunds are processed within fourteen days of approval');

        return compact('userA', 'userB', 'orgA', 'orgB');
    }

    private function makeConversation(Organization $org, User $user): Conversation
    {
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => null,
        ]);
    }

    private function askQuestion(Conversation $conversation, string $content): Message
    {
        return $conversation->messages()->create([
            'role' => 'user',
            'content' => $content,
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

    public function test_retry_answers_a_saved_unanswered_question_without_duplicating_it(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);
        $question = $this->askQuestion($conversation, 'how do I get a refund');

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $question]), []);

        $response->assertCreated();
        $response->assertJsonPath('user_message.id', $question->id);
        $response->assertJsonPath('assistant_message.role', 'assistant');
        $response->assertJsonStructure(['sources']);

        // Exactly one question and one answer — retry created no
        // second copy of the question.
        $this->assertSame(2, Message::count());
        $this->assertSame(1, Message::where('role', 'user')->count());
        $this->assertSame(1, Message::where('role', 'assistant')->count());
        $this->assertSame(1, AiUsage::count());

        // The conversation is auto-titled from the retried question.
        $this->assertSame('how do I get a refund', $conversation->fresh()->title);
    }

    public function test_retry_of_an_answered_question_is_rejected(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);
        $question = $this->askQuestion($conversation, 'how do I get a refund');
        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Refunds are processed within fourteen days.',
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $question]), [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This question already has an answer.');

        $this->assertSame(2, Message::count());
        $this->assertSame(0, AiUsage::count());
    }

    public function test_retry_of_an_assistant_message_is_rejected(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);
        $this->askQuestion($conversation, 'how do I get a refund');
        $answer = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Refunds are processed within fourteen days.',
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $answer]), [])
            ->assertStatus(422);

        $this->assertSame(2, Message::count());
    }

    public function test_retry_of_another_organizations_message_is_forbidden(): void
    {
        ['userA' => $userA, 'userB' => $userB, 'orgB' => $orgB] = $this->seedWorld();

        $conversation = $this->makeConversation($orgB, $userB);
        $question = $this->askQuestion($conversation, 'how do I get a refund');

        $this->actingAs($userA)
            ->postJson(route('conversations.messages.retry', [$conversation, $question]), [])
            ->assertForbidden();

        $this->assertSame(1, Message::count());
        $this->assertSame(0, AiUsage::count());
    }

    public function test_retry_when_the_provider_fails_returns_502_and_stays_retryable(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);
        $question = $this->askQuestion($conversation, 'how do I get a refund');

        $throwing = new class extends MockAiProvider
        {
            public function chat(string $systemPrompt, string $userPrompt): string
            {
                throw new AiProviderException('mock provider down for this test');
            }
        };

        $this->app->instance(AiProvider::class, $throwing);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $question]), [])
            ->assertStatus(502)
            ->assertJsonPath('user_message.id', $question->id);

        // The question survives, nothing else was recorded.
        $this->assertSame(1, Message::count());
        $this->assertSame(0, AiUsage::count());

        // Provider back up: the same question retries cleanly.
        $this->app->instance(AiProvider::class, app(MockAiProvider::class));

        $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $question]), [])
            ->assertCreated();

        $this->assertSame(2, Message::count());
        $this->assertSame(1, Message::where('role', 'user')->count());
    }

    public function test_stream_error_event_carries_the_saved_user_message(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $throwing = new class extends MockAiProvider
        {
            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                throw new AiProviderException('mock provider down for this test');
            }
        };

        $this->app->instance(AiProvider::class, $throwing);

        $conversation = $this->makeConversation($org, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $events = $this->parseEvents($response->streamedContent());

        $this->assertCount(1, $events);
        $this->assertSame('error', $events[0]['type']);

        // The client needs this id to retry the saved question
        // without re-posting it.
        $this->assertArrayHasKey('user_message', $events[0]);
        $this->assertSame(1, Message::count());
        $this->assertSame($events[0]['user_message']['id'], Message::first()->id);
        $this->assertSame('how do I get a refund', $events[0]['user_message']['content']);
    }

    public function test_retry_requires_authentication(): void
    {
        ['userA' => $user, 'orgA' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);
        $question = $this->askQuestion($conversation, 'how do I get a refund');

        $this->postJson(route('conversations.messages.retry', [$conversation, $question]), [])
            ->assertUnauthorized();
    }
}
