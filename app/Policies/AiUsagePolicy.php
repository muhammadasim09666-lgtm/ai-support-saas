<?php

namespace App\Policies;

use App\Models\AiUsage;
use App\Models\User;

/**
 * AI usage authorization (Day 8).
 *
 * Usage rows are system-written audit records (the AiUsageService
 * writes them on Day 21); no user ever creates, edits, or deletes
 * one through the app, so those actions are denied for everyone,
 * including owners. Reading is membership-gated, as everywhere else.
 *
 * - viewAny: user belongs to at least one organization (the usage
 *   dashboard, Day 22, is always scoped to the current org)
 * - view: member of the usage record's organization
 * - create / update / delete: denied for all users
 */
class AiUsagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->organizations()->exists();
    }

    public function view(User $user, AiUsage $usage): bool
    {
        return $user->belongsToOrganization($usage->organization_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AiUsage $usage): bool
    {
        return false;
    }

    public function delete(User $user, AiUsage $usage): bool
    {
        return false;
    }
}
