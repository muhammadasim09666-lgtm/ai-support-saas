<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\DocumentProcessingService;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\Embeddings\MockEmbeddingProvider;
use App\Services\Embeddings\VectorMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 14 — embeddings: JSON vector column, deterministic mock
 * provider, cosine similarity, and pipeline embedding of chunks.
 *
 * Storage is NOT faked here (same reason as the Day 12 tests):
 * the pipeline reads a REAL file from disk. Test files live
 * under storage/app/private/test-fixtures/ and are deleted in
 * tearDown; they never touch the real dev documents.
 */
class EmbeddingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('test-fixtures');

        parent::tearDown();
    }

    private function makeDocument(array $overrides = []): Document
    {
        return Document::factory()->create(array_merge([
            'storage_path' => 'test-fixtures/doc.txt',
            'original_filename' => 'doc.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'processing',
        ], $overrides));
    }

    private function storeRealFile(string $path, string $content): void
    {
        Storage::disk('local')->put($path, $content);
    }

    private function vectorLength(array $vector): float
    {
        $sum = 0.0;

        foreach ($vector as $value) {
            $sum += $value * $value;
        }

        return sqrt($sum);
    }

    // -- storage ---------------------------------------------------

    public function test_document_chunks_table_has_embedding_column(): void
    {
        $this->assertTrue(Schema::hasColumn('document_chunks', 'embedding'));
    }

    public function test_chunk_embedding_is_null_until_processed_and_casts_to_array(): void
    {
        $chunk = DocumentChunk::factory()->create();

        $this->assertNull($chunk->embedding);

        $chunk->update(['embedding' => [0.5, 0.5, 0.5, 0.5]]);

        $this->assertSame([0.5, 0.5, 0.5, 0.5], $chunk->fresh()->embedding);
    }

    // -- mock provider ---------------------------------------------

    public function test_mock_provider_is_deterministic(): void
    {
        $provider = new MockEmbeddingProvider;

        $first = $provider->embed('Our refund policy covers every order.');
        $second = $provider->embed('Our refund policy covers every order.');

        $this->assertSame($first, $second);
    }

    public function test_mock_provider_gives_different_vectors_for_different_text(): void
    {
        $provider = new MockEmbeddingProvider;

        $refund = $provider->embed('Our refund policy covers every order placed in the last thirty days.');
        $quantum = $provider->embed('Quantum entanglement links particles across vast distances in space.');

        $this->assertNotSame($refund, $quantum);
        $this->assertLessThan(1.0, VectorMath::cosineSimilarity($refund, $quantum));
    }

    public function test_mock_vectors_are_normalized_to_length_one_with_384_dimensions(): void
    {
        $provider = new MockEmbeddingProvider;

        $vector = $provider->embed('Refunds are issued within thirty days of purchase.');

        $this->assertCount(384, $vector);
        $this->assertSame(384, $provider->dimensions());
        $this->assertEqualsWithDelta(1.0, $this->vectorLength($vector), 0.000001);
    }

    public function test_mock_provider_embed_many_preserves_keys_and_order(): void
    {
        $provider = new MockEmbeddingProvider;

        $vectors = $provider->embedMany([
            'first' => 'Refund policy',
            'second' => 'Shipping times',
        ]);

        $this->assertSame(['first', 'second'], array_keys($vectors));
        $this->assertSame($provider->embed('Refund policy'), $vectors['first']);
        $this->assertSame($provider->embed('Shipping times'), $vectors['second']);
    }

    public function test_mock_provider_reports_its_model(): void
    {
        $provider = new MockEmbeddingProvider;

        $this->assertSame('mock-bow-384', $provider->model());
    }

    public function test_unknown_embedding_driver_throws(): void
    {
        // Day 17: the separate embedding driver is retired — the
        // embedding provider follows config('ai.provider') through
        // the unified AiProvider. An unknown provider name fails
        // loudly when anything resolves the embedding provider.
        config()->set('ai.provider', 'bogus');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown AI provider/');

        app(EmbeddingProvider::class);
    }

    // -- cosine similarity ------------------------------------------

    public function test_cosine_similarity_identical_vectors_is_one(): void
    {
        $this->assertEqualsWithDelta(
            1.0,
            VectorMath::cosineSimilarity([1.0, 2.0, 3.0], [1.0, 2.0, 3.0]),
            0.000001
        );
    }

    public function test_cosine_similarity_orthogonal_vectors_is_zero(): void
    {
        $this->assertEqualsWithDelta(
            0.0,
            VectorMath::cosineSimilarity([1.0, 0.0], [0.0, 1.0]),
            0.000001
        );
    }

    public function test_cosine_similarity_opposite_vectors_is_minus_one(): void
    {
        $this->assertEqualsWithDelta(
            -1.0,
            VectorMath::cosineSimilarity([1.0, 0.0], [-1.0, 0.0]),
            0.000001
        );
    }

    public function test_cosine_similarity_with_a_zero_vector_is_zero(): void
    {
        $this->assertSame(0.0, VectorMath::cosineSimilarity([0.0, 0.0], [1.0, 2.0]));
        $this->assertSame(0.0, VectorMath::cosineSimilarity([1.0, 2.0], [0.0, 0.0]));
    }

    public function test_cosine_similarity_rejects_mismatched_dimensions(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        VectorMath::cosineSimilarity([1.0, 2.0], [1.0, 2.0, 3.0]);
    }

    // -- pipeline ---------------------------------------------------

    public function test_processing_a_real_document_embeds_every_chunk(): void
    {
        $sentence = 'Our refund policy covers every order placed in the last thirty days. ';
        $text = trim(str_repeat($sentence, 40)); // ~2,800 chars

        $this->storeRealFile('test-fixtures/doc.txt', $text);

        $document = $this->makeDocument();

        app(DocumentProcessingService::class)->process($document);

        $fresh = $document->fresh();
        $this->assertSame('ready', $fresh->status);

        $chunks = $fresh->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThan(1, $chunks->count());

        foreach ($chunks as $chunk) {
            $this->assertNotNull($chunk->embedding, 'every chunk must have an embedding');
            $this->assertCount(384, $chunk->embedding);
            $this->assertEqualsWithDelta(1.0, $this->vectorLength($chunk->embedding), 0.000001);
            $this->assertSame('mock-bow-384', $chunk->metadata['embedding_model']);
            $this->assertSame(384, $chunk->metadata['embedding_dimensions']);
        }
    }

    public function test_re_running_process_re_embeds_chunks_without_duplicates(): void
    {
        $text = trim(str_repeat('word ', 300)); // ~1,499 chars

        $this->storeRealFile('test-fixtures/doc.txt', $text);

        $document = $this->makeDocument();
        $service = app(DocumentProcessingService::class);

        // Pass $document itself (not fresh()): process() mutates this
        // instance to 'ready', so the update() below back to
        // 'processing' is a real (dirty) change. Passing fresh()
        // would leave this instance at 'processing' in memory and
        // the update would be a no-op — the row would stay 'ready'
        // and the second process() would throw on ready → ready.
        $service->process($document);

        $firstCount = $document->fresh()->chunks()->count();
        $firstEmbeddings = $document->fresh()->chunks()->orderBy('chunk_index')->pluck('embedding')->all();

        $document->update(['status' => 'processing']);
        $service->process($document->fresh());

        $fresh = $document->fresh();
        $this->assertSame('ready', $fresh->status);
        $this->assertSame($firstCount, $fresh->chunks()->count());
        $this->assertSame($firstEmbeddings, $fresh->chunks()->orderBy('chunk_index')->pluck('embedding')->all());
    }
}
