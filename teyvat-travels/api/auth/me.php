<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Reports the signed-in user and issues or refreshes the session CSRF token. */
function currentUser(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        header('Allow: GET');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    startSafeSession();
    $token = csrfToken();
    if (empty($_SESSION['user_id'])) {
        jsonResponse(true, [
            'authenticated' => false,
            'user' => null,
            'csrf_token' => $token,
        ]);
    }

    $pdo = database();
    $statement = $pdo->prepare(
        'SELECT id, role, full_name, email, phone FROM users WHERE id = :id'
    );
    $statement->execute(['id' => (int) $_SESSION['user_id']]);
    $user = $statement->fetch();

    if (!$user) {
        $_SESSION = [];
        jsonResponse(true, [
            'authenticated' => false,
            'user' => null,
            'csrf_token' => $token,
        ]);
    }

    jsonResponse(true, [
        'authenticated' => true,
        'user' => [
            'id' => (int) $user['id'],
            'role' => (string) $user['role'],
            'full_name' => (string) $user['full_name'],
            'email' => (string) $user['email'],
            'phone' => $user['phone'] !== null ? (string) $user['phone'] : null,
        ],
        'csrf_token' => $token,
    ]);
}

try {
    currentUser();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
