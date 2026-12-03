<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Day 7 — tenant isolation. The critical rule: User A must never be
 * able to read Organization B's private data, through the UI, the
 * switcher, or a scoped query.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name, string $role = 'owner'): Organization
    {
        return OrganizationContext::createFor($user, $name, $role);
    }

    public function test_registration_creates_a_personal_organization_owned_by_the_new_user(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertCount(1, $user->organizations);
        $this->assertSame("Test's Organization", $user->organizations->first()->name);
        $this->assertSame('owner', $user->organizations->first()->pivot->role);
        $response->assertSessionHas('current_organization_id', $user->organizations->first()->id);
    }

    public function test_new_user_gets_a_personal_organization_on_first_authenticated_visit(): void
    {
        $user = User::factory()->create(['name' => 'Dana Example']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $this->assertCount(1, $user->fresh()->organizations);
        $this->assertSame("Dana's Organization", $user->fresh()->organizations->first()->name);
        $this->assertSame('owner', $user->fresh()->organizations->first()->pivot->role);
        $response->assertSessionHas('current_organization_id', $user->fresh()->organizations->first()->id);
    }

    public function test_user_cannot_view_another_organizations_page(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        $this->actingAs($a)
            ->get(route('organizations.show', $orgB))
            ->assertForbidden();

        $this->actingAs($a)
            ->get(route('organizations.show', $orgA))
            ->assertOk();
    }

    public function test_user_cannot_switch_to_another_organization(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA1 = $this->makeOrg($a, 'Org A1');
        $orgA2 = $this->makeOrg($a, 'Org A2');
        $orgB = $this->makeOrg($b, 'Org B');

        // Non-member switch is forbidden and leaves the current org alone.
        $response = $this->actingAs($a)
            ->post(route('organizations.switch', $orgB));
        $response->assertForbidden();
        $response->assertSessionHas('current_organization_id', $orgA1->id);

        // Switching to an org the user belongs to works.
        $response = $this->actingAs($a)
            ->post(route('organizations.switch', $orgA2));
        $response->assertRedirect();
        $response->assertSessionHas('current_organization_id', $orgA2->id);
    }

    public function test_scoped_queries_and_dashboard_props_never_leak_other_org_records(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        foreach (['A doc 1', 'A doc 2'] as $title) {
            Document::create([
                'organization_id' => $orgA->id,
                'user_id' => $a->id,
                'title' => $title,
                'original_filename' => 'doc.pdf',
                'storage_path' => 'documents/doc.pdf',
            ]);
        }
        Document::create([
            'organization_id' => $orgB->id,
            'user_id' => $b->id,
            'title' => 'B doc',
            'original_filename' => 'doc.pdf',
            'storage_path' => 'documents/doc.pdf',
        ]);

        Conversation::create(['organization_id' => $orgA->id, 'user_id' => $a->id, 'title' => 'A chat']);
        Conversation::create(['organization_id' => $orgB->id, 'user_id' => $b->id, 'title' => 'B chat']);

        foreach ([0.50, 1.25] as $cost) {
            AiUsage::create([
                'organization_id' => $orgA->id,
                'user_id' => $a->id,
                'provider' => 'test',
                'model' => 'test',
                'request_type' => 'chat',
                'input_tokens' => 10,
                'output_tokens' => 5,
                'total_tokens' => 15,
                'estimated_cost' => $cost,
            ]);
        }
        AiUsage::create([
            'organization_id' => $orgB->id,
            'user_id' => $b->id,
            'provider' => 'test',
            'model' => 'test',
            'request_type' => 'chat',
            'input_tokens' => 100,
            'output_tokens' => 100,
            'total_tokens' => 200,
            'estimated_cost' => 9.99,
        ]);

        // Scoped queries see only Org A's records.
        $this->assertSame(['A doc 1', 'A doc 2'], Document::forOrganization($orgA)->orderBy('id')->pluck('title')->all());
        $this->assertSame(['A chat'], Conversation::forOrganization($orgA)->pluck('title')->all());
        $this->assertSame(2, AiUsage::forOrganization($orgA)->count());
        $this->assertSame(1, AiUsage::forOrganization($orgB)->count());

        // The dashboard shows only Org A's numbers and conversations.
        $this->actingAs($a)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('stats.documents_count', 2)
                ->where('stats.conversations_count', 1)
                ->where('stats.ai_requests_count', 2)
                ->where('stats.estimated_cost', 1.75)
                ->has('recent_conversations', 1)
                ->where('recent_conversations.0.title', 'A chat')
            );
    }

    public function test_organization_policy_allows_members_to_view_but_restricts_update_and_delete(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $org = $this->makeOrg($owner, 'Policy Org');

        $org->users()->attach($admin->id, ['role' => 'admin']);
        $org->users()->attach($member->id, ['role' => 'member']);

        $this->assertTrue($owner->can('view', $org));
        $this->assertTrue($admin->can('view', $org));
        $this->assertTrue($member->can('view', $org));
        $this->assertFalse($outsider->can('view', $org));

        $this->assertTrue($owner->can('update', $org));
        $this->assertTrue($admin->can('update', $org));
        $this->assertFalse($member->can('update', $org));

        $this->assertTrue($owner->can('delete', $org));
        $this->assertFalse($admin->can('delete', $org));
        $this->assertFalse($member->can('delete', $org));
    }

    public function test_user_helpers_report_membership_and_role(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $org = $this->makeOrg($user, 'Helper Org', 'admin');

        $this->assertTrue($user->belongsToOrganization($org));
        $this->assertTrue($user->belongsToOrganization($org->id));
        $this->assertFalse($other->belongsToOrganization($org));
        $this->assertSame('admin', $user->roleIn($org));
        $this->assertNull($other->roleIn($org));
    }

    public function test_user_can_create_an_organization_and_it_becomes_current(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('organizations.store'), [
            'name' => 'New Org',
        ]);

        $response->assertRedirect(route('dashboard'));

        $org = Organization::where('slug', 'new-org')->firstOrFail();
        $this->assertSame('owner', $user->fresh()->roleIn($org));
        $response->assertSessionHas('current_organization_id', $org->id);
    }

    public function test_organization_creation_requires_a_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('organizations.store'), ['name' => ''])
            ->assertSessionHasErrors('name');
    }

    /**
     * Day 25 — the organizations index props: the user's own orgs
     * with their roles, and which one is current. Another tenant's
     * organizations must never appear.
     */
    public function test_organization_index_lists_the_users_organizations_with_roles_and_current_flag(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $org1 = $this->makeOrg($user, 'Org One');
        $org2 = $this->makeOrg($user, 'Org Two');
        $this->makeOrg($other, 'Not Mine');

        $this->actingAs($user)
            ->get(route('organizations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Index')
                ->has('organizations', 2)
                ->where('organizations.0.id', $org1->id)
                ->where('organizations.0.name', 'Org One')
                ->where('organizations.0.slug', 'org-one')
                ->where('organizations.0.role', 'owner')
                ->where('organizations.1.id', $org2->id)
                ->where('current_organization_id', $org1->id)
            );
    }

    /**
     * Day 25 — the organization show page carries the member list
     * (with roles) and the viewer's own role.
     */
    public function test_organization_show_lists_members_and_the_viewers_role(): void
    {
        $owner = User::factory()->create(['name' => 'Olivia Owner']);
        $member = User::factory()->create(['name' => 'Mia Member']);
        $org = $this->makeOrg($owner, 'Show Org');
        $org->users()->attach($member->id, ['role' => 'member']);

        $this->actingAs($owner)
            ->get(route('organizations.show', $org))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Show')
                ->where('organization.name', 'Show Org')
                ->where('organization.role', 'owner')
                ->has('organization.members', 2)
                ->where('organization.members.0.name', 'Olivia Owner')
                ->where('organization.members.0.role', 'owner')
                ->where('organization.members.1.name', 'Mia Member')
                ->where('organization.members.1.role', 'member')
            );
    }

    /**
     * Day 25 — two organizations with the same name must not
     * collide on the unique slug: acme, acme-2, acme-3, ...
     */
    public function test_creating_two_organizations_with_the_same_name_gets_unique_slugs(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('organizations.store'), ['name' => 'Acme'])->assertRedirect();
        $this->actingAs($user)->post(route('organizations.store'), ['name' => 'Acme'])->assertRedirect();
        $this->actingAs($user)->post(route('organizations.store'), ['name' => 'Acme'])->assertRedirect();

        $this->assertSame(
            ['acme', 'acme-2', 'acme-3'],
            Organization::where('name', 'Acme')->orderBy('id')->pluck('slug')->all()
        );
    }

    /** Day 25 — the 255-character name cap is enforced on create. */
    public function test_organization_creation_rejects_a_name_over_255_characters(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('organizations.store'), ['name' => str_repeat('a', 256)])
            ->assertSessionHasErrors('name');

        // The one row is the personal organization the
        // EnsureOrganization middleware created on the request
        // itself — the 256-character name created nothing.
        $this->assertDatabaseCount('organizations', 1);
        $this->assertDatabaseMissing('organizations', ['name' => str_repeat('a', 256)]);
    }

    /** Day 25 — guests cannot create organizations. */
    public function test_guests_cannot_create_organizations(): void
    {
        $this->post(route('organizations.store'), ['name' => 'Nope'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('organizations', 0);
    }

    /** Day 25 — switching to an organization id that does not exist is a 404. */
    public function test_switching_to_a_missing_organization_is_a_404(): void
    {
        $user = User::factory()->create();
        $this->makeOrg($user, 'Only Org');

        $this->actingAs($user)
            ->post(route('organizations.switch', 999999))
            ->assertNotFound();
    }

    /**
     * Day 25 — a stale or forged session value (an organization the
     * user does not belong to) falls back to the user's first
     * organization instead of leaking another tenant's data.
     */
    public function test_a_stale_session_organization_falls_back_to_the_users_first_organization(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        Document::create([
            'organization_id' => $orgA->id,
            'user_id' => $a->id,
            'title' => 'A doc',
            'original_filename' => 'doc.pdf',
            'storage_path' => 'documents/doc.pdf',
        ]);

        $response = $this
            ->withSession([OrganizationContext::SESSION_KEY => $orgB->id])
            ->actingAs($a)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertSessionHas('current_organization_id', $orgA->id);
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.documents_count', 1)
        );
    }
}
