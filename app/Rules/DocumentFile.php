<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Day 10 — content-based document validation.
 *
 * An extension alone is not trusted: a renamed executable or script
 * must fail even when it wears a .txt / .md / .pdf name. This rule
 * checks the file's content-guessed MIME type (finfo, via
 * UploadedFile::getMimeType()), that the MIME matches the extension,
 * per-type size limits, and that the file is not empty.
 *
 * Upload errors (UPLOAD_ERR_* / partial uploads) are reported by the
 * `file` rule as a validation failure, never a 500 — see
 * StoreDocumentRequest.
 */
class DocumentFile implements ValidationRule
{
    /** Allowed extensions, mapped to the MIME types their content must have. */
    public const ALLOWED_MIME_TYPES = [
        'txt' => ['text/plain'],
        'md' => ['text/plain', 'text/markdown'],
        'pdf' => ['application/pdf'],
    ];

    /** Per-extension max size, in kilobytes. */
    public const MAX_SIZE_KB = [
        'txt' => 2048,  // 2 MB
        'md' => 2048,   // 2 MB
        'pdf' => 10240, // 10 MB
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('The :attribute must be a file.');

            return;
        }

        if (! $value->isValid()) {
            $fail('The :attribute failed to upload.');

            return;
        }

        if ($value->getSize() === 0) {
            $fail('The :attribute must not be empty.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());

        if (! array_key_exists($extension, self::ALLOWED_MIME_TYPES)) {
            $fail('The :attribute must be a .txt, .md, or .pdf file.');

            return;
        }

        $mime = $value->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIME_TYPES[$extension], true)) {
            $fail('The :attribute content does not match its file type.');

            return;
        }

        $maxKb = self::MAX_SIZE_KB[$extension];

        if ($value->getSize() > $maxKb * 1024) {
            $fail('The :attribute must not be larger than '.($maxKb / 1024).' MB.');

            return;
        }
    }
}
