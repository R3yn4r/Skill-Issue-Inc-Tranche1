<?php
declare(strict_types=1);

/* Prevent direct URL execution of this include-only configuration file. */
if (isset($_SERVER['SCRIPT_FILENAME']) &&
    strcasecmp(realpath((string) $_SERVER['SCRIPT_FILENAME']) ?: '', realpath(__FILE__) ?: '') === 0) {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__);
$testMode = getenv('TT_ENV') === 'test' || ($_SERVER['TT_ENV'] ?? '') === 'test';
$localConfigPath = $testMode
    ? $projectRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'config.test.local.php'
    : __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
$logFile = $projectRoot . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php-errors.log';

try {
    if (!is_file($localConfigPath)) {
        throw new RuntimeException('Local database configuration file is missing: ' . $localConfigPath);
    }

    $localConfig = require $localConfigPath;
    if (!is_array($localConfig)) {
        throw new RuntimeException('Local database configuration must return an array.');
    }

    $config = [
        'host' => $localConfig['host'] ?? null,
        'name' => $localConfig['name'] ?? null,
        'user' => $localConfig['user'] ?? null,
        'password' => $localConfig['password'] ?? null,
        'charset' => $localConfig['charset'] ?? 'utf8mb4',
    ];

    foreach ([
        'TT_DB_HOST' => 'host',
        'TT_DB_NAME' => 'name',
        'TT_DB_USER' => 'user',
        'TT_DB_PASSWORD' => 'password',
    ] as $environmentName => $configName) {
        $environmentValue = getenv($environmentName);
        if ($environmentValue !== false) {
            $config[$configName] = $environmentValue;
        }
    }

    foreach (['host', 'name', 'user', 'password', 'charset'] as $requiredKey) {
        if (!is_string($config[$requiredKey]) || trim($config[$requiredKey]) === '') {
            throw new RuntimeException('Database configuration value is missing: ' . $requiredKey);
        }
    }

    if ($testMode && $config['name'] !== 'teyvat_travels_test') {
        throw new RuntimeException('Test mode must use the teyvat_travels_test database.');
    }

    return $config;
} catch (Throwable $exception) {
    $logDirectory = dirname($logFile);
    if (!is_dir($logDirectory) && !mkdir($logDirectory, 0700, true) && !is_dir($logDirectory)) {
        error_log('Database configuration failed; the configured log directory is unavailable.');
    } elseif (is_writable($logDirectory)) {
        error_log('[' . date(DATE_ATOM) . '] ' . $exception . PHP_EOL, 3, $logFile);
    } else {
        error_log('Database configuration failed; the configured log directory is not writable.');
    }

    throw new RuntimeException('Database configuration is unavailable.');
}
