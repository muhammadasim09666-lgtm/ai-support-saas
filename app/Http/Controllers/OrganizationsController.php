<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Minimal organization surface (Day 7): list, create, view, switch.
 * No member management or deletion UI yet — that is Day 8.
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
