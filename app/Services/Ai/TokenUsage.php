<?php

namespace App\Services\Ai;

use InvalidArgumentException;

/**
 * Day 21 — token usage reported by one AI call.
 *
 * A small immutable value object: how many input tokens the
 * request consumed and how many output tokens the reply used.
 * Embeddings have no output tokens (input only). Counts come
 * from the provider's own API response — never invented (see
 * AiProvider::lastUsage / lastEmbeddingUsage). A row recorded
 * from one of these is provider-reported; when no provider
 * reports anything, AiUsageService estimates from character
 * counts instead and flags the row is_estimated.
 */
final class TokenUsage
{
    public function __construct(
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('Token counts cannot be negative.');
        }
    }

    public function totalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }

    /**
     * Build from raw counts out of an API response, or null when
     * the response did not report usable counts. $output may be
     * absent (embeddings report input only) — it defaults to 0.
     * Non-integer, negative, or missing input counts mean "not
     * reported": the caller must estimate instead, never guess.
     */
    public static function fromCounts(mixed $input, mixed $output = null): ?self
    {
        $inputTokens = filter_var($input, FILTER_VALIDATE_INT);
        $outputTokens = $output === null
            ? 0
            : filter_var($output, FILTER_VALIDATE_INT);

        if ($inputTokens === false || $inputTokens < 0) {
            return null;
        }

        if ($outputTokens === false || $outputTokens < 0) {
            return null;
        }

        return new self($inputTokens, $outputTokens);
    }
}
