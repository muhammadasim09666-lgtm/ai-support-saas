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
use App\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 19 — Chat UI, tested at the props level: what the server
 * sends the React pages (the DOM itself is not asserted here).
 * Sources are persisted in message metadata (Day 19) so the
 * thread can render them on reload.
 *
 * Runs against the default mock provider, so "answering" here
 * means quoting the top retrieved chunk verbatim — not reasoning
 * (same mock as RagServiceTest). No real AI calls happen.
 */
class ChatUiTest extends TestCase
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

    /**
     * Org A: a refund doc (ready). Org B: a ready refund doc with
     * the strongest possible refund signal — it must never appear
     * in Org A answers or lists.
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

        $orgBRefund = $this->makeDocument($orgB, 'Refund policy');
        $this->makeChunk($orgBRefund, 0, 'refund refund refund refund refund refund refund refund');

        return compact('userA', 'userB', 'orgA', 'orgB');
    }

    private function makeConversation(User $user, Organization $org, ?string $title = null): Conversation
    {
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => $title,
        ]);
    }

    public function test_index_props_contain_only_the_current_org_conversations(): void
    {
        ['userA' => $user, 'userB' => $userB, 'orgA' => $orgA, 'orgB' => $orgB] = $this->seedWorld();

        $mine = $this->makeConversation($user, $orgA, 'Refund questions');
        $this->makeConversation($userB, $orgB, 'Other org chat');

        $this->actingAs($user)
            ->get(route('conversations'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Index')
                ->where('conversations.data.0.id', $mine->id)
                ->where('conversations.data.0.title', 'Refund questions')
                ->where('conversations.data.0.messages_count', 0)
                ->has('conversations.data', 1)
                ->has('conversations.links')
            );
    }

    /**
     * Day 25 — the conversation list paginates at ten per page:
     * eleven conversations put ten on page one and one on page two.
     */
    public function test_conversation_list_paginates_at_ten_per_page(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        // Explicit times so "newest first" ordering is deterministic
        // (eleven rows created in the same second would tie).
        foreach (range(1, 11) as $i) {
            $conversation = $this->makeConversation($user, $orgA, "Chat {$i}");
            $conversation->created_at = now()->subMinutes(11 - $i);
            $conversation->updated_at = now()->subMinutes(11 - $i);
            $conversation->save();
        }

        $this->actingAs($user)
            ->get(route('conversations'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('conversations.data', 10)
                ->where('conversations.total', 11)
                ->where('conversations.per_page', 10)
            );

        $this->actingAs($user)
            ->get(route('conversations', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('conversations.data', 1)
                ->where('conversations.data.0.title', 'Chat 1')
            );
    }

    public function test_index_props_include_message_counts(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA, 'Refund questions');

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->get(route('conversations'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('conversations.data.0.messages_count', 2)
            );
    }

    public function test_show_props_contain_messages_with_sources_on_the_assistant_message(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Show')
                ->where('conversation.messages.0.role', 'user')
                ->where('conversation.messages.0.content', 'how do I get a refund')
                ->where('conversation.messages.0.sources', [])
                ->where('conversation.messages.1.role', 'assistant')
                ->where('conversation.messages.1.sources.0.document_title', 'Refund policy')
                ->where('conversation.messages.1.sources.0.chunk_index', 0)
                ->has('conversation.messages.1.sources.0.score')
                ->where('conversation.messages_count', 2)
            );
    }

    public function test_sources_are_persisted_in_message_metadata(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated();

        $assistant = Message::where('conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->firstOrFail();

        $this->assertSame('Refund policy', $assistant->metadata['sources'][0]['document_title']);
        $this->assertSame(0, $assistant->metadata['sources'][0]['chunk_index']);

        $userMessage = Message::where('conversation_id', $conversation->id)
            ->where('role', 'user')
            ->firstOrFail();

        $this->assertNull($userMessage->metadata);
    }

    public function test_show_props_give_empty_sources_for_a_dont_know_answer(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Empty Org');

        $conversation = $this->makeConversation($user, $org);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated()
            ->assertJsonPath('assistant_message.content', RagService::DONT_KNOW)
            ->assertJsonPath('sources', []);

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('conversation.messages.1.content', RagService::DONT_KNOW)
                ->where('conversation.messages.1.sources', [])
            );
    }

    public function test_show_props_give_empty_sources_for_messages_without_metadata(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA);

        // A message created before the metadata column existed
        // (or by any path that sets no metadata) has null metadata.
        Message::factory()->create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'An old answer, from before sources were stored.',
        ]);

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('conversation.messages.0.role', 'assistant')
                ->where('conversation.messages.0.sources', [])
            );
    }

    public function test_show_is_still_forbidden_for_a_non_member(): void
    {
        ['userA' => $user, 'userB' => $userB, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA);

        $this->actingAs($userB)
            ->get(route('conversations.show', $conversation))
            ->assertForbidden();
    }

    public function test_ask_endpoint_still_returns_sources_in_its_json(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = $this->makeConversation($user, $orgA);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated()
            ->assertJsonPath('sources.0.document_title', 'Refund policy')
            ->assertJsonPath('sources.0.chunk_index', 0)
            // The ask response shape is unchanged: messages carry
            // no sources key, sources ride at the top level.
            ->assertJsonMissingPath('assistant_message.sources')
            ->assertJsonMissingPath('user_message.sources');
    }
}
