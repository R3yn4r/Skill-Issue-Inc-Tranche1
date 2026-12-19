<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Reads an optional JSON object for requests whose body is otherwise unused. */
function readOptionalCustomerJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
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

/* Rejects supplied customer resource IDs unless they belong to the current session. */
function guardCustomerResourceIds(PDO $pdo, int $userId, string $action, array $body = []): void
{
    $actionResources = [
        'overview' => 'profile',
        'profile' => 'profile',
        'password' => 'profile',
        'account' => 'profile',
        'bookings' => 'booking',
        'cancel-booking' => 'booking',
        'inquiries' => 'inquiry',
    ];
    $defaultResource = $actionResources[$action] ?? 'profile';
    $keyResources = [
        'booking_id' => 'booking',
        'inquiry_id' => 'inquiry',
        'profile_id' => 'profile',
        'user_id' => 'profile',
    ];
    $sources = [$_GET, $_POST, $body];
    foreach ($sources as $source) {
        if (array_key_exists('id', $source)) {
            assertCustomerResourceOwner($pdo, $defaultResource, $userId, $source['id']);
        }
        foreach ($keyResources as $key => $resource) {
            if (array_key_exists($key, $source)) {
                assertCustomerResourceOwner($pdo, $resource, $userId, $source[$key]);
            }
        }
    }

    $pathInfo = $_SERVER['PATH_INFO'] ?? '';
    if (!is_string($pathInfo) || $pathInfo === '') {
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $scriptPath = $_SERVER['SCRIPT_NAME'] ?? '';
        if (is_string($requestPath) && is_string($scriptPath) &&
            $scriptPath !== '' && strpos($requestPath, $scriptPath) === 0) {
            $pathInfo = substr($requestPath, strlen($scriptPath));
        }
    }
    if (is_string($pathInfo) && $pathInfo !== '') {
        $segments = array_values(array_filter(explode('/', trim($pathInfo, '/')), static function (string $segment): bool {
            return $segment !== '';
        }));
        $lastSegment = $segments ? end($segments) : false;
        if (is_string($lastSegment) && ctype_digit($lastSegment)) {
            $pathResource = $defaultResource;
            $resourceSegment = count($segments) > 1
                ? strtolower($segments[count($segments) - 2]) : '';
            if (in_array($resourceSegment, ['booking', 'bookings'], true)) {
                $pathResource = 'booking';
            } elseif (in_array($resourceSegment, ['inquiry', 'inquiries'], true)) {
                $pathResource = 'inquiry';
            } elseif (in_array($resourceSegment, ['profile', 'account'], true)) {
                $pathResource = 'profile';
            }
            assertCustomerResourceOwner($pdo, $pathResource, $userId, $lastSegment);
        }
    }
}

/* Uses the same 403 response for nonexistent and foreign customer resource IDs. */
function assertCustomerResourceOwner(PDO $pdo, string $resource, int $userId, $value): void
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        jsonResponse(false, null, 'Forbidden', 403);
    }
    if ($resource === 'profile') {
        if ((int) $id !== $userId) {
            jsonResponse(false, null, 'Forbidden', 403);
        }
        return;
    }

    $table = $resource === 'booking' ? 'bookings' : 'inquiries';
    $statement = $pdo->prepare(
        'SELECT id FROM ' . $table . ' WHERE id = :id AND user_id = :user_id'
    );
    $statement->execute(['id' => (int) $id, 'user_id' => $userId]);
    if (!$statement->fetch()) {
        jsonResponse(false, null, 'Forbidden', 403);
    }
}

/* Customer account overview and profile/booking/inquiry operations. */
function handleCustomerRequest(): void
{
    startSafeSession();
    $session = requireLogin();
    if (($session['role'] ?? null) !== 'customer') {
        jsonResponse(false, null, 'Customer access is required.', 403);
    }

    $pdo = database();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = $_GET['action'] ?? 'overview';
    $actionName = is_string($action) ? $action : '';
    $input = $method === 'GET' ? readOptionalCustomerJsonInput() : [];
    guardCustomerResourceIds($pdo, (int) $session['user_id'], $actionName, $input);

    if ($method === 'GET' && $action === 'overview') {
        $counts = $pdo->prepare(
            'SELECT
               COUNT(*) AS total,
               SUM(CASE WHEN b.booking_status = \'Cancelled\' THEN 1 ELSE 0 END) AS cancelled,
               SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                        AND d.travel_date >= CURDATE() THEN 1 ELSE 0 END) AS upcoming
             FROM bookings b
             JOIN departures d ON d.id = b.departure_id
             WHERE b.user_id = :user_id'
        );
        $counts->execute(['user_id' => (int) $session['user_id']]);
        $countRow = $counts->fetch();

        $next = $pdo->prepare(
            'SELECT b.reference, b.guests, b.total_price, b.booking_status,
                    d.travel_date, p.name AS package_name, p.nation
             FROM bookings b
             JOIN departures d ON d.id = b.departure_id
             JOIN packages p ON p.id = b.package_id
             WHERE b.user_id = :user_id
               AND b.booking_status IN (\'Pending\', \'Confirmed\')
               AND d.travel_date >= CURDATE()
             ORDER BY d.travel_date ASC LIMIT 1'
        );
        $next->execute(['user_id' => (int) $session['user_id']]);
        $nextRow = $next->fetch();

        jsonResponse(true, [
            'counts' => [
                'total' => (int) $countRow['total'],
                'cancelled' => (int) ($countRow['cancelled'] ?? 0),
                'upcoming' => (int) ($countRow['upcoming'] ?? 0),
            ],
            'next_trip' => $nextRow ?: null,
        ]);
    }

    if ($method === 'GET' && $action === 'profile') {
        $statement = $pdo->prepare(
            'SELECT id, full_name, email, phone FROM users WHERE id = :id'
        );
        $statement->execute(['id' => (int) $session['user_id']]);
        $profile = $statement->fetch();
        if (!$profile) {
            jsonResponse(false, null, 'Account not found.', 404);
        }
        jsonResponse(true, $profile);
    }

    if ($method === 'PUT' && $action === 'profile') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, (int) $session['user_id'], $action, $input);
        $fullName = requireString($input, 'full_name', 120, 'Full name');
        $email = requireValidEmail($input, 'email', 'Email');
        $phone = '';
        if (isset($input['phone'])) {
            $phone = is_string($input['phone']) ? trim($input['phone']) : '';
            if (mb_strlen($phone, 'UTF-8') > 24) {
                jsonResponse(false, null, 'Phone must be 24 characters or fewer.', 422);
            }
        }

        $check = $pdo->prepare(
            'SELECT id FROM users WHERE LOWER(email) = LOWER(:email) AND id <> :id'
        );
        $check->execute(['email' => $email, 'id' => (int) $session['user_id']]);
        if ($check->fetch()) {
            jsonResponse(false, null, 'That email address is already in use.', 409);
        }

        $statement = $pdo->prepare(
            'UPDATE users SET full_name = :full_name, email = :email, phone = :phone
             WHERE id = :id'
        );
        $statement->execute([
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
            'id' => (int) $session['user_id'],
        ]);
        $_SESSION['full_name'] = $fullName;
        $_SESSION['email'] = $email;
        jsonResponse(true, ['updated' => true]);
    }

    if ($method === 'PUT' && $action === 'password') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, (int) $session['user_id'], $action, $input);
        $current = $input['current_password'] ?? null;
        $password = $input['new_password'] ?? null;
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 128 ||
            !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            jsonResponse(false, null, 'Password must be at least 8 characters and contain a letter and a number.', 422);
        }
        $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $statement->execute(['id' => (int) $session['user_id']]);
        $user = $statement->fetch();
        if (!is_string($current) || !$user || !password_verify($current, (string) $user['password_hash'])) {
            jsonResponse(false, null, 'Current password is incorrect.', 401);
        }
        $update = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $update->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => (int) $session['user_id'],
        ]);
        jsonResponse(true, ['updated' => true]);
    }

    if ($method === 'DELETE' && $action === 'account') {
        requireCsrfToken();
        $input = readOptionalCustomerJsonInput();
        guardCustomerResourceIds($pdo, (int) $session['user_id'], $action, $input);
        $pdo->beginTransaction();
        $unlink = $pdo->prepare('UPDATE bookings SET user_id = NULL WHERE user_id = :id');
        $unlink->execute(['id' => (int) $session['user_id']]);
        $delete = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $delete->execute(['id' => (int) $session['user_id']]);
        $pdo->commit();
        $_SESSION = [];
        jsonResponse(true, ['deleted' => true]);
    }

    if ($method === 'GET' && $action === 'bookings') {
        $filter = $_GET['filter'] ?? 'all';
        if (!is_string($filter) || !in_array($filter, ['all', 'upcoming', 'past', 'cancelled'], true)) {
            jsonResponse(false, null, 'Booking filter is invalid.', 422);
        }
        $where = 'b.user_id = :user_id';
        $params = ['user_id' => (int) $session['user_id']];
        if ($filter === 'upcoming') {
            $where .= ' AND d.travel_date >= CURDATE() AND b.booking_status IN (\'Pending\', \'Confirmed\')';
        } elseif ($filter === 'past') {
            $where .= ' AND d.travel_date < CURDATE()';
        } elseif ($filter === 'cancelled') {
            $where .= ' AND b.booking_status = \'Cancelled\'';
        }
        $statement = $pdo->prepare(
            'SELECT b.id, b.reference, b.guests, b.total_price, b.booking_status, b.payment_status,
                    b.notes, b.created_at, d.travel_date, d.capacity,
                    p.id AS package_id, p.code AS package_code, p.name AS package_name,
                    p.nation, p.image
             FROM bookings b
             JOIN departures d ON d.id = b.departure_id
             JOIN packages p ON p.id = b.package_id
             WHERE ' . $where . '
             ORDER BY d.travel_date DESC, b.created_at DESC'
        );
        $statement->execute($params);
        jsonResponse(true, $statement->fetchAll());
    }

    if ($method === 'POST' && $action === 'cancel-booking') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, (int) $session['user_id'], $action, $input);
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid booking id is required.', 422);
        }
        $departureLookup = $pdo->prepare(
            'SELECT departure_id FROM bookings WHERE id = :id AND user_id = :user_id'
        );
        $departureLookup->execute(['id' => $id, 'user_id' => (int) $session['user_id']]);
        $departureId = $departureLookup->fetchColumn();
        if ($departureId === false) {
            jsonResponse(false, null, 'Forbidden', 403);
        }
        $pdo->beginTransaction();
        $departureLock = $pdo->prepare(
            'SELECT id FROM departures WHERE id = :id FOR UPDATE'
        );
        $departureLock->execute(['id' => (int) $departureId]);
        $statement = $pdo->prepare(
            'SELECT booking_status FROM bookings
             WHERE id = :id AND user_id = :user_id FOR UPDATE'
        );
        $statement->execute(['id' => $id, 'user_id' => (int) $session['user_id']]);
        $booking = $statement->fetch();
        if (!$departureLock->fetch() || !$booking) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Forbidden', 403);
        }
        if (!in_array($booking['booking_status'], ['Pending', 'Confirmed'], true)) {
            $pdo->rollBack();
            jsonResponse(false, null, 'This booking cannot be cancelled.', 409);
        }
        $dateCheck = $pdo->prepare(
            'SELECT CASE WHEN DATEDIFF(travel_date, CURDATE()) > 3 THEN 1 ELSE 0 END
             FROM departures WHERE id = :id'
        );
        $dateCheck->execute(['id' => (int) $departureId]);
        if (!$dateCheck->fetchColumn()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Bookings can only be cancelled more than 3 days before departure.', 409);
        }
        $cancel = $pdo->prepare(
            'UPDATE bookings SET booking_status = \'Cancelled\'
             WHERE id = :id AND user_id = :user_id'
        );
        $cancel->execute(['id' => $id, 'user_id' => (int) $session['user_id']]);
        $pdo->commit();
        jsonResponse(true, ['cancelled' => true]);
    }

    if ($method === 'GET' && $action === 'inquiries') {
        $statement = $pdo->prepare(
            'SELECT id, subject, message, booking_reference, status, admin_reply, replied_at, created_at
             FROM inquiries WHERE user_id = :user_id ORDER BY created_at DESC'
        );
        $statement->execute(['user_id' => (int) $session['user_id']]);
        jsonResponse(true, $statement->fetchAll());
    }

    if ($method === 'POST' && $action === 'inquiries') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, (int) $session['user_id'], $action, $input);
        $subject = requireString($input, 'subject', 160, 'Subject');
        $message = requireString($input, 'message', 5000, 'Message');
        $profile = $pdo->prepare('SELECT full_name, email FROM users WHERE id = :id');
        $profile->execute(['id' => (int) $session['user_id']]);
        $profileRow = $profile->fetch();
        $bookingReference = null;
        if (array_key_exists('booking_reference', $input)) {
            if (!is_string($input['booking_reference']) ||
                mb_strlen($input['booking_reference'], 'UTF-8') > 32) {
                jsonResponse(false, null, 'Booking reference is invalid.', 422);
            }
            $bookingReference = trim($input['booking_reference']);
            if ($bookingReference !== '') {
                $bookingCheck = $pdo->prepare(
                    'SELECT id FROM bookings
                     WHERE reference = :reference AND user_id = :user_id'
                );
                $bookingCheck->execute([
                    'reference' => $bookingReference,
                    'user_id' => (int) $session['user_id'],
                ]);
                if (!$bookingCheck->fetch()) {
                    jsonResponse(false, null, 'That booking reference was not found on your account.', 404);
                }
            } else {
                $bookingReference = null;
            }
        }
        $statement = $pdo->prepare(
            'INSERT INTO inquiries
              (user_id, name, email, subject, message, booking_reference, status)
             VALUES
              (:user_id, :name, :email, :subject, :message, :booking_reference, \'New\')'
        );
        $statement->execute([
            'user_id' => (int) $session['user_id'],
            'name' => (string) $profileRow['full_name'],
            'email' => (string) $profileRow['email'],
            'subject' => $subject,
            'message' => $message,
            'booking_reference' => $bookingReference,
        ]);
        jsonResponse(true, ['created' => true], null, 201);
    }

    header('Allow: GET, PUT, POST, DELETE');
    jsonResponse(false, null, 'Method or action not supported.', 405);
}

try {
    handleCustomerRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
