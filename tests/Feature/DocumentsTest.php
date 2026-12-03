<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 9 — documents UI: org-scoped list, upload form, delete.
 * Uploads use fake storage so no real files leak onto the dev disk.
 * The list is always scoped to the current organization; a document
 * from another tenant must never appear in it.
 */
class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name, string $role = 'owner'): Organization
    {
        return OrganizationContext::createFor($user, $name, $role);
    }

    private function attach(User $user, Organization $org, string $role): void
    {
        $org->users()->attach($user->id, ['role' => $role]);
    }

    private function uploadData(): array
    {
        return [
            'title' => 'Refund policy',
            // Real text content (not a size-only fake): Day 10 validates
            // the content-guessed MIME type, so the file must really
            // be text/plain.
            'file' => UploadedFile::fake()->createWithContent('refund-policy.txt', "Refund policy\n\nWe refund within 30 days.\n"),
        ];
    }

    /**
     * A REAL uploaded file (not a fake): the fake factory reports a
     * MIME type guessed from the file NAME, so it cannot prove the
     * Day 10 content check. A real UploadedFile lets finfo guess the
     * MIME from the actual bytes — a PHP script in a .txt name is
     * really text/x-php, and text in a .pdf name is really
     * text/plain.
     */
    private function realUploadedFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'doc-test-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdfContent(int $padBytes = 0): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n".str_repeat('0', $padBytes);
    }

    public function test_guests_are_redirected_to_login_from_documents(): void
    {
        $this->get(route('documents'))->assertRedirect(route('login'));
    }

    public function test_member_sees_only_their_own_organizations_documents(): void
    {
        Storage::fake('local');

        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        $docA = Document::factory()->create(['organization_id' => $orgA->id, 'user_id' => $a->id, 'title' => 'A doc']);
        $docB = Document::factory()->create(['organization_id' => $orgB->id, 'user_id' => $b->id, 'title' => 'B doc']);

        $this->actingAs($a)
            ->get(route('documents'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Documents/Index')
                ->where('documents.data.0.id', $docA->id)
                ->where('documents.data.0.title', 'A doc')
                ->where('documents.data.0.status', 'pending')
                ->has('documents.data', 1)
            );

        // Org B's document is nowhere in the response.
        $this->actingAs($a)
            ->get(route('documents'))
            ->assertDontSee('B doc');
        $this->assertNotEquals($docB->id, $docA->id);
    }

    public function test_upload_creates_a_pending_record_stored_under_the_current_org(): void
    {
        Storage::fake('local');
        // Day 11: the upload dispatches ProcessDocument, and the
        // test queue is sync — fake the queue so the job does not
        // run inline and move the record to 'processing' here.
        // Dispatch itself is covered by ProcessDocumentTest.
        Queue::fake();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), $this->uploadData())
            ->assertRedirect(route('documents'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('documents', 1);

        $document = Document::first();
        $this->assertSame($org->id, $document->organization_id);
        $this->assertSame($user->id, $document->user_id);
        $this->assertSame('Refund policy', $document->title);
        $this->assertSame('refund-policy.txt', $document->original_filename);
        $this->assertSame('pending', $document->status);
        $this->assertSame("documents/{$org->id}", dirname($document->storage_path));

        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_a_forged_organization_id_in_the_upload_is_ignored(): void
    {
        Storage::fake('local');

        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        $this->actingAs($a)
            ->post(route('documents.store'), [
                ...$this->uploadData(),
                'organization_id' => $orgB->id,
            ])
            ->assertRedirect(route('documents'));

        $document = Document::first();
        $this->assertSame($orgA->id, $document->organization_id);
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_upload_without_a_file_fails_validation(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), ['title' => 'No file here'])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    /**
     * Day 25 — the document list paginates at ten per page: eleven
     * documents put ten on page one and one on page two.
     */
    public function test_document_list_paginates_at_ten_per_page(): void
    {
        $user = User::factory()->create();
        $orgA = $this->makeOrg($user, 'Org A');

        // Explicit times so "newest first" ordering is deterministic
        // (eleven rows created in the same second would tie).
        foreach (range(1, 11) as $i) {
            Document::factory()->create([
                'organization_id' => $orgA->id,
                'user_id' => $user->id,
                'title' => "Doc {$i}",
                'created_at' => now()->subMinutes(11 - $i),
                'updated_at' => now()->subMinutes(11 - $i),
            ]);
        }

        $this->actingAs($user)
            ->get(route('documents'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('documents.data', 10)
                ->where('documents.total', 11)
                ->where('documents.per_page', 10)
            );

        $this->actingAs($user)
            ->get(route('documents', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('documents.data', 1)
                ->where('documents.data.0.title', 'Doc 1')
            );
    }

    /**
     * Day 25 — the upload title is required and capped at 255
     * characters; a bad title creates no document either way.
     */
    public function test_upload_title_is_required_and_capped_at_255_characters(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), ['file' => $this->uploadData()['file']])
            ->assertSessionHasErrors('title');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => str_repeat('a', 256),
                'file' => $this->uploadData()['file'],
            ])
            ->assertSessionHasErrors('title');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_with_an_unsupported_file_type_fails_validation(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'A program',
                'file' => UploadedFile::fake()->create('installer.exe', 10, 'application/octet-stream'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_admin_and_owner_can_delete_but_plain_members_get_403(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');
        $this->attach($admin, $org, 'admin');
        $this->attach($member, $org, 'member');

        // Plain member: 403, record and file stay put.
        $doc = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
            'storage_path' => "documents/{$org->id}/member-doc.txt",
        ]);
        Storage::disk('local')->put($doc->storage_path, 'contents');

        $this->actingAs($member)
            ->delete(route('documents.destroy', $doc))
            ->assertForbidden();

        $this->assertDatabaseCount('documents', 1);
        Storage::disk('local')->assertExists($doc->storage_path);

        // Admin: the record and the stored file are both gone.
        $this->actingAs($admin)
            ->delete(route('documents.destroy', $doc))
            ->assertRedirect(route('documents'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('documents', 0);
        Storage::disk('local')->assertMissing($doc->storage_path);

        // Owner: same again, on a fresh document.
        $doc2 = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
            'storage_path' => "documents/{$org->id}/owner-doc.txt",
        ]);
        Storage::disk('local')->put($doc2->storage_path, 'contents');

        $this->actingAs($owner)
            ->delete(route('documents.destroy', $doc2))
            ->assertRedirect(route('documents'));

        $this->assertDatabaseCount('documents', 0);
        Storage::disk('local')->assertMissing($doc2->storage_path);
    }

    public function test_non_member_cannot_delete_another_organizations_document(): void
    {
        Storage::fake('local');

        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        $docB = Document::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $b->id,
            'storage_path' => "documents/{$orgB->id}/b-doc.txt",
        ]);
        Storage::disk('local')->put($docB->storage_path, 'contents');

        $this->actingAs($a)
            ->delete(route('documents.destroy', $docB))
            ->assertForbidden();

        $this->assertDatabaseCount('documents', 1);
        Storage::disk('local')->assertExists($docB->storage_path);

        // A is still in their own org — nothing leaked.
        $this->assertSame($orgA->id, OrganizationContext::currentOrganization($a)->id);
    }

    // -----------------------------------------------------------------
    // Day 10 — hardened upload backend: content-based validation,
    // per-type size limits, generated storage names, status contract.
    // -----------------------------------------------------------------

    public function test_upload_rejects_a_php_script_wearing_a_txt_extension(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        // Real bytes: finfo guesses text/x-php, not text/plain — the
        // extension alone must never be trusted.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Totally a text file',
                'file' => $this->realUploadedFile('evil.txt', "<?php echo 'pwned'; system(\$_GET['x']);"),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_rejects_a_pdf_extension_with_text_content(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        // The extension says .pdf but the bytes are plain text — the
        // content must match the extension.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Fake PDF',
                'file' => $this->realUploadedFile('fake.pdf', 'This is not a PDF at all, just plain text.'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_accepts_a_real_pdf(): void
    {
        Storage::fake('local');
        // Day 11: fake the queue so the dispatched ProcessDocument
        // does not run inline on the sync test queue (see the
        // pending-record test above).
        Queue::fake();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Product guide',
                'file' => $this->realUploadedFile('guide.pdf', $this->pdfContent()),
            ])
            ->assertRedirect(route('documents'))
            ->assertSessionHas('success');

        $document = Document::first();
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame('pending', $document->status);
        $this->assertSame("documents/{$org->id}", dirname($document->storage_path));
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_upload_rejects_an_oversized_text_file(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        // 3 MB of real text: over the 2 MB txt/md limit, even though
        // it would have passed the old flat 10 MB limit.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Huge text',
                'file' => UploadedFile::fake()->createWithContent('big.txt', str_repeat('a', 3 * 1024 * 1024)),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_rejects_an_oversized_pdf(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        // 11 MB of real PDF bytes: over the 10 MB pdf limit.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Huge PDF',
                'file' => $this->realUploadedFile('huge.pdf', $this->pdfContent(11 * 1024 * 1024)),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_rejects_an_empty_file(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Empty',
                'file' => $this->realUploadedFile('empty.txt', ''),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_with_a_hostile_filename_is_stored_under_a_generated_name(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Traversal attempt',
                'file' => $this->realUploadedFile('../../evil.txt', "Harmless text.\n"),
            ])
            ->assertRedirect(route('documents'));

        $document = Document::first();

        // The stored path is generated server-side: UUID + validated
        // extension, inside the org's own directory. No '..' anywhere.
        $this->assertSame("documents/{$org->id}", dirname($document->storage_path));
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.txt$/',
            basename($document->storage_path)
        );
        $this->assertStringNotContainsString('..', $document->storage_path);

        // The hostile name survives only as metadata, never as a path —
        // and Symfony already strips directory components from the
        // client-supplied name, so even the metadata holds just
        // 'evil.txt', never the '../..' traversal.
        $this->assertSame('evil.txt', $document->original_filename);

        // Nothing escaped the org directory.
        $this->assertSame([$document->storage_path], Storage::disk('local')->allFiles('documents'));
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_guests_cannot_upload_documents(): void
    {
        Storage::fake('local');

        $this->post(route('documents.store'), $this->uploadData())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_a_failed_upload_leaves_no_stored_file(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->makeOrg($user, 'Org A');

        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'A program',
                'file' => UploadedFile::fake()->create('installer.exe', 10, 'application/octet-stream'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
