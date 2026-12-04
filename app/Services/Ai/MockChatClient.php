<?php

namespace App\Services\Ai;

use App\Services\RagService;

/**
 * Day 16 — deterministic extractive mock chat client.
 *
 * It does NOT reason and does NOT understand anything. It reads
 * the user prompt RagService built ("Question: ...\n\nContext:\n...")
 * and answers by quoting the FIRST source block of the context
 * verbatim — the top-ranked chunk, since RagService orders
 * sources by score descending — with its [n] citation marker.
 *
 * - No source blocks in the context (or no context at all) →
 *   the same "I don't know based on the available documents."
 *   text RagService returns when retrieval finds nothing. It
 *   never guesses, never invents a fact, a name, or a source.
 * - It ignores the system prompt: a mock has no behaviour to
 *   set. (A real client on Day 17 will follow the grounding
 *   instructions in it.)
 * - It quotes exactly one chunk, the most relevant one. The
 *   other retrieved chunks are still listed as sources in the
 *   RagAnswer DTO — they were consulted as context, even
 *   though only the top chunk is quoted.
 *
 * Parsing assumption: a source block starts with a header line
 * exactly like "[1] Refund policy (chunk #0, score 0.87)" — or,
 * since Day 35, with page/section detail before "chunk #", like
 * "[1] Guide (p. 2, § Shipping, chunk #0, score 0.87)" — and
 * ends at the next such header (or at a "Note:" line, which
 * RagService appends when the context cap drops sources).
 * Chunk content is document text and will not contain such a
 * line in practice; if it did, the quote could be cut short —
 * never extended with invented text.
 */
class MockChatClient implements ChatClient
{
    public function complete(string $systemPrompt, string $userPrompt): string
    {
        $first = $this->firstSourceBlock($this->extractContext($userPrompt));

        if ($first === null) {
            return RagService::DONT_KNOW;
        }

        return "The available documents say [{$first['number']}]:\n\n{$first['content']}";
    }

    /**
     * Day 20 — stream the same extractive answer complete()
     * returns, in deterministic word-sized chunks (each word
     * plus its following whitespace). Concatenating the chunks
     * gives exactly complete()'s text — the UI can render them
     * as they arrive and the result is identical to the
     * non-streaming answer.
     *
     * @return iterable<string>
     */
    public function completeStream(string $systemPrompt, string $userPrompt): iterable
    {
        $answer = $this->complete($systemPrompt, $userPrompt);

        preg_match_all('/\S+\s*/', $answer, $matches);

        foreach ($matches[0] as $chunk) {
            yield $chunk;
        }
    }

    /** The mock reports no token counts (Day 21). */
    public function lastUsage(): ?TokenUsage
    {
        return null;
    }

    protected function extractContext(string $userPrompt): string
    {
        $marker = "Context:\n";
        $position = strpos($userPrompt, $marker);

        if ($position === false) {
            return '';
        }

        return substr($userPrompt, $position + strlen($marker));
    }

    /**
     * The first source block of the context, or null when the
     * context contains no source block at all.
     *
     * @return array{number: int, content: string}|null
     */
    protected function firstSourceBlock(string $context): ?array
    {
        $parts = preg_split(
            '/^\[(\d+)\] .+ \((?:p\. \d+, )?(?:§ .+, )?chunk #\d+, score [0-9.]+\)$/mu',
            $context,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        // With one capture group the split alternates
        // [text before first header, number, content, number, ...]
        if ($parts === false || count($parts) < 3) {
            return null;
        }

        $content = trim($this->stripNotes($parts[2]));

        if ($content === '') {
            return null;
        }

        return ['number' => (int) $parts[1], 'content' => $content];
    }

    /**
     * Drop "Note:" lines (RagService's context-cap note) — they
     * are metadata about the context, not chunk content, and
     * must never end up inside a quote.
     */
    protected function stripNotes(string $text): string
    {
        $lines = explode("\n", $text);

        $kept = array_filter(
            $lines,
            fn (string $line) => ! str_starts_with($line, 'Note:'),
        );

        return implode("\n", $kept);
    }
}
