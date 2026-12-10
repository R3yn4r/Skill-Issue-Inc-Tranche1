<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Handles customer registration and creates one customer role account only. */
function registerCustomer(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    requireCsrfToken();
    $input = readJsonInput();
    $fullName = requireString($input, 'full_name', 120, 'Full name');
    $email = requireValidEmail($input, 'email', 'Email');
    $phone = '';
    if (array_key_exists('phone', $input) && $input['phone'] !== null) {
        if (!is_string($input['phone'])) {
            jsonResponse(false, null, 'Phone must be text.', 422);
        }
        $phone = trim($input['phone']);
        if ($phone !== '') {
            $phone = requireString($input, 'phone', 24, 'Phone');
        }
    }

    $password = $input['password'] ?? null;
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 128 ||
        !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        jsonResponse(false, null, 'Password must be at least 8 characters and contain a letter and a number.', 422);
    }
    if (isset($input['password_confirm']) &&
        (!is_string($input['password_confirm']) || !hash_equals($password, $input['password_confirm']))) {
        jsonResponse(false, null, 'Passwords do not match.', 422);
    }

    $pdo = database();
    $existing = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $existing->execute(['email' => $email]);
    if ($existing->fetch()) {
        jsonResponse(false, null, 'An account already exists for that email address.', 409);
    }

    $statement = $pdo->prepare(
        'INSERT INTO users (role, full_name, email, phone, password_hash)
         VALUES (:role, :full_name, :email, :phone, :password_hash)'
    );
    $statement->execute([
        'role' => 'customer',
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone === '' ? null : $phone,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    $userId = (int) $pdo->lastInsertId();
    startSafeSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['role'] = 'customer';
    $_SESSION['full_name'] = $fullName;
    $_SESSION['email'] = $email;

    /* Links earlier guest bookings made with this email to the new account. */
    $linkBookings = $pdo->prepare(
        'UPDATE bookings SET user_id = :user_id
         WHERE user_id IS NULL AND LOWER(email) = LOWER(:email)'
    );
    $linkBookings->execute(['user_id' => $userId, 'email' => $email]);

    jsonResponse(true, [
        'user' => [
            'id' => $userId,
            'role' => 'customer',
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
        ],
        'csrf_token' => csrfToken(),
        'redirect' => 'customer-html/overview.php',
    ], null, 201);
}

try {
    registerCustomer();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
