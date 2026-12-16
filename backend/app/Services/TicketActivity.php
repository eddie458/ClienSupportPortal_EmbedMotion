<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketActivity
{
    public static function record(
        Ticket $ticket,
        User $actor,
        string $event,
        bool $public = false,
        ?string $from = null,
        ?string $to = null,
        ?string $explanation = null,
        array $details = [],
    ): void {
        DB::table('ticket_history')->insert([
            'ticket_id' => $ticket->id, 'user_id' => $actor->id, 'event' => $event,
            'from_status' => $from, 'to_status' => $to, 'explanation' => $explanation,
            'is_public' => $public, 'created_at' => now(), 'details' => json_encode($details),
        ]);

        if ($public) {
            $ticket->public_activity_at = now();
        }
        $ticket->updated_at = now();
        $ticket->save();
    }
}
