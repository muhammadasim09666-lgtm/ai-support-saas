<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 34 — document lifecycle: duplicate handling by content hash
 * and retry of failed documents.
 *
 * Uploads use fake storage so no real files leak onto the dev disk.
 * The retry end-to-end test uses the real database queue (phpunit.xml
 * defaults to sync) and the in-process `queue:work --once`, exactly
 * like ProcessDocumentTest.
 */
class DocumentLifecycleTest extends TestCase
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

    private function uploadData(string $filename = 'refund-policy.txt', string $content = "Refund policy\n\nWe refund within 30 days.\n"): array
    {
        return [
            'title' => 'Refund policy',
            'file' => UploadedFile::fake()->createWithContent($filename, $content),
        ];
    }

    /** Upload once as the owner; the sync queue would process it, so fake the queue. */
    private function uploadOnce(User $user, array $data): void
    {
        $this->actingAs($user)->post(route('documents.store'), $data);
    }

    /** Use the real database queue (phpunit.xml defaults to sync). */
    private function useDatabaseQueue(): void
    {
        config()->set('queue.default', 'database');
    }

    /** Run the real database worker for exactly one job. */
    private function runWorkerOnce(array $extra = []): int
    {
        return Artisan::call('queue:work', array_merge([
            '--once' => true,
            '--queue' => 'default',
        ], $extra));
    }

    private function makeFailedDocument(Organization $org, User $user, array $overrides = []): Document
    {
        return Document::factory()->create(array_merge([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'documents/1/retry.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 42,
            'status' => 'failed',
            'failure_reason' => 'Stored file not found for document.',
        ], $overrides));
    }

    public function test_second_upload_of_identical_content_is_rejected(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $this->makeOrg($user, 'Acme Support');

        $this->uploadOnce($user, $this->uploadData());
        $this->assertEquals(1, Document::count());

        $this->actingAs($user)
            ->post(route('documents.store'), $this->uploadData())
            ->assertRedirect()
            ->assertSessionHasErrors('file');

        $this->assertEquals(1, Document::count());
        // No second stored copy was created.
        $this->assertCount(1, Storage::disk('local')->allFiles('documents'));
        Queue::assertPushed(ProcessDocument::class, 1);
    }

    public function test_duplicate_detection_is_content_based_not_filename_based(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $this->makeOrg($user, 'Acme Support');

        $this->uploadOnce($user, $this->uploadData());
        $this->assertEquals(1, Document::count());

        // Same bytes, different filename and title: still a duplicate.
        $this->actingAs($user)
            ->post(route('documents.store'), [
                'title' => 'Totally different title',
                'file' => UploadedFile::fake()->createWithContent('other-name.txt', "Refund policy\n\nWe refund within 30 days.\n"),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('file');

        $this->assertEquals(1, Document::count());
    }

    public function test_same_content_in_another_organization_is_allowed(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $orgA = $this->makeOrg($user, 'Org A');
        $orgB = $this->makeOrg($user, 'Org B');

        $this->uploadOnce($user, $this->uploadData());
        $this->assertEquals(1, Document::count());

        // Switch to Org B: the same content is new there.
        $this->actingAs($user)->post(route('organizations.switch', $orgB));
        $this->actingAs($user)
            ->post(route('documents.store'), $this->uploadData())
            ->assertRedirect(route('documents'))
            ->assertSessionHasNoErrors();

        $this->assertEquals(2, Document::count());
        $this->assertEquals(1, Document::forOrganization($orgA)->count());
        $this->assertEquals(1, Document::forOrganization($orgB)->count());
    }

    public function test_re_upload_after_delete_is_allowed(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $this->makeOrg($user, 'Acme Support');

        $this->uploadOnce($user, $this->uploadData());
        $document = Document::firstOrFail();

        $this->actingAs($user)->delete(route('documents.destroy', $document));
        $this->assertEquals(0, Document::count());

        $this->actingAs($user)
            ->post(route('documents.store'), $this->uploadData())
            ->assertRedirect(route('documents'))
            ->assertSessionHasNoErrors();

        $this->assertEquals(1, Document::count());
    }

    public function test_upload_stores_the_content_hash(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $this->makeOrg($user, 'Acme Support');

        $content = "Refund policy\n\nWe refund within 30 days.\n";
        $this->uploadOnce($user, $this->uploadData('refund-policy.txt', $content));

        $this->assertEquals(hash('sha256', $content), Document::firstOrFail()->content_hash);
    }

    public function test_owner_can_retry_a_failed_document_and_it_processes_to_ready(): void
    {
        Storage::fake('local');
        $this->useDatabaseQueue();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');

        Storage::disk('local')->put('documents/1/retry.txt', "Refund policy\n\nWe refund within 30 days.\n");
        $document = $this->makeFailedDocument($org, $user);

        // Stale chunks from the failed attempt must not survive.
        DocumentChunk::factory()->create(['document_id' => $document->id, 'chunk_index' => 0, 'content' => 'stale one']);
        DocumentChunk::factory()->create(['document_id' => $document->id, 'chunk_index' => 1, 'content' => 'stale two']);
        $this->assertEquals(2, $document->chunks()->count());

        $this->actingAs($user)
            ->post(route('documents.retry', $document))
            ->assertRedirect(route('documents'))
            ->assertSessionHas('success');

        $fresh = $document->fresh();
        $this->assertEquals('pending', $fresh->status);
        $this->assertNull($fresh->failure_reason);
        $this->assertEquals(0, $fresh->chunks()->count());
        $this->assertEquals(1, DB::table('jobs')->count());

        $this->runWorkerOnce();

        $processed = $document->fresh();
        $this->assertEquals('ready', $processed->status);
        $this->assertEquals(1, $processed->chunks()->count());
        $this->assertStringContainsString('Refund policy', $processed->extracted_text ?? '');
        $this->assertEquals(0, DB::table('jobs')->count());
    }

    public function test_retry_clears_stale_chunks_and_dispatches_the_job(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');
        $document = $this->makeFailedDocument($org, $user);

        DocumentChunk::factory()->create(['document_id' => $document->id, 'chunk_index' => 0, 'content' => 'stale one']);
        DocumentChunk::factory()->create(['document_id' => $document->id, 'chunk_index' => 1, 'content' => 'stale two']);

        $this->actingAs($user)
            ->post(route('documents.retry', $document))
            ->assertRedirect(route('documents'));

        $this->assertEquals('pending', $document->fresh()->status);
        $this->assertEquals(0, $document->fresh()->chunks()->count());
        Queue::assertPushed(ProcessDocument::class, function (ProcessDocument $job) use ($document) {
            return $job->document->is($document);
        });
    }

    public function test_plain_member_cannot_retry(): void
    {
        Storage::fake('local');
        Queue::fake();

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Acme Support');
        $member = User::factory()->create();
        $this->attach($member, $org, 'member');

        $document = $this->makeFailedDocument($org, $owner);

        $this->actingAs($member)
            ->post(route('documents.retry', $document))
            ->assertForbidden();

        $this->assertEquals('failed', $document->fresh()->status);
        Queue::assertNotPushed(ProcessDocument::class);
    }

    public function test_non_member_cannot_retry_another_organizations_document(): void
    {
        Storage::fake('local');
        Queue::fake();

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Acme Support');
        $outsider = User::factory()->create();
        $this->makeOrg($outsider, 'Other Org');

        $document = $this->makeFailedDocument($org, $owner);

        $this->actingAs($outsider)
            ->post(route('documents.retry', $document))
            ->assertForbidden();

        $this->assertEquals('failed', $document->fresh()->status);
        Queue::assertNotPushed(ProcessDocument::class);
    }

    public function test_retry_of_a_ready_or_pending_document_is_rejected(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');

        $ready = $this->makeFailedDocument($org, $user, ['status' => 'ready', 'failure_reason' => null]);
        $pending = $this->makeFailedDocument($org, $user, ['status' => 'pending', 'failure_reason' => null]);

        $this->actingAs($user)
            ->post(route('documents.retry', $ready))
            ->assertStatus(422);
        $this->assertEquals('ready', $ready->fresh()->status);

        $this->actingAs($user)
            ->post(route('documents.retry', $pending))
            ->assertStatus(422);
        $this->assertEquals('pending', $pending->fresh()->status);

        Queue::assertNotPushed(ProcessDocument::class);
    }

    public function test_retry_of_a_failed_document_with_a_missing_file_goes_back_to_processing(): void
    {
        Storage::fake('local');
        $this->useDatabaseQueue();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');

        // No file stored: the verify step must fail again.
        $document = $this->makeFailedDocument($org, $user);

        $this->actingAs($user)
            ->post(route('documents.retry', $document))
            ->assertRedirect(route('documents'));

        $this->assertEquals('pending', $document->fresh()->status);
        $this->assertEquals(1, DB::table('jobs')->count());

        $this->runWorkerOnce();

        // First attempt failed and the job is released for retry, so
        // the document sits at 'processing' — not silently ready or
        // failed again. The job is still queued (with backoff delay).
        $this->assertEquals('processing', $document->fresh()->status);
        $this->assertEquals(1, DB::table('jobs')->count());
    }

    public function test_transition_table_allows_failed_to_pending_only(): void
    {
        $document = Document::factory()->create(['status' => 'failed']);

        // The model allows failed → pending (the retry path) and
        // nothing else out of failed; ready stays terminal.
        $this->assertTrue($document->canTransitionTo('pending'));
        $this->assertFalse($document->canTransitionTo('ready'));
        $this->assertFalse($document->canTransitionTo('processing'));

        $ready = Document::factory()->create(['status' => 'ready']);
        $this->assertFalse($ready->canTransitionTo('pending'));
    }
}
