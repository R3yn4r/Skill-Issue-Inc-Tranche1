<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once __DIR__ . '/login_helpers.php';

/* Authenticates customers by email and creates only the separate customer session used by the portal. */
function loginCustomer(): void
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
    $email = requireValidEmail($input, 'email', 'Email');
    $password = $input['password'] ?? null;
    if (!is_string($password) || $password === '') {
        jsonResponse(false, null, 'Email or password is incorrect.', 401);
    }

    $pdo = database();
    $ipAddress = loginClientIpAddress();
    if (loginIsThrottled($pdo, $email, $ipAddress)) {
        jsonResponse(false, null, 'Too many sign-in attempts. Try again later.', 429);
    }

    $statement = $pdo->prepare(
        'SELECT customer_id, full_name, email, contact_number, password_hash
         FROM customers WHERE email = :email'
    );
    $statement->execute(['email' => $email]);
    $customer = $statement->fetch();
    if (!$customer || !password_verify($password, (string) $customer['password_hash'])) {
        recordLoginFailure($pdo, $email, $ipAddress);
        jsonResponse(false, null, 'Email or password is incorrect.', 401);
    }

    startSafeSession();
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['customer_id'] = (int) $customer['customer_id'];
    $_SESSION['customer_role'] = 'customer';
    $_SESSION['full_name'] = (string) $customer['full_name'];
    $_SESSION['email'] = (string) $customer['email'];
    clearLoginFailures($pdo, $email, $ipAddress);

    jsonResponse(true, [
        'user' => [
            'id' => (int) $customer['customer_id'],
            'role' => 'customer',
            'full_name' => (string) $customer['full_name'],
            'email' => (string) $customer['email'],
            'contact_number' => (string) $customer['contact_number'],
        ],
        'csrf_token' => csrfToken(),
        'redirect' => 'customer-html/overview.php',
    ]);
}

try {
    loginCustomer();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
