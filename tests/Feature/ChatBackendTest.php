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
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 18 — AI chat backend: create conversation, send message,
 * grounded answer + sources, usage recording, failure behavior.
 *
 * Runs against the default mock provider, so "answering" here
 * means quoting the top retrieved chunk verbatim — not reasoning
 * (same mock as RagServiceTest). No real AI calls happen.
 */
class ChatBackendTest extends TestCase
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

    public function test_guests_are_redirected_from_conversations(): void
    {
        $this->get(route('conversations'))->assertRedirect(route('login'));
    }

    public function test_guests_cannot_create_conversations_or_send_messages_via_json(): void
    {
        $this->postJson(route('conversations.store'), ['title' => 'Hi'])->assertUnauthorized();

        $conversation = Conversation::factory()->create();

        $this->postJson(route('conversations.messages.store', $conversation), ['message' => 'hello'])
            ->assertUnauthorized();
    }

    public function test_create_conversation_lands_in_the_current_org(): void
    {
        ['userA' => $user, 'orgA' => $orgA, 'orgB' => $orgB] = $this->seedWorld();

        $response = $this->actingAs($user)
            ->postJson(route('conversations.store'), [
                'title' => null,
                // Forged organization_id: must be ignored — the
                // conversation always lands in the current org.
                'organization_id' => $orgB->id,
            ]);

        $response->assertCreated()
            ->assertJsonPath('conversation.title', null);

        $conversation = Conversation::first();

        $this->assertSame($orgA->id, $conversation->organization_id);
        $this->assertSame($user->id, $conversation->user_id);
        $this->assertNull($conversation->title);
    }

    public function test_create_conversation_accepts_a_title(): void
    {
        ['userA' => $user] = $this->seedWorld();

        $this->actingAs($user)
            ->postJson(route('conversations.store'), ['title' => 'Billing help'])
            ->assertCreated()
            ->assertJsonPath('conversation.title', 'Billing help');

        $this->assertDatabaseHas('conversations', ['title' => 'Billing help']);
    }

    /** Day 25 — the 255-character title cap is enforced on create. */
    public function test_create_conversation_rejects_a_title_over_255_characters(): void
    {
        ['userA' => $user] = $this->seedWorld();

        $this->actingAs($user)
            ->postJson(route('conversations.store'), ['title' => str_repeat('x', 256)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('title');

        $this->assertDatabaseCount('conversations', 0);
    }

    /**
     * Day 25 — the 4000-character boundary: a message of exactly
     * 4000 characters is accepted (4001 is already covered as
     * rejected). The mock has no matching chunk, so the answer is
     * the don't-know text — but both messages are still saved.
     */
    public function test_a_message_of_exactly_4000_characters_is_accepted(): void
    {
        ['userA' => $user] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $user->organizations()->first()->id,
            'user_id' => $user->id,
            'title' => null,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => str_repeat('a', 4000),
            ])
            ->assertCreated();

        $this->assertSame(2, Message::where('conversation_id', $conversation->id)->count());
        $this->assertSame(
            'I don\'t know based on the available documents.',
            $conversation->fresh()->messages()->where('role', 'assistant')->firstOrFail()->content
        );
    }

    public function test_list_shows_only_the_current_org_conversations(): void
    {
        ['userA' => $user, 'orgA' => $orgA, 'orgB' => $orgB] = $this->seedWorld();

        Conversation::factory()->create(['organization_id' => $orgA->id, 'user_id' => $user->id, 'title' => 'A chat']);
        Conversation::factory()->create(['organization_id' => $orgA->id, 'user_id' => $user->id, 'title' => 'A second chat']);
        Conversation::factory()->create(['organization_id' => $orgB->id, 'title' => 'B chat']);

        $this->actingAs($user)
            ->get(route('conversations'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Index')
                ->has('conversations.data', 2)
            )
            ->assertDontSee('B chat');
    }

    public function test_send_message_saves_user_and_assistant_messages_with_sources(): void
    {
        ['userA' => $user] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $user->organizations()->first()->id,
            'user_id' => $user->id,
            'title' => null,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertCreated()
            ->assertJsonPath('user_message.role', 'user')
            ->assertJsonPath('user_message.content', 'how do I get a refund')
            ->assertJsonPath('assistant_message.role', 'assistant')
            ->assertJsonPath('sources.0.document_title', 'Refund policy');

        // The mock quotes the top retrieved chunk verbatim.
        $assistantContent = $response->json('assistant_message.content');
        $this->assertStringContainsString('refund refund refund money back purchase return', $assistantContent);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'how do I get a refund',
        ]);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $assistantContent,
        ]);

        // Untitled conversation takes its title from the first message.
        $this->assertSame('how do I get a refund', $conversation->fresh()->title);
        $this->assertSame('how do I get a refund', $response->json('conversation.title'));
    }

    public function test_second_message_does_not_retitle_the_conversation(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
            'title' => null,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => 'how do I get a refund'])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => 'what about password resets'])
            ->assertCreated();

        $this->assertSame('how do I get a refund', $conversation->fresh()->title);
    }

    public function test_auto_title_truncates_a_long_first_message_at_a_word_boundary(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
            'title' => null,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'How do I get a refund for my purchase please explain',
            ])->assertCreated();

        // 52 chars in, cut at the last word boundary inside 50.
        $this->assertSame(
            'How do I get a refund for my purchase please…',
            $conversation->fresh()->title,
        );
    }

    public function test_cross_org_conversation_is_forbidden(): void
    {
        ['userA' => $user, 'orgB' => $orgB] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'title' => 'B chat',
        ]);

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertForbidden();

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => 'hello'])
            ->assertForbidden();
    }

    public function test_empty_and_overlong_messages_are_rejected(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => ''])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => '   '])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => str_repeat('a', 4001)])
            ->assertUnprocessable();

        $this->assertSame(0, Message::count());
    }

    public function test_provider_failure_keeps_the_user_message_and_records_nothing_else(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        // A provider that fails on chat but embeds fine (so
        // retrieval runs and the failure lands in generateAnswer).
        $throwing = new class extends MockAiProvider
        {
            public function chat(string $systemPrompt, string $userPrompt): string
            {
                throw new AiProviderException('mock provider down for this test');
            }
        };

        $this->app->instance(AiProvider::class, $throwing);

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertStatus(502)
            ->assertJsonPath('message', 'The AI assistant could not answer right now. Your message was saved — please try again.');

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

    public function test_successful_ask_records_a_usage_row(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])->assertCreated();

        $this->assertSame(1, AiUsage::count());

        $usage = AiUsage::first();

        $this->assertSame($orgA->id, $usage->organization_id);
        $this->assertSame($user->id, $usage->user_id);
        $this->assertSame('mock', $usage->provider);
        $this->assertSame('mock', $usage->model);
        $this->assertSame('chat', $usage->request_type);
        $this->assertEquals(0, (float) $usage->estimated_cost);
        // Estimates from character counts: question + context in,
        // answer out — both must be positive here.
        $this->assertGreaterThan(0, $usage->input_tokens);
        $this->assertGreaterThan(0, $usage->output_tokens);
        $this->assertSame($usage->input_tokens + $usage->output_tokens, $usage->total_tokens);
        // Day 21: the mock reports no counts, so the row is an
        // estimate (AiUsageService) — flagged as such.
        $this->assertTrue((bool) $usage->is_estimated);
    }

    public function test_show_returns_messages_oldest_first(): void
    {
        ['userA' => $user, 'orgA' => $orgA] = $this->seedWorld();

        $conversation = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => 'how do I get a refund'])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), ['message' => 'how do I reset my password'])
            ->assertCreated();

        $this->actingAs($user)
            ->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Conversations/Show')
                ->where('conversation.messages.0.role', 'user')
                ->where('conversation.messages.0.content', 'how do I get a refund')
                ->where('conversation.messages.1.role', 'assistant')
                ->where('conversation.messages.2.role', 'user')
                ->where('conversation.messages.2.content', 'how do I reset my password')
                ->where('conversation.messages.3.role', 'assistant')
                ->where('conversation.messages_count', 4)
            );
    }

    public function test_unanswerable_question_still_saves_the_dont_know_answer(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Empty Org');

        $conversation = Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertCreated()
            ->assertJsonPath('assistant_message.content', RagService::DONT_KNOW)
            ->assertJsonPath('sources', []);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => RagService::DONT_KNOW,
        ]);

        // A successful (don't-know) answer still records usage.
        $this->assertSame(1, AiUsage::count());
    }
}
