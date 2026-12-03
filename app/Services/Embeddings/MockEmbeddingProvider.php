<?php

namespace App\Services\Embeddings;

use App\Services\Ai\TokenUsage;

/**
 * Day 14 — deterministic mock embedding provider.
 *
 * Hashed bag-of-words: the text is lowercased and split into
 * words; each word is hashed (crc32 — stable across processes,
 * unlike PHP's string hash seed) into one of `dimensions` buckets
 * and counted; the resulting vector is L2-normalized to length 1.
 *
 * What this IS: a deterministic, zero-cost stand-in that gives
 * retrieval (Day 15) a real word-overlap signal to test against —
 * chunks sharing words with the question score higher, chunks
 * sharing none score 0. Same text always yields the same vector.
 *
 * What this is NOT: semantic search. It knows nothing about
 * meaning, synonyms, or word order — "refund policy" and "policy
 * refund" embed identically, and "return" does not match "refund"
 * even though a human would connect them. Any relevance result
 * built on this provider is a plumbing test, not a quality
 * result. A real provider (Day 17) replaces it behind the
 * EmbeddingProvider interface without changing any caller.
 *
 * Empty / wordless text embeds to the zero vector (all 0.0).
 * Cosine similarity with a zero vector is defined as 0.0
 * (see VectorMath).
 */
class MockEmbeddingProvider implements EmbeddingProvider
{
    public function __construct(
        protected string $model = 'mock-bow-384',
        protected int $dimensions = 384,
    ) {
        if ($dimensions < 1) {
            throw new \InvalidArgumentException(
                "Embedding dimensions must be at least 1, got {$dimensions}."
            );
        }
    }

    public function embed(string $text): array
    {
        $vector = array_fill(0, $dimensions = $this->dimensions, 0.0);

        foreach ($this->tokenize($text) as $word) {
            // crc32 is deterministic across processes and requests.
            $bucket = crc32($word) % $dimensions;
            $vector[$bucket] += 1.0;
        }

        return $this->normalize($vector);
    }

    public function embedMany(array $texts): array
    {
        $vectors = [];

        foreach ($texts as $key => $text) {
            $vectors[$key] = $this->embed($text);
        }

        return $vectors;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function dimensions(): int
    {
        return $this->dimensions;
    }

    /** The mock reports no token counts (Day 21). */
    public function lastUsage(): ?TokenUsage
    {
        return null;
    }

    /**
     * Lowercase words: unicode letters and numbers only, so
     * punctuation, whitespace, and markdown leftovers never
     * become tokens.
     *
     * @return list<string>
     */
    protected function tokenize(string $text): array
    {
        $words = preg_split(
            '/[^\p{L}\p{N}]+/u',
            mb_strtolower($text, 'UTF-8'),
            -1,
            PREG_SPLIT_NO_EMPTY,
        );

        return $words === false ? [] : array_values($words);
    }

    /**
     * L2-normalize to length 1.0. A zero vector (no tokens, or
     * text with no words) stays zero — it has no direction.
     *
     * @param  list<float>  $vector
     * @return list<float>
     */
    protected function normalize(array $vector): array
    {
        $sumOfSquares = 0.0;

        foreach ($vector as $value) {
            $sumOfSquares += $value * $value;
        }

        $length = sqrt($sumOfSquares);

        if ($length === 0.0) {
            return $vector;
        }

        return array_map(fn (float $value) => $value / $length, $vector);
    }
}
