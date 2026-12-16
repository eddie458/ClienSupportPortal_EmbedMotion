<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TicketView
{
    public static function summary(Ticket $ticket, User $user): array
    {
        $fields = ['id', 'project_id', 'ticket_number', 'title', 'status', 'request_type', 'created_at', 'public_activity_at'];
        if ($user->isInternal()) {
            array_push($fields, 'priority', 'assigned_to_user_id', 'updated_at', 'category_id');
        }

        return $ticket->only($fields) + ['project' => $ticket->project->only(['id', 'name', 'color', 'identifier'])];
    }

    public static function details(Ticket $ticket, User $user): array
    {
        $data = self::summary($ticket, $user) + $ticket->only([
            'description', 'additional_details', 'reporter_display_name', 'resolved_at', 'closed_at',
        ]);

        $data['comments'] = self::comments($ticket, $user);
        $data['history'] = self::history($ticket, $user);
        $data['attachments'] = DB::table('ticket_attachments')->where('ticket_id', $ticket->id)
            ->when(! $user->isInternal(), fn ($rows) => $rows->where('visibility', 'public'))
            ->orderBy('id')->get(['id', 'comment_id', 'original_name', 'mime', 'size', 'created_at', 'visibility']);

        if ($user->isInternal()) {
            $data += $ticket->only([
                'internal_description', 'target_date', 'related_ticket_id', 'resolution_notes',
                'environment', 'module_id', 'version_id',
            ]);
            $data['reporter'] = User::whereKey($ticket->reporter_id)->first(['id', 'name', 'username']);
            $data['tags'] = $ticket->tags()->pluck('name');
            $data['can_assign'] = Gate::forUser($user)->allows('assign', $ticket);
            $data['can_prioritize'] = Gate::forUser($user)->allows('prioritize', $ticket);
            $data['developers'] = $ticket->project->members()->where('account_type', 'internal')
                ->where('internal_role', 'developer')->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']);
            foreach (['categories' => 'ticket_categories', 'modules' => 'project_modules', 'versions' => 'project_versions'] as $key => $table) {
                $data[$key] = DB::table($table)->where('project_id', $ticket->project_id)->orderBy('name')->get(['id', 'name']);
            }
        }

        return $data;
    }

    public static function comments(Ticket $ticket, User $user)
    {
        $comments = DB::table('ticket_comments as c')->join('users as u', 'c.author_id', '=', 'u.id')
            ->where('c.ticket_id', $ticket->id)->orderBy('c.id');

        if (! $user->isInternal()) {
            $comments->where('c.visibility', 'public');
        }
        $fields = ['c.id', 'c.body', 'c.visibility', 'c.author_display_name', 'u.name as author_name', 'c.created_at'];
        if ($user->isInternal()) {
            $fields[] = 'c.author_id';
        }

        return $comments->get($fields);
    }

    public static function history(Ticket $ticket, User $user)
    {
        $rows = DB::table('ticket_history as h')->where('h.ticket_id', $ticket->id)->orderByDesc('h.id');
        if (! $user->isInternal()) {
            return $rows->where('h.is_public', true)
                ->whereIn('h.event', ['created', 'status', 'resolved', 'closed', 'reopened', 'awaiting_client'])
                ->get(['h.id', 'h.event', 'h.from_status', 'h.to_status', 'h.created_at']);
        }

        return $rows->join('users as u', 'h.user_id', '=', 'u.id')->get([
            'h.id', 'h.event', 'h.from_status', 'h.to_status', 'h.created_at', 'h.user_id',
            'u.name as actor', 'h.explanation', 'h.details',
        ]);
    }
}
