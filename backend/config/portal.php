<?php

return [
    'upload_max_kb' => (int) env('PORTAL_UPLOAD_MAX_KB', 10240),
    'upload_max_files' => (int) env('PORTAL_UPLOAD_MAX_FILES', 5),
    'uploads_root' => storage_path('app/private'),
    'public_path' => env('PORTAL_PUBLIC_PATH', public_path()),
];
