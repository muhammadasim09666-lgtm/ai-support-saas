<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardShellTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every shell route is protected: guests are sent to login.
     * That includes /knowledge-base — the auth middleware runs
     * before the Day 41 redirect to /documents.
     */
    public function test_guests_are_redirected_to_login_from_shell_routes(): void
    {
        foreach (['/dashboard', '/knowledge-base', '/documents', '/conversations', '/usage', '/settings'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    /**
     * Authenticated (verified) users can open every shell route.
     * /knowledge-base redirects to /documents (Day 41).
     */
    public function test_authenticated_users_can_open_every_shell_route(): void
    {
        $user = User::factory()->create();

        foreach (['/dashboard', '/documents', '/conversations', '/usage', '/settings'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        $this->actingAs($user)->get('/knowledge-base')->assertRedirect(route('documents'));
    }
}
