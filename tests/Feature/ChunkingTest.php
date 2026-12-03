<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Services\DocumentChunker;
use App\Services\DocumentProcessingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 13 — chunking with overlap.
 *
 * Unit tests run the chunker directly with small sizes (100/20)
 * so boundaries are easy to reason about; integration tests run
 * the real pipeline on a real file (same test-fixtures pattern as
 * Day 12: the extractor reads from the real local disk).
 */
class ChunkingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('test-fixtures');

        parent::tearDown();
    }

    private function chunker(int $size = 100, int $overlap = 20): DocumentChunker
    {
        return new DocumentChunker($size, $overlap);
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

    // -- unit: shape -------------------------------------------------

    public function test_short_text_yields_exactly_one_chunk(): void
    {
        $text = 'Refund policy: we refund within 30 days.';

        $chunks = $this->chunker()->chunk($text);

        $this->assertCount(1, $chunks);
        $this->assertSame($text, $chunks[0]['content']);
        $this->assertSame(0, $chunks[0]['char_start']);
        $this->assertSame(mb_strlen($text), $chunks[0]['char_end']);
        $this->assertSame(mb_strlen($text), $chunks[0]['length']);
        $this->assertSame(7, $chunks[0]['word_count']);
    }

    public function test_empty_text_yields_zero_chunks(): void
    {
        $this->assertSame([], $this->chunker()->chunk(''));
        $this->assertSame([], $this->chunker()->chunk("  \n\t  "));
    }

    public function test_config_defaults_are_1000_and_200(): void
    {
        $this->assertSame(1000, (int) config('documents.chunk_size'));
        $this->assertSame(200, (int) config('documents.chunk_overlap'));

        $chunker = new DocumentChunker;
        $this->assertSame(1000, $chunker->chunkSize());
        $this->assertSame(200, $chunker->chunkOverlap());
    }

    public function test_invalid_config_throws(): void
    {
        try {
            new DocumentChunker(0, 0);
            $this->fail('Expected an InvalidArgumentException for chunk size 0.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('greater than 0', $e->getMessage());
        }

        try {
            new DocumentChunker(100, 100);
            $this->fail('Expected an InvalidArgumentException for overlap >= size.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('smaller than the chunk size', $e->getMessage());
        }

        try {
            new DocumentChunker(100, -1);
            $this->fail('Expected an InvalidArgumentException for negative overlap.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('at least 0', $e->getMessage());
        }
    }

    /**
     * Day 25 — the valid boundary: overlap one less than the chunk
     * size is accepted, and no chunk ever exceeds the size even
     * with near-total overlap.
     */
    public function test_overlap_one_less_than_size_is_valid(): void
    {
        $chunks = $this->chunker(10, 9)->chunk('alpha bravo charlie delta echo');

        $this->assertGreaterThan(1, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(10, mb_strlen($chunk['content']));
        }
    }

    // -- unit: boundaries --------------------------------------------

    public function test_long_text_splits_into_chunks_no_larger_than_the_size(): void
    {
        // Uniform 5-char words so boundaries are exact.
        $text = trim(str_repeat('word ', 200)); // 999 chars

        $chunks = $this->chunker()->chunk($text);

        $this->assertGreaterThan(1, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(100, $chunk['length']);
            $this->assertSame($chunk['content'], mb_substr($text, $chunk['char_start'], $chunk['char_end'] - $chunk['char_start']));
            $this->assertSame($chunk['length'], mb_strlen($chunk['content']));
            $this->assertSame($chunk['content'], trim($chunk['content']));
        }
    }

    public function test_consecutive_chunks_overlap_with_matching_text(): void
    {
        $text = trim(str_repeat('word ', 200)); // 999 chars

        $chunks = $this->chunker()->chunk($text);

        $this->assertGreaterThan(1, count($chunks));

        for ($i = 0; $i < count($chunks) - 1; $i++) {
            $overlap = $chunks[$i]['char_end'] - $chunks[$i + 1]['char_start'];

            // Word-boundary alignment trims the overlap by at most
            // a word: it is real shared text, never more than the
            // configured amount, never zero.
            $this->assertGreaterThan(0, $overlap);
            $this->assertLessThanOrEqual(20, $overlap);

            $shared = mb_substr($chunks[$i]['content'], -$overlap);
            $this->assertSame($shared, mb_substr($chunks[$i + 1]['content'], 0, $overlap));
        }
    }

    public function test_no_chunk_splits_a_word_mid_word(): void
    {
        $sentence = 'The quick brown fox jumps over the lazy dog and runs away. ';
        $text = trim(str_repeat($sentence, 20)); // ~1,160 chars

        $chunks = $this->chunker()->chunk($text);
        $length = mb_strlen($text);

        $this->assertGreaterThan(1, count($chunks));

        foreach ($chunks as $chunk) {
            // Chunk starts at a word boundary: first char, or the
            // previous char is whitespace.
            if ($chunk['char_start'] > 0) {
                $this->assertMatchesRegularExpression(
                    '/\s/u',
                    mb_substr($text, $chunk['char_start'] - 1, 1),
                    "Chunk starting at {$chunk['char_start']} splits a word."
                );
            }

            // Chunk ends at a word boundary: last char, or the next
            // char is whitespace.
            if ($chunk['char_end'] < $length) {
                $this->assertMatchesRegularExpression(
                    '/\s/u',
                    mb_substr($text, $chunk['char_end'], 1),
                    "Chunk ending at {$chunk['char_end']} splits a word."
                );
            }
        }
    }

    public function test_single_word_longer_than_chunk_size_is_hard_split(): void
    {
        $text = str_repeat('a', 1500);

        $chunks = $this->chunker(1000, 200)->chunk($text);

        $this->assertCount(2, $chunks);
        $this->assertSame(1000, $chunks[0]['length']);
        // Deterministic fallback: the split is exactly at the limit,
        // and the overlap still applies — the second chunk starts
        // 200 chars before the first one ended, so it is 700 long.
        $this->assertSame(700, $chunks[1]['length']);
        $this->assertSame(0, $chunks[0]['char_start']);
        $this->assertSame(1000, $chunks[0]['char_end']);
        $this->assertSame(800, $chunks[1]['char_start']);
        $this->assertSame(1500, $chunks[1]['char_end']);
    }

    public function test_chunking_is_deterministic(): void
    {
        $sentence = 'Pack my box with five dozen liquor jugs and a map. ';
        $text = trim(str_repeat($sentence, 30));

        $chunker = $this->chunker();

        $this->assertSame($chunker->chunk($text), $chunker->chunk($text));
    }

    public function test_chunk_metadata_covers_the_text_in_order(): void
    {
        $text = trim(str_repeat('word ', 200));

        $chunks = $this->chunker()->chunk($text);

        // First chunk starts at 0, last ends at the text length,
        // indices are sequential, and each next chunk starts after
        // the previous one started but before it ended (overlap,
        // no gap in coverage).
        $this->assertSame(0, $chunks[0]['char_start']);
        $this->assertSame(mb_strlen($text), $chunks[count($chunks) - 1]['char_end']);

        $previous = null;
        foreach ($chunks as $chunk) {
            if ($previous !== null) {
                $this->assertGreaterThan($previous['char_start'], $chunk['char_start']);
                $this->assertLessThan($previous['char_end'], $chunk['char_start']);
            }
            $previous = $chunk;
        }
    }

    // -- integration: pipeline ---------------------------------------

    public function test_processing_a_real_document_stores_chunks_and_marks_it_ready(): void
    {
        $sentence = 'Our refund policy covers every order placed in the last thirty days. ';
        $text = trim(str_repeat($sentence, 40)); // ~2,800 chars

        $this->storeRealFile('test-fixtures/doc.txt', $text);

        $document = $this->makeDocument();

        app(DocumentProcessingService::class)->process($document);

        $fresh = $document->fresh();
        $this->assertSame('ready', $fresh->status);
        $this->assertSame($text, $fresh->extracted_text);

        $chunks = $fresh->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThan(1, $chunks->count());

        foreach ($chunks as $index => $chunk) {
            $this->assertSame($index, $chunk->chunk_index);
            $this->assertSame($chunk->content, mb_substr($text, $chunk->metadata['char_start'], $chunk->metadata['char_end'] - $chunk->metadata['char_start']));
            $this->assertSame(mb_strlen($chunk->content), $chunk->metadata['length']);
            $this->assertArrayHasKey('word_count', $chunk->metadata);
            $this->assertLessThanOrEqual(1000, $chunk->metadata['length']);
        }

        // First chunk starts at 0, last ends at the text length.
        $this->assertSame(0, $chunks->first()->metadata['char_start']);
        $this->assertSame(mb_strlen($text), $chunks->last()->metadata['char_end']);
    }

    public function test_re_running_process_replaces_chunks_without_duplicates(): void
    {
        $text = trim(str_repeat('word ', 300)); // ~1,499 chars

        $this->storeRealFile('test-fixtures/doc.txt', $text);

        $document = $this->makeDocument();

        $service = app(DocumentProcessingService::class);
        $service->process($document);

        $firstCount = $document->fresh()->chunks()->count();
        $firstContents = $document->fresh()->chunks()->orderBy('chunk_index')->pluck('content')->all();
        $this->assertGreaterThan(1, $firstCount);
        $this->assertSame('ready', $document->fresh()->status);

        // A retry re-enters the pipeline from 'processing' (the job
        // guarantees that state); the chunk write must be
        // idempotent — same count, same contents, no unique
        // constraint error, no duplicate rows.
        $document->update(['status' => 'processing']);
        $service->process($document->fresh());

        $fresh = $document->fresh();
        $this->assertSame('ready', $fresh->status);
        $this->assertSame($firstCount, $fresh->chunks()->count());
        $this->assertSame($firstContents, $fresh->chunks()->orderBy('chunk_index')->pluck('content')->all());
    }
}
