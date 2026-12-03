<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Day 15 — retrieval: org-scoped, ready-only, cosine-ranked,
 * deterministic top-k.
 *
 * NOTE: these tests run against the Day 14 mock provider, so
 * "relevance" here means word overlap, not meaning — a query
 * about refunds ranks refund-worded chunks first because they
 * share the word "refund". That is a plumbing test, not a quality
 * result; a real provider (Day 17) changes the ranking quality
 * without changing this service.
 */
class RetrievalTest extends TestCase
{
    use RefreshDatabase;

    private function service(): RetrievalService
    {
        return app(RetrievalService::class);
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
     * @param  array|null|false  $embedding  array = use as-is, null = store null (unembedded), false = embed the content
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
     * Org A: a refund doc and a password doc (both ready), a
     * processing doc stuffed with refund words (must never leak
     * in), a ready chunk with a null embedding, and a ready chunk
     * with a wrong-dimension embedding (both must be skipped).
     * Org B: a ready refund doc with the strongest possible
     * refund signal — it must never appear in Org A results.
     *
     * @return array{orgA: Organization, orgB: Organization, refundChunks: array<DocumentChunk>}
     */
    private function seedWorld(): array
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        $refundDoc = $this->makeDocument($orgA, 'Refund policy');
        $refundChunks = [
            $this->makeChunk($refundDoc, 0, 'refund refund refund money back purchase return'),
            $this->makeChunk($refundDoc, 1, 'refund refund policy thirty days purchase receipt'),
        ];

        $passwordDoc = $this->makeDocument($orgA, 'Password help');
        $this->makeChunk($passwordDoc, 0, 'password reset login');
        $this->makeChunk($passwordDoc, 1, 'password change security');

        $processingDoc = $this->makeDocument($orgA, 'Draft refunds', 'processing');
        $this->makeChunk($processingDoc, 0, 'refund refund refund refund refund');

        $unembeddedDoc = $this->makeDocument($orgA, 'Unembedded refunds');
        $this->makeChunk($unembeddedDoc, 0, 'refund refund refund', null);

        $staleDoc = $this->makeDocument($orgA, 'Stale refunds');
        $this->makeChunk($staleDoc, 0, 'refund refund refund', [0.1, 0.2, 0.3]);

        $orgBDoc = $this->makeDocument($orgB, 'Org B refunds');
        $this->makeChunk($orgBDoc, 0, 'refund refund refund refund refund refund');

        return ['orgA' => $orgA, 'orgB' => $orgB, 'refundChunks' => $refundChunks];
    }

    public function test_refund_query_ranks_refund_chunks_first_and_returns_no_other_org_chunks(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'how do I get a refund');

        $this->assertNotEmpty($results);

        // The strongest Org A refund chunk ranks first — Org B's
        // even stronger refund chunk must not beat it, because
        // Org B is out of scope.
        $this->assertContains($results[0]->chunk->id, array_map(
            fn (DocumentChunk $chunk) => $chunk->id,
            $world['refundChunks'],
        ));
        $this->assertSame('Refund policy', $results[0]->document->title);

        foreach ($results as $result) {
            $this->assertSame($world['orgA']->id, $result->document->organization_id);
        }
    }

    public function test_chunks_of_non_ready_documents_are_never_returned(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'refund');

        foreach ($results as $result) {
            $this->assertNotSame('Draft refunds', $result->document->title);
            $this->assertSame('ready', $result->document->status);
        }
    }

    public function test_top_k_is_respected(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'how do I get a refund', 2);

        $this->assertCount(2, $results);

        // The two best hits are the Org A refund chunks.
        foreach ($results as $result) {
            $this->assertSame('Refund policy', $result->document->title);
        }
    }

    public function test_default_top_k_from_config_is_five(): void
    {
        $org = Organization::factory()->create();
        $doc = $this->makeDocument($org, 'Many chunks');

        foreach (range(0, 6) as $index) {
            $this->makeChunk($doc, $index, "unique topic word{$index} content");
        }

        $results = $this->service()->retrieve($org, 'unique topic');

        $this->assertCount(5, $results);
    }

    public function test_results_are_sorted_by_score_descending(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'how do I get a refund');

        $scores = array_map(fn ($result) => $result->score, $results);

        $sorted = $scores;
        rsort($sorted);

        $this->assertSame($sorted, $scores);
    }

    public function test_same_query_twice_returns_identical_results_in_identical_order(): void
    {
        $world = $this->seedWorld();
        $service = $this->service();

        $first = $service->retrieve($world['orgA'], 'how do I get a refund');
        $second = $service->retrieve($world['orgA'], 'how do I get a refund');

        $this->assertSame(
            array_map(fn ($result) => [$result->chunk->id, $result->score], $first),
            array_map(fn ($result) => [$result->chunk->id, $result->score], $second),
        );
    }

    public function test_identical_scores_break_ties_by_chunk_id(): void
    {
        $org = Organization::factory()->create();
        $doc = $this->makeDocument($org, 'Duplicates');

        $first = $this->makeChunk($doc, 0, 'refund refund policy');
        $second = $this->makeChunk($doc, 1, 'refund refund policy');

        $results = $this->service()->retrieve($org, 'refund policy');

        $this->assertCount(2, $results);
        $this->assertSame($results[0]->score, $results[1]->score);
        $this->assertSame($first->id, $results[0]->chunk->id);
        $this->assertSame($second->id, $results[1]->chunk->id);
    }

    public function test_empty_query_throws(): void
    {
        $org = Organization::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->retrieve($org, '   ');
    }

    public function test_top_k_below_one_throws(): void
    {
        $org = Organization::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->retrieve($org, 'refund', 0);
    }

    public function test_org_with_no_ready_documents_gets_empty_array(): void
    {
        $org = Organization::factory()->create();

        $this->assertSame([], $this->service()->retrieve($org, 'refund'));
    }

    public function test_chunk_with_null_embedding_is_skipped(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'refund');

        foreach ($results as $result) {
            $this->assertNotSame('Unembedded refunds', $result->document->title);
        }
    }

    public function test_chunk_with_wrong_dimension_embedding_is_skipped(): void
    {
        $world = $this->seedWorld();

        $results = $this->service()->retrieve($world['orgA'], 'refund');

        foreach ($results as $result) {
            $this->assertNotSame('Stale refunds', $result->document->title);
        }
    }

    public function test_min_score_filters_low_scoring_chunks(): void
    {
        $world = $this->seedWorld();

        $this->assertSame([], $this->service()->retrieve($world['orgA'], 'refund', 5, 0.99));

        $results = $this->service()->retrieve($world['orgA'], 'how do I get a refund', 5, 0.2);

        foreach ($results as $result) {
            $this->assertGreaterThanOrEqual(0.2, $result->score);
        }
    }

    /**
     * Day 25 — min_score is validated at the [-1, 1] boundary:
     * 1.5 and -1.5 throw, while exactly 1.0 and -1.0 are accepted.
     */
    public function test_min_score_outside_minus_one_to_one_throws(): void
    {
        $world = $this->seedWorld();

        foreach ([1.5, -1.5] as $invalid) {
            try {
                $this->service()->retrieve($world['orgA'], 'refund', 5, $invalid);
                $this->fail("Expected an InvalidArgumentException for min_score {$invalid}.");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('min-score', $e->getMessage());
            }
        }

        $this->assertIsArray($this->service()->retrieve($world['orgA'], 'refund', 5, 1.0));
        $this->assertIsArray($this->service()->retrieve($world['orgA'], 'refund', 5, -1.0));
    }

    public function test_rag_retrieve_command_prints_top_chunks(): void
    {
        $world = $this->seedWorld();

        $this->artisan('rag:retrieve', [
            'organization' => $world['orgA']->slug,
            'query' => 'how do I get a refund',
        ])
            ->expectsOutputToContain('Refund policy')
            ->assertExitCode(0);
    }
}
