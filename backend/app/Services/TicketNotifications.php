<?php

namespace App\Services;

use App\Jobs\SendPortalMail;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketNotifications
{
    public static function publish(Ticket $ticket, User $actor, string $event): void
    {
        $members = $ticket->project->members()->where('users.is_active', true)->get();
        $admins = User::where('is_active', true)->where('account_type', 'internal')->where('internal_role', 'administrator')->get();
        $recipients = $members->merge($admins)
            ->filter(fn (User $user) => ProjectAccess::canView($user, $ticket->project_id));

        foreach ($recipients as $recipient) {
            $internal = $recipient->isInternal();
            $self = $recipient->id === $actor->id;
            $reporter = $recipient->id === $ticket->reporter_id;
            $notify = match ($event) {
                'created', 'reopened', 'closed' => $self || ($internal && $event !== 'closed') || $reporter,
                'internal_note' => $internal && ! $self,
                'assignment' => $recipient->id === $ticket->assigned_to_user_id,
                'public_reply' => ! $self && ($actor->isInternal() ? $reporter : $internal),
                'awaiting_client', 'resolved' => ! $self && ($internal || $reporter),
                default => ! $self && $reporter,
            };

            if ($notify) {
                DB::table('notifications')->insert([
                    'user_id' => $recipient->id, 'ticket_id' => $ticket->id, 'event' => $event, 'created_at' => now(),
                ]);
                SendPortalMail::dispatch($recipient->id, $event, $ticket->id);
            }
        }
    }
}
