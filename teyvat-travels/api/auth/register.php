<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Registers a customer account and starts only the separate customer session. */
function registerCustomer(): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    requireCsrfToken();
    $input = readJsonInput();
    $fullName = requireString($input, 'full_name', 60, 'Full name');
    $email = requireValidEmail($input, 'email', 'Email');
    $contactNumber = requireString($input, 'contact_number', 15, 'Contact number');
    $contactDigits = preg_replace('/\D/', '', $contactNumber);
    if (!preg_match('/^[+()\d\s.-]+$/', $contactNumber) ||
        !is_string($contactDigits) || strlen($contactDigits) < 7 || strlen($contactDigits) > 15) {
        jsonResponse(false, null, 'Contact number must contain 7 to 15 digits and standard phone characters.', 422);
    }

    $password = $input['password'] ?? null;
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 128 ||
        !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        jsonResponse(false, null, 'Password must be at least 8 characters and contain a letter and a number.', 422);
    }
    if (!isset($input['password_confirm']) || !is_string($input['password_confirm']) ||
        !hash_equals($password, $input['password_confirm'])) {
        jsonResponse(false, null, 'Passwords do not match.', 422);
    }

    $pdo = database();
    $existing = $pdo->prepare('SELECT customer_id FROM customers WHERE email = :email');
    $existing->execute(['email' => $email]);
    if ($existing->fetch()) {
        jsonResponse(false, null, 'An account already exists for that email address.', 409);
    }

    $statement = $pdo->prepare(
        'INSERT INTO customers (full_name, email, contact_number, password_hash)
         VALUES (:full_name, :email, :contact_number, :password_hash)'
    );
    $statement->execute([
        'full_name' => $fullName,
        'email' => $email,
        'contact_number' => $contactNumber,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    $customerId = (int) $pdo->lastInsertId();
    startSafeSession();
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['customer_id'] = $customerId;
    $_SESSION['customer_role'] = 'customer';
    $_SESSION['full_name'] = $fullName;
    $_SESSION['email'] = $email;

    jsonResponse(true, [
        'user' => [
            'id' => $customerId,
            'role' => 'customer',
            'full_name' => $fullName,
            'email' => $email,
            'contact_number' => $contactNumber,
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
