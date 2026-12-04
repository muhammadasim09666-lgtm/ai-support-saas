<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentTextExtractor;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\OrganizationContext;
use App\Services\RagAnswer;
use App\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 35 — RAG source references: answers show traceable
 * sources (document + page/section when available), a clear
 * no-source response, and no invented citations.
 *
 * PDF page numbers come from real pdftotext output (form-feed
 * page breaks) via the real processing pipeline; Markdown
 * sections come from real heading lines via the same pipeline.
 * Storage is NOT faked here (pdftotext needs a real path) —
 * files are written under test-fixtures-day35/ and removed in
 * tearDown.
 */
class RagSourceReferencesTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $storedPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->storedPaths as $path) {
            Storage::disk('local')->delete($path);
        }

        parent::tearDown();
    }

    private function makeOrg(User $user, string $name = 'Org A'): Organization
    {
        return OrganizationContext::createFor($user, $name, 'owner');
    }

    /** Use the real database queue (phpunit.xml defaults to sync). */
    private function useDatabaseQueue(): void
    {
        config()->set('queue.default', 'database');
    }

    /** Run the real database worker for exactly one job. */
    private function runWorkerOnce(): int
    {
        return Artisan::call('queue:work', [
            '--once' => true,
            '--queue' => 'default',
        ]);
    }

    private function processFile(
        string $path,
        string $contents,
        string $mime,
        string $filename,
        Organization $org,
        User $user,
    ): Document {
        Storage::disk('local')->put($path, $contents);
        $this->storedPaths[] = $path;

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => $filename,
            'original_filename' => $filename,
            'storage_path' => $path,
            'mime_type' => $mime,
            'size_bytes' => strlen($contents),
            'status' => 'pending',
        ]);

        $this->useDatabaseQueue();
        ProcessDocument::dispatch($document);
        $this->runWorkerOnce();

        $fresh = $document->fresh();
        $this->assertSame('ready', $fresh->status, 'document failed: '.$fresh->failure_reason);

        return $fresh;
    }

    private function ask(Organization $org, string $question): RagAnswer
    {
        return app(RagService::class)->answer($org, $question);
    }

    public function test_extractor_reports_page_starts_for_two_page_pdf(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        Storage::disk('local')->put(
            'test-fixtures-day35/two-page.pdf',
            file_get_contents(base_path('tests/Fixtures/two-page.pdf'))
        );
        $this->storedPaths[] = 'test-fixtures-day35/two-page.pdf';

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'test-fixtures-day35/two-page.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $structure = app(DocumentTextExtractor::class)->extractWithStructure($document);

        $this->assertStringContainsString('Alpha bravo', $structure['text']);
        $this->assertStringContainsString('Charlie delta', $structure['text']);
        $this->assertSame([], $structure['sections']);

        // Two real pages: page 1 starts at 0, page 2 starts
        // where its text begins (past the ~1,480 chars of page 1).
        $this->assertCount(2, $structure['pages']);
        $this->assertSame(0, $structure['pages'][0]);
        $this->assertGreaterThan(1000, $structure['pages'][1]);
        $this->assertSame(
            'Page Two Shipping Guide.',
            mb_substr($structure['text'], $structure['pages'][1], 24)
        );
    }

    public function test_one_page_pdf_reports_no_page(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        Storage::disk('local')->put(
            'test-fixtures-day35/sample.pdf',
            file_get_contents(base_path('tests/Fixtures/sample.pdf'))
        );
        $this->storedPaths[] = 'test-fixtures-day35/sample.pdf';

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'test-fixtures-day35/sample.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $structure = app(DocumentTextExtractor::class)->extractWithStructure($document);

        // One page → pages [0] only: the caller must not invent
        // a "p. 1" for it.
        $this->assertSame([0], $structure['pages']);
    }

    public function test_pdf_chunks_carry_page_numbers_through_the_real_pipeline(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $document = $this->processFile(
            'test-fixtures-day35/two-page.pdf',
            file_get_contents(base_path('tests/Fixtures/two-page.pdf')),
            'application/pdf',
            'two-page.pdf',
            $org,
            $user,
        );

        $chunks = $document->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThanOrEqual(3, $chunks->count());

        $pages = $chunks->map(fn ($chunk) => $chunk->metadata['page'] ?? null)->all();
        $this->assertContains(1, $pages);
        $this->assertContains(2, $pages);

        // Pages never go backwards as chunk index grows.
        $this->assertSame($pages, collect($pages)->sort()->values()->all());

        // Ask a page-2 question: the top source is a page-2 chunk.
        $result = $this->ask($org, 'how many business days does charlie delta echo foxtrot shipping take');

        $this->assertTrue($result->answeredFromContext);
        $this->assertNotEmpty($result->sources);
        $this->assertSame(2, $result->sources[0]->page);

        // Every source's page matches the chunk it came from.
        foreach ($result->sources as $source) {
            $chunk = $document->chunks()->findOrFail($source->chunkId);
            $this->assertSame($chunk->metadata['page'] ?? null, $source->page);
            $this->assertNull($source->section);
        }
    }

    public function test_markdown_chunks_carry_section_headings_through_the_real_pipeline(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $returns = str_repeat('Alpha bravo returns refund policy thirty days money back. ', 22);
        $shipping = str_repeat('Charlie delta echo foxtrot shipping five business days worldwide. ', 18);
        $markdown = "# Returns\n\n{$returns}\n\n# Shipping\n\n{$shipping}\n";

        $document = $this->processFile(
            'test-fixtures-day35/guide.md',
            $markdown,
            'text/plain',
            'guide.md',
            $org,
            $user,
        );

        $chunks = $document->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThanOrEqual(3, $chunks->count());

        $sections = $chunks->map(fn ($chunk) => $chunk->metadata['section'] ?? null)->all();
        $this->assertContains('Returns', $sections);
        $this->assertContains('Shipping', $sections);

        // Ask a Shipping-section question: the top source is
        // from the Shipping section.
        $result = $this->ask($org, 'how many business days does charlie delta echo foxtrot shipping take');

        $this->assertTrue($result->answeredFromContext);
        $this->assertSame('Shipping', $result->sources[0]->section);

        foreach ($result->sources as $source) {
            $chunk = $document->chunks()->findOrFail($source->chunkId);
            $this->assertSame($chunk->metadata['section'] ?? null, $source->section);
            $this->assertNull($source->page);
        }
    }

    public function test_section_offsets_survive_blank_lines_around_a_horizontal_rule(): void
    {
        // The offset map's hard case: stripping removes the "---"
        // line, collapsing blank lines and shifting every later
        // offset. The recorded heading must still point at its
        // heading text in the final string.
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $markdown = "# First\n\nSome first-section words here.\n\n\n---\n\n\n# Second\n\nSome second-section words here.\n";

        Storage::disk('local')->put('test-fixtures-day35/hr.md', $markdown);
        $this->storedPaths[] = 'test-fixtures-day35/hr.md';

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'test-fixtures-day35/hr.md',
            'mime_type' => 'text/plain',
            'original_filename' => 'hr.md',
        ]);

        $structure = app(DocumentTextExtractor::class)->extractWithStructure($document);

        $this->assertCount(2, $structure['sections']);
        $this->assertSame('First', $structure['sections'][0]['heading']);
        $this->assertSame('Second', $structure['sections'][1]['heading']);

        foreach ($structure['sections'] as $section) {
            $this->assertSame(
                $section['heading'],
                mb_substr($structure['text'], $section['offset'], mb_strlen($section['heading'])),
                'section offset does not point at its heading text'
            );
        }
    }

    public function test_txt_chunks_have_no_page_or_section(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $document = $this->processFile(
            'test-fixtures-day35/plain.txt',
            "Refund policy\n\nWe refund within thirty days of purchase.\n",
            'text/plain',
            'plain.txt',
            $org,
            $user,
        );

        $chunk = $document->chunks()->firstOrFail();
        $this->assertArrayNotHasKey('page', $chunk->metadata);
        $this->assertArrayNotHasKey('section', $chunk->metadata);

        $result = $this->ask($org, 'how do I get a refund');

        $this->assertTrue($result->answeredFromContext);
        $this->assertNull($result->sources[0]->page);
        $this->assertNull($result->sources[0]->section);
    }

    public function test_mock_quotes_correctly_when_headers_carry_page_and_section(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $doc = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);

        $embed = fn (string $text) => app(EmbeddingProvider::class)->embed($text);

        DocumentChunk::factory()->create([
            'document_id' => $doc->id,
            'chunk_index' => 0,
            'content' => 'refund refund refund money back purchase return',
            'embedding' => $embed('refund refund refund money back purchase return'),
            'metadata' => ['page' => 2, 'section' => 'Refunds'],
        ]);

        $result = $this->ask($org, 'how do I get a refund');

        $this->assertTrue($result->answeredFromContext);
        $this->assertSame(2, $result->sources[0]->page);
        $this->assertSame('Refunds', $result->sources[0]->section);

        // The mock still quotes the top chunk, and every [n] in
        // the answer maps to a returned source (no invented
        // citations) even with the longer header format.
        preg_match_all('/\[(\d+)\]/', $result->answer, $matches);
        $citations = array_map('intval', $matches[1]);
        $this->assertNotEmpty($citations);

        foreach ($citations as $number) {
            $this->assertGreaterThanOrEqual(1, $number);
            $this->assertLessThanOrEqual(count($result->sources), $number);
        }

        $this->assertStringContainsString('refund refund refund money back purchase return', $result->answer);
    }

    public function test_ask_response_carries_page_and_section_over_http(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $returns = str_repeat('Alpha bravo returns refund policy thirty days money back. ', 22);
        $shipping = str_repeat('Charlie delta echo foxtrot shipping five business days worldwide. ', 18);
        $markdown = "# Returns\n\n{$returns}\n\n# Shipping\n\n{$shipping}\n";

        $this->processFile(
            'test-fixtures-day35/guide-http.md',
            $markdown,
            'text/plain',
            'guide-http.md',
            $org,
            $user,
        );

        $conversation = Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how many business days does charlie delta echo foxtrot shipping take',
            ]);

        $response->assertCreated();
        $sources = $response->json('sources');
        $this->assertNotEmpty($sources);
        $this->assertSame('Shipping', $sources[0]['section']);
        $this->assertArrayHasKey('page', $sources[0]);
        $this->assertNull($sources[0]['page']);

        // The persisted assistant message carries the same
        // sources in its metadata, so the thread renders them
        // on reload (the show page reads metadata.sources).
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertSame('Shipping', $assistant->metadata['sources'][0]['section']);
        $this->assertNull($assistant->metadata['sources'][0]['page']);
    }
}
