<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

/**
 * Organization authorization (Day 7). Membership is the gate: every
 * check reads the user's role on the organization_user pivot.
 *
 * - view: any member (owner/admin/member)
 * - update: admin or owner
 * - delete: owner only
 */
class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function update(User $user, Organization $organization): bool
    {
        return in_array($user->roleIn($organization), ['owner', 'admin'], true);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->roleIn($organization) === 'owner';
    }
}
