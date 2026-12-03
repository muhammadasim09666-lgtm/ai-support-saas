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
        $text = match ($document->mime_type) {
            'text/plain' => $this->isMarkdown($document)
                ? $this->extractMarkdown($document)
                : $this->extractPlainText($document),
            'text/markdown' => $this->extractMarkdown($document),
            'application/pdf' => $this->extractPdf($document),
            default => throw new RuntimeException(
                "Unsupported document type for text extraction: {$document->mime_type}."
            ),
        };

        $text = $this->normalize($text);

        if ($text === '') {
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
        return $this->stripMarkdown($this->extractPlainText($document));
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
    protected function stripMarkdown(string $text): string
    {
        $lines = explode("\n", $text);
        $out = [];
        $inFence = false;

        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inFence = ! $inFence;

                continue;
            }

            if (! $inFence) {
                $line = preg_replace('/^#{1,6}\s+/', '', $line);
                $line = preg_replace('/^>\s?/', '', $line);

                if (preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line)) {
                    continue;
                }

                $line = preg_replace('/^\s*([-*+]|\d+\.)\s+/', '', $line);
            }

            $out[] = $line;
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
