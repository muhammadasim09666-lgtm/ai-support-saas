<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Day 12 — extract usable text from a stored document.
 *
 * Dispatch is by the document's stored mime_type — the content
 * type Day 10's validation established, never the file extension.
 * The one exception is cosmetic: within text/plain, a `.md`
 * original filename selects the markdown strip (the bytes were
 * already validated as plain text, so this cannot smuggle another
 * type in — it only chooses how the prose is cleaned up).
 *
 * - text/plain (.txt): read, normalize line endings, trim.
 * - text/plain or text/markdown (.md): as above, then strip
 *   markdown (see ::stripMarkdown for the exact rules).
 * - application/pdf: `pdftotext -layout` via Symfony Process
 *   (arguments passed as an array, never interpolated into a
 *   shell string), 30s timeout. A non-zero exit, an unreadable
 *   binary, or a missing binary all throw.
 *
 * Encoding: the stored text is always valid UTF-8 — invalid bytes
 * are replaced, never stored broken. An empty result (after
 * normalization) is a failure: the caller (ProcessDocument) marks
 * the document failed with the reason; empty text is never stored
 * as a successful extraction.
 */
class DocumentTextExtractor
{
    /** Seconds pdftotext may spend on one file. */
    public const PDF_TIMEOUT_SECONDS = 30;

    /**
     * @param  string|null  $pdftotextBinary  Override the pdftotext
     *                                        binary (tests inject a
     *                                        bogus path to prove the
     *                                        missing-binary guard).
     *                                        Null = locate it on PATH.
     */
    public function __construct(
        protected ?string $pdftotextBinary = null,
    ) {}

    public function extract(Document $document): string
    {
        return $this->extractWithStructure($document)['text'];
    }

    /**
     * Day 35 — extract the text plus the structure the RAG
     * citations need: where each PDF page starts and which
     * Markdown heading covers each span of text.
     *
     * Returns ['text' => string, 'pages' => list<int>,
     * 'sections' => list<array{offset: int, heading: string}>]:
     * - pages: char offsets into 'text' where each page begins
     *   (PDF only — pdftotext separates pages with a form feed;
     *   a single-page document yields [0] and the caller treats
     *   that as "no page info"). Empty for txt/md.
     * - sections: char offsets into 'text' where each Markdown
     *   heading's text begins, in order (md only). Empty for
     *   txt/pdf.
     *
     * The text returned here is exactly what extract() returns:
     * the structure is derived from that same final string, so
     * chunk char offsets line up with it.
     *
     * @return array{text: string, pages: list<int>, sections: list<array{offset: int, heading: string}>}
     */
    public function extractWithStructure(Document $document): array
    {
        $text = match ($document->mime_type) {
            'text/plain' => $this->isMarkdown($document)
                ? $this->extractMarkdownWithStructure($document)
                : ['text' => $this->normalize($this->extractPlainText($document)), 'pages' => [], 'sections' => []],
            'text/markdown' => $this->extractMarkdownWithStructure($document),
            'application/pdf' => $this->extractPdfWithStructure($document),
            default => throw new RuntimeException(
                "Unsupported document type for text extraction: {$document->mime_type}."
            ),
        };

        if ($text['text'] === '') {
            throw new RuntimeException(
                "No extractable text found in document {$document->id}."
            );
        }

        return $text;
    }

    /** A .md original filename means "treat this plain text as markdown". */
    protected function isMarkdown(Document $document): bool
    {
        return str_ends_with(strtolower($document->original_filename ?? ''), '.md');
    }

    protected function extractPlainText(Document $document): string
    {
        $contents = Storage::disk('local')->get($document->storage_path);

        if ($contents === null) {
            throw new RuntimeException(
                "Stored file not found for document {$document->id}: {$document->storage_path}"
            );
        }

        return $contents;
    }

    protected function extractMarkdown(Document $document): string
    {
        return $this->extractMarkdownWithStructure($document)['text'];
    }

    /**
     * Day 35 — Markdown text plus its section map.
     *
     * Order matters for exact offsets: the raw text is
     * normalized FIRST (so CRLF and blank-line runs are gone
     * before any offset is recorded), then stripped while the
     * heading offsets are recorded, then normalized again — the
     * second normalize can only collapse blank lines created
     * by stripping (a removed fence / horizontal-rule line),
     * and the recorded offsets are mapped through it exactly
     * (see normalizeWithOffsetMap). The offsets in the result
     * point into the returned text.
     *
     * @return array{text: string, pages: list<int>, sections: list<array{offset: int, heading: string}>}
     */
    protected function extractMarkdownWithStructure(Document $document): array
    {
        $sections = [];
        $stripped = $this->stripMarkdown($this->normalize($this->extractPlainText($document)), $sections);

        [$text, $mapped] = $this->normalizeWithOffsetMap(
            $stripped,
            array_column($sections, 'offset'),
        );

        foreach ($sections as $index => $section) {
            $sections[$index]['offset'] = $mapped[$index];
        }

        return ['text' => $text, 'pages' => [], 'sections' => $sections];
    }

    /**
     * Day 35 — PDF text plus its page map.
     *
     * pdftotext separates pages with a form feed (\f). The page
     * starts are the offsets just after each form feed whose
     * following page holds real text — the trailing form feed
     * after the last page opens an empty segment and is ignored,
     * so a one-page document yields pages [0] only.
     *
     * @return array{text: string, pages: list<int>, sections: list<array{offset: int, heading: string}>}
     */
    protected function extractPdfWithStructure(Document $document): array
    {
        $text = $this->normalize($this->extractPdf($document));

        $pages = [0];
        $offset = 0;

        foreach (explode("\f", $text) as $index => $part) {
            if ($index > 0 && trim($part) !== '') {
                $pages[] = $offset;
            }

            // +1 for the form-feed separator itself (harmless
            // after the last part, which has no separator).
            $offset += mb_strlen($part) + 1;
        }

        return ['text' => $text, 'pages' => $pages, 'sections' => []];
    }

    /**
     * Day 35 — normalize $text and map char offsets from the
     * input to the output exactly.
     *
     * normalize() only ever deletes characters (CRLF → LF,
     * runs of 3+ newlines → 2, leading/trailing trim), so the
     * output is a subsequence of the input and a greedy
     * left-to-right walk aligns them exactly: an input char
     * equal to the next output char survives at that output
     * position; anything else was deleted and maps to the
     * output position where the next survivor lands. Offsets
     * past the end map to the output length. Both strings are
     * valid UTF-8 here (the caller normalizes first), so the
     * char arrays line up.
     *
     * @param  list<int>  $offsets  char offsets into $text
     * @return array{0: string, 1: list<int>} normalized text + mapped offsets, same order
     */
    protected function normalizeWithOffsetMap(string $text, array $offsets): array
    {
        $normalized = $this->normalize($text);

        $before = mb_str_split($text);
        $after = mb_str_split($normalized);

        $map = [];
        $i = 0;
        $j = 0;
        $beforeCount = count($before);
        $afterCount = count($after);

        while ($i < $beforeCount && $j < $afterCount) {
            if ($before[$i] === $after[$j]) {
                $map[$i] = $j;
                $i++;
                $j++;
            } else {
                // Deleted char (a \r, an extra newline, or edge
                // whitespace): it maps to where the next
                // surviving char lands.
                $map[$i] = $j;
                $i++;
            }
        }

        // Any trailing input chars were trimmed: they map to the
        // end of the output.
        while ($i < $beforeCount) {
            $map[$i] = $afterCount;
            $i++;
        }

        return [$normalized, array_map(
            fn (int $offset) => $map[$offset] ?? $afterCount,
            $offsets,
        )];
    }

    /**
     * Light, deterministic markdown stripping — the stored text is
     * readable prose, not rendered HTML. Exactly what is removed:
     * - code-fence lines (``` … ```) — the fenced content is kept
     * - heading markers (# … ######) at line start
     * - blockquote markers (> ) at line start
     * - horizontal-rule lines (---, ***, ___)
     * - list markers (-, *, +, 1.) at line start
     * - image markup ![alt](url) → alt; link markup [text](url) → text
     * - bold/italic markers **, __, *…*, _…_ (markers only, text kept)
     * - inline-code backticks (the code itself is kept)
     * Nothing else is changed: wording, order, and blank lines survive.
     */
    protected function stripMarkdown(string $text, ?array &$sections = null): string
    {
        $lines = explode("\n", $text);
        $out = [];
        $inFence = false;
        // Day 35 — byte… char offset of the next output line in
        // the joined result, so heading positions are exact.
        $outLength = 0;

        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inFence = ! $inFence;

                continue;
            }

            if (! $inFence) {
                // Day 35 — record the heading (marker stripped
                // below, text kept) with the offset its text
                // starts at in the output. Only when the caller
                // asked for the section map.
                if ($sections !== null
                    && preg_match('/^#{1,6}\s+(.+?)\s*$/', $line, $heading)
                ) {
                    $sections[] = ['offset' => $outLength, 'heading' => $heading[1]];
                }

                $line = preg_replace('/^#{1,6}\s+/', '', $line);
                $line = preg_replace('/^>\s?/', '', $line);

                if (preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line)) {
                    continue;
                }

                $line = preg_replace('/^\s*([-*+]|\d+\.)\s+/', '', $line);
            }

            $out[] = $line;
            $outLength += mb_strlen($line) + 1; // +1 for the "\n" join
        }

        $text = implode("\n", $out);

        $text = preg_replace('/!\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text);
        $text = str_replace(['**', '__'], '', $text);
        $text = preg_replace('/\*([^*]+)\*/', '$1', $text);
        $text = preg_replace('/_([^_]+)_/', '$1', $text);
        $text = str_replace('`', '', $text);

        return $text;
    }

    protected function extractPdf(Document $document): string
    {
        $binary = $this->pdftotextBinary
            ?? (new ExecutableFinder)->find('pdftotext');

        if ($binary === null || $binary === '' || ! is_executable($binary)) {
            throw new RuntimeException(
                'pdftotext is not available on this server (poppler-utils) — cannot extract text from PDF documents.'
            );
        }

        $path = Storage::disk('local')->path($document->storage_path);

        // Arguments as an array: the path is never interpolated into
        // a shell string, so a hostile filename cannot inject a
        // command. Output goes to stdout ('-') — no temp file.
        $process = new Process([$binary, '-layout', $path, '-']);
        $process->setTimeout(self::PDF_TIMEOUT_SECONDS);

        try {
            $process->run();
        } catch (Throwable $e) {
            throw new RuntimeException(
                "PDF text extraction failed for document {$document->id}: {$e->getMessage()}",
                0,
                $e
            );
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                "PDF text extraction failed for document {$document->id}: pdftotext exited with code {$process->getExitCode()}."
            );
        }

        return $process->getOutput();
    }

    /**
     * CRLF/CR → \n, runs of 3+ newlines collapse to two, invalid
     * UTF-8 bytes are replaced (never stored broken), leading and
     * trailing whitespace trimmed.
     */
    protected function normalize(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }
}
