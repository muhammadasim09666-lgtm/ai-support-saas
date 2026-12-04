<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\TokenUsage;
use App\Services\AiUsageService;
use App\Services\DocumentProcessingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Day 21 — AiUsageService: provider-reported vs estimated usage,
 * pricing, and the org-scoped query helpers Day 22's dashboard
 * will build on. Plus the embedding row the document pipeline
 * records (one per processed document) and the provider usage
 * parsing behind it (covered in AiProvidersTest for the HTTP
 * shapes, asserted here end to end through the service).
 */
class AiUsageServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('test-fixtures');

        parent::tearDown();
    }

    private function service(): AiUsageService
    {
        return app(AiUsageService::class);
    }

    private function makeOrg(User $user, string $name = 'Acme'): Organization
    {
        $org = Organization::factory()->create(['name' => $name, 'slug' => strtolower($name)]);
        $org->users()->attach($user->id, ['role' => 'owner']);

        return $org;
    }

    private function record(
        Organization $org,
        ?User $user,
        string $model,
        string $type,
        ?TokenUsage $reported,
        int $inputChars = 0,
        int $outputChars = 0,
    ): AiUsage {
        return $this->service()->record($org, $user, 'openai', $model, $type, $reported, $inputChars, $outputChars);
    }

    public function test_records_reported_usage_with_exact_priced_cost(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        // gpt-4o-mini snapshot prices (2026-12-03): $0.15 in /
        // $0.60 out per 1M tokens.
        $usage = $this->record($org, $user, 'gpt-4o-mini', 'chat', new TokenUsage(1_000_000, 500_000));

        $this->assertSame($org->id, $usage->organization_id);
        $this->assertSame($user->id, $usage->user_id);
        $this->assertSame('openai', $usage->provider);
        $this->assertSame('gpt-4o-mini', $usage->model);
        $this->assertSame('chat', $usage->request_type);
        $this->assertSame(1_000_000, $usage->input_tokens);
        $this->assertSame(500_000, $usage->output_tokens);
        $this->assertSame(1_500_000, $usage->total_tokens);
        // 1.0M × $0.15 + 0.5M × $0.60 = $0.15 + $0.30.
        $this->assertSame(0.45, (float) $usage->estimated_cost);
        $this->assertFalse((bool) $usage->is_estimated);
    }

    public function test_records_estimated_usage_when_provider_reports_nothing(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        // The mock reports nothing: chars/4 estimate, flagged.
        $usage = $this->service()->record($org, $user, 'mock', 'mock', 'chat', null, 400, 41);

        $this->assertSame(100, $usage->input_tokens);
        $this->assertSame(11, $usage->output_tokens);
        $this->assertSame(111, $usage->total_tokens);
        $this->assertSame(0.0, (float) $usage->estimated_cost);
        $this->assertTrue((bool) $usage->is_estimated);
    }

    public function test_estimated_rows_for_a_priced_model_are_priced_on_their_estimates(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        // 4,000,000 input chars ≈ 1,000,000 tokens × $0.15.
        $usage = $this->record($org, $user, 'gpt-4o-mini', 'chat', null, 4_000_000, 0);

        $this->assertSame(1_000_000, $usage->input_tokens);
        $this->assertSame(0.15, (float) $usage->estimated_cost);
        $this->assertTrue((bool) $usage->is_estimated);
    }

    public function test_unknown_model_costs_zero(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $usage = $this->record($org, $user, 'mystery-model', 'chat', new TokenUsage(100, 100));

        $this->assertSame(0.0, (float) $usage->estimated_cost);
        $this->assertFalse((bool) $usage->is_estimated);
    }

    public function test_negative_counts_throw(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $this->expectException(InvalidArgumentException::class);

        $this->service()->record($org, $user, 'mock', 'mock', 'chat', null, -1, 0);
    }

    public function test_token_usage_rejects_negative_counts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TokenUsage(-1, 0);
    }

    public function test_token_usage_from_counts_returns_null_when_unreported(): void
    {
        $this->assertNull(TokenUsage::fromCounts(null));
        $this->assertNull(TokenUsage::fromCounts(null, 5));
        $this->assertNull(TokenUsage::fromCounts(-3, 5));
        $this->assertNull(TokenUsage::fromCounts(10, -2));
        $this->assertNull(TokenUsage::fromCounts('ten', 5));

        $usage = TokenUsage::fromCounts(10, 5);
        $this->assertSame(10, $usage->inputTokens);
        $this->assertSame(5, $usage->outputTokens);
        $this->assertSame(15, $usage->totalTokens());

        // Embeddings report input only: output defaults to 0.
        $this->assertSame(0, TokenUsage::fromCounts(9)->outputTokens);
    }

    public function test_estimate_tokens_rounds_up(): void
    {
        $service = $this->service();

        $this->assertSame(0, $service->estimateTokens(0));
        $this->assertSame(1, $service->estimateTokens(1));
        $this->assertSame(1, $service->estimateTokens(4));
        $this->assertSame(2, $service->estimateTokens(5));
    }

    public function test_cost_for_rounds_to_six_decimals(): void
    {
        // 1 token in + 1 out at gpt-4o-mini prices:
        // 0.00000015 + 0.00000060 = 0.00000075 → 0.000001.
        $this->assertSame(0.000001, $this->service()->costFor('gpt-4o-mini', 1, 1));
        $this->assertSame(0.0, $this->service()->costFor('mock', 1_000_000, 1_000_000));
    }

    public function test_totals_aggregate_and_scope_to_one_organization(): void
    {
        $userA = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Acme');
        $userB = User::factory()->create();
        $orgB = $this->makeOrg($userB, 'Beta');

        $this->record($orgA, $userA, 'gpt-4o-mini', 'chat', new TokenUsage(100, 50));
        $this->record($orgA, $userA, 'text-embedding-3-small', 'embedding', new TokenUsage(200, 0));
        // Org B's rows must never leak into org A's totals.
        $this->record($orgB, $userB, 'gpt-4o-mini', 'chat', new TokenUsage(999_999, 999_999));

        $totals = $this->service()->totalsForOrganization($orgA);

        $this->assertSame(2, $totals['requests']);
        $this->assertSame(300, $totals['input_tokens']);
        $this->assertSame(50, $totals['output_tokens']);
        $this->assertSame(350, $totals['total_tokens']);
        // Chat: 100×$0.15 + 50×$0.60 per 1M = 0.000045.
        // Embedding: 200×$0.02 per 1M = 0.000004. Total 0.000049.
        // Delta, not assertSame: the SUM comes back from SQLite
        // as a float and may differ in the last bit.
        $this->assertEqualsWithDelta(0.000049, $totals['estimated_cost'], 0.0000001);
    }

    public function test_totals_since_filters_old_rows(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $old = $this->record($org, $user, 'gpt-4o-mini', 'chat', new TokenUsage(100, 0));
        // created_at is not fillable — forceFill the backdate.
        $old->forceFill(['created_at' => Carbon::now()->subDays(10)])->save();
        $this->record($org, $user, 'gpt-4o-mini', 'chat', new TokenUsage(10, 0));

        $totals = $this->service()->totalsForOrganization($org, Carbon::now()->subDays(2));

        $this->assertSame(1, $totals['requests']);
        $this->assertSame(10, $totals['input_tokens']);
    }

    public function test_by_provider_and_by_request_type_breakdowns(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $this->record($org, $user, 'gpt-4o-mini', 'chat', new TokenUsage(100, 50));
        $this->record($org, $user, 'gpt-4o-mini', 'chat', new TokenUsage(10, 5));
        $this->record($org, $user, 'text-embedding-3-small', 'embedding', new TokenUsage(200, 0));

        $byProvider = $this->service()->byProvider($org);

        $this->assertCount(1, $byProvider);
        $this->assertSame('openai', $byProvider[0]['provider']);
        $this->assertSame(3, $byProvider[0]['requests']);
        $this->assertSame(310, $byProvider[0]['input_tokens']);

        $byType = $this->service()->byRequestType($org);

        $this->assertCount(2, $byType);
        // Most requests first: chat (2) before embedding (1).
        $this->assertSame('chat', $byType[0]['request_type']);
        $this->assertSame(2, $byType[0]['requests']);
        $this->assertSame(110, $byType[0]['input_tokens']);
        $this->assertSame('embedding', $byType[1]['request_type']);
        $this->assertSame(1, $byType[1]['requests']);
    }

    public function test_empty_organization_totals_are_zero(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $this->assertSame(
            ['requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0, 'estimated_cost' => 0.0, 'estimated_requests' => 0],
            $this->service()->totalsForOrganization($org),
        );
        $this->assertSame([], $this->service()->byProvider($org));
        $this->assertSame([], $this->service()->byRequestType($org));
    }

    public function test_embedding_usage_recorded_once_per_processed_document(): void
    {
        Storage::disk('local')->put(
            'test-fixtures/doc.txt',
            "Refund policy\r\n\r\nWe refund within 30 days.\n"
        );

        $document = Document::factory()->create([
            'storage_path' => 'test-fixtures/doc.txt',
            'original_filename' => 'doc.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'processing',
        ]);

        app(DocumentProcessingService::class)->process($document);

        $this->assertSame('ready', $document->fresh()->status);
        $this->assertSame(1, AiUsage::count());

        $usage = AiUsage::first();

        $this->assertSame($document->organization_id, $usage->organization_id);
        $this->assertSame($document->user_id, $usage->user_id);
        $this->assertSame('mock', $usage->provider);
        $this->assertSame('mock-bow-384', $usage->model);
        $this->assertSame('embedding', $usage->request_type);
        // One chunk: "Refund policy\n\nWe refund within 30 days."
        // is 40 chars → ceil(40/4) = 10 estimated input tokens.
        $this->assertSame(10, $usage->input_tokens);
        $this->assertSame(0, $usage->output_tokens);
        $this->assertSame(10, $usage->total_tokens);
        $this->assertSame(0.0, (float) $usage->estimated_cost);
        $this->assertTrue((bool) $usage->is_estimated);
    }

    public function test_failed_document_records_no_embedding_usage(): void
    {
        Storage::disk('local')->put(
            'test-fixtures/corrupt.pdf',
            'This is not a PDF at all, just plain text.'
        );

        $document = Document::factory()->create([
            'storage_path' => 'test-fixtures/corrupt.pdf',
            'original_filename' => 'corrupt.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 42,
            'status' => 'processing',
        ]);

        try {
            app(DocumentProcessingService::class)->process($document);
            $this->fail('Expected the corrupt PDF to throw.');
        } catch (\RuntimeException) {
            // Expected: extraction fails, the document never
            // reaches `ready`, and no usage is recorded.
        }

        $this->assertSame('processing', $document->fresh()->status);
        $this->assertSame(0, AiUsage::count());
    }
}
