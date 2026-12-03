<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'status',
        'failure_reason',
        'extracted_text',
    ];

    /**
     * Day 10 — status lifecycle contract for Day 11's processing
     * job. A document is created `pending`; the job moves it
     * pending → processing → ready, or to `failed` from pending or
     * processing. There is no way back: ready/failed are terminal,
     * and processing can never return to pending. `status` stays a
     * plain string (no DB enum — SQLite has none); the transitions
     * are enforced here, in code, not in validation.
     */
    public const STATUSES = ['pending', 'processing', 'ready', 'failed'];

    /** Valid transitions, keyed by the current status. */
    public const TRANSITIONS = [
        'pending' => ['processing', 'failed'],
        'processing' => ['ready', 'failed'],
        'ready' => [],
        'failed' => [],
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
