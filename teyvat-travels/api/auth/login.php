<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Records and applies the 5-failed-attempts-per-15-minutes login throttle. */
function loginThrottled(PDO $pdo, string $email, string $ipAddress): bool
{
    $cleanup = $pdo->prepare('DELETE FROM auth_login_attempts WHERE attempted_at < (NOW() - INTERVAL 15 MINUTE)');
    $cleanup->execute();

    $emailAttempts = $pdo->prepare(
        'SELECT COUNT(*) FROM auth_login_attempts
         WHERE email = :email AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $emailAttempts->execute(['email' => $email]);

    $ipAttempts = $pdo->prepare(
        'SELECT COUNT(*) FROM auth_login_attempts
         WHERE ip_address = :ip_address AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $ipAttempts->execute(['ip_address' => $ipAddress]);

    return ((int) $emailAttempts->fetchColumn() >= 5) || ((int) $ipAttempts->fetchColumn() >= 5);
}

/* Records one failed login attempt for both email and IP throttling. */
function recordLoginAttempt(PDO $pdo, string $email, string $ipAddress): void
{
    $statement = $pdo->prepare(
        'INSERT INTO auth_login_attempts (email, ip_address) VALUES (:email, :ip_address)'
    );
    $statement->execute(['email' => $email, 'ip_address' => $ipAddress]);
}

/* Authenticates an admin or customer using a verified password hash. */
function loginUser(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    requireCsrfToken();
    $input = readJsonInput();
    $email = requireValidEmail($input, 'email', 'Email');
    $password = $input['password'] ?? null;
    if (!is_string($password) || $password === '') {
        jsonResponse(false, null, 'Email or password is incorrect.', 401);
    }

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ipAddress = filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : '0.0.0.0';
    $pdo = database();

    if (loginThrottled($pdo, $email, $ipAddress)) {
        jsonResponse(false, null, 'Too many sign-in attempts. Try again later.', 429);
    }

    $statement = $pdo->prepare(
        'SELECT id, role, full_name, email, phone, password_hash
         FROM users WHERE email = :email'
    );
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        recordLoginAttempt($pdo, $email, $ipAddress);
        jsonResponse(false, null, 'Email or password is incorrect.', 401);
    }

    if (!empty($input['remember'])) {
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    startSafeSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = (string) $user['role'];
    $_SESSION['full_name'] = (string) $user['full_name'];
    $_SESSION['email'] = (string) $user['email'];

    /* Links earlier guest bookings made with this email to the signed-in account. */
    $linkBookings = $pdo->prepare(
        'UPDATE bookings SET user_id = :user_id
         WHERE user_id IS NULL AND LOWER(email) = LOWER(:email)'
    );
    $linkBookings->execute([
        'user_id' => (int) $user['id'],
        'email' => (string) $user['email'],
    ]);

    $deleteAttempts = $pdo->prepare(
        'DELETE FROM auth_login_attempts WHERE email = :email OR ip_address = :ip_address'
    );
    $deleteAttempts->execute(['email' => $email, 'ip_address' => $ipAddress]);

    $redirect = $user['role'] === 'admin'
        ? 'admin-html/admin-dashboard.php'
        : 'customer-html/overview.php';

    jsonResponse(true, [
        'user' => [
            'id' => (int) $user['id'],
            'role' => (string) $user['role'],
            'full_name' => (string) $user['full_name'],
            'email' => (string) $user['email'],
            'phone' => $user['phone'] !== null ? (string) $user['phone'] : null,
        ],
        'csrf_token' => csrfToken(),
        'redirect' => $redirect,
    ]);
}

try {
    loginUser();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
