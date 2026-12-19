<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Reports the current separate admin/customer session and issues its CSRF token to sign-in and account pages. */
function currentUser(): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        header('Allow: GET');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    startSafeSession();
    $token = csrfToken();
    $isAdmin = isset($_SESSION['admin_id']);
    $isCustomer = isset($_SESSION['customer_id']);
    if ($isAdmin && $isCustomer) {
        $_SESSION = [];
        $token = csrfToken();
        jsonResponse(true, ['authenticated' => false, 'user' => null, 'csrf_token' => $token]);
    }
    if (!$isAdmin && !$isCustomer) {
        unset($_SESSION['user_id'], $_SESSION['role']);
        jsonResponse(true, ['authenticated' => false, 'user' => null, 'csrf_token' => $token]);
    }

    $pdo = database();
    if ($isAdmin) {
        $adminId = filter_var($_SESSION['admin_id'], FILTER_VALIDATE_INT);
        $statement = $pdo->prepare(
            'SELECT admin_id, username, email, role FROM users_admins WHERE admin_id = :id'
        );
        $statement->execute(['id' => $adminId === false ? 0 : $adminId]);
        $admin = $statement->fetch();
        if (!$admin || !in_array($admin['role'], ['Director', 'Admin'], true)) {
            $_SESSION = [];
            $token = csrfToken();
            jsonResponse(true, ['authenticated' => false, 'user' => null, 'csrf_token' => $token]);
        }
        jsonResponse(true, [
            'authenticated' => true,
            'actor' => 'admin',
            'user' => [
                'id' => (int) $admin['admin_id'],
                'role' => (string) $admin['role'],
                'username' => (string) $admin['username'],
                'email' => (string) $admin['email'],
            ],
            'csrf_token' => $token,
        ]);
    }

    $customerId = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
    $statement = $pdo->prepare(
        'SELECT customer_id, full_name, email, contact_number
         FROM customers WHERE customer_id = :id'
    );
    $statement->execute(['id' => $customerId === false ? 0 : $customerId]);
    $customer = $statement->fetch();
    if (!$customer) {
        $_SESSION = [];
        $token = csrfToken();
        jsonResponse(true, ['authenticated' => false, 'user' => null, 'csrf_token' => $token]);
    }
    jsonResponse(true, [
        'authenticated' => true,
        'actor' => 'customer',
        'user' => [
            'id' => (int) $customer['customer_id'],
            'role' => 'customer',
            'full_name' => (string) $customer['full_name'],
            'email' => (string) $customer['email'],
            'contact_number' => (string) $customer['contact_number'],
        ],
        'csrf_token' => $token,
    ]);
}

try {
    currentUser();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
