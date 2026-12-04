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
use App\Services\Ai\TokenUsage;
use App\Services\AiUsageService;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\OrganizationContext;
use App\Services\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 33 — tenant isolation, second pass. The Day 7/8/24 suites
 * already pin policies, show/delete 403s, the stream endpoint and
 * dashboard scoping; these probes cover the gaps they leave:
 *
 * - the end-to-end ASK path: a question answerable only from Org
 *   B's documents must never be answered from them when asked
 *   inside Org A (chunk-level leak through RAG, not just the
 *   retrieval service — RetrievalTest already covers the service)
 * - a cross-org ask must save NOTHING (no message, no usage row)
 *   — authorization runs before any write
 * - the AiUsageService breakdowns (byDay / byModel / byProvider /
 *   byRequestType / recent / estimatedCount / earliestUsageDate)
 *   must exclude the other org's rows at the service level
 * - the ProcessDocument job must touch only its own document:
 *   processing Org B's file must not change Org A's documents,
 *   chunks, retrieval results, or usage rows
 * - the usage dashboard must follow the session's CURRENT org
 *   for a user who belongs to two organizations
 *
 * There is no HTTP endpoint that serves an individual chunk, so
 * the ask path (test 1) and RetrievalService (test 4) ARE the
 * chunk-level surface — a chunk can only ever leave its org
 * through a RAG answer.
 */
class CrossTenantAccessTest extends TestCase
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
     * Org A: a refund doc with a moderate refund signal.
     * Org B: a refund doc with the strongest possible refund
     * signal (eight repeats) — if scoping ever broke, B's chunk
     * would outrank A's and be quoted first.
     */
    private function seedRefundWorld(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');

        $refundDocA = $this->makeDocument($orgA, 'Refund policy');
        $this->makeChunk($refundDocA, 0, 'refund refund refund money back purchase return');
        $this->makeChunk($refundDocA, 1, 'refunds are processed within fourteen days of approval');

        $refundDocB = $this->makeDocument($orgB, 'Refund policy');
        $this->makeChunk($refundDocB, 0, 'refund refund refund refund refund refund refund refund');

        return compact('userA', 'userB', 'orgA', 'orgB', 'refundDocA', 'refundDocB');
    }

    public function test_ask_in_org_a_never_answers_from_org_b_documents(): void
    {
        ['userA' => $userA, 'userB' => $userB, 'orgA' => $orgA, 'orgB' => $orgB] = $this->seedRefundWorld();

        $convA = Conversation::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $userA->id,
        ]);

        $response = $this->actingAs($userA)
            ->postJson(route('conversations.messages.store', $convA), [
                'message' => 'how do I get a refund',
            ]);

        $response->assertCreated();
        $sources = $response->json('sources');
        $this->assertNotEmpty($sources, 'Org A has matching chunks, so the answer must cite them.');

        // Every cited source belongs to Org A — never Org B.
        foreach ($sources as $source) {
            $this->assertSame(
                $orgA->id,
                Document::findOrFail($source['document_id'])->organization_id,
                'A cited source belongs to another organization.'
            );
        }

        // The answer quotes Org A's chunk, never Org B's
        // eight-repeat chunk (the tell that B leaked in).
        $this->assertStringNotContainsString(
            'refund refund refund refund refund refund refund refund',
            $response->json('assistant_message.content')
        );

        // The saved assistant message carries the same Org A
        // sources, so the thread cannot leak B's chunks on reload.
        $savedSources = Message::where('role', 'assistant')->firstOrFail()->metadata['sources'] ?? [];
        $this->assertNotEmpty($savedSources);
        foreach ($savedSources as $source) {
            $this->assertSame($orgA->id, Document::findOrFail($source['document_id'])->organization_id);
        }

        // Contrast half — this proves the probe is sensitive: the
        // same question asked inside Org B IS answered from B's
        // document, so a don't-know / Org A-only answer above is
        // scoping doing its job, not an unanswerable question.
        $convB = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $userB->id,
        ]);

        $this->actingAs($userB)
            ->postJson(route('conversations.messages.store', $convB), [
                'message' => 'how do I get a refund',
            ])
            ->assertCreated()
            ->assertJsonPath('assistant_message.content', fn (string $content) => str_contains(
                $content,
                'refund refund refund refund refund refund refund refund'
            ));
    }

    public function test_cross_org_ask_saves_no_message_and_records_no_usage(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgB = $this->makeOrg($userB, 'Org B');
        $this->makeOrg($userA, 'Org A');

        $convB = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $userB->id,
            'title' => 'B chat',
        ]);

        $this->actingAs($userA)
            ->postJson(route('conversations.messages.store', $convB), ['message' => 'hello'])
            ->assertForbidden();

        // Authorization runs before any write: the refused ask
        // leaves no user message, no assistant message, and no
        // usage row behind.
        $this->assertSame(0, Message::count());
        $this->assertSame(0, AiUsage::count());
        $this->assertSame(0, $convB->fresh()->messages()->count());
    }

    public function test_usage_breakdowns_exclude_the_other_organizations_rows(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');
        $service = app(AiUsageService::class);

        // Org A: 2 reported chat rows + 1 estimated embedding row.
        $service->record($orgA, $userA, 'openai', 'gpt-4o-mini', 'chat', new TokenUsage(100, 50));
        $service->record($orgA, $userA, 'openai', 'gpt-4o-mini', 'chat', new TokenUsage(10, 5));
        $service->record($orgA, $userA, 'openai', 'text-embedding-3-small', 'embedding', null, 400, 0);

        // Org B: bigger, newer, and older rows under a different
        // provider/model — every breakdown must ignore all of them.
        $service->record($orgB, $userB, 'ollama', 'llama3', 'chat', new TokenUsage(999999, 999999));
        $service->record($orgB, $userB, 'ollama', 'llama3', 'chat', new TokenUsage(999999, 999999));
        $service->record($orgB, $userB, 'ollama', 'llama3', 'chat', new TokenUsage(999999, 999999));
        $oldB = $service->record($orgB, $userB, 'ollama', 'llama3', 'chat', null, 4000, 0);
        $oldB->forceFill(['created_at' => Carbon::now()->subDays(10)])->save();

        $totals = $service->totalsForOrganization($orgA);
        $this->assertSame(3, $totals['requests']);
        $this->assertSame(210, $totals['input_tokens']);
        $this->assertSame(55, $totals['output_tokens']);
        $this->assertSame(265, $totals['total_tokens']);

        $byProvider = $service->byProvider($orgA);
        $this->assertCount(1, $byProvider);
        $this->assertSame('openai', $byProvider[0]['provider']);
        $this->assertSame(3, $byProvider[0]['requests']);

        $byModel = $service->byModel($orgA);
        $this->assertSame(['gpt-4o-mini', 'text-embedding-3-small'], array_column($byModel, 'model'));

        $byType = $service->byRequestType($orgA);
        $this->assertSame(['chat', 'embedding'], array_column($byType, 'request_type'));
        $this->assertSame([2, 1], array_column($byType, 'requests'));

        $days = $service->byDay($orgA, Carbon::today()->subDays(6), Carbon::today());
        $this->assertSame(3, array_sum(array_column($days, 'requests')));

        $recent = $service->recent($orgA);
        $this->assertCount(3, $recent);
        $this->assertSame(['openai'], array_unique(array_column($recent, 'provider')));
        $this->assertNotContains('llama3', array_column($recent, 'model'));

        $this->assertSame(1, $service->estimatedCount($orgA));

        // Org B's oldest row is 10 days back; Org A's earliest
        // row is today — the date must come from Org A alone.
        $this->assertTrue($service->earliestUsageDate($orgA)->isToday());
        $this->assertTrue($service->earliestUsageDate($orgB)->isSameDay(Carbon::now()->subDays(10)));
    }

    public function test_processing_org_b_document_touches_only_org_b(): void
    {
        Storage::fake('local');
        config()->set('queue.default', 'database');

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');

        // Org A's document stays pending with its file stored —
        // the job for Org B must never touch it.
        $docA = Document::factory()->create([
            'organization_id' => $orgA->id,
            'user_id' => $userA->id,
            'title' => 'A note',
            'storage_path' => 'documents/1/a-note.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 40,
            'status' => 'pending',
        ]);
        Storage::disk('local')->put('documents/1/a-note.txt', "A private note\n\nNothing about refunds.\n");

        $docB = Document::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $userB->id,
            'title' => 'B refund policy',
            'storage_path' => 'documents/2/b-refund.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'pending',
        ]);
        Storage::disk('local')->put('documents/2/b-refund.txt', "Refund policy\n\nWe refund within 30 days.\n");

        ProcessDocument::dispatch($docB);
        Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);

        // Only Org B's document was processed.
        $this->assertSame('ready', $docB->fresh()->status);
        $this->assertSame(1, $docB->fresh()->chunks()->count());
        $this->assertSame('pending', $docA->fresh()->status);
        $this->assertSame(0, $docA->fresh()->chunks()->count());

        // The embedding usage row the pipeline records belongs
        // to Org B alone.
        $this->assertSame(1, AiUsage::forOrganization($orgB)->count());
        $this->assertSame(0, AiUsage::forOrganization($orgA)->count());

        // And Org A's retrieval still sees nothing of Org B's
        // freshly processed chunks.
        $this->assertSame([], app(RetrievalService::class)->retrieve($orgA, 'refund refund refund'));
        $this->assertNotEmpty(app(RetrievalService::class)->retrieve($orgB, 'refund refund refund'));
    }

    public function test_usage_dashboard_follows_the_current_org_for_a_member_of_two_orgs(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $orgA = $this->makeOrg($user, 'Org A');
        $orgB = $this->makeOrg($other, 'Org B');
        $orgB->users()->attach($user->id, ['role' => 'member']);
        $service = app(AiUsageService::class);

        $service->record($orgA, $user, 'openai', 'gpt-4o-mini', 'chat', new TokenUsage(100, 50));
        $service->record($orgA, $user, 'openai', 'gpt-4o-mini', 'chat', new TokenUsage(100, 50));
        $service->record($orgB, $other, 'openai', 'gpt-4o-mini', 'chat', new TokenUsage(9999, 9999));

        // Current org is Org A (first org): only A's totals show.
        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Usage/Index')
                ->where('organization_name', 'Org A')
                ->where('totals.requests', 2)
                ->where('totals.total_tokens', 300)
            );

        // Switch to Org B: the same page now shows only B's rows.
        $this->actingAs($user)->post(route('organizations.switch', $orgB))->assertRedirect();

        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Usage/Index')
                ->where('organization_name', 'Org B')
                ->where('totals.requests', 1)
                ->where('totals.total_tokens', 19998)
            );
    }
}
