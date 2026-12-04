<?php

namespace Database\Seeders;

use App\Jobs\ProcessDocument;
use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\AiUsageService;
use App\Services\OrganizationContext;
use App\Services\RagService;
use App\Services\RagSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Day 50 — synthetic demo data: one sample organization whose
 * content is entirely fictional, so the app can be demonstrated
 * in one command without touching real or private customer data.
 *
 * What it creates (all clearly synthetic):
 * - Demo user demo@example.com / demo-password (verified, owner
 *   of the demo org only).
 * - Organization "Northwind Outfitters (Demo)" — a fictional
 *   outdoor-gear shop. Nothing about it is real: the company,
 *   the policies, and the questions are invented for the demo.
 * - 3 Markdown documents, processed through the REAL pipeline
 *   (ProcessDocument job, real chunks + mock embeddings), so
 *   they are `ready` and retrievable exactly like uploads.
 * - 3 conversations (2 questions each), answered through the
 *   REAL RagService, so assistant messages carry genuine
 *   sources and each ask has a matching `chat` usage row.
 *   Embedding usage rows are the ones processing recorded.
 * - Timestamps are staggered over the past 7 days (one
 *   document + conversation per day: 6, 3, and 1 day ago) so
 *   the usage dashboard shows a realistic week instead of a
 *   single spike. The asks genuinely ran during seeding; only
 *   the timestamps are placed on those days.
 *
 * Opt-in only: DatabaseSeeder never calls this, and no
 * migration runs it. Run it explicitly:
 *   php artisan db:seed --class=DemoSeeder
 *
 * Re-running is safe: run() wipes the previous demo data
 * first (see wipe()), so counts never double. Wipe alone:
 *   php artisan demo:reset
 *
 * Guard: seeding refuses to run unless the AI provider is the
 * mock (config ai.provider). Demo data must be reproducible
 * offline and must never spend money on a real provider call.
 * The seeded answers are mock answers — word-overlap quotes,
 * not LLM reasoning (see docs/day-31-audit.md blocker 1).
 */
class DemoSeeder extends Seeder
{
    /** Login for the demo user (documented in docs/demo-data.md). */
    public const DEMO_EMAIL = 'demo@example.com';

    public const DEMO_PASSWORD = 'demo-password';

    /** The demo org is found (and labelled) by this slug. */
    public const DEMO_ORG_SLUG = 'northwind-outfitters-demo';

    public const DEMO_ORG_NAME = 'Northwind Outfitters (Demo)';

    /**
     * The three synthetic documents: [title, filename, body].
     * Bodies are fictional Northwind Outfitters policies, written
     * so each conversation question below shares words with its
     * document (the mock retriever is word-overlap).
     */
    public const DOCUMENTS = [
        [
            'title' => 'Returns & Refunds Policy',
            'filename' => 'returns-and-refunds-policy.md',
            'body' => <<<'MD'
                # Returns & Refunds Policy — Northwind Outfitters

                ## Returns window
                You can return any unused item within 30 days of delivery for a full refund. Items must be in their original condition, with tags attached and original packaging where possible.

                ## How to start a return
                Log in to your Northwind Outfitters account, open your order, and choose "Return an item". Print the prepaid return label and drop the parcel at any Northwind drop-off point or post office.

                ## Refund timing
                Once your return arrives at our warehouse, we inspect it within 2 business days. Approved refunds go back to your original payment method within 5 to 7 business days. You will receive an email when the refund is issued.

                ## Exchanges
                If you need a different size or colour, start a return and place a new order — this is faster than waiting for an exchange to be processed. Gift cards and final-sale items cannot be returned.
                MD,
        ],
        [
            'title' => 'Shipping Guide',
            'filename' => 'shipping-guide.md',
            'body' => <<<'MD'
                # Shipping Guide — Northwind Outfitters

                ## Free shipping
                Standard shipping is free on all orders over $75. Orders under $75 cost a flat $6.95 for standard delivery.

                ## Delivery times
                Standard delivery takes 3 to 5 business days. Express delivery takes 1 to 2 business days and costs $14.95. Orders placed before 2pm ship the same business day.

                ## International shipping
                We ship to Canada, the United Kingdom, and Australia. International delivery takes 7 to 14 business days and costs $19.95. Import duties and taxes are the customer's responsibility.

                ## Tracking your order
                Every order includes tracking. You will receive a tracking link by email once your parcel leaves our warehouse, and you can follow it in your account.
                MD,
        ],
        [
            'title' => 'Trailhead Backpack — Getting Started Guide',
            'filename' => 'trailhead-backpack-guide.md',
            'body' => <<<'MD'
                # Trailhead Backpack — Getting Started Guide

                ## What is in the box
                The Trailhead Backpack is a 40 litre hiking backpack with a padded laptop sleeve, a built-in rain cover, and two side water-bottle pockets.

                ## Laptop fit
                The padded laptop sleeve fits laptops up to 16 inches. Slide the laptop in with the screen facing your back for the best weight balance.

                ## Rain cover
                The rain cover is stored in the zipped pocket at the base of the pack. Pull it out and stretch it over the backpack in wet weather. Let the cover dry fully before packing it away.

                ## Care instructions
                Brush off dried mud, then wipe the fabric with a damp cloth and mild soap. Never machine wash the backpack and never tumble dry it — air dry it away from direct sunlight.
                MD,
        ],
    ];

    /**
     * The demo conversations: [title, day offset, questions].
     * Each question is answered by the real RagService against
     * the documents above. The day offset staggers the thread
     * over the past week (see the class docblock).
     *
     * Each question names the document its answer must come
     * from: the mock retriever is word-overlap, so a question
     * whose words match another document better would ground on
     * the wrong source — seedConversation() throws instead of
     * seeding a mis-grounded showcase answer. The wording here
     * was picked by measuring retrieval scores (see
     * docs/demo-data.md).
     */
    public const CONVERSATIONS = [
        [
            'title' => 'Returns & refunds',
            'days_ago' => 6,
            'questions' => [
                ['text' => 'How many days do I have to return an unused item?', 'document' => 'Returns & Refunds Policy'],
                ['text' => 'How long does a refund take to arrive?', 'document' => 'Returns & Refunds Policy'],
            ],
        ],
        [
            'title' => 'Shipping',
            'days_ago' => 3,
            'questions' => [
                ['text' => 'How long does standard delivery take?', 'document' => 'Shipping Guide'],
                ['text' => 'Is shipping free on orders over $75?', 'document' => 'Shipping Guide'],
            ],
        ],
        [
            'title' => 'Trailhead Backpack',
            'days_ago' => 1,
            'questions' => [
                ['text' => 'Does the Trailhead Backpack fit a 16 inch laptop?', 'document' => 'Trailhead Backpack — Getting Started Guide'],
                ['text' => 'Where is the rain cover stored?', 'document' => 'Trailhead Backpack — Getting Started Guide'],
            ],
        ],
    ];

    public function run(): void
    {
        if (config('ai.provider') !== 'mock') {
            throw new RuntimeException(
                'DemoSeeder only runs with the mock AI provider (AI_PROVIDER=mock). '
                .'Demo data must be reproducible offline and must never trigger a real provider call. '
                .'Current provider: '.config('ai.provider').'.'
            );
        }

        self::wipe();

        $user = User::create([
            'name' => 'Demo User',
            'email' => self::DEMO_EMAIL,
            'email_verified_at' => now(),
            'password' => Hash::make(self::DEMO_PASSWORD),
        ]);

        $organization = OrganizationContext::createFor($user, self::DEMO_ORG_NAME, 'owner');
        // createFor() derives the slug from the name; pin the exact
        // slug this seeder (and the UI label) keys on.
        $organization->update(['slug' => self::DEMO_ORG_SLUG]);

        $rag = app(RagService::class);
        $provider = app(AiProvider::class);
        $usage = app(AiUsageService::class);

        foreach (self::DOCUMENTS as $index => $spec) {
            $when = now()->subDays(self::CONVERSATIONS[$index]['days_ago'])->setTime(10, 0);
            $this->seedDocument($organization, $user, $spec, $when);
        }

        foreach (self::CONVERSATIONS as $spec) {
            $when = now()->subDays($spec['days_ago'])->setTime(10, 30);
            $this->seedConversation($organization, $user, $spec, $when, $rag, $provider, $usage);
        }

        $this->info('Demo data seeded: 1 organization, 1 user, 3 documents, 3 conversations (6 questions).');
        $this->info('Sign in as '.self::DEMO_EMAIL.' / '.self::DEMO_PASSWORD.'.');
    }

    /**
     * Delete all demo data: the demo org (its documents, chunks,
     * conversations, messages, usage rows and memberships go
     * with it via FK cascades), the stored demo files, and the
     * demo user — but only when the user has no other
     * organizations left, so a hand-modified demo account is
     * never destroyed with it.
     */
    public static function wipe(): void
    {
        $organization = Organization::where('slug', self::DEMO_ORG_SLUG)->first();

        if ($organization) {
            $paths = $organization->documents()->pluck('storage_path')->all();
            $organization->delete();

            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }
        }

        $user = User::where('email', self::DEMO_EMAIL)->first();

        if ($user && $user->organizations()->count() === 0) {
            $user->delete();
        }
    }

    /**
     * Write one synthetic document to the local disk and run it
     * through the real processing job, exactly as an upload
     * would. The document must end up `ready` — a failed demo
     * document is a seeding bug, not demo data.
     */
    protected function seedDocument(Organization $organization, User $user, array $spec, Carbon $when): void
    {
        $body = trim($spec['body'])."\n";
        $storagePath = "documents/{$organization->id}/".Str::uuid()->toString().'.md';

        Storage::disk('local')->put($storagePath, $body);

        $document = Document::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'title' => $spec['title'],
            'original_filename' => $spec['filename'],
            'storage_path' => $storagePath,
            'mime_type' => 'text/markdown',
            'size_bytes' => strlen($body),
            'content_hash' => hash('sha256', $body),
            'status' => 'pending',
        ]);

        // dispatchSync runs the job in-process (no queue worker
        // needed while seeding) — verify → extract → chunk →
        // embed → ready, plus the embedding usage row.
        ProcessDocument::dispatchSync($document);

        $document->refresh();

        if ($document->status !== 'ready') {
            throw new RuntimeException(
                "Demo document '{$spec['title']}' did not reach ready (status: {$document->status}, reason: {$document->failure_reason})."
            );
        }

        // Place the document, its chunks, and its embedding usage
        // row on the demo day (see the class docblock).
        DB::table('documents')->where('id', $document->id)->update([
            'created_at' => $when, 'updated_at' => $when,
        ]);
        DB::table('document_chunks')->where('document_id', $document->id)->update([
            'created_at' => $when, 'updated_at' => $when,
        ]);

        $embeddingRow = AiUsage::where('organization_id', $organization->id)
            ->where('request_type', 'embedding')
            ->latest('id')
            ->first();

        if ($embeddingRow) {
            DB::table('ai_usage')->where('id', $embeddingRow->id)->update([
                'created_at' => $when, 'updated_at' => $when,
            ]);
        }
    }

    /**
     * One demo conversation: each question is answered by the
     * real RagService and persisted exactly like the ask
     * endpoint persists it (user message, assistant message with
     * sources in metadata, auto-title, one `chat` usage row).
     * A question the RAG cannot ground is a seeding bug — the
     * demo must never show a don't-know as its showcase answer.
     */
    protected function seedConversation(
        Organization $organization,
        User $user,
        array $spec,
        Carbon $when,
        RagService $rag,
        AiProvider $provider,
        AiUsageService $usage,
    ): void {
        $conversation = Conversation::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'title' => $spec['title'],
        ]);

        $askedAt = $when;

        foreach ($spec['questions'] as $item) {
            $question = $item['text'];
            $answer = $rag->answer($organization, $question);

            if (! $answer->answeredFromContext) {
                throw new RuntimeException(
                    "Demo question could not be grounded, so it was not seeded: '{$question}'."
                );
            }

            // The showcase answer must cite the document the
            // question is about — the mock is word-overlap, and
            // a top source from another document would make the
            // demo show a wrong answer with a straight face.
            $topSource = $answer->sources[0] ?? null;

            if ($topSource === null || $topSource->documentTitle !== $item['document']) {
                throw new RuntimeException(
                    "Demo question grounded on the wrong document, so it was not seeded: '{$question}' "
                    .'(top source: '.($topSource?->documentTitle ?? 'none').", expected: {$item['document']})."
                );
            }

            DB::transaction(function () use (
                $conversation, $user, $organization, $question, $answer, $provider, $usage, $askedAt
            ) {
                // created_at/updated_at are not fillable, so the
                // timestamps are placed with the query builder
                // after the rows exist.
                $userMessage = $conversation->messages()->create([
                    'role' => 'user',
                    'content' => $question,
                ]);

                $answeredAt = $askedAt->copy()->addMinutes(1);

                $assistantMessage = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $answer->answer,
                    'metadata' => ['sources' => $this->sourcesArray($answer->sources)],
                ]);

                DB::table('messages')->where('id', $userMessage->id)->update([
                    'created_at' => $askedAt, 'updated_at' => $askedAt,
                ]);
                DB::table('messages')->where('id', $assistantMessage->id)->update([
                    'created_at' => $answeredAt, 'updated_at' => $answeredAt,
                ]);

                // Same inputs the ask endpoint passes: reported
                // counts when the provider has any (the mock
                // reports none, so the row is estimated), question
                // + context as input, answer as output.
                $row = $usage->record(
                    $organization,
                    $user,
                    $provider->name(),
                    $provider->chatModel(),
                    'chat',
                    $provider->lastUsage(),
                    $answer->contextChars + mb_strlen($question),
                    mb_strlen($answer->answer),
                );

                DB::table('ai_usage')->where('id', $row->id)->update([
                    'created_at' => $answeredAt, 'updated_at' => $answeredAt,
                ]);
            });

            $askedAt = $askedAt->copy()->addMinutes(4);
        }

        DB::table('conversations')->where('id', $conversation->id)->update([
            'created_at' => $when, 'updated_at' => $askedAt,
        ]);
    }

    /**
     * The ask endpoint's source shape (ConversationsController::
     * sourcesArray), so a seeded assistant message is
     * indistinguishable from a real one.
     *
     * @param  RagSource[]  $sources
     */
    protected function sourcesArray(array $sources): array
    {
        return array_map(fn (RagSource $source) => [
            'document_id' => $source->documentId,
            'document_title' => $source->documentTitle,
            'chunk_index' => $source->chunkIndex,
            'chunk_id' => $source->chunkId,
            'score' => $source->score,
            'page' => $source->page,
            'section' => $source->section,
        ], $sources);
    }

    /** Guarded info() — $this->command is null in tests. */
    protected function info(string $message): void
    {
        if ($this->command) {
            $this->command->info($message);
        }
    }
}
