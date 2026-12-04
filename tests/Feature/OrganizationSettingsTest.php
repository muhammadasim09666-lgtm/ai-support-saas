<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 43 — organization settings. Rename (owner/admin only, slug
 * never changes) and member role changes (owner/admin only, only
 * admin/member assignable, never the owner, never yourself).
 * Invitations are deliberately NOT covered here: the mailer is
 * 'log' with no real mailbox, so an invite would never reach a
 * person — see the Day 43 report.
 */
class OrganizationSettingsTest extends TestCase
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

    /**
     * @return array{org: Organization, owner: User, admin: User, member: User, outsider: User}
     */
    private function orgWithRoles(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $org = $this->makeOrg($owner, 'Acme Support');

        $this->attach($admin, $org, 'admin');
        $this->attach($member, $org, 'member');

        return compact('org', 'owner', 'admin', 'member', 'outsider');
    }

    public function test_owner_can_rename_and_slug_stays_the_same(): void
    {
        $f = $this->orgWithRoles();
        $oldSlug = $f['org']->slug;

        $this->actingAs($f['owner'])
            ->put(route('organizations.update', $f['org']), ['name' => 'Acme Helpdesk'])
            ->assertRedirect(route('organizations.show', $f['org']))
            ->assertSessionHas('success');

        $this->assertSame('Acme Helpdesk', $f['org']->fresh()->name);
        $this->assertSame($oldSlug, $f['org']->fresh()->slug);
    }

    public function test_admin_can_rename(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['admin'])
            ->put(route('organizations.update', $f['org']), ['name' => 'Renamed'])
            ->assertRedirect(route('organizations.show', $f['org']));

        $this->assertSame('Renamed', $f['org']->fresh()->name);
    }

    public function test_member_cannot_rename(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['member'])
            ->put(route('organizations.update', $f['org']), ['name' => 'Hijacked'])
            ->assertForbidden();

        $this->assertSame('Acme Support', $f['org']->fresh()->name);
    }

    public function test_outsider_cannot_rename(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['outsider'])
            ->put(route('organizations.update', $f['org']), ['name' => 'Hijacked'])
            ->assertForbidden();
    }

    public function test_guest_is_redirected_from_rename(): void
    {
        $f = $this->orgWithRoles();

        $this->put(route('organizations.update', $f['org']), ['name' => 'Hijacked'])
            ->assertRedirect(route('login'));
    }

    public function test_rename_validates_the_name(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['owner'])
            ->put(route('organizations.update', $f['org']), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($f['owner'])
            ->put(route('organizations.update', $f['org']), ['name' => str_repeat('a', 256)])
            ->assertSessionHasErrors('name');

        $this->assertSame('Acme Support', $f['org']->fresh()->name);
    }

    public function test_owner_can_promote_a_member_to_admin(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['owner'])
            ->patch(route('organizations.members.update', [$f['org'], $f['member']]), ['role' => 'admin'])
            ->assertRedirect(route('organizations.show', $f['org']))
            ->assertSessionHas('success');

        $this->assertSame('admin', $f['member']->roleIn($f['org']));
    }

    public function test_admin_can_demote_an_admin_to_member(): void
    {
        $f = $this->orgWithRoles();
        $secondAdmin = User::factory()->create();
        $this->attach($secondAdmin, $f['org'], 'admin');

        $this->actingAs($f['admin'])
            ->patch(route('organizations.members.update', [$f['org'], $secondAdmin]), ['role' => 'member'])
            ->assertRedirect(route('organizations.show', $f['org']));

        $this->assertSame('member', $secondAdmin->roleIn($f['org']));
    }

    public function test_member_cannot_change_roles(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['member'])
            ->patch(route('organizations.members.update', [$f['org'], $f['admin']]), ['role' => 'member'])
            ->assertForbidden();

        $this->assertSame('admin', $f['admin']->roleIn($f['org']));
    }

    public function test_outsider_cannot_change_roles(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['outsider'])
            ->patch(route('organizations.members.update', [$f['org'], $f['member']]), ['role' => 'admin'])
            ->assertForbidden();
    }

    public function test_role_change_rejects_invalid_roles(): void
    {
        $f = $this->orgWithRoles();

        // 'owner' is never assignable through this endpoint.
        $this->actingAs($f['owner'])
            ->patch(route('organizations.members.update', [$f['org'], $f['member']]), ['role' => 'owner'])
            ->assertSessionHasErrors('role');

        $this->actingAs($f['owner'])
            ->patch(route('organizations.members.update', [$f['org'], $f['member']]), ['role' => 'superadmin'])
            ->assertSessionHasErrors('role');

        $this->assertSame('member', $f['member']->roleIn($f['org']));
    }

    public function test_owner_role_cannot_be_changed(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['owner'])
            ->patch(route('organizations.members.update', [$f['org'], $f['owner']]), ['role' => 'member'])
            ->assertSessionHasErrors('role');

        $this->assertSame('owner', $f['owner']->roleIn($f['org']));
    }

    public function test_nobody_can_change_their_own_role(): void
    {
        $f = $this->orgWithRoles();
        $secondAdmin = User::factory()->create();
        $this->attach($secondAdmin, $f['org'], 'admin');

        $this->actingAs($secondAdmin)
            ->patch(route('organizations.members.update', [$f['org'], $secondAdmin]), ['role' => 'member'])
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $secondAdmin->roleIn($f['org']));
    }

    public function test_role_change_for_a_non_member_404s(): void
    {
        $f = $this->orgWithRoles();

        $this->actingAs($f['owner'])
            ->patch(route('organizations.members.update', [$f['org'], $f['outsider']]), ['role' => 'admin'])
            ->assertNotFound();
    }

    public function test_member_list_shows_only_this_organizations_members(): void
    {
        $f = $this->orgWithRoles();
        $otherOwner = User::factory()->create();
        $otherOrg = $this->makeOrg($otherOwner, 'Other Org');

        $this->actingAs($f['member'])
            ->get(route('organizations.show', $f['org']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Show')
                ->where('organization.name', 'Acme Support')
                ->has('organization.members', 3)
                ->where('organization.members.0.name', $f['owner']->name)
                ->where('organization.members.1.name', $f['admin']->name)
                ->where('organization.members.2.name', $f['member']->name)
            );

        // The other org's owner is not listed, and the outsider
        // cannot view the org at all.
        $this->actingAs($f['outsider'])
            ->get(route('organizations.show', $f['org']))
            ->assertForbidden();

        $this->assertSame('Other Org', $otherOrg->fresh()->name);
    }
}
