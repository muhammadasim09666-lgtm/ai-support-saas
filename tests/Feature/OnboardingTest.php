<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 38 — first-run onboarding. The DashboardController derives an
 * `onboarding` stage from real data; the GettingStarted checklist
 * renders for the organization/upload/processing stages and nothing
 * once a document is ready (stages ask/done), so a set-up user is
 * never nagged. The organization stage is defensive only — the
 * EnsureOrganization middleware auto-creates a personal
 * organization, so a live user always has one.
 */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_user_sees_upload_stage_with_their_personal_organization(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('onboarding.stage', 'upload')
                ->where('onboarding.organization_name', $org->name)
                ->where('onboarding.documents_count', 0)
                ->where('onboarding.processing_count', 0)
                ->where('onboarding.ready_count', 0)
                ->where('onboarding.failed_count', 0)
                ->where('onboarding.conversations_count', 0)
            );
    }

    public function test_user_with_a_pending_document_sees_processing_stage(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'processing')
                ->where('onboarding.documents_count', 1)
                ->where('onboarding.processing_count', 1)
                ->where('onboarding.ready_count', 0)
            );
    }

    public function test_user_with_only_a_failed_document_sees_upload_stage_with_the_failure_counted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'failed',
            'failure_reason' => 'Extraction failed.',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'upload')
                ->where('onboarding.documents_count', 1)
                ->where('onboarding.processing_count', 0)
                ->where('onboarding.ready_count', 0)
                ->where('onboarding.failed_count', 1)
            );
    }

    public function test_user_with_a_ready_document_and_no_conversation_sees_ask_stage(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'ask')
                ->where('onboarding.ready_count', 1)
                ->where('onboarding.conversations_count', 0)
            );
    }

    public function test_user_with_a_ready_document_and_a_conversation_sees_done_stage(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);
        Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'done')
                ->where('onboarding.ready_count', 1)
                ->where('onboarding.conversations_count', 1)
            );
    }

    public function test_onboarding_counts_follow_the_current_organization_for_a_dual_member(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $orgA = $user->fresh()->organizations->firstOrFail();
        $orgB = OrganizationContext::createFor($user, 'Second Org', 'owner');

        Document::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);

        // Current org is A (first org): B's ready document must not
        // leak into A's onboarding state.
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'upload')
                ->where('onboarding.organization_name', $orgA->name)
                ->where('onboarding.ready_count', 0)
            );

        // Switch to B: the ready document now counts.
        $this->actingAs($user)
            ->withSession([OrganizationContext::SESSION_KEY => $orgB->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.stage', 'ask')
                ->where('onboarding.organization_name', 'Second Org')
                ->where('onboarding.ready_count', 1)
            );
    }
}
