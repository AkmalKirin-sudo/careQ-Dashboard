<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QueueTicket;
use App\Models\User;

class QueueTicketPolicy
{
    /**
     * Voiding (soft deleting) a ticket is an admin-only action.
     */
    public function void(User $user, QueueTicket $queueTicket): bool
    {
        return $user->role === UserRole::Admin;
    }
}
