<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentChunk;

/**
 * Day 15 — one retrieval hit: the chunk, its parent document,
 * and the cosine similarity score (1.0 = identical direction).
 *
 * Scores come from VectorMath::cosineSimilarity between the
 * embedded query and the chunk's stored embedding; with the Day 14
 * mock provider that means word overlap, not meaning.
 */
readonly class RetrievedChunk
{
    public function __construct(
        public DocumentChunk $chunk,
        public Document $document,
        public float $score,
    ) {}
}
