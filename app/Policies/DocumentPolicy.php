<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\Organization;
use App\Models\User;

/**
 * Document authorization (Day 8).
 *
 * ONE consistent rule set, shared with ConversationPolicy: every check
 * reads the user's role on the organization_user pivot for the
 * DOCUMENT's own organization — never the session's current org and
 * never a client-supplied organization_id. A user in two orgs may view
 * a document in either one, even when the other org is current.
 *
 * - viewAny: user belongs to at least one organization (the list itself
 *   is always scoped to the current org, so it can never leak rows)
 * - view: member of the document's organization
 * - create: member of the target organization (passed as 2nd argument)
 * - update / delete: admin or owner of the document's organization
 */
class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->organizations()->exists();
    }

    public function view(User $user, Document $document): bool
    {
        return $user->belongsToOrganization($document->organization_id);
    }

    public function create(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function update(User $user, Document $document): bool
    {
        return in_array($user->roleIn($document->organization_id), ['owner', 'admin'], true);
    }

    public function delete(User $user, Document $document): bool
    {
        return in_array($user->roleIn($document->organization_id), ['owner', 'admin'], true);
    }
}
