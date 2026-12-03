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
     */
    public function test_guests_are_redirected_to_login_from_shell_routes(): void
    {
        foreach (['/dashboard', '/knowledge-base', '/documents', '/conversations', '/usage', '/settings'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    /**
     * Authenticated (verified) users can open every shell route.
     */
    public function test_authenticated_users_can_open_every_shell_route(): void
    {
        $user = User::factory()->create();

        foreach (['/dashboard', '/knowledge-base', '/documents', '/conversations', '/usage', '/settings'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }
}
