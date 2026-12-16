<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use App\Services\ProjectAccess;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return ProjectAccess::canView($user, $ticket->project_id);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return $user->isInternal() && $this->view($user, $ticket);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return ProjectAccess::canManage($user, $ticket->project_id);
    }

    public function prioritize(User $user, Ticket $ticket): bool
    {
        return $this->assign($user, $ticket)
            || ($this->update($user, $ticket) && $ticket->project->developer_priority);
    }
}
