<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';

/* Destroys the current server-side session and removes its browser cookie. */
function logoutUser(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    requireCsrfToken();
    startSafeSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
    jsonResponse(true, ['logged_out' => true]);
}

try {
    logoutUser();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
