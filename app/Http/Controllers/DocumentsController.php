<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Services\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Document surface (Days 8–11): view (Day 8), list + upload form +
 * delete (Day 9), hardened upload backend (Day 10), async
 * processing job dispatch (Day 11). Extraction (Day 12) and
 * chunking (Day 13) land on their own days.
 *
 * The resource's own organization is resolved through
 * OrganizationContext::resolveForUser() — a forged organization id
 * from another tenant aborts 403 before the policy even runs — and
 * views/deletes are then authorized through DocumentPolicy. The
 * list is always scoped to the session's current organization, so
 * it can never leak another tenant's rows.
 */
class DocumentsController extends Controller
{
    /**
     * List the current organization's documents, newest first.
     * Membership-gated by the EnsureOrganization middleware and
     * scoped to the current org — never global.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Document::class);

        $organization = OrganizationContext::currentOrganization($request->user());

        $documents = Document::forOrganization($organization)
            ->with('user:id,name')
            ->latest()
            ->paginate(10)
            ->through(fn (Document $document) => [
                'id' => $document->id,
                'title' => $document->title,
                'original_filename' => $document->original_filename,
                'status' => $document->status,
                // Day 23 — the processing failure reason, so the
                // UI can tell the user WHY a document failed
                // instead of only showing a red badge. Null
                // unless the document failed.
                'failure_reason' => $document->failure_reason,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'uploaded_by' => $document->user?->name,
                'created_at' => $document->created_at->toDateTimeString(),
            ]);

        return Inertia::render('Documents/Index', [
            'documents' => $documents,
        ]);
    }

    /**
     * Day 10 — hardened upload. Validation lives in
     * StoreDocumentRequest (content-based MIME check, per-type size
     * limits, empty-file rejection, upload-error handling) and
     * authorization is the DocumentPolicy `create` rule on the
     * CURRENT organization, enforced by the FormRequest.
     *
     * The stored filename is generated server-side (UUID + the
     * validated extension) — the client-supplied original filename
     * is kept only as metadata and never appears in the stored path,
     * so a hostile name such as `../../evil.php` cannot escape
     * `documents/{organization_id}/`. The file is stored first and
     * the record created inside a transaction; if the record
     * creation fails the stored file is deleted, so no orphan file
     * is left behind. The new record starts as `pending`; the
     * status lifecycle (Document::transitionTo) is Day 11's contract.
     */
    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        $organization = OrganizationContext::currentOrganization($request->user());

        if (! $organization) {
            abort(403);
        }

        $validated = $request->validated();
        $file = $request->file('file');

        $extension = strtolower($file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString().'.'.$extension;
        $directory = "documents/{$organization->id}";

        $path = null;
        $document = null;

        try {
            $path = Storage::disk('local')->putFileAs($directory, $file, $storedName);

            if ($path === false) {
                throw new \RuntimeException('Failed to store the uploaded file.');
            }

            $document = DB::transaction(fn () => Document::create([
                'organization_id' => $organization->id,
                'user_id' => $request->user()->id,
                'title' => $validated['title'],
                'original_filename' => $file->getClientOriginalName(),
                'storage_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'status' => 'pending',
            ]));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        // Day 11 — dispatch AFTER the create transaction has
        // committed, so the job can never run before its row exists.
        ProcessDocument::dispatch($document);

        return redirect()->route('documents')->with('success', 'Document uploaded — it is pending processing.');
    }

    public function show(Request $request, Document $document): Response
    {
        OrganizationContext::resolveForUser($request->user(), $document->organization);

        Gate::authorize('view', $document);

        return Inertia::render('Documents/Show', [
            'document' => [
                'id' => $document->id,
                'title' => $document->title,
                'original_filename' => $document->original_filename,
                'status' => $document->status,
                // Day 23 — same reason as the list shows, so a
                // failed document explains itself here too.
                'failure_reason' => $document->failure_reason,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'organization' => $document->organization->name,
                'created_at' => $document->created_at->toDateTimeString(),
            ],
        ]);
    }

    /**
     * Delete a document and its stored file. Admin/owner only —
     * enforced by DocumentPolicy; plain members get 403.
     */
    public function destroy(Request $request, Document $document): RedirectResponse
    {
        OrganizationContext::resolveForUser($request->user(), $document->organization);

        Gate::authorize('delete', $document);

        Storage::disk('local')->delete($document->storage_path);

        $document->delete();

        return redirect()->route('documents')->with('success', 'Document deleted.');
    }
}
