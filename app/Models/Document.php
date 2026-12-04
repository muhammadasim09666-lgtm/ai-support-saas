<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Document extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'organization_id',
        'user_id',
        'title',
        'original_filename',
        'storage_path',
        'mime_type',
        'size_bytes',
        'content_hash',
        'status',
        'failure_reason',
        'extracted_text',
    ];

    /**
     * Day 10 — status lifecycle contract for Day 11's processing
     * job. A document is created `pending`; the job moves it
     * pending → processing → ready, or to `failed` from pending or
     * processing. Day 34 adds the one way back: a `failed` document
     * can be retried to `pending` (see retryProcessing()), which is
     * the only transition out of a terminal state — `ready` stays
     * terminal. `status` stays a plain string (no DB enum — SQLite
     * has none); the transitions are enforced here, in code, not in
     * validation.
     */
    public const STATUSES = ['pending', 'processing', 'ready', 'failed'];

    /** Valid transitions, keyed by the current status. */
    public const TRANSITIONS = [
        'pending' => ['processing', 'failed'],
        'processing' => ['ready', 'failed'],
        'ready' => [],
        'failed' => ['pending'],
    ];

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /**
     * Move to a new status, or throw InvalidArgumentException when
     * the transition is not allowed (unknown status, or backwards
     * out of a terminal state).
     */
    public function transitionTo(string $status): void
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException("Unknown document status: {$status}.");
        }

        if (! $this->canTransitionTo($status)) {
            throw new \InvalidArgumentException(
                "Cannot move a document from {$this->status} to {$status}."
            );
        }

        $this->update(['status' => $status]);
    }

    public function markProcessing(): void
    {
        $this->transitionTo('processing');
    }

    public function markReady(): void
    {
        $this->transitionTo('ready');
    }

    /**
     * Record why processing failed. The reason is stored on the
     * document so the UI (Day 11+) can show it instead of a bare
     * `failed` badge.
     */
    public function markFailed(?string $reason = null): void
    {
        if (! $this->canTransitionTo('failed')) {
            throw new \InvalidArgumentException(
                "Cannot move a document from {$this->status} to failed."
            );
        }

        $this->update(['status' => 'failed', 'failure_reason' => $reason]);
    }

    /**
     * Day 34 — reset a failed document for another processing
     * attempt. Only a `failed` document can be retried; anything
     * else throws. Stale chunks from the failed attempt are deleted
     * first, so no chunk from a failed run can survive into the
     * retry (the processing service deletes chunks again inside
     * its own transaction, but the retry must start clean even if
     * a previous attempt left rows behind). The failure reason is
     * cleared at the same time, so a retried document does not
     * keep explaining an old failure. The caller dispatches
     * ProcessDocument after this returns.
     */
    public function retryProcessing(): void
    {
        if ($this->status !== 'failed') {
            throw new \InvalidArgumentException(
                "Only a failed document can be retried (current status: {$this->status})."
            );
        }

        DB::transaction(function () {
            $this->chunks()->delete();
            $this->transitionTo('pending');
            $this->update(['failure_reason' => null]);
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** User who uploaded the document. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }
}
