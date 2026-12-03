<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Organization;
use App\Models\User;

/**
 * Conversation authorization (Day 8).
 *
 * Same rule set as DocumentPolicy — see that class for the reasoning:
 * every check reads the user's role on the organization_user pivot for
 * the CONVERSATION's own organization, never the session's current org
 * and never a client-supplied organization_id.
 *
 * - viewAny: user belongs to at least one organization (the list is
 *   always scoped to the current org, so it can never leak rows)
 * - view: member of the conversation's organization
 * - create: member of the target organization (passed as 2nd argument)
 * - update / delete: admin or owner of the conversation's organization
 */
class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->organizations()->exists();
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $user->belongsToOrganization($conversation->organization_id);
    }

    public function create(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function update(User $user, Conversation $conversation): bool
    {
        return in_array($user->roleIn($conversation->organization_id), ['owner', 'admin'], true);
    }

    public function delete(User $user, Conversation $conversation): bool
    {
        return in_array($user->roleIn($conversation->organization_id), ['owner', 'admin'], true);
    }
}
