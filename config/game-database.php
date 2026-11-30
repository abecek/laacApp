<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'transport' => env('GAME_DB_TRANSPORT', 'direct'),
    'connection_name' => 'game',

    'target' => [
        'host' => env('GAME_DB_HOST', '127.0.0.1'),
        'port' => env('GAME_DB_PORT', 3306),
        'database' => env('GAME_DB_DATABASE', 'tfs'),
        'username' => env('GAME_DB_USERNAME', 'tfs'),
        'socket' => env('GAME_DB_SOCKET', ''),
    ],

    'ssh' => [
        'host' => env('GAME_DB_SSH_HOST', ''),
        'port' => env('GAME_DB_SSH_PORT', 22),
        'user' => env('GAME_DB_SSH_USER', ''),
        'private_key_file' => env('GAME_DB_SSH_PRIVATE_KEY_FILE', ''),
        'private_key_passphrase_file' => env('GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE', ''),
        'known_hosts_file' => env('GAME_DB_SSH_KNOWN_HOSTS_FILE', ''),
        'local_host' => '127.0.0.1',
        'local_port' => env('GAME_DB_SSH_LOCAL_PORT', 3337),
        'connect_timeout_seconds' => DurationEnvironment::read('GAME_DB_SSH_CONNECT_TIMEOUT_TIME', 10),
        'server_alive_interval_seconds' => DurationEnvironment::read('GAME_DB_SSH_SERVER_ALIVE_INTERVAL_TIME', 30),
        'server_alive_count_max' => env('GAME_DB_SSH_SERVER_ALIVE_COUNT_MAX', 3),
    ],

    'diagnostics' => [
        'maximum_attempts' => env('GAME_DB_DIAGNOSTIC_MAXIMUM_ATTEMPTS', 1),
        'decay_seconds' => DurationEnvironment::read('GAME_DB_DIAGNOSTIC_DECAY_TIME', 10),
    ],
];
