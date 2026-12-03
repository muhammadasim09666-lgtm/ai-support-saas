<?php

namespace App\Services;

/**
 * Day 16 — the result of RagService::answer().
 *
 * $sources are the retrieved chunks the answer was built from,
 * in the same order as the [n] citation markers in $answer
 * (sources[0] is [1]). $chunksUsed counts only the chunks that
 * actually made it into the context — chunks dropped by the
 * context cap are not listed and cannot be cited.
 * $answeredFromContext is false exactly when the answer is the
 * fixed don't-know text (no retrieved chunks could ground it).
 *
 * $contextChars (Day 18) is the length of the context block the
 * answer was generated from — a diagnostic so Day 18's usage
 * recording can estimate input tokens honestly (the context is
 * most of the model's input). It changes no grounding rule.
 */
readonly class RagAnswer
{
    /**
     * @param  list<RagSource>  $sources
     */
    public function __construct(
        public string $answer,
        public array $sources,
        public int $chunksUsed,
        public bool $answeredFromContext,
        public int $contextChars = 0,
    ) {}
}
