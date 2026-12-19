<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/* Returns the shared PDO connection for the website's JSON API. */
function database(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $config = require __DIR__ . '/config.php';
    $dsn = 'mysql:host=' . $config['host'] . ';dbname=' . $config['name'] .
        ';charset=' . $config['charset'];
    $connection = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}
