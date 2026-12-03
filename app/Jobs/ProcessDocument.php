<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Day 11 — asynchronous document processing on the database queue.
 *
 * Retries: $tries = 3 with backoff [10, 30, 60] seconds, $timeout
 * = 120s. A transient failure rethrows so Laravel retries; only on
 * the final attempt is the document marked failed (with the reason),
 * and failed() does the same once retries are exhausted. A
 * successful run now marks the document `ready` (Day 13: verify →
 * extract → chunk are all done); the job itself never marks ready
 * directly — the processing service does, after chunks are stored.
 *
 * Idempotency: a document already 'ready' or 'failed' is skipped
 * (duplicate dispatch); a document already 'processing' is a
 * retry, so it is NOT re-marked (processing → processing is an
 * invalid transition in the Day 10 contract).
 */
class ProcessDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Maximum attempts before the job is moved to failed_jobs. */
    public int $tries = 3;

    /** Seconds to wait between attempts 1→2 and 2→3. */
    public array $backoff = [10, 30, 60];

    /** Seconds the worker may spend on one attempt. */
    public int $timeout = 120;

    public function __construct(public Document $document) {}

    public function handle(DocumentProcessingService $service): void
    {
        $document = $this->document->fresh();

        // Deleted while queued, or already terminal: nothing to do.
        if ($document === null || in_array($document->status, ['ready', 'failed'], true)) {
            return;
        }

        // A retry finds the document already 'processing'; only move
        // pending → processing once.
        if ($document->status === 'pending') {
            $document->markProcessing();
        }

        try {
            $service->process($document->fresh());
        } catch (Throwable $e) {
            // Last attempt: record the failure on the document, then
            // rethrow so Laravel moves the job to failed_jobs and
            // calls failed(). Earlier attempts: stay 'processing'
            // and let the retry run.
            if ($this->attempts() >= $this->tries) {
                $this->failDocument($document, $e);
            }

            throw $e;
        }
    }

    /**
     * Called by Laravel once retries are exhausted. Must never
     * throw, and must be safe to run when the document was already
     * marked failed in handle()'s final attempt.
     */
    public function failed(Throwable $exception): void
    {
        $this->failDocument($this->document->fresh(), $exception);
    }

    protected function failDocument(?Document $document, Throwable $e): void
    {
        if ($document === null) {
            return;
        }

        // Day 23 — a permanently failed document is worth a log
        // line: which document, which org, and the reason. The
        // reason is the exception message only — never file
        // contents, prompts, or secrets.
        Log::warning('Document processing failed permanently.', [
            'document_id' => $document->id,
            'organization_id' => $document->organization_id,
            'error' => $e->getMessage(),
        ]);

        try {
            if ($document->canTransitionTo('failed')) {
                $document->markFailed($e->getMessage());
            }
        } catch (Throwable) {
            // failed() must never throw.
        }
    }
}
