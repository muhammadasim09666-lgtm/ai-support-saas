<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Day 8 — authorization. Policies are keyed on each resource's OWN
 * organization (never the session's current org, never a client
 * supplied organization_id). Unauthorized access must fail at both
 * the Gate/policy level and the HTTP level.
 */
class AuthorizationTest extends TestCase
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
     * Owner + admin + member + outsider for one org, with a document,
     * a conversation, a message and a usage row in it.
     *
     * @return array{org: Organization, owner: User, admin: User, member: User, outsider: User, document: Document, conversation: Conversation, message: Message, usage: AiUsage}
     */
    private function orgWithRoles(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $org = $this->makeOrg($owner, 'Policy Org');

        $this->attach($admin, $org, 'admin');
        $this->attach($member, $org, 'member');

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
        ]);
        $conversation = Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
        ]);
        $message = Message::factory()->create([
            'conversation_id' => $conversation->id,
        ]);
        $usage = AiUsage::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
        ]);

        return compact('org', 'owner', 'admin', 'member', 'outsider', 'document', 'conversation', 'message', 'usage');
    }

    public function test_guests_are_redirected_to_login_from_show_routes(): void
    {
        $doc = Document::factory()->create();
        $conv = Conversation::factory()->create();

        $this->get(route('documents.show', $doc))->assertRedirect(route('login'));
        $this->get(route('conversations.show', $conv))->assertRedirect(route('login'));
    }

    public function test_non_members_get_403_on_show_routes_but_members_get_200(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        $docB = Document::factory()->create(['organization_id' => $orgB->id, 'user_id' => $b->id]);
        $convB = Conversation::factory()->create(['organization_id' => $orgB->id, 'user_id' => $b->id]);
        $docA = Document::factory()->create(['organization_id' => $orgA->id, 'user_id' => $a->id]);
        $convA = Conversation::factory()->create(['organization_id' => $orgA->id, 'user_id' => $a->id]);

        // User A is a stranger to Org B's records.
        $this->actingAs($a)->get(route('documents.show', $docB))->assertForbidden();
        $this->actingAs($a)->get(route('conversations.show', $convB))->assertForbidden();

        // User A can view their own org's records.
        $this->actingAs($a)->get(route('documents.show', $docA))->assertOk();
        $this->actingAs($a)->get(route('conversations.show', $convA))->assertOk();
    }

    public function test_document_and_conversation_policies_follow_the_member_admin_owner_rules(): void
    {
        ['org' => $org, 'owner' => $owner, 'admin' => $admin, 'member' => $member, 'outsider' => $outsider, 'document' => $document, 'conversation' => $conversation] = $this->orgWithRoles();

        foreach ([$document, $conversation] as $resource) {
            // View: any member, never an outsider.
            $this->assertTrue($owner->can('view', $resource));
            $this->assertTrue($admin->can('view', $resource));
            $this->assertTrue($member->can('view', $resource));
            $this->assertFalse($outsider->can('view', $resource));

            // Update/delete: admin or owner only — plain members are denied.
            $this->assertTrue($owner->can('update', $resource));
            $this->assertTrue($admin->can('update', $resource));
            $this->assertFalse($member->can('update', $resource));
            $this->assertFalse($outsider->can('update', $resource));

            $this->assertTrue($owner->can('delete', $resource));
            $this->assertTrue($admin->can('delete', $resource));
            $this->assertFalse($member->can('delete', $resource));
            $this->assertFalse($outsider->can('delete', $resource));
        }

        // Create: member of the target org only.
        $this->assertTrue($member->can('create', [Document::class, $org]));
        $this->assertTrue($member->can('create', [Conversation::class, $org]));
        $this->assertFalse($outsider->can('create', [Document::class, $org]));
        $this->assertFalse($outsider->can('create', [Conversation::class, $org]));

        // viewAny: anyone with at least one org; a user with none has nothing to list.
        $this->assertTrue($member->can('viewAny', Document::class));
        $this->assertFalse(User::factory()->create()->can('viewAny', Document::class));
    }

    public function test_message_policy_delegates_to_the_parent_conversation_and_forbids_updates(): void
    {
        ['org' => $org, 'owner' => $owner, 'admin' => $admin, 'member' => $member, 'outsider' => $outsider, 'conversation' => $conversation, 'message' => $message] = $this->orgWithRoles();

        // View/create: member of the parent conversation's org.
        $this->assertTrue($member->can('view', $message));
        $this->assertTrue($member->can('create', [Message::class, $conversation]));
        $this->assertFalse($outsider->can('view', $message));
        $this->assertFalse($outsider->can('create', [Message::class, $conversation]));

        // Update: denied for everyone — messages are an immutable record.
        $this->assertFalse($member->can('update', $message));
        $this->assertFalse($admin->can('update', $message));
        $this->assertFalse($owner->can('update', $message));

        // Delete: admin or owner only.
        $this->assertTrue($owner->can('delete', $message));
        $this->assertTrue($admin->can('delete', $message));
        $this->assertFalse($member->can('delete', $message));
    }

    public function test_ai_usage_is_read_only_for_everyone_and_view_is_membership_gated(): void
    {
        ['owner' => $owner, 'admin' => $admin, 'member' => $member, 'outsider' => $outsider, 'usage' => $usage] = $this->orgWithRoles();

        $this->assertTrue($member->can('view', $usage));
        $this->assertFalse($outsider->can('view', $usage));

        // System-written audit rows: nobody creates, updates or deletes them.
        foreach ([$owner, $admin, $member] as $user) {
            $this->assertFalse($user->can('create', AiUsage::class));
            $this->assertFalse($user->can('update', $usage));
            $this->assertFalse($user->can('delete', $usage));
        }
    }

    public function test_membership_helper_rejects_a_forged_organization_id(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $orgA = $this->makeOrg($a, 'Org A');
        $orgB = $this->makeOrg($b, 'Org B');

        // Own org resolves fine.
        $this->assertSame($orgA->id, OrganizationContext::resolveForUser($a, $orgA->id)->id);
        $this->assertSame($orgA->id, OrganizationContext::resolveForUser($a, $orgA)->id);

        // Another org's id aborts 403 — the caller never gets to use it.
        try {
            OrganizationContext::resolveForUser($a, $orgB->id);
            $this->fail('Expected a 403 for another organization\'s id.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // A missing organization 404s instead of silently resolving.
        $this->expectException(ModelNotFoundException::class);
        OrganizationContext::resolveForUser($a, $orgA->id + $orgB->id + 999);
    }

    public function test_policy_checks_the_resources_org_not_the_sessions_current_org(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $orgA = $this->makeOrg($user, 'Org A');
        $orgB = $this->makeOrg($other, 'Org B');
        $this->attach($user, $orgB, 'member');

        $docB = Document::factory()->create(['organization_id' => $orgB->id, 'user_id' => $other->id]);

        // The middleware sets the session's current org to the user's
        // first org (Org A), yet the user may still view Org B's
        // document — the policy checks the resource's org.
        $this->actingAs($user)
            ->get(route('documents.show', $docB))
            ->assertOk()
            ->assertSessionHas('current_organization_id', $orgA->id);
    }
}
