<?php

namespace App\Http\Requests;

use App\Models\Document;
use App\Rules\DocumentFile;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Day 10 — hardened document upload validation.
 *
 * Authorization is the DocumentPolicy `create` rule on the CURRENT
 * organization from the session — a client-supplied organization_id
 * is never read (and is not a validated field at all).
 *
 * Validation is content-based, not extension-based: DocumentFile
 * checks the file's guessed MIME type against the extension, enforces
 * per-type size limits (txt/md 2 MB, pdf 10 MB), and rejects empty
 * files. A failed upload (UPLOAD_ERR_*) is caught by the `file` rule
 * and returned as a validation error, not a 500.
 */
class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $organization = OrganizationContext::currentOrganization($user);

        if (! $organization) {
            return false;
        }

        return Gate::allows('create', [Document::class, $organization]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', new DocumentFile],
        ];
    }

    /**
     * Day 23 — plain-language validation messages: name the
     * field and the fix, never a rule name. The DocumentFile
     * rule already phrases its own failures this way.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Please give the document a title.',
            'title.max' => 'Keep the document title under 255 characters.',
            'file.required' => 'Please choose a file to upload.',
            'file.file' => 'The upload must be a file.',
        ];
    }
}
