<?php

return [
    'admin_key' => env('ARENA_ADMIN_KEY', ''),
    'storage_disk' => env('ARENA_STORAGE_DISK', 'local'),
    'max_project_bytes' => 12 * 1024 * 1024,
    'default_minutes' => 30,
];
