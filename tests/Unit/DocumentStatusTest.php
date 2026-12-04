<?php

namespace Tests\Unit;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Day 10 — document status lifecycle contract for Day 11's
 * processing job. Valid path: pending → processing → ready, or
 * pending/processing → failed. Ready is terminal; failed can only
 * return to pending via retry (Day 34), never straight to
 * processing or ready — and an unknown status is rejected outright.
 */
class DocumentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_lifecycle_pending_to_processing_to_ready(): void
    {
        $document = Document::factory()->create(['status' => 'pending']);

        $this->assertTrue($document->canTransitionTo('processing'));
        $document->markProcessing();
        $this->assertSame('processing', $document->fresh()->status);

        $this->assertTrue($document->canTransitionTo('ready'));
        $document->markReady();
        $this->assertSame('ready', $document->fresh()->status);
    }

    public function test_pending_and_processing_can_fail_with_a_reason(): void
    {
        $pending = Document::factory()->create(['status' => 'pending']);
        $pending->markFailed('Could not read the file.');
        $this->assertSame('failed', $pending->fresh()->status);
        $this->assertSame('Could not read the file.', $pending->fresh()->failure_reason);

        $processing = Document::factory()->create(['status' => 'processing']);
        $processing->markFailed('Extraction timed out.');
        $this->assertSame('failed', $processing->fresh()->status);
        $this->assertSame('Extraction timed out.', $processing->fresh()->failure_reason);
    }

    public function test_ready_cannot_go_back_to_pending_or_processing(): void
    {
        $document = Document::factory()->create(['status' => 'ready']);

        $this->assertFalse($document->canTransitionTo('pending'));
        $this->assertFalse($document->canTransitionTo('processing'));
        $this->assertFalse($document->canTransitionTo('failed'));

        $this->expectException(InvalidArgumentException::class);
        $document->transitionTo('pending');
    }

    /**
     * Day 34 — failed is no longer fully terminal: the one way
     * back is to pending (retry), and only through retryProcessing()
     * in practice. A failed document must never jump straight to
     * processing or ready — the job always starts from pending.
     */
    public function test_failed_can_only_return_to_pending(): void
    {
        $document = Document::factory()->create(['status' => 'failed']);

        $this->assertTrue($document->canTransitionTo('pending'));
        $this->assertFalse($document->canTransitionTo('processing'));
        $this->assertFalse($document->canTransitionTo('ready'));

        $this->expectException(InvalidArgumentException::class);
        $document->markProcessing();
    }

    public function test_processing_cannot_return_to_pending(): void
    {
        $document = Document::factory()->create(['status' => 'processing']);

        $this->assertFalse($document->canTransitionTo('pending'));

        $this->expectException(InvalidArgumentException::class);
        $document->transitionTo('pending');
    }

    public function test_unknown_status_is_rejected(): void
    {
        $document = Document::factory()->create(['status' => 'pending']);

        $this->expectException(InvalidArgumentException::class);
        $document->transitionTo('archived');
    }
}
