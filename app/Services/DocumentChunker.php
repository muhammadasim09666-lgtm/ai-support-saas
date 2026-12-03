<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Day 13 — deterministic, overlapping character chunking.
 *
 * Splits extracted text into chunks for retrieval (Day 15). Sizes
 * are in characters, not tokens: characters are deterministic and
 * need no tokenizer. Defaults come from config/documents.php
 * (chunk_size 1000, chunk_overlap 200) and are overridable via
 * DOCUMENT_CHUNK_SIZE / DOCUMENT_CHUNK_OVERLAP; explicit
 * constructor arguments win over config (tests use small sizes).
 *
 * Algorithm — a sliding window over characters:
 * - The window is at most chunkSize characters. It ends at a word
 *   boundary: if the window would cut through a word, the end is
 *   moved back to the last whitespace inside the window, so a word
 *   is never split mid-word. A single word longer than the chunk
 *   size is the one exception — it is hard-split at the limit
 *   (deterministic fallback; there is no word boundary to use).
 * - The next chunk starts `chunkOverlap` characters before the
 *   previous chunk's end, re-aligned backwards to the start of the
 *   word containing that position, so the overlap is real shared
 *   text and every chunk starts at a word boundary. If the chunk
 *   was shorter than the overlap, the next chunk simply starts
 *   where this one ended (no overlap, but forward progress).
 * - Chunk content is trimmed; char_start / char_end point at the
 *   trimmed span, so content is always exactly
 *   text[char_start .. char_end). char_start of the first chunk is
 *   0 (after leading whitespace), char_end of the last chunk is
 *   the text length.
 * - Same input always yields the same chunks: no randomness, no
 *   timestamps, no dependence on anything but the text and the
 *   two sizes.
 *
 * Edge cases: text shorter than the chunk size yields exactly one
 * chunk; empty or whitespace-only text yields zero chunks.
 */
class DocumentChunker
{
    protected int $chunkSize;

    protected int $chunkOverlap;

    public function __construct(?int $chunkSize = null, ?int $chunkOverlap = null)
    {
        $this->chunkSize = $chunkSize ?? (int) config('documents.chunk_size', 1000);
        $this->chunkOverlap = $chunkOverlap ?? (int) config('documents.chunk_overlap', 200);

        if ($this->chunkSize <= 0) {
            throw new InvalidArgumentException(
                "Document chunk size must be greater than 0, got {$this->chunkSize}."
            );
        }

        if ($this->chunkOverlap < 0 || $this->chunkOverlap >= $this->chunkSize) {
            throw new InvalidArgumentException(
                "Document chunk overlap must be at least 0 and smaller than the chunk size ({$this->chunkSize}), got {$this->chunkOverlap}."
            );
        }
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function chunkOverlap(): int
    {
        return $this->chunkOverlap;
    }

    /**
     * Split $text into chunks.
     *
     * Each chunk: ['content' => string, 'char_start' => int,
     * 'char_end' => int, 'length' => int (characters),
     * 'word_count' => int]. char_start / char_end are offsets into
     * the trimmed input text.
     */
    public function chunk(string $text): array
    {
        $text = trim($text);
        $length = mb_strlen($text);

        if ($length === 0) {
            return [];
        }

        $chunks = [];
        $start = 0;

        while ($start < $length) {
            $end = min($start + $this->chunkSize, $length);

            if ($end < $length) {
                $end = $this->backtrackToWordBoundary($text, $start, $end);
            }

            $raw = mb_substr($text, $start, $end - $start);
            $content = trim($raw);

            // A window of pure whitespace (cannot happen: $start is
            // always at a non-whitespace char) — skip it rather
            // than emitting an empty chunk or looping forever.
            if ($content === '') {
                $start = $end;

                continue;
            }

            $leading = mb_strlen($raw) - mb_strlen(ltrim($raw));
            $trailing = mb_strlen($raw) - mb_strlen(rtrim($raw));

            $chunks[] = [
                'content' => $content,
                'char_start' => $start + $leading,
                'char_end' => $end - $trailing,
                'length' => mb_strlen($content),
                'word_count' => count(preg_split('/\s+/u', $content, -1, PREG_SPLIT_NO_EMPTY)),
            ];

            if ($end >= $length) {
                break;
            }

            $start = $this->nextStart($text, $start, $end);
        }

        return $chunks;
    }

    /**
     * Move $end back to the last whitespace inside [start, end) so
     * the window does not cut through a word. The window already
     * ends at a word boundary when the character at $end, or the
     * one just before it, is whitespace — then there is nothing to
     * move. Returns $end unchanged when the window contains no
     * whitespace at all (single word longer than the chunk size:
     * the hard-split fallback).
     */
    protected function backtrackToWordBoundary(string $text, int $start, int $end): int
    {
        if ($this->isWhitespace(mb_substr($text, $end, 1))
            || $this->isWhitespace(mb_substr($text, $end - 1, 1))) {
            return $end;
        }

        $window = mb_substr($text, $start, $end - $start);
        $lastWhitespace = -1;

        foreach ([' ', "\n", "\r", "\t"] as $whitespace) {
            $position = mb_strrpos($window, $whitespace);

            if ($position !== false && $position > $lastWhitespace) {
                $lastWhitespace = $position;
            }
        }

        // No whitespace in the window: one word longer than the
        // chunk size. Hard-split at the limit.
        if ($lastWhitespace <= 0) {
            return $end;
        }

        return $start + $lastWhitespace;
    }

    /**
     * Where the next chunk starts: $chunkOverlap characters before
     * the previous chunk's end, re-aligned backwards to the start
     * of the word containing that position (so the next chunk also
     * starts at a word boundary and the overlap is shared text).
     * If the chunk was shorter than the overlap, there is nothing
     * to overlap with — start where this chunk ended.
     */
    protected function nextStart(string $text, int $start, int $end): int
    {
        $candidate = $end - $this->chunkOverlap;

        if ($candidate <= $start) {
            return $end;
        }

        // Last whitespace in [start, candidate]: the word starting
        // just after it is the first word fully inside the overlap.
        $window = mb_substr($text, $start, $candidate - $start);
        $lastWhitespace = -1;

        foreach ([' ', "\n", "\r", "\t"] as $whitespace) {
            $position = mb_strrpos($window, $whitespace);

            if ($position !== false && $position > $lastWhitespace) {
                $lastWhitespace = $position;
            }
        }

        // No whitespace before the candidate (candidate is inside
        // the chunk's first word): start at the candidate itself.
        if ($lastWhitespace === -1) {
            return $candidate;
        }

        return $start + $lastWhitespace + 1;
    }

    protected function isWhitespace(string $char): bool
    {
        return $char !== '' && preg_match('/\s/u', $char) === 1;
    }
}
