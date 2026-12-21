<?php

return [
    'admin_key' => env('ARENA_ADMIN_KEY', ''),
    'storage_disk' => env('ARENA_STORAGE_DISK', 'local'),
    'max_project_bytes' => 12 * 1024 * 1024,
    'default_minutes' => 30,
    'luau_binary' => env('LUAU_BINARY') ?: 'luau',
    'luau_timeout' => 5,
    'node_binary' => env('NODE_BINARY') ?: 'node',
    'vm_judge_timeout' => 15,
];
