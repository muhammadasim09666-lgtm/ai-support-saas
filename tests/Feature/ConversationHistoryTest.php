<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 40 — conversation history: titles, timestamps, limits.
 *
 * - The "Untitled conversation" bug: the server auto-titled a
 *   thread on its first answer, but the thread page rendered the
 *   title from its static Inertia prop, so the header kept
 *   showing "Untitled conversation" until a reload. The ask
 *   responses (non-streaming, stream done event, retry) now
 *   carry the conversation with its fresh title — these tests
 *   pin that contract.
 * - The show page renders only the latest 100 messages and
 *   says so when older ones exist.
 * - Timestamps are server UTC strings rendered in the viewer's
 *   local timezone by the shared formatDateTime helper (JS-only,
 *   so not asserted here — the backend contract is that
 *   created_at/updated_at stay plain UTC strings).
 *
 * Cross-org access on every conversation endpoint is already
 * pinned elsewhere and is cited, not duplicated: show in
 * AuthorizationTest, non-streaming ask in
 * CrossTenantAccessTest, stream ask in ChatStreamingTest,
 * retry in ChatRetryTest.
 */
class ConversationHistoryTest extends TestCase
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

    private function makeDocument(Organization $org, string $title): Document
    {
        return Document::factory()->create([
            'organization_id' => $org->id,
            'title' => $title,
            'status' => 'ready',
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

    private function makeConversation(Organization $org, User $user, ?string $title = null): Conversation
    {
        // Title null on purpose unless the test says otherwise:
        // the factory generates a random title, which would hide
        // the auto-title behaviour.
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => $title,
        ]);
    }

    /** Seed one org with a ready refund doc the mock can answer from. */
    private function seedWorld(): array
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org A');

        $refundDoc = $this->makeDocument($org, 'Refund policy');
        $this->makeChunk($refundDoc, 0, 'refund refund refund money back purchase return');
        $this->makeChunk($refundDoc, 1, 'refunds are processed within fourteen days of approval');

        return compact('user', 'org');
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

    public function test_first_non_streaming_answer_returns_the_new_title(): void
    {
        ['user' => $user, 'org' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertCreated()
            ->assertJsonPath('conversation.title', 'how do I get a refund');

        $this->assertSame('how do I get a refund', $conversation->fresh()->title);
    }

    public function test_stream_done_event_carries_the_new_title(): void
    {
        ['user' => $user, 'org' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user);

        $response = $this->actingAs($user)
            ->post(route('conversations.messages.stream', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertOk();

        // streamedContent() — not getContent(): consuming the
        // stream runs the callback that saves the answer.
        $events = $this->parseEvents($response->streamedContent());
        $done = collect($events)->firstWhere('type', 'done');

        $this->assertNotNull($done, 'Expected a done event in the stream.');
        $this->assertSame('how do I get a refund', $done['conversation']['title']);
        $this->assertSame('how do I get a refund', $conversation->fresh()->title);
    }

    public function test_explicit_title_is_not_overwritten_by_the_first_answer(): void
    {
        ['user' => $user, 'org' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user, 'Billing help');

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated()
            ->assertJsonPath('conversation.title', 'Billing help');

        $this->assertSame('Billing help', $conversation->fresh()->title);
    }

    public function test_show_returns_only_the_latest_100_messages_in_order(): void
    {
        ['user' => $user, 'org' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user, 'Long thread');

        for ($i = 1; $i <= 105; $i++) {
            Message::factory()->create([
                'conversation_id' => $conversation->id,
                'role' => $i % 2 === 1 ? 'user' : 'assistant',
                'content' => "message {$i}",
            ]);
        }

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Show')
                ->where('conversation.messages_count', 105)
                ->where('conversation.messages_truncated', true)
                ->has('conversation.messages', 100)
                // Chronological, starting at the 6th message: the
                // five oldest are the ones hidden.
                ->where('conversation.messages.0.content', 'message 6')
                ->where('conversation.messages.99.content', 'message 105')
            );
    }

    public function test_show_returns_all_messages_when_under_the_limit(): void
    {
        ['user' => $user, 'org' => $org] = $this->seedWorld();

        $conversation = $this->makeConversation($org, $user, 'Short thread');

        Message::factory()->create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'first question',
        ]);
        Message::factory()->create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'first answer',
        ]);

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Show')
                ->where('conversation.messages_count', 2)
                ->where('conversation.messages_truncated', false)
                ->has('conversation.messages', 2)
                ->where('conversation.messages.0.content', 'first question')
                ->where('conversation.messages.1.content', 'first answer')
            );
    }

    public function test_list_is_newest_first_and_scoped_to_the_current_org(): void
    {
        $user = User::factory()->create();
        $orgA = $this->makeOrg($user, 'Org A');
        $orgB = $this->makeOrg(User::factory()->create(), 'Org B');

        $older = $this->makeConversation($orgA, $user, 'Older chat');
        $newer = $this->makeConversation($orgA, $user, 'Newer chat');
        $this->makeConversation($orgB, User::factory()->create(), 'Other org chat');

        // Query-builder update: created_at/updated_at are not
        // fillable, so a model update() would silently ignore
        // them (and both rows would share one second).
        Conversation::whereKey($older->id)->update([
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);
        Conversation::whereKey($newer->id)->update([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $this->actingAs($user)
            ->get(route('conversations'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Index')
                ->has('conversations.data', 2)
                ->where('conversations.data.0.title', 'Newer chat')
                ->where('conversations.data.1.title', 'Older chat')
            )
            ->assertDontSee('Other org chat');
    }
}
