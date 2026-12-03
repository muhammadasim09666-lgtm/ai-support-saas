<?php

namespace App\Services\Embeddings;

use App\Services\Ai\TokenUsage;

/**
 * Day 14 — embedding provider contract.
 *
 * A provider turns text into a fixed-length numeric vector. The
 * pipeline (DocumentProcessingService) embeds every chunk after
 * chunking; retrieval (Day 15) embeds the user's question with the
 * same provider and scores stored chunk vectors with cosine
 * similarity (VectorMath).
 *
 * Only the mock provider exists today. Day 17 adds real providers
 * (Ollama, OpenAI) behind this same interface — callers must not
 * depend on which provider is bound, only on these guarantees:
 *
 * - embed() is deterministic for a given provider + model:
 *   the same text always yields the same vector.
 * - Every returned vector has exactly dimensions() floats.
 * - Vectors are L2-normalized (length 1.0), unless the text
 *   carries no embeddable content, in which case a zero vector
 *   is returned (cosine similarity with a zero vector is 0.0).
 */
interface EmbeddingProvider
{
    /** Embed one text into a vector of dimensions() floats. */
    public function embed(string $text): array;

    /** Embed many texts, preserving input order and keys. */
    public function embedMany(array $texts): array;

    /** Model identifier, e.g. 'mock-bow-384' or 'nomic-embed-text'. */
    public function model(): string;

    /** Number of floats in every vector this provider returns. */
    public function dimensions(): int;

    /**
     * Token usage the provider's API reported for the most
     * recent embed/embedMany call, or null when it reported
     * nothing (Day 21). Delegates to the underlying AiProvider's
     * lastEmbeddingUsage().
     */
    public function lastUsage(): ?TokenUsage;
}
