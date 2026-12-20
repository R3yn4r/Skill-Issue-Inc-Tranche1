<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/nations.php';

/* Reads an optional JSON object for customer API operations with no request body. */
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

/* Returns 404 for both nonexistent and foreign customer resource IDs to prevent IDOR disclosure. */
function assertCustomerResourceOwner(PDO $pdo, string $resource, int $customerId, $value): void
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        jsonResponse(false, null, 'Not found.', 404);
    }
    if ($resource === 'profile') {
        if ((int) $id !== $customerId) {
            jsonResponse(false, null, 'Not found.', 404);
        }
        return;
    }

    $lookupQueries = [
        'booking' => 'SELECT booking_id FROM bookings_reservations
                      WHERE booking_id = :id AND customer_id = :customer_id',
        'inquiry' => 'SELECT client_id FROM clients_inquiries
                      WHERE client_id = :id AND customer_id = :customer_id',
    ];
    if (!isset($lookupQueries[$resource])) {
        jsonResponse(false, null, 'Not found.', 404);
    }
    $statement = $pdo->prepare($lookupQueries[$resource]);
    $statement->execute(['id' => (int) $id, 'customer_id' => $customerId]);
    if (!$statement->fetch()) {
        jsonResponse(false, null, 'Not found.', 404);
    }
}

/* Checks customer-supplied IDs on the account API before reading or mutating a resource. */
function guardCustomerResourceIds(PDO $pdo, int $customerId, string $action, array $body = []): void
{
    $actionResources = [
        'overview' => 'profile',
        'profile' => 'profile',
        'password' => 'profile',
        'bookings' => 'booking',
        'cancel-booking' => 'booking',
        'passengers' => 'booking',
        'inquiries' => 'inquiry',
    ];
    $defaultResource = $actionResources[$action] ?? 'profile';
    $keyResources = [
        'booking_id' => 'booking',
        'inquiry_id' => 'inquiry',
        'profile_id' => 'profile',
        'customer_id' => 'profile',
    ];
    foreach ([$_GET, $_POST, $body] as $source) {
        if (array_key_exists('id', $source)) {
            assertCustomerResourceOwner($pdo, $defaultResource, $customerId, $source['id']);
        }
        foreach ($keyResources as $key => $resource) {
            if (array_key_exists($key, $source)) {
                assertCustomerResourceOwner($pdo, $resource, $customerId, $source[$key]);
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
            assertCustomerResourceOwner($pdo, $pathResource, $customerId, $lastSegment);
        }
    }
}

/* Loads a customer's invoice, itemized lines, passengers, and live overdue state for My Bookings. */
function listCustomerBookings(PDO $pdo, int $customerId, string $filter): array
{
    if (!in_array($filter, ['all', 'upcoming', 'past', 'cancelled'], true)) {
        jsonResponse(false, null, 'Booking filter is invalid.', 422);
    }
    $bookingFilters = [
        'all' => 'b.customer_id = :customer_id',
        'upcoming' => 'b.customer_id = :customer_id
                       AND d.departure_date >= CURDATE()
                       AND b.booking_status IN (\'Pending\', \'Confirmed\')',
        'past' => 'b.customer_id = :customer_id AND d.departure_date < CURDATE()',
        'cancelled' => 'b.customer_id = :customer_id AND b.booking_status = \'Cancelled\'',
    ];

    $statement = $pdo->prepare(
        'SELECT b.booking_id, b.num_guests, b.booking_status, b.created_at,
                d.departure_id, d.departure_date, p.package_id, p.package_code,
                p.package_name, p.nation, p.description, p.featured_stops,
                p.duration_days, p.duration_nights, p.base_price,
                i.invoice_id, i.invoice_no, i.reference_no, i.issue_date, i.due_date,
                i.total_amount, i.amount_paid,
                CASE
                  WHEN i.amount_paid >= i.total_amount THEN \'Paid\'
                  WHEN i.due_date < CURDATE() THEN \'Overdue\'
                  WHEN i.amount_paid > 0 THEN \'Partially Paid\'
                  ELSE \'Unpaid\'
                END AS payment_status
         FROM bookings_reservations b
         JOIN departures d ON d.departure_id = b.departure_id
         JOIN tour_packages p ON p.package_id = d.package_id
         JOIN invoices i ON i.booking_id = b.booking_id
         WHERE ' . $bookingFilters[$filter] . '
         ORDER BY d.departure_date DESC, b.created_at DESC'
    );
    $statement->execute(['customer_id' => $customerId]);
    $bookings = $statement->fetchAll();
    $nations = nationPresentationMap();

    $itemsQuery = $pdo->prepare(
        'SELECT description, quantity, unit_price, line_total
         FROM invoice_items WHERE invoice_id = :invoice_id ORDER BY item_id ASC'
    );
    $passengersQuery = $pdo->prepare(
        'SELECT passenger_id, full_name, age, contact_number, notes
         FROM passengers WHERE booking_id = :booking_id ORDER BY passenger_id ASC'
    );
    foreach ($bookings as &$booking) {
        $presentation = $nations[$booking['nation']] ?? null;
        $booking['image'] = $presentation['image'] ?? '';
        $booking['image_alt'] = $presentation['image_alt'] ?? '';
        $itemsQuery->execute(['invoice_id' => (int) $booking['invoice_id']]);
        $booking['items'] = $itemsQuery->fetchAll();
        $passengersQuery->execute(['booking_id' => (int) $booking['booking_id']]);
        $booking['passengers'] = $passengersQuery->fetchAll();
    }
    unset($booking);
    return $bookings;
}

/* Serializes customer profile, booking, passenger and inquiry API actions for the customer portal. */
function handleCustomerRequest(): void
{
    $session = requireLogin();
    $customerId = (int) $session['customer_id'];
    $pdo = database();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $action = $_GET['action'] ?? 'overview';
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        requireCsrfToken();
    }
    $actionName = is_string($action) ? $action : '';
    $input = $method === 'GET' ? [] : readOptionalCustomerJsonInput();
    guardCustomerResourceIds($pdo, $customerId, $actionName, $input);

    if ($method === 'GET' && $action === 'overview') {
        $counts = $pdo->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN b.booking_status = \'Cancelled\' THEN 1 ELSE 0 END) AS cancelled,
                    SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                              AND d.departure_date >= CURDATE() THEN 1 ELSE 0 END) AS upcoming
             FROM bookings_reservations b
             JOIN departures d ON d.departure_id = b.departure_id
             WHERE b.customer_id = :customer_id'
        );
        $counts->execute(['customer_id' => $customerId]);
        $countRow = $counts->fetch();
        $next = $pdo->prepare(
            'SELECT i.reference_no AS reference, b.num_guests, i.total_amount,
                    b.booking_status, d.departure_date AS travel_date,
                    p.package_name, p.nation
             FROM bookings_reservations b
             JOIN invoices i ON i.booking_id = b.booking_id
             JOIN departures d ON d.departure_id = b.departure_id
             JOIN tour_packages p ON p.package_id = d.package_id
             WHERE b.customer_id = :customer_id
               AND b.booking_status IN (\'Pending\', \'Confirmed\')
               AND d.departure_date >= CURDATE()
             ORDER BY d.departure_date ASC LIMIT 1'
        );
        $next->execute(['customer_id' => $customerId]);
        jsonResponse(true, [
            'counts' => [
                'total' => (int) $countRow['total'],
                'cancelled' => (int) ($countRow['cancelled'] ?? 0),
                'upcoming' => (int) ($countRow['upcoming'] ?? 0),
            ],
            'next_trip' => $next->fetch() ?: null,
        ]);
    }

    if ($method === 'GET' && $action === 'profile') {
        $statement = $pdo->prepare(
            'SELECT customer_id, full_name, email, contact_number
             FROM customers WHERE customer_id = :customer_id'
        );
        $statement->execute(['customer_id' => $customerId]);
        $profile = $statement->fetch();
        if (!$profile) {
            jsonResponse(false, null, 'Account not found.', 404);
        }
        jsonResponse(true, $profile);
    }

    if ($method === 'PUT' && $action === 'profile') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, $customerId, $action, $input);
        $fullName = requireString($input, 'full_name', 60, 'Full name');
        $contactNumber = requireString($input, 'contact_number', 15, 'Contact number');
        $digits = preg_replace('/\D/', '', $contactNumber);
        if (!preg_match('/^[+()\d\s.-]+$/', $contactNumber) ||
            !is_string($digits) || strlen($digits) < 7 || strlen($digits) > 15) {
            jsonResponse(false, null, 'Contact number must contain 7 to 15 digits.', 422);
        }
        $statement = $pdo->prepare(
            'UPDATE customers SET full_name = :full_name, contact_number = :contact_number
             WHERE customer_id = :customer_id'
        );
        $statement->execute([
            'full_name' => $fullName,
            'contact_number' => $contactNumber,
            'customer_id' => $customerId,
        ]);
        $_SESSION['full_name'] = $fullName;
        jsonResponse(true, ['updated' => true]);
    }

    if ($method === 'PUT' && $action === 'password') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, $customerId, $action, $input);
        $current = $input['current_password'] ?? null;
        $password = $input['new_password'] ?? null;
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 128 ||
            !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            jsonResponse(false, null, 'Password must be at least 8 characters and contain a letter and a number.', 422);
        }
        $statement = $pdo->prepare(
            'SELECT password_hash FROM customers WHERE customer_id = :customer_id'
        );
        $statement->execute(['customer_id' => $customerId]);
        $customer = $statement->fetch();
        if (!is_string($current) || !$customer ||
            !password_verify($current, (string) $customer['password_hash'])) {
            jsonResponse(false, null, 'Current password is incorrect.', 401);
        }
        $update = $pdo->prepare(
            'UPDATE customers SET password_hash = :password_hash WHERE customer_id = :customer_id'
        );
        $update->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'customer_id' => $customerId,
        ]);
        jsonResponse(true, ['updated' => true]);
    }

    if ($method === 'GET' && $action === 'bookings') {
        $filter = $_GET['filter'] ?? 'all';
        if (!is_string($filter)) {
            jsonResponse(false, null, 'Booking filter is invalid.', 422);
        }
        jsonResponse(true, listCustomerBookings($pdo, $customerId, $filter));
    }

    if ($method === 'POST' && $action === 'cancel-booking') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, $customerId, $action, $input);
        $bookingId = requirePositiveInteger($input, 'booking_id', 'Booking', PHP_INT_MAX);
        $pdo->beginTransaction();
        try {
            $lookup = $pdo->prepare(
                'SELECT departure_id FROM bookings_reservations
                 WHERE booking_id = :booking_id AND customer_id = :customer_id'
            );
            $lookup->execute(['booking_id' => $bookingId, 'customer_id' => $customerId]);
            $departureId = $lookup->fetchColumn();
            if ($departureId === false) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Not found.', 404);
            }
            $departureLock = $pdo->prepare(
                'SELECT departure_id, status FROM departures WHERE departure_id = :departure_id FOR UPDATE'
            );
            $departureLock->execute(['departure_id' => (int) $departureId]);
            $departure = $departureLock->fetch();
            $bookingLock = $pdo->prepare(
                'SELECT booking_status FROM bookings_reservations
                 WHERE booking_id = :booking_id AND customer_id = :customer_id FOR UPDATE'
            );
            $bookingLock->execute(['booking_id' => $bookingId, 'customer_id' => $customerId]);
            $booking = $bookingLock->fetch();
            if (!$departure || !$booking) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Not found.', 404);
            }
            if ($booking['booking_status'] !== 'Pending') {
                $pdo->rollBack();
                jsonResponse(false, null, 'Only Pending bookings can be cancelled.', 409);
            }
            $cancel = $pdo->prepare(
                'UPDATE bookings_reservations SET booking_status = \'Cancelled\'
                 WHERE booking_id = :booking_id'
            );
            $cancel->execute(['booking_id' => $bookingId]);
            if ($departure['status'] !== 'Closed') {
                $held = $pdo->prepare(
                    'SELECT COALESCE(SUM(num_guests), 0)
                     FROM bookings_reservations
                     WHERE departure_id = :departure_id
                       AND booking_status IN (\'Pending\', \'Confirmed\')'
                );
                $held->execute(['departure_id' => (int) $departureId]);
                $slots = $pdo->prepare('SELECT total_slots FROM departures WHERE departure_id = :id');
                $slots->execute(['id' => (int) $departureId]);
                $status = (int) $held->fetchColumn() >= (int) $slots->fetchColumn() ? 'Full' : 'Open';
                $statusUpdate = $pdo->prepare(
                    'UPDATE departures SET status = :status WHERE departure_id = :departure_id'
                );
                $statusUpdate->execute(['status' => $status, 'departure_id' => (int) $departureId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        jsonResponse(true, ['cancelled' => true]);
    }

    if ($method === 'PUT' && $action === 'passengers') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, $customerId, $action, $input);
        $bookingId = requirePositiveInteger($input, 'booking_id', 'Booking', PHP_INT_MAX);
        $passengerInputs = $input['passengers'] ?? null;
        if (!is_array($passengerInputs) || count($passengerInputs) < 1) {
            jsonResponse(false, null, 'Provide at least one passenger.', 422);
        }
        $passengers = [];
        foreach (array_values($passengerInputs) as $index => $passenger) {
            $passengers[] = validatePassengerFields($passenger, $index + 1);
        }

        $pdo->beginTransaction();
        try {
            $bookingQuery = $pdo->prepare(
                'SELECT b.num_guests, b.departure_id, d.departure_date
                 FROM bookings_reservations b
                 JOIN departures d ON d.departure_id = b.departure_id
                 WHERE b.booking_id = :booking_id AND b.customer_id = :customer_id
                 FOR UPDATE'
            );
            $bookingQuery->execute(['booking_id' => $bookingId, 'customer_id' => $customerId]);
            $booking = $bookingQuery->fetch();
            if (!$booking) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Not found.', 404);
            }
            if (count($passengers) !== (int) $booking['num_guests']) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Enter exactly one passenger per guest.', 422);
            }
            if ((int) (new DateTimeImmutable('today'))->diff(
                new DateTimeImmutable((string) $booking['departure_date'])
            )->format('%r%a') < 7) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Passenger details can only be edited until 7 days before departure.', 409);
            }
            $delete = $pdo->prepare('DELETE FROM passengers WHERE booking_id = :booking_id');
            $delete->execute(['booking_id' => $bookingId]);
            $insert = $pdo->prepare(
                'INSERT INTO passengers (booking_id, full_name, age, contact_number, notes)
                 VALUES (:booking_id, :full_name, :age, :contact_number, :notes)'
            );
            foreach ($passengers as $passenger) {
                $insert->execute($passenger + ['booking_id' => $bookingId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        jsonResponse(true, ['updated' => true]);
    }

    if ($method === 'GET' && $action === 'inquiries') {
        $statement = $pdo->prepare(
            'SELECT client_id, package_id, full_name, email, contact_number,
                    message, inquiry_status, submitted_at
             FROM clients_inquiries
             WHERE customer_id = :customer_id
             ORDER BY submitted_at DESC'
        );
        $statement->execute(['customer_id' => $customerId]);
        jsonResponse(true, $statement->fetchAll());
    }

    if ($method === 'POST' && $action === 'inquiries') {
        requireCsrfToken();
        $input = readJsonInput();
        guardCustomerResourceIds($pdo, $customerId, $action, $input);
        $message = requireString($input, 'message', 5000, 'Message');
        $packageId = null;
        if (isset($input['package_id']) && $input['package_id'] !== '') {
            $packageId = filter_var($input['package_id'], FILTER_VALIDATE_INT);
            if ($packageId === false || $packageId < 1) {
                jsonResponse(false, null, 'Package is invalid.', 422);
            }
            $packageCheck = $pdo->prepare(
                'SELECT package_id FROM tour_packages WHERE package_id = :package_id'
            );
            $packageCheck->execute(['package_id' => $packageId]);
            if (!$packageCheck->fetch()) {
                jsonResponse(false, null, 'Package not found.', 404);
            }
        }
        $profile = $pdo->prepare(
            'SELECT full_name, email, contact_number FROM customers WHERE customer_id = :customer_id'
        );
        $profile->execute(['customer_id' => $customerId]);
        $customer = $profile->fetch();
        if (!$customer) {
            jsonResponse(false, null, 'Account not found.', 404);
        }
        $insert = $pdo->prepare(
            'INSERT INTO clients_inquiries
              (customer_id, package_id, full_name, email, contact_number, message, inquiry_status)
             VALUES
              (:customer_id, :package_id, :full_name, :email, :contact_number, :message, \'New\')'
        );
        $insert->execute([
            'customer_id' => $customerId,
            'package_id' => $packageId,
            'full_name' => $customer['full_name'],
            'email' => $customer['email'],
            'contact_number' => $customer['contact_number'],
            'message' => $message,
        ]);
        jsonResponse(true, ['created' => true], null, 201);
    }

    header('Allow: GET, POST, PUT');
    jsonResponse(false, null, 'Method or action not supported.', 405);
}

try {
    handleCustomerRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
