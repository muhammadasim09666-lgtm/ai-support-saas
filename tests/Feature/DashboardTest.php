<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    /**
     * Day 7: the dashboard renders the Dashboard page with real stats
     * scoped to the user's current organization — zero for a fresh
     * personal organization (the middleware creates one on first
     * visit). Scoped non-zero counts are covered by TenantIsolationTest.
     */
    public function test_authenticated_users_see_the_dashboard_with_zero_stats(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('stats.documents_count', 0)
                ->where('stats.conversations_count', 0)
                ->where('stats.ai_requests_count', 0)
                // Note: JSON round-trips the controller's 0.00 as 0; the
                // "$0.00" display formatting is done client-side with
                // toFixed(2) in the Dashboard page.
                ->where('stats.estimated_cost', 0)
                ->where('recent_conversations', [])
            );
    }

    /**
     * Day 25 — recent conversations are capped at five, newest
     * first. A sixth (older) conversation must not appear.
     */
    public function test_recent_conversations_are_capped_at_five_newest_first(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $org = $user->fresh()->organizations->firstOrFail();

        foreach (range(1, 6) as $i) {
            // Factory create (forceFill) respects the explicit
            // timestamps; plain ::create would not, because
            // created_at is not in $fillable and Eloquent would
            // stamp all six rows with the same second.
            Conversation::factory()->create([
                'organization_id' => $org->id,
                'user_id' => $user->id,
                'title' => "Chat {$i}",
                'created_at' => now()->subMinutes(6 - $i),
                'updated_at' => now()->subMinutes(6 - $i),
            ]);
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.conversations_count', 6)
                ->has('recent_conversations', 5)
                ->where('recent_conversations.0.title', 'Chat 6')
                ->where('recent_conversations.4.title', 'Chat 2')
            );
    }
}
