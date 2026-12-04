<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Minimal organization surface (Day 7): list, create, view, switch.
 * Day 43 adds rename (owner/admin) and member role changes.
 * No invitations: the mailer is 'log' with no real mailbox
 * configured, so an invite email would never reach a person.
 */
class OrganizationsController extends Controller
{
    /** List the user's organizations, with the current one flagged. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $current = OrganizationContext::currentOrganization($user);

        return Inertia::render('Organizations/Index', [
            'organizations' => $user->organizations()
                ->orderBy('organizations.id')
                ->get(['organizations.id', 'organizations.name', 'organizations.slug'])
                ->map(fn (Organization $organization) => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                    'role' => $organization->pivot->role,
                ]),
            'current_organization_id' => $current?->id,
        ]);
    }

    /** Create an organization; the creator becomes its owner and it becomes current. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            // Day 23 — plain language: name the field and the fix.
            'name.required' => 'Please give the organization a name.',
            'name.max' => 'Keep the organization name under 255 characters.',
        ]);

        $organization = OrganizationContext::createFor(
            $request->user(),
            $validated['name'],
            'owner',
        );

        OrganizationContext::setCurrent($organization);

        return redirect()->route('dashboard');
    }

    /** Show one organization. Non-members get 403 via the policy. */
    public function show(Request $request, Organization $organization): Response
    {
        Gate::authorize('view', $organization);

        $organization->load(['users' => fn ($query) => $query->orderBy('users.id')]);

        return Inertia::render('Organizations/Show', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'role' => $request->user()->roleIn($organization),
                'members' => $organization->users->map(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                ]),
            ],
        ]);
    }

    /**
     * Day 43 — rename the organization. Owner/admin only (the
     * `update` policy). The slug is a stable identifier set at
     * creation, so a rename never changes it.
     */
    public function update(Request $request, Organization $organization): RedirectResponse
    {
        Gate::authorize('update', $organization);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            'name.required' => 'Please give the organization a name.',
            'name.max' => 'Keep the organization name under 255 characters.',
        ]);

        $organization->update(['name' => $validated['name']]);

        return redirect()->route('organizations.show', $organization)
            ->with('success', 'Organization renamed.');
    }

    /**
     * Day 43 — change a member's role. Owner/admin only (the
     * `update` policy). Only the admin/member roles can be assigned
     * here: the owner role is never granted or removed through this
     * endpoint, and nobody can change their own role (that would
     * let an admin demote themselves and strand the organization).
     * The target must already be a member, or this 404s.
     */
    public function updateMemberRole(Request $request, Organization $organization, User $user): RedirectResponse
    {
        Gate::authorize('update', $organization);

        $member = $organization->users()->findOrFail($user->id);

        $validated = $request->validate([
            'role' => 'required|in:admin,member',
        ], [
            'role.required' => 'Please choose a role.',
            'role.in' => 'Role must be admin or member.',
        ]);

        if ($member->pivot->role === 'owner') {
            return back()->withErrors([
                'role' => 'The organization owner keeps the owner role.',
            ]);
        }

        if ($member->id === $request->user()->id) {
            return back()->withErrors([
                'role' => 'You cannot change your own role.',
            ]);
        }

        $organization->users()->updateExistingPivot($member->id, [
            'role' => $validated['role'],
        ]);

        return redirect()->route('organizations.show', $organization)
            ->with('success', "{$member->name} is now {$validated['role']}.");
    }

    /**
     * Switch the session's current organization. Members only — a
     * non-member gets 403 and the current organization is unchanged.
     */
    public function switch(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();

        if (! $user->belongsToOrganization($organization)) {
            abort(403);
        }

        OrganizationContext::setCurrent($organization);

        return redirect()->back();
    }
}
