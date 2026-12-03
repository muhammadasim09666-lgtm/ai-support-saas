<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentProcessingService;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 11 — ProcessDocument queue job.
 *
 * phpunit.xml sets QUEUE_CONNECTION=sync, so the worker tests set
 * the database queue at runtime. Storage is faked so no real files
 * leak onto the dev disk; the in-process `queue:work --once` runs
 * against the same fake disk and the same in-memory test database.
 */
class ProcessDocumentTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name, string $role = 'owner'): Organization
    {
        return OrganizationContext::createFor($user, $name, $role);
    }

    private function makeDocument(array $overrides = []): Document
    {
        return Document::factory()->create(array_merge([
            'storage_path' => 'documents/1/verify.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'pending',
        ], $overrides));
    }

    private function storeRealFile(string $path, string $content = "Refund policy\n\nWe refund within 30 days.\n"): void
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

    public function test_upload_dispatches_process_document_job(): void
    {
        Queue::fake();
        Storage::fake('local');

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Refund policy',
                'file' => UploadedFile::fake()->createWithContent(
                    'refund-policy.txt',
                    "Refund policy\n\nWe refund within 30 days.\n"
                ),
            ])
            ->assertRedirect(route('documents'));

        $document = Document::latest()->first();

        $this->assertNotNull($document);
        Queue::assertPushed(ProcessDocument::class, function (ProcessDocument $job) use ($document) {
            return $job->document->id === $document->id;
        });
    }

    public function test_worker_processes_real_file_and_marks_document_ready_with_chunks(): void
    {
        Storage::fake('local');
        $this->storeRealFile('documents/1/verify.txt');
        $this->useDatabaseQueue();

        $document = $this->makeDocument();

        ProcessDocument::dispatch($document);
        $this->assertEquals(1, DB::table('jobs')->count());

        $this->runWorkerOnce();

        $this->assertEquals(0, DB::table('jobs')->count());
        // Day 13: verify + extract + chunk now run end to end, so
        // the short text becomes one chunk and the document is
        // ready — it is NOT left processing.
        $fresh = $document->fresh();
        $this->assertEquals('ready', $fresh->status);
        $this->assertEquals(1, $fresh->chunks()->count());
        $this->assertStringContainsString('Refund policy', $fresh->extracted_text ?? '');
        $this->assertNull($fresh->failure_reason);
    }

    public function test_worker_marks_document_failed_when_file_is_missing(): void
    {
        Storage::fake('local');
        // No file stored: the verify step must fail.
        $this->useDatabaseQueue();

        $document = $this->makeDocument();

        // The job's own $tries wins over the worker's --tries flag,
        // so exhaust retries by dispatching a job instance with
        // tries = 1: one failed attempt must move it to failed_jobs.
        $job = new ProcessDocument($document);
        $job->tries = 1;
        dispatch($job);
        $this->runWorkerOnce();

        $this->assertEquals(0, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('failed_jobs')->count());
        $this->assertEquals('failed', $document->fresh()->status);
        $this->assertStringContainsString('not found', $document->fresh()->failure_reason ?? '');
    }

    public function test_job_retries_on_transient_failure_instead_of_failing(): void
    {
        Storage::fake('local');
        // No file stored: the verify step throws.

        $document = $this->makeDocument();
        $job = new ProcessDocument($document);

        // Job config: 3 attempts, 10s / 30s / 60s backoff, 120s timeout.
        $this->assertEquals(3, $job->tries);
        $this->assertEquals([10, 30, 60], $job->backoff);
        $this->assertEquals(120, $job->timeout);

        // A first attempt rethrows (so Laravel retries) and does NOT
        // mark the document failed — it stays 'processing'.
        try {
            $job->handle(app(DocumentProcessingService::class));
            $this->fail('Expected the missing-file RuntimeException to be rethrown.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }

        $this->assertEquals('processing', $document->fresh()->status);
        $this->assertNull($document->fresh()->failure_reason);
    }

    public function test_failed_method_marks_failed_and_is_safe_to_run_twice(): void
    {
        $document = $this->makeDocument(['status' => 'processing']);
        $job = new ProcessDocument($document);

        $job->failed(new \RuntimeException('PDF parser crashed'));

        $this->assertEquals('failed', $document->fresh()->status);
        $this->assertEquals('PDF parser crashed', $document->fresh()->failure_reason);

        // Already failed: a second failed() call must not throw
        // (it is called after handle() already marked it failed on
        // the final attempt).
        $job->failed(new \RuntimeException('PDF parser crashed'));
        $this->assertEquals('failed', $document->fresh()->status);
    }

    public function test_job_skips_documents_that_are_already_terminal(): void
    {
        Storage::fake('local');
        $this->storeRealFile('documents/1/verify.txt');

        $ready = $this->makeDocument(['status' => 'ready']);
        $failed = $this->makeDocument(['status' => 'failed', 'failure_reason' => 'earlier boom']);

        (new ProcessDocument($ready))->handle(app(DocumentProcessingService::class));
        (new ProcessDocument($failed))->handle(app(DocumentProcessingService::class));

        $this->assertEquals('ready', $ready->fresh()->status);
        $this->assertEquals('failed', $failed->fresh()->status);
        $this->assertEquals('earlier boom', $failed->fresh()->failure_reason);
    }
}
