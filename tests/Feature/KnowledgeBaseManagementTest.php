<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentProcessingService;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 41 — knowledge-base management.
 *
 * The knowledge base IS the documents (Day 26): there are no
 * separate collections, so /knowledge-base redirects to the
 * Documents list instead of a second view of the same rows, and
 * the list/detail pages carry the knowledge-base metadata
 * (status, chunk count, size, type, uploader, date).
 *
 * These tests pin the delete contract: removing a document
 * removes its chunks AND its stored file, and retrieval never
 * returns its content afterwards. Member and cross-org delete
 * authorization is already pinned in DocumentsTest and
 * SecurityReviewTest and is not duplicated here.
 */
class KnowledgeBaseManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $owner, string $name): Organization
    {
        $org = Organization::factory()->create(['name' => $name]);
        $org->users()->attach($owner, ['role' => 'owner']);

        return $org;
    }

    private function embed(string $text): array
    {
        return app(EmbeddingProvider::class)->embed($text);
    }

    private function makeDocument(Organization $org, User $user, string $status, string $path): Document
    {
        return Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => 'Refund policy',
            'original_filename' => 'refund-policy.txt',
            'storage_path' => $path,
            'status' => $status,
        ]);
    }

    private function makeChunk(Document $document, int $index, string $content): DocumentChunk
    {
        return DocumentChunk::factory()->create([
            'document_id' => $document->id,
            'chunk_index' => $index,
            'content' => $content,
            'embedding' => $this->embed($content),
            'metadata' => ['embedding_model' => 'mock-bow-384', 'embedding_dimensions' => 384],
        ]);
    }

    public function test_knowledge_base_route_redirects_to_documents(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/knowledge-base')
            ->assertRedirect(route('documents'));
    }

    public function test_documents_list_and_detail_show_chunk_counts(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');

        $ready = $this->makeDocument($org, $owner, 'ready', "documents/{$org->id}/ready.txt");
        $this->makeChunk($ready, 0, 'refund refund money back');
        $this->makeChunk($ready, 1, 'refunds within fourteen days');
        $this->makeChunk($ready, 2, 'contact support for a refund');

        $pending = $this->makeDocument($org, $owner, 'pending', "documents/{$org->id}/pending.txt");

        $response = $this->actingAs($owner)->get(route('documents'));
        $response->assertOk();

        $rows = $response->inertiaProps('documents')['data'];
        $byId = collect($rows)->keyBy('id');
        $this->assertSame(3, $byId[$ready->id]['chunks_count']);
        $this->assertSame(0, $byId[$pending->id]['chunks_count']);

        $detail = $this->actingAs($owner)->get(route('documents.show', $ready));
        $detail->assertOk();
        $this->assertSame(3, $detail->inertiaProps('document')['chunks_count']);
    }

    public function test_deleting_a_ready_document_removes_chunks_file_and_retrieval_results(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');

        $doc = $this->makeDocument($org, $owner, 'ready', "documents/{$org->id}/ready.txt");
        Storage::disk('local')->put($doc->storage_path, 'refund policy text');
        // Distinctive wording that retrieval must not return
        // after the delete.
        $this->makeChunk($doc, 0, 'zebra quokka refund window fourteen days');
        $this->makeChunk($doc, 1, 'zebra quokka money back guarantee applies');

        $this->assertNotEmpty(
            app(RetrievalService::class)->retrieve($org, 'zebra quokka refund')
        );

        $this->actingAs($owner)
            ->delete(route('documents.destroy', $doc))
            ->assertRedirect(route('documents'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_chunks', 0);
        Storage::disk('local')->assertMissing($doc->storage_path);
        $this->assertSame(
            [],
            app(RetrievalService::class)->retrieve($org, 'zebra quokka refund')
        );
    }

    public function test_deleting_a_failed_document_removes_stale_chunks_and_file(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');

        $doc = $this->makeDocument($org, $owner, 'failed', "documents/{$org->id}/failed.txt");
        Storage::disk('local')->put($doc->storage_path, 'broken pdf bytes');
        // A failed attempt can leave stale chunks behind (Day 34
        // retry clears them, but a delete must too).
        $this->makeChunk($doc, 0, 'partial extraction before the failure');

        $this->actingAs($owner)
            ->delete(route('documents.destroy', $doc))
            ->assertRedirect(route('documents'));

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_chunks', 0);
        Storage::disk('local')->assertMissing($doc->storage_path);
    }

    public function test_deleting_a_processing_document_does_not_resurrect_chunks(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');

        $doc = $this->makeDocument($org, $owner, 'processing', "documents/{$org->id}/processing.txt");
        Storage::disk('local')->put($doc->storage_path, 'being processed');
        $this->makeChunk($doc, 0, 'first chunk already stored');
        $this->makeChunk($doc, 1, 'second chunk already stored');

        $this->actingAs($owner)
            ->delete(route('documents.destroy', $doc))
            ->assertRedirect(route('documents'));

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_chunks', 0);

        // A job that was already running (or queued) for this
        // document must exit quietly, not re-create chunks for a
        // document that no longer exists.
        (new ProcessDocument($doc))->handle(app(DocumentProcessingService::class));

        $this->assertDatabaseCount('document_chunks', 0);
    }

    public function test_deleting_a_pending_document_removes_the_file(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $org = $this->makeOrg($owner, 'Org A');

        $doc = $this->makeDocument($org, $owner, 'pending', "documents/{$org->id}/pending.txt");
        Storage::disk('local')->put($doc->storage_path, 'not yet processed');

        $this->actingAs($owner)
            ->delete(route('documents.destroy', $doc))
            ->assertRedirect(route('documents'));

        $this->assertDatabaseCount('documents', 0);
        Storage::disk('local')->assertMissing($doc->storage_path);
    }
}
