<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set(
    'error_log',
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php-errors.log'
);

/* Sends the standard JSON envelope and terminates the current API request. */
function jsonResponse(bool $ok, $data = null, ?string $error = null, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(
        ['ok' => $ok, 'data' => $data, 'error' => $error],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    exit;
}

/* Starts a server-side session with cookies suitable for the public and admin pages. */
function startSafeSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* Reads and validates a JSON request body for a PHP endpoint. */
function readJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        jsonResponse(false, null, 'A JSON request body is required.', 400);
    }

    try {
        $input = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        jsonResponse(false, null, 'The JSON request body is invalid.', 400);
    }

    if (!$input instanceof stdClass) {
        jsonResponse(false, null, 'The JSON request body must be an object.', 400);
    }
    return get_object_vars($input);
}

/* Requires a signed-in server session before a protected JSON endpoint continues. */
function requireLogin(): array
{
    startSafeSession();
    if (empty($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
        jsonResponse(false, null, 'Sign in is required.', 401);
    }
    return $_SESSION;
}

/* Requires the requested server-side role before a protected API operation continues. */
function requireRole(string $role): array
{
    $session = requireLogin();
    if (!isset($session['role']) || $session['role'] !== $role) {
        jsonResponse(false, null, 'You do not have permission to perform this action.', 403);
    }
    return $session;
}

/* Issues a CSRF token for the current server-side session and stores it on that session. */
function csrfToken(): string
{
    startSafeSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/* Rejects unsafe API requests unless the browser supplied the current session CSRF token. */
function requireCsrfToken(): void
{
    startSafeSession();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return;
    }

    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($provided) || $provided === '' ||
        !is_string($expected) || $expected === '' ||
        !hash_equals($expected, $provided)) {
        jsonResponse(false, null, 'The security token is missing or invalid. Refresh the page and try again.', 403);
    }
}

/* Guards an admin HTML/PHP page in Apache and redirects guests to the sign-in page. */
function requireAdminPage(): array
{
    startSafeSession();
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'admin') {
        header('Location: ../signin.html');
        exit;
    }
    return $_SESSION;
}

/* Guards a customer HTML/PHP page in Apache and redirects guests to the sign-in page. */
function requireCustomerPage(): array
{
    startSafeSession();
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? null) !== 'customer') {
        header('Location: ../signin.html');
        exit;
    }
    return $_SESSION;
}

/* Records detailed server errors without returning exception or SQL contents to the browser. */
function logApiError(Throwable $exception): void
{
    $message = '[' . date(DATE_ATOM) . '] ' . $exception . PHP_EOL;
    error_log(
        $message,
        3,
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php-errors.log'
    );
}

/* Sends a safe server-error response after logging the underlying exception. */
function respondToApiFailure(Throwable $exception): void
{
    logApiError($exception);
    jsonResponse(false, null, 'The server could not complete the request.', 500);
}

/* Validates and returns a bounded non-empty string from API input. */
function requireString(array $input, string $key, int $maxLength, string $label): string
{
    $value = $input[$key] ?? null;
    if (!is_string($value)) {
        jsonResponse(false, null, $label . ' must be text.', 422);
    }
    $value = trim($value);
    if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
        jsonResponse(false, null, $label . ' is required and must be within its length limit.', 422);
    }
    return $value;
}

/* Validates a positive whole-number field from API input. */
function requirePositiveInteger(array $input, string $key, string $label, int $maximum): int
{
    $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < 1 || $value > $maximum) {
        jsonResponse(false, null, $label . ' must be a whole number within its allowed range.', 422);
    }
    return $value;
}

/* Validates an email address used by the package and customer API. */
function requireValidEmail(array $input, string $key, string $label): string
{
    $email = requireString($input, $key, 254, $label);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, null, $label . ' must be a valid email address.', 422);
    }
    return mb_strtolower($email, 'UTF-8');
}
