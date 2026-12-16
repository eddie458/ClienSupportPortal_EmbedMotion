<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\BcryptPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class DemoData
{
    public function seed(?string $password): void
    {
        abort_unless(app()->environment('local'), 403);
        Validator::make(['password' => $password], ['password' => ['required', 'string', Password::min(12), new BcryptPassword]])->validate();

        DB::transaction(function () use ($password) {
            $organization = Organization::firstOrCreate(['name' => 'Importex']);
            $projects = [
                Project::firstOrCreate(['identifier' => 'sigaf-demo'], [
                    'name' => 'Importex SIGAF', 'organization_id' => $organization->id, 'prefix' => 'SIGAF', 'color' => 'blue',
                ]),
                Project::firstOrCreate(['identifier' => 'connector-demo'], [
                    'name' => 'CONTPAQi Connector', 'organization_id' => $organization->id, 'prefix' => 'CON', 'color' => 'teal',
                ]),
            ];

            $accounts = [];
            foreach ([
                ['ana.demo', 'Ana García', 'client', 'individual', null, $projects],
                ['equipo.demo', 'Equipo Importex', 'client', 'shared', null, [$projects[0]]],
                ['soporte.demo', 'Lucía Méndez', 'internal', null, 'project_manager', $projects],
                ['dev.demo', 'Diego Salazar', 'internal', null, 'developer', $projects],
                ['admin.demo', 'Sofía Ortega', 'internal', null, 'administrator', []],
            ] as [$username, $name, $type, $mode, $role, $access]) {
                $user = User::firstOrCreate(['username' => $username], [
                    'name' => $name, 'account_type' => $type, 'account_mode' => $mode, 'internal_role' => $role,
                    'email' => $username.'@example.test', 'password' => $password, 'is_active' => true,
                ]);
                $user->organizations()->syncWithoutDetaching([$organization->id]);
                $user->projects()->syncWithoutDetaching(array_map(fn (Project $project) => $project->id, $access));
                $accounts[$username] = $user;
            }

            foreach ([
                [0, 'Error al generar el reporte mensual', 'problem', 'in_progress', 'high', 0],
                [1, 'Consulta sobre la sincronización de facturas', 'question', 'awaiting_client', 'medium', 1],
                [0, 'Agregar filtro por centro de costo', 'change', 'submitted', 'medium', 2],
                [0, 'No puedo descargar el comprobante en PDF', 'problem', 'resolved', 'medium', 3],
                [1, 'La importación de clientes tarda demasiado', 'problem', 'closed', 'low', 5],
            ] as [$index, $title, $type, $status, $priority, $days]) {
                $project = Project::lockForUpdate()->findOrFail($projects[$index]->id);
                if (Ticket::where('project_id', $project->id)->where('title', $title)->exists()) {
                    continue;
                }
                $actor = $accounts['ana.demo'];
                $date = now()->subDays($days);
                $ticket = Ticket::create([
                    'project_id' => $project->id, 'sequence' => $project->next_ticket_number,
                    'ticket_number' => $project->prefix.'-'.str_pad((string) $project->next_ticket_number, 4, '0', STR_PAD_LEFT),
                    'reporter_id' => $actor->id, 'title' => $title, 'description' => $title.'. ¿Podrían ayudarnos a revisar esta solicitud?',
                    'request_type' => $type, 'status' => $status, 'priority' => $priority,
                    'public_activity_at' => $date, 'created_at' => $date->copy()->subDay(), 'updated_at' => $date,
                    'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? $date : null,
                    'closed_at' => $status === 'closed' ? $date : null,
                ]);
                $project->increment('next_ticket_number');
                DB::table('ticket_history')->insert([
                    'ticket_id' => $ticket->id, 'user_id' => $actor->id, 'event' => 'created',
                    'to_status' => 'submitted', 'is_public' => true, 'created_at' => $ticket->created_at,
                ]);
                if ($status !== 'submitted') {
                    DB::table('ticket_history')->insert([
                        'ticket_id' => $ticket->id, 'user_id' => $accounts['dev.demo']->id, 'event' => 'status',
                        'from_status' => 'submitted', 'to_status' => $status, 'is_public' => true, 'created_at' => $date,
                    ]);
                    DB::table('ticket_comments')->insert([
                        'ticket_id' => $ticket->id, 'author_id' => $accounts['dev.demo']->id, 'body' => match ($status) {
                            'awaiting_client' => '¿Podrías decirnos desde cuándo lo observas?',
                            'resolved', 'closed' => 'Aplicamos una solución y verificamos que el proceso funciona correctamente.',
                            default => 'Gracias por el reporte. Ya estamos revisando el problema.',
                        }, 'visibility' => 'public', 'created_at' => $date,
                    ]);
                }
            }
        });
    }
}
