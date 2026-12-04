<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Str;

/**
 * Organization context: which organization the current user is working
 * in (Day 7).
 *
 * The current organization id lives in the session under
 * OrganizationContext::SESSION_KEY. It is only ever a membership the
 * user actually has — the id is validated against the user's
 * organizations on every resolve, so a stale or forged session value
 * falls back to the user's first organization instead of leaking
 * another tenant's data.
 *
 * Creating an organization never happens implicitly from a client
 * supplied organization_id; the only automatic creation is a personal
 * organization for a user who has none (registration, or the
 * EnsureOrganization middleware fallback). Both paths go through
 * createPersonalFor(), so a user is never double-created.
 */
class OrganizationContext
{
    public const SESSION_KEY = 'current_organization_id';

    /**
     * Create an organization and attach $user with the given role.
     * The creator is recorded as organizations.user_id.
     */
    public static function createFor(User $user, string $name, string $role = 'owner'): Organization
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => self::uniqueSlug($name),
            'user_id' => $user->id,
        ]);

        $organization->users()->attach($user->id, ['role' => $role]);

        return $organization;
    }

    /** Create the personal organization a new user starts with. */
    public static function createPersonalFor(User $user): Organization
    {
        $firstName = strtok($user->name, ' ') ?: $user->name;

        return self::createFor($user, "{$firstName}'s Organization", 'owner');
    }

    /** Unique slug for an organization name (acme, acme-2, acme-3, ...). */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organization';
        $slug = $base;
        $suffix = 2;

        while (Organization::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /**
     * Resolve the user's current organization without creating anything.
     * Session value first (validated as a real membership), otherwise the
     * user's first organization. Null when the user has no organizations.
     */
    public static function currentOrganization(User $user): ?Organization
    {
        $id = session(self::SESSION_KEY);

        if ($id) {
            $organization = $user->organizations()
                ->where('organizations.id', $id)
                ->first();

            if ($organization) {
                return $organization;
            }
        }

        return $user->organizations()->orderBy('organizations.id')->first();
    }

    /**
     * Guarantee the user has an organization and a valid current one in
     * the session. Creates a personal organization only when the user
     * has none at all.
     */
    public static function ensureFor(User $user): Organization
    {
        $organization = self::currentOrganization($user);

        if (! $organization) {
            $organization = self::createPersonalFor($user);
        }

        session([self::SESSION_KEY => $organization->id]);

        return $organization;
    }

    public static function setCurrent(Organization $organization): void
    {
        session([self::SESSION_KEY => $organization->id]);
    }

    /**
     * Day 8 — membership validation for a client-supplied organization.
     *
     * Resolve an organization id (or instance) to an Organization, but
     * ONLY when $user is a member of it. A missing organization 404s
     * (findOrFail); an existing one the user does not belong to aborts
     * with 403 — the caller never gets to use another tenant's id.
     * Never trust an organization_id from the client without this check.
     */
    public static function resolveForUser(User $user, Organization|int $organization): Organization
    {
        $resolved = $organization instanceof Organization
            ? $organization
            : Organization::findOrFail($organization);

        if (! $user->belongsToOrganization($resolved)) {
            abort(403);
        }

        return $resolved;
    }

    /**
     * The current-organization shape shared with every Inertia page.
     * Null for guests or users with no organization yet. Read-only
     * resolution only — never creates an organization.
     */
    public static function sharedProps(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        $organization = self::currentOrganization($user);

        if (! $organization) {
            return null;
        }

        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'role' => $user->roleIn($organization),
            // Day 50 — the demo org's content is synthetic sample
            // data; the layout shows a "Demo data" banner when
            // this is true. Keyed on the seeder's slug, so a real
            // organization can never be labelled demo.
            'is_demo' => $organization->slug === DemoSeeder::DEMO_ORG_SLUG,
        ];
    }
}
