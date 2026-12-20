<?php
declare(strict_types=1);

/* Prevent direct URL execution of this include-only example configuration. */
if (isset($_SERVER['SCRIPT_FILENAME']) &&
    strcasecmp(realpath((string) $_SERVER['SCRIPT_FILENAME']) ?: '', realpath(__FILE__) ?: '') === 0) {
    http_response_code(404);
    exit;
}

return [
    'host' => '127.0.0.1',
    'name' => 'teyvat_travels',
    'user' => 'teyvat_app',
    'password' => 'REPLACE_WITH_A_RANDOM_LOCAL_SECRET',
    'charset' => 'utf8mb4',
];
