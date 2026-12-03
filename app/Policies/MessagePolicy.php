<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

/**
 * Message authorization (Day 8).
 *
 * Messages have no organization of their own — they inherit the
 * authorization of their parent conversation's organization. Every
 * check reads the user's role on the organization_user pivot for that
 * organization, never the session's current org.
 *
 * - view: member of the parent conversation's organization
 * - create: member of the parent conversation's organization
 *   (parent passed as 2nd argument)
 * - update: denied for everyone — messages are an immutable record of
 *   what was said; there is no edit flow (Day 18/19 keeps this)
 * - delete: admin or owner of the parent conversation's organization
 */
class MessagePolicy
{
    public function view(User $user, Message $message): bool
    {
        return $user->belongsToOrganization($message->conversation->organization_id);
    }

    public function create(User $user, Conversation $conversation): bool
    {
        return $user->belongsToOrganization($conversation->organization_id);
    }

    public function update(User $user, Message $message): bool
    {
        return false;
    }

    public function delete(User $user, Message $message): bool
    {
        return in_array($user->roleIn($message->conversation->organization_id), ['owner', 'admin'], true);
    }
}
