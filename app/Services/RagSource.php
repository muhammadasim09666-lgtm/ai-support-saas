<?php

namespace App\Services;

/**
 * Day 16 — one source behind a RAG answer: the document and
 * chunk a citation refers to, plus the retrieval score.
 *
 * A [n] citation in the answer text maps to sources[n-1] of
 * the RagAnswer DTO — nothing else can be cited, because the
 * context contains only retrieved chunks.
 *
 * Day 35 — $page / $section locate the chunk inside its
 * document (PDF page number, Markdown heading). Both are null
 * when the source has no such detail — a txt file, a
 * one-page PDF, a chunk before the first heading — and a null
 * is shown as nothing, never guessed.
 */
readonly class RagSource
{
    public function __construct(
        public int $documentId,
        public string $documentTitle,
        public int $chunkIndex,
        public int $chunkId,
        public float $score,
        public ?int $page = null,
        public ?string $section = null,
    ) {}
}
