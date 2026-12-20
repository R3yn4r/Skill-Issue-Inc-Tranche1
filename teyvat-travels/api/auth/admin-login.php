<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once __DIR__ . '/login_helpers.php';

/* Authenticates administrators by username and creates only an admin-role session. */
function loginAdministrator(): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    requireCsrfToken();
    $input = readJsonInput();
    $identifier = requireString($input, 'username', 100, 'Username or email');
    $password = $input['password'] ?? null;
    if (!is_string($password) || $password === '') {
        jsonResponse(false, null, 'Wrong username or password', 401);
    }

    $identifierKey = strtolower($identifier);
    $pdo = database();
    $ipAddress = loginClientIpAddress();
    if (loginIsThrottled($pdo, $identifierKey, $ipAddress)) {
        jsonResponse(false, null, 'Too many sign-in attempts. Try again later.', 429);
    }

    $statement = $pdo->prepare(
        'SELECT admin_id, username, email, role, password_hash
         FROM users_admins
         WHERE username = :username OR email = :email
         LIMIT 1'
    );
    $statement->execute([
        'username' => $identifier,
        'email' => mb_strtolower($identifier, 'UTF-8'),
    ]);
    $admin = $statement->fetch();
    if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
        recordLoginFailure($pdo, $identifierKey, $ipAddress);
        jsonResponse(false, null, 'Wrong username or password', 401);
    }

    startSafeSession();
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['admin_id'] = (int) $admin['admin_id'];
    $_SESSION['admin_role'] = (string) $admin['role'];
    $_SESSION['admin_username'] = (string) $admin['username'];
    $_SESSION['admin_email'] = (string) $admin['email'];
    clearLoginFailures($pdo, $identifierKey, $ipAddress);

    jsonResponse(true, [
        'user' => [
            'id' => (int) $admin['admin_id'],
            'role' => (string) $admin['role'],
            'username' => (string) $admin['username'],
            'email' => (string) $admin['email'],
        ],
        'csrf_token' => csrfToken(),
        'redirect' => 'admin-html/admin-dashboard.php',
    ]);
}

try {
    loginAdministrator();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
