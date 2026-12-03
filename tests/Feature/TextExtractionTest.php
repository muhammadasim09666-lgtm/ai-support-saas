<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Services\DocumentProcessingService;
use App\Services\DocumentTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 12 — text extraction for txt/md/pdf.
 *
 * Unlike the Day 9–11 tests, storage is NOT faked here: pdftotext
 * is an external process and needs a REAL file on disk. Test files
 * live under storage/app/private/test-fixtures/ (a throwaway
 * prefix) and are deleted in tearDown; they never touch the real
 * dev documents under documents/.
 */
class TextExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('test-fixtures');

        parent::tearDown();
    }

    private function makeDocument(array $overrides = []): Document
    {
        // 'processing': the job moves pending → processing before
        // calling the service, and the service ends by marking the
        // document ready (Day 13) — a pending document cannot go
        // straight to ready, so direct service calls start here.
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

    /** Use the real database queue (phpunit.xml defaults to sync). */
    private function useDatabaseQueue(): void
    {
        config()->set('queue.default', 'database');
    }

    /** Run the real database worker for exactly one job. */
    private function runWorkerOnce(array $extra = []): int
    {
        return Artisan::call('queue:work', array_merge([
            '--once' => true,
            '--queue' => 'default',
        ], $extra));
    }

    public function test_txt_file_extracts_normalized_text(): void
    {
        $this->storeRealFile(
            'test-fixtures/doc.txt',
            "Refund policy\r\n\r\nWe refund within 30 days.\n"
        );

        $document = $this->makeDocument();

        app(DocumentProcessingService::class)->process($document);

        $fresh = $document->fresh();
        // CRLF normalized to \n, trailing newline trimmed.
        $this->assertSame(
            "Refund policy\n\nWe refund within 30 days.",
            $fresh->extracted_text
        );
        // Day 13: extraction + chunking now end by marking the
        // document ready (the short text is a single chunk).
        $this->assertSame('ready', $fresh->status);
        $this->assertSame(1, $fresh->chunks()->count());
    }

    public function test_md_file_strips_markdown_markers_but_keeps_the_prose(): void
    {
        $this->storeRealFile('test-fixtures/notes.md', <<<'MD'
            # Refund Policy

            Some **bold** text and [a link](https://example.com).

            - first item
            - second item

            ```
            $refunds = true;
            ```

            > A quoted line
            MD);

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/notes.md',
            'original_filename' => 'notes.md',
            // finfo guesses text/plain for .md files; the .md name
            // is what selects the markdown strip.
            'mime_type' => 'text/plain',
        ]);

        app(DocumentProcessingService::class)->process($document);

        $text = $document->fresh()->extracted_text;

        $this->assertStringContainsString('Refund Policy', $text);
        $this->assertStringContainsString('Some bold text and a link.', $text);
        $this->assertStringContainsString('first item', $text);
        $this->assertStringContainsString('second item', $text);
        $this->assertStringContainsString('$refunds = true;', $text);
        $this->assertStringContainsString('A quoted line', $text);

        $this->assertStringNotContainsString('#', $text);
        $this->assertStringNotContainsString('**', $text);
        $this->assertStringNotContainsString('[a link]', $text);
        $this->assertStringNotContainsString('```', $text);
        $this->assertStringNotContainsString('> A quoted', $text);
    }

    public function test_markdown_mime_type_also_strips_markdown(): void
    {
        $this->storeRealFile('test-fixtures/notes.md', "# Title\n\nPlain *emphasis* here.\n");

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/notes.md',
            'original_filename' => 'notes.md',
            'mime_type' => 'text/markdown',
        ]);

        app(DocumentProcessingService::class)->process($document);

        $text = $document->fresh()->extracted_text;

        $this->assertStringContainsString('Title', $text);
        $this->assertStringContainsString('Plain emphasis here.', $text);
        $this->assertStringNotContainsString('#', $text);
        $this->assertStringNotContainsString('*', $text);
    }

    public function test_real_pdf_fixture_extracts_its_known_text(): void
    {
        $this->storeRealFile(
            'test-fixtures/sample.pdf',
            file_get_contents(base_path('tests/Fixtures/sample.pdf'))
        );

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/sample.pdf',
            'original_filename' => 'sample.pdf',
            'mime_type' => 'application/pdf',
        ]);

        app(DocumentProcessingService::class)->process($document);

        $fresh = $document->fresh();
        $this->assertStringContainsString('Hello PDF world', $fresh->extracted_text);
        $this->assertSame('ready', $fresh->status);
    }

    public function test_corrupt_pdf_fails_the_job_with_a_reason(): void
    {
        // Bytes that are plain text, not a PDF — pdftotext exits
        // non-zero, so the job must fail the document, not store
        // empty text and call it done.
        $this->storeRealFile(
            'test-fixtures/corrupt.pdf',
            'This is not a PDF at all, just plain text.'
        );
        $this->useDatabaseQueue();

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/corrupt.pdf',
            'original_filename' => 'corrupt.pdf',
            'mime_type' => 'application/pdf',
        ]);

        // Exhaust retries in one attempt (see Day 11: the job's own
        // $tries wins over the worker's --tries flag).
        $job = new ProcessDocument($document);
        $job->tries = 1;
        dispatch($job);
        $this->runWorkerOnce();

        $this->assertEquals(0, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('failed_jobs')->count());

        $fresh = $document->fresh();
        $this->assertEquals('failed', $fresh->status);
        $this->assertNull($fresh->extracted_text);
        $this->assertStringContainsString('PDF text extraction failed', $fresh->failure_reason ?? '');
    }

    public function test_whitespace_only_txt_has_no_extractable_text(): void
    {
        $this->storeRealFile('test-fixtures/blank.txt', "   \n\n\t  ");

        $document = $this->makeDocument(['storage_path' => 'test-fixtures/blank.txt']);

        try {
            app(DocumentProcessingService::class)->process($document);
            $this->fail('Expected a "No extractable text" RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No extractable text', $e->getMessage());
        }

        $this->assertNull($document->fresh()->extracted_text);
    }

    public function test_missing_pdftotext_binary_throws_a_clear_error(): void
    {
        $this->storeRealFile(
            'test-fixtures/sample.pdf',
            file_get_contents(base_path('tests/Fixtures/sample.pdf'))
        );

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/sample.pdf',
            'original_filename' => 'sample.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $extractor = new DocumentTextExtractor('/nonexistent/pdftotext');

        try {
            $extractor->extract($document);
            $this->fail('Expected a missing-pdftotext RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('pdftotext', $e->getMessage());
            $this->assertStringContainsString('poppler-utils', $e->getMessage());
        }
    }

    public function test_unsupported_mime_type_throws(): void
    {
        $this->storeRealFile('test-fixtures/binary.bin', "\x00\x01\x02\x03");

        $document = $this->makeDocument([
            'storage_path' => 'test-fixtures/binary.bin',
            'original_filename' => 'binary.bin',
            'mime_type' => 'application/octet-stream',
        ]);

        try {
            app(DocumentProcessingService::class)->process($document);
            $this->fail('Expected an "Unsupported document type" RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Unsupported document type', $e->getMessage());
        }

        $this->assertNull($document->fresh()->extracted_text);
    }

    public function test_invalid_utf8_bytes_are_replaced_never_stored_broken(): void
    {
        $this->storeRealFile('test-fixtures/broken.txt', "\xFF\xFEHello plain text.");

        $document = $this->makeDocument(['storage_path' => 'test-fixtures/broken.txt']);

        app(DocumentProcessingService::class)->process($document);

        $text = $document->fresh()->extracted_text;

        $this->assertTrue(mb_check_encoding($text, 'UTF-8'));
        $this->assertStringContainsString('Hello plain text.', $text);
    }
}
