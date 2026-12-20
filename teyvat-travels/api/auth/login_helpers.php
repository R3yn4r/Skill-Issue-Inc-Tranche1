<?php
declare(strict_types=1);

/* Prevent direct URL execution of this include-only authentication helper. */
if (isset($_SERVER['SCRIPT_FILENAME']) &&
    strcasecmp(realpath((string) $_SERVER['SCRIPT_FILENAME']) ?: '', realpath(__FILE__) ?: '') === 0) {
    http_response_code(404);
    exit;
}

/* Applies the shared five-attempt, fifteen-minute throttle to both customer and admin sign-in endpoints. */
function loginIsThrottled(PDO $pdo, string $identifier, string $ipAddress): bool
{
    $cleanup = $pdo->prepare(
        'DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 15 MINUTE)'
    );
    $cleanup->execute();

    $identifierAttempts = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE identifier = :identifier AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $identifierAttempts->execute(['identifier' => $identifier]);

    $ipAttempts = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = :ip_address AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $ipAttempts->execute(['ip_address' => $ipAddress]);

    return (int) $identifierAttempts->fetchColumn() >= 5 ||
        (int) $ipAttempts->fetchColumn() >= 5;
}

/* Records a failed customer or administrator sign-in against its identifier and client IP. */
function recordLoginFailure(PDO $pdo, string $identifier, string $ipAddress): void
{
    $statement = $pdo->prepare(
        'INSERT INTO login_attempts (identifier, ip_address)
         VALUES (:identifier, :ip_address)'
    );
    $statement->execute([
        'identifier' => $identifier,
        'ip_address' => $ipAddress,
    ]);
}

/* Clears throttle rows after a successful customer or administrator sign-in. */
function clearLoginFailures(PDO $pdo, string $identifier, string $ipAddress): void
{
    $statement = $pdo->prepare(
        'DELETE FROM login_attempts WHERE identifier = :identifier OR ip_address = :ip_address'
    );
    $statement->execute([
        'identifier' => $identifier,
        'ip_address' => $ipAddress,
    ]);
}

/* Returns the validated client IP used by both sign-in endpoints for throttling. */
function loginClientIpAddress(): string
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($ipAddress) && filter_var($ipAddress, FILTER_VALIDATE_IP)
        ? $ipAddress
        : '0.0.0.0';
}
