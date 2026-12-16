<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Audit
{
    public static function record(?int $actor, string $event, array $data = []): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor, 'event' => $event, 'data' => json_encode($data), 'created_at' => now(),
        ]);
    }
}
