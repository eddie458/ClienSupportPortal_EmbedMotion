<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PortalOptions
{
    public const STATUSES = [
        'submitted', 'under_review', 'planned', 'in_progress', 'awaiting_client', 'testing',
        'resolved', 'closed', 'reopened', 'rejected', 'duplicate',
    ];

    public const PRIORITIES = ['critical', 'high', 'medium', 'low'];
    public const TYPES = ['problem', 'question', 'change'];
    public const CLOSED = ['closed', 'rejected', 'duplicate', 'resolved'];
    public const UPLOAD_TYPES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'log' => ['text/plain'],
    ];

    public static function uploads(): array
    {
        $settings = DB::table('settings')->whereIn('key', ['upload_max_files', 'upload_max_kb'])->pluck('value', 'key');
        $perFile = (int) ini_parse_quantity(ini_get('upload_max_filesize'));
        $post = (int) ini_parse_quantity(ini_get('post_max_size'));
        $maxFiles = max(1, min(
            (int) ($settings['upload_max_files'] ?? config('portal.upload_max_files')),
            (int) ini_get('max_file_uploads')
        ));
        $maxKb = max(1, (int) ($settings['upload_max_kb'] ?? config('portal.upload_max_kb')));
        if ($perFile > 0) {
            $maxKb = min($maxKb, max(1, intdiv($perFile, 1024)));
        }
        if ($post > 0) {
            $maxKb = min($maxKb, max(1, intdiv(max(0, $post - 65536), $maxFiles * 1024)));
        }

        return ['max_files' => $maxFiles, 'max_kb' => $maxKb, 'extensions' => array_keys(self::UPLOAD_TYPES)];
    }
}
