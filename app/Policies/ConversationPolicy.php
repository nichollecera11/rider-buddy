<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin() || $conversation->hasParticipant((int) $user->id);
    }

    public function sendMessage(User $user, Conversation $conversation): bool
    {
        return $conversation->hasParticipant((int) $user->id) && !$conversation->isLocked();
    }

    public function markRead(User $user, Conversation $conversation): bool
    {
        return $conversation->hasParticipant((int) $user->id);
    }
}