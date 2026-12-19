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

    $input = readJsonInput();
    $remember = $input['remember'] ?? false;
    if (!is_bool($remember)) {
        jsonResponse(false, null, 'Remember must be true or false.', 422);
    }
    if ($remember) {
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    requireCsrfToken();

    $username = requireString($input, 'username', 50, 'Username');
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
        jsonResponse(false, null, 'Username may contain letters, numbers, dots, underscores, and hyphens.', 422);
    }
    $password = $input['password'] ?? null;
    if (!is_string($password) || $password === '') {
        jsonResponse(false, null, 'Username or password is incorrect.', 401);
    }

    $identifier = strtolower($username);
    $pdo = database();
    $ipAddress = loginClientIpAddress();
    if (loginIsThrottled($pdo, $identifier, $ipAddress)) {
        jsonResponse(false, null, 'Too many sign-in attempts. Try again later.', 429);
    }

    $statement = $pdo->prepare(
        'SELECT admin_id, username, email, role, password_hash
         FROM users_admins WHERE username = :username'
    );
    $statement->execute(['username' => $username]);
    $admin = $statement->fetch();
    if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
        recordLoginFailure($pdo, $identifier, $ipAddress);
        jsonResponse(false, null, 'Username or password is incorrect.', 401);
    }

    startSafeSession();
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['admin_id'] = (int) $admin['admin_id'];
    $_SESSION['admin_role'] = (string) $admin['role'];
    $_SESSION['admin_username'] = (string) $admin['username'];
    $_SESSION['admin_email'] = (string) $admin['email'];
    clearLoginFailures($pdo, $identifier, $ipAddress);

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
