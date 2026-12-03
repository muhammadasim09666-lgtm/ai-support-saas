<?php

namespace App\Services;

/**
 * Day 16 — one source behind a RAG answer: the document and
 * chunk a citation refers to, plus the retrieval score.
 *
 * A [n] citation in the answer text maps to sources[n-1] of
 * the RagAnswer DTO — nothing else can be cited, because the
 * context contains only retrieved chunks.
 */
readonly class RagSource
{
    public function __construct(
        public int $documentId,
        public string $documentTitle,
        public int $chunkIndex,
        public int $chunkId,
        public float $score,
    ) {}
}
