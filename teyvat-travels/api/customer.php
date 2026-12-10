<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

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
            jsonResponse(false, null, 'Booking not found.', 404);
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
            jsonResponse(false, null, 'Booking not found.', 404);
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
