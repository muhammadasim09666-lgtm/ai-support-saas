<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 50 — the synthetic demo seeder: one fictional
 * organization whose documents are really processed, whose
 * conversations are really answered, and whose usage rows match
 * the demo ask volume. Re-running must not duplicate anything,
 * and demo:reset must remove every trace.
 *
 * Storage is faked so no demo files leak onto the dev disk;
 * the processing job runs synchronously (QUEUE_CONNECTION=sync
 * in phpunit.xml), so documents reach `ready` inside the test.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_demo_seeder_creates_a_ready_knowledge_base(): void
    {
        $this->seed(DemoSeeder::class);

        $org = Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->firstOrFail();
        $this->assertSame(DemoSeeder::DEMO_ORG_NAME, $org->name);

        $user = User::where('email', DemoSeeder::DEMO_EMAIL)->firstOrFail();
        $this->assertSame('owner', $user->roleIn($org));

        $documents = Document::where('organization_id', $org->id)->get();
        $this->assertCount(3, $documents);

        foreach ($documents as $document) {
            $this->assertSame('ready', $document->status);
            $this->assertGreaterThan(0, $document->chunks()->count());
            $this->assertNotEmpty($document->chunks()->first()->embedding);
            Storage::disk('local')->assertExists($document->storage_path);
        }
    }

    public function test_demo_conversations_have_sourced_answers_and_matching_usage(): void
    {
        $this->seed(DemoSeeder::class);

        $org = Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->firstOrFail();

        $conversations = Conversation::where('organization_id', $org->id)->get();
        $this->assertCount(3, $conversations);

        $assistantMessages = 0;

        foreach ($conversations as $conversation) {
            $spec = collect(DemoSeeder::CONVERSATIONS)->firstWhere('title', $conversation->title);
            $this->assertNotNull($spec, "Demo conversation '{$conversation->title}' is not in the seeder spec.");

            $messages = $conversation->messages()->orderBy('id')->get();
            // 2 questions + 2 answers per conversation.
            $this->assertCount(4, $messages);

            $assistantIndex = 0;

            foreach ($messages->where('role', 'assistant') as $message) {
                $assistantMessages++;
                $sources = $message->metadata['sources'] ?? [];
                $this->assertNotEmpty($sources, 'Demo answers must carry sources.');

                // The showcase answer must cite the document its
                // question is about — a top source from another
                // document would show a wrong answer in the demo.
                $this->assertSame(
                    $spec['questions'][$assistantIndex]['document'],
                    $sources[0]['document_title'],
                    "Top source for '{$spec['questions'][$assistantIndex]['text']}' is the wrong document."
                );
                $assistantIndex++;

                foreach ($sources as $source) {
                    $document = Document::find($source['document_id']);
                    $this->assertNotNull($document);
                    $this->assertSame($org->id, $document->organization_id);
                    $this->assertSame($document->title, $source['document_title']);
                }
            }
        }

        $this->assertSame(6, $assistantMessages);

        // Usage is self-consistent: one `chat` row per assistant
        // message, one `embedding` row per processed document.
        $this->assertSame(6, AiUsage::where('organization_id', $org->id)
            ->where('request_type', 'chat')->count());
        $this->assertSame(3, AiUsage::where('organization_id', $org->id)
            ->where('request_type', 'embedding')->count());
        $this->assertSame(9, AiUsage::where('organization_id', $org->id)->count());
    }

    public function test_demo_usage_is_spread_over_the_past_week(): void
    {
        $this->seed(DemoSeeder::class);

        $org = Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->firstOrFail();

        $dates = AiUsage::where('organization_id', $org->id)
            ->pluck('created_at')
            ->map(fn ($date) => $date->toDateString())
            ->unique()
            ->sort()
            ->values();

        // One document + conversation per demo day: 6, 3, and
        // 1 day ago — three distinct days, none of them today.
        $this->assertCount(3, $dates);
        $this->assertNotContains(now()->toDateString(), $dates->all());
    }

    public function test_demo_org_is_flagged_in_the_shared_props(): void
    {
        $this->seed(DemoSeeder::class);

        $user = User::where('email', DemoSeeder::DEMO_EMAIL)->firstOrFail();
        $props = OrganizationContext::sharedProps($user);

        $this->assertTrue($props['is_demo']);
        $this->assertSame(DemoSeeder::DEMO_ORG_SLUG, $props['slug']);
    }

    public function test_real_org_is_not_flagged_as_demo(): void
    {
        $user = User::factory()->create();
        OrganizationContext::createFor($user, 'Real Company', 'owner');

        $this->assertFalse(OrganizationContext::sharedProps($user)['is_demo']);
    }

    public function test_re_running_the_seeder_does_not_duplicate_demo_data(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $org = Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->firstOrFail();

        $this->assertSame(1, Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->count());
        $this->assertSame(1, User::where('email', DemoSeeder::DEMO_EMAIL)->count());
        $this->assertSame(3, Document::where('organization_id', $org->id)->count());
        $this->assertSame(3, Conversation::where('organization_id', $org->id)->count());
        $this->assertSame(9, AiUsage::where('organization_id', $org->id)->count());
    }

    public function test_demo_reset_removes_all_demo_data_and_files(): void
    {
        $this->seed(DemoSeeder::class);

        $paths = Document::pluck('storage_path')->all();
        $this->assertNotEmpty($paths);

        foreach ($paths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        Artisan::call('demo:reset', ['--force' => true]);

        $this->assertNull(Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->first());
        $this->assertNull(User::where('email', DemoSeeder::DEMO_EMAIL)->first());
        $this->assertSame(0, Document::count());
        $this->assertSame(0, Conversation::count());
        $this->assertSame(0, AiUsage::count());

        foreach ($paths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    public function test_default_seeding_does_not_create_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertNull(Organization::where('slug', DemoSeeder::DEMO_ORG_SLUG)->first());
        $this->assertNull(User::where('email', DemoSeeder::DEMO_EMAIL)->first());
    }
}
