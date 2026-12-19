<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Converts a database booking row to the shape used by the admin booking views. */
function bookingView(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'reference' => (string) $row['reference'],
        'client' => (string) $row['client'],
        'email' => (string) $row['email'],
        'phone' => (string) $row['phone'],
        'customerType' => $row['user_id'] === null ? 'Guest' : 'Registered customer',
        'packageId' => (string) $row['package_id'],
        'packageCode' => (string) $row['package_code'],
        'packageName' => (string) $row['package_name'],
        'packageNation' => (string) $row['nation'],
        'departureId' => (int) $row['departure_id'],
        'travelDate' => (string) $row['travel_date'],
        'guests' => (int) $row['guests'],
        'total' => (float) $row['total_price'],
        'bookingStatus' => (string) $row['booking_status'],
        'paymentStatus' => (string) $row['payment_status'],
        'paymentRecordedAt' => $row['payment_recorded_at'] !== null
            ? (string) $row['payment_recorded_at'] : null,
        'notes' => $row['notes'] !== null ? (string) $row['notes'] : '',
        'createdAt' => (string) $row['created_at'],
    ];
}

/* Generates an unused booking reference with the server's current year. */
function newBookingReference(PDO $pdo): string
{
    $check = $pdo->prepare('SELECT id FROM bookings WHERE reference = :reference');
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $reference = 'TT-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $check->execute(['reference' => $reference]);
        if (!$check->fetch()) {
            return $reference;
        }
    }
    throw new RuntimeException('Could not generate an available booking reference.');
}

/* Creates a booking while locking its departure row so capacity cannot be overbooked. */
function createBooking(PDO $pdo, array $input, bool $adminCreated): void
{
    $packageId = requirePositiveInteger($input, 'package_id', 'Package', PHP_INT_MAX);
    $departureId = requirePositiveInteger($input, 'departure_id', 'Departure', PHP_INT_MAX);
    $guests = requirePositiveInteger($input, 'guests', 'Guests', 100);
    $notes = $input['notes'] ?? '';
    if (!is_string($notes) || mb_strlen($notes, 'UTF-8') > 1000) {
        jsonResponse(false, null, 'Notes must be 1000 characters or fewer.', 422);
    }

    $userId = null;
    if (!$adminCreated) {
        startSafeSession();
        if (($_SESSION['role'] ?? null) === 'customer' && isset($_SESSION['user_id'])) {
            $userId = (int) $_SESSION['user_id'];
        }
    }

    $pdo->beginTransaction();
    try {
        $departureQuery = $pdo->prepare(
            'SELECT d.id, d.package_id, d.travel_date, d.capacity, d.is_unavailable,
                    p.base_price, p.max_group, p.status
             FROM departures d
             JOIN packages p ON p.id = d.package_id
             WHERE d.id = :departure_id AND d.package_id = :package_id
             FOR UPDATE'
        );
        $departureQuery->execute([
            'departure_id' => $departureId,
            'package_id' => $packageId,
        ]);
        $departure = $departureQuery->fetch();
        if (!$departure) {
            $pdo->rollBack();
            jsonResponse(false, ['field' => 'departure_id'], 'Invalid package or departure.', 422);
        }
        if ($departure['status'] !== 'Active') {
            $pdo->rollBack();
            jsonResponse(false, ['field' => 'package_id'], 'This package is not currently available for booking.', 422);
        }
        if ((int) $departure['is_unavailable'] === 1 ||
            $departure['travel_date'] <= date('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, ['field' => 'departure_id'], 'Departure is in the past or unavailable.', 422);
        }
        if ($guests > (int) $departure['max_group']) {
            $pdo->rollBack();
            jsonResponse(false, null, 'The guest count exceeds this package’s maximum group size.', 422);
        }

        $heldQuery = $pdo->prepare(
            'SELECT COALESCE(SUM(guests), 0)
             FROM bookings
             WHERE departure_id = :departure_id
               AND booking_status IN (\'Pending\', \'Confirmed\')'
        );
        $heldQuery->execute(['departure_id' => $departureId]);
        $heldGuests = (int) $heldQuery->fetchColumn();
        $remaining = (int) $departure['capacity'] - $heldGuests;
        if ($guests > $remaining) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Only ' . max(0, $remaining) .
                ' slots remain for this departure.', 409);
        }

        if ($userId !== null) {
            $userQuery = $pdo->prepare(
                'SELECT full_name, email, phone FROM users WHERE id = :id AND role = :role'
            );
            $userQuery->execute(['id' => $userId, 'role' => 'customer']);
            $user = $userQuery->fetch();
            if (!$user) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Your customer account could not be loaded.', 401);
            }
            $guestName = (string) $user['full_name'];
            $email = (string) $user['email'];
            $phone = $user['phone'] !== null ? (string) $user['phone'] : '';
            if ($phone === '') {
                $phone = requireString($input, 'phone', 24, 'Phone');
            }
        } else {
            $guestName = requireString($input, 'guest_name', 120, 'Name');
            $email = requireValidEmail($input, 'email', 'Email');
            $phone = requireString($input, 'phone', 24, 'Phone');
        }
        $phoneDigits = preg_replace('/\D/', '', $phone);
        $phoneCharactersValid = preg_match('/^[+\x28\x29\d\s.-]+$/', $phone) === 1;
        if (!$phoneCharactersValid ||
            !is_string($phoneDigits) || strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Phone must contain 7 to 15 digits and only standard phone characters.', 422);
        }

        $priceParts = explode('.', (string) $departure['base_price'], 2);
        $whole = (int) $priceParts[0];
        $fraction = (int) str_pad(substr($priceParts[1] ?? '0', 0, 2), 2, '0');
        $totalCents = ($whole * 100 + $fraction) * $guests;
        $totalPrice = intdiv($totalCents, 100) . '.' .
            str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT);
        $reference = newBookingReference($pdo);

        $insert = $pdo->prepare(
            'INSERT INTO bookings
              (reference, user_id, guest_name, email, phone, package_id, departure_id,
               guests, total_price, booking_status, payment_status, notes)
             VALUES
              (:reference, :user_id, :guest_name, :email, :phone, :package_id, :departure_id,
               :guests, :total_price, \'Pending\', \'Pending\', :notes)'
        );
        $insert->execute([
            'reference' => $reference,
            'user_id' => $userId,
            'guest_name' => $guestName,
            'email' => $email,
            'phone' => $phone,
            'package_id' => $packageId,
            'departure_id' => $departureId,
            'guests' => $guests,
            'total_price' => $totalPrice,
            'notes' => trim($notes) === '' ? null : trim($notes),
        ]);
        $pdo->commit();

        jsonResponse(true, [
            'reference' => $reference,
            'guest_name' => $guestName,
            'email' => $email,
            'travel_date' => (string) $departure['travel_date'],
            'guests' => $guests,
            'total_price' => (float) $totalPrice,
            'booking_status' => 'Pending',
        ], null, 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Returns filtered, sorted and paginated booking rows to an authenticated admin. */
function listBookings(PDO $pdo): void
{
    requireRole('admin');
    $statuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected'];
    $where = ['1 = 1'];
    $params = [];

    if (isset($_GET['payment_view']) && $_GET['payment_view'] === '1') {
        $where[] = 'b.booking_status IN (\'Confirmed\', \'Completed\')';
    }
    $status = $_GET['status'] ?? 'all';
    if ($status !== 'all') {
        if (!is_string($status) || !in_array($status, $statuses, true)) {
            jsonResponse(false, null, 'Booking status filter is invalid.', 422);
        }
        $where[] = 'b.booking_status = :status';
        $params['status'] = $status;
    }
    $paymentStatus = $_GET['payment_status'] ?? 'all';
    if ($paymentStatus !== 'all') {
        if (!in_array($paymentStatus, ['Pending', 'Paid'], true)) {
            jsonResponse(false, null, 'Payment status filter is invalid.', 422);
        }
        $where[] = 'b.payment_status = :payment_status';
        $params['payment_status'] = $paymentStatus;
    }
    if (isset($_GET['package_id']) && $_GET['package_id'] !== 'all') {
        $packageId = filter_var($_GET['package_id'], FILTER_VALIDATE_INT);
        if ($packageId === false || $packageId < 1) {
            jsonResponse(false, null, 'Package filter is invalid.', 422);
        }
        $where[] = 'b.package_id = :package_id';
        $params['package_id'] = $packageId;
    }
    foreach (['date' => 'date', 'date_from' => 'date_from', 'date_to' => 'date_to'] as $queryKey => $paramKey) {
        if (isset($_GET[$queryKey]) && $_GET[$queryKey] !== '' && $_GET[$queryKey] !== 'all') {
            $date = $_GET[$queryKey];
            $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                jsonResponse(false, null, 'A date filter is invalid.', 422);
            }
            $where[] = 'd.travel_date ' . ($queryKey === 'date' ? '=' : ($queryKey === 'date_from' ? '>=' : '<=')) .
                ' :' . $paramKey;
            $params[$paramKey] = $date;
        }
    }
    $search = $_GET['search'] ?? '';
    if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
        jsonResponse(false, null, 'Search text must be 100 characters or fewer.', 422);
    }
    if (trim($search) !== '') {
        $where[] = 'LOWER(CONCAT_WS(\' \', b.reference, b.guest_name, b.email, p.name, p.code, p.nation)) LIKE :search';
        $params['search'] = '%' . mb_strtolower(trim($search), 'UTF-8') . '%';
    }

    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
    $perPage = filter_var($_GET['per_page'] ?? 25, FILTER_VALIDATE_INT);
    if ($page === false || $page < 1 || $perPage === false || $perPage < 1 || $perPage > 100) {
        jsonResponse(false, null, 'Pagination values are invalid.', 422);
    }
    $sortColumns = [
        'client' => 'b.guest_name',
        'travelDate' => 'd.travel_date',
        'guests' => 'b.guests',
        'total' => 'b.total_price',
        'createdAt' => 'b.created_at',
        'bookingStatus' => 'b.booking_status',
    ];
    $sortKey = $_GET['sort'] ?? 'createdAt';
    $directionInput = $_GET['direction'] ?? 'desc';
    if (!is_string($directionInput)) {
        jsonResponse(false, null, 'Sort options are invalid.', 422);
    }
    $direction = strtolower($directionInput);
    if (!is_string($sortKey) || !isset($sortColumns[$sortKey]) ||
        !in_array($direction, ['asc', 'desc'], true)) {
        jsonResponse(false, null, 'Sort options are invalid.', 422);
    }

    $filterSql = implode(' AND ', $where);
    $count = $pdo->prepare(
        'SELECT COUNT(*)
         FROM bookings b
         JOIN departures d ON d.id = b.departure_id
         JOIN packages p ON p.id = b.package_id
         WHERE ' . $filterSql
    );
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $offset = ($page - 1) * $perPage;
    $statement = $pdo->prepare(
        'SELECT b.id, b.reference, b.user_id, b.guest_name AS client, b.email, b.phone,
                b.package_id, p.code AS package_code, p.name AS package_name, p.nation,
                b.departure_id, d.travel_date, b.guests, b.total_price, b.booking_status,
                b.payment_status, b.payment_recorded_at, b.notes, b.created_at
         FROM bookings b
         JOIN departures d ON d.id = b.departure_id
         JOIN packages p ON p.id = b.package_id
         WHERE ' . $filterSql . '
         ORDER BY ' . $sortColumns[$sortKey] . ' ' . strtoupper($direction) . ', b.id DESC
         LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $statement->bindValue(':' . $key, $value);
    }
    $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    $rows = array_map('bookingView', $statement->fetchAll());

    $summaryQuery = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                SUM(CASE WHEN booking_status = \'Pending\' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN booking_status = \'Confirmed\' THEN 1 ELSE 0 END) AS confirmed,
                SUM(CASE WHEN booking_status = \'Confirmed\' THEN total_price ELSE 0 END) AS confirmed_revenue
         FROM bookings'
    );
    $summaryQuery->execute();
    $summary = $summaryQuery->fetch();

    jsonResponse(true, [
        'items' => $rows,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ],
        'summary' => [
            'total' => (int) $summary['total'],
            'pending' => (int) ($summary['pending'] ?? 0),
            'confirmed' => (int) ($summary['confirmed'] ?? 0),
            'confirmed_revenue' => (float) ($summary['confirmed_revenue'] ?? 0),
        ],
    ]);
}

/* Applies an allowed admin booking-state transition while serializing departure capacity changes. */
function updateBookingStatus(PDO $pdo, array $input): void
{
    requireRole('admin');
    $reference = requireString($input, 'reference', 32, 'Booking reference');
    $status = $input['status'] ?? null;
    $allowed = ['Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected'];
    if (!is_string($status) || !in_array($status, $allowed, true)) {
        jsonResponse(false, null, 'Booking status is invalid.', 422);
    }

    $lookup = $pdo->prepare('SELECT departure_id FROM bookings WHERE reference = :reference');
    $lookup->execute(['reference' => $reference]);
    $departureId = $lookup->fetchColumn();
    if ($departureId === false) {
        jsonResponse(false, null, 'Booking not found.', 404);
    }

    $pdo->beginTransaction();
    try {
        $departure = $pdo->prepare(
            'SELECT capacity, is_unavailable, travel_date
             FROM departures WHERE id = :id FOR UPDATE'
        );
        $departure->execute(['id' => (int) $departureId]);
        $departureRow = $departure->fetch();
        $bookingQuery = $pdo->prepare(
            'SELECT booking_status FROM bookings WHERE reference = :reference FOR UPDATE'
        );
        $bookingQuery->execute(['reference' => $reference]);
        $booking = $bookingQuery->fetch();
        if (!$departureRow || !$booking) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Booking not found.', 404);
        }

        $current = (string) $booking['booking_status'];
        $transitions = [
            'Pending' => ['Confirmed', 'Cancelled', 'Rejected'],
            'Confirmed' => ['Cancelled', 'Completed'],
            'Cancelled' => [],
            'Completed' => [],
            'Rejected' => [],
        ];
        if ($status !== $current && !in_array($status, $transitions[$current], true)) {
            $pdo->rollBack();
            jsonResponse(false, null, 'This booking cannot be changed from ' . $current . ' to ' . $status . '.', 409);
        }
        if ($status === 'Completed' && $departureRow['travel_date'] > date('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A future departure cannot be marked completed.', 409);
        }
        if ($status === 'Confirmed') {
            if ((int) $departureRow['is_unavailable'] === 1) {
                $pdo->rollBack();
                jsonResponse(false, null, 'This departure is unavailable and cannot be confirmed.', 409);
            }
            $held = $pdo->prepare(
                'SELECT COALESCE(SUM(guests), 0)
                 FROM bookings
                 WHERE departure_id = :departure_id
                   AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $held->execute(['departure_id' => (int) $departureId]);
            if ((int) $held->fetchColumn() > (int) $departureRow['capacity']) {
                $pdo->rollBack();
                jsonResponse(false, null, 'There is not enough remaining capacity to confirm this booking.', 409);
            }
        }

        $update = $pdo->prepare(
            'UPDATE bookings SET booking_status = :status WHERE reference = :reference'
        );
        $update->execute(['status' => $status, 'reference' => $reference]);
        $pdo->commit();
        jsonResponse(true, ['reference' => $reference, 'booking_status' => $status]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Records an administrative payment status without processing a payment. */
function recordBookingPayment(PDO $pdo, array $input): void
{
    requireRole('admin');
    $reference = requireString($input, 'reference', 32, 'Booking reference');
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'SELECT booking_status, payment_status
             FROM bookings WHERE reference = :reference FOR UPDATE'
        );
        $statement->execute(['reference' => $reference]);
        $booking = $statement->fetch();
        if (!$booking) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Booking not found.', 404);
        }
        if (!in_array($booking['booking_status'], ['Confirmed', 'Completed'], true)) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Only confirmed or completed bookings can be marked paid.', 409);
        }
        if ($booking['payment_status'] !== 'Paid') {
            $update = $pdo->prepare(
                'UPDATE bookings
                 SET payment_status = \'Paid\', payment_recorded_at = NOW()
                 WHERE reference = :reference'
            );
            $update->execute(['reference' => $reference]);
        }
        $pdo->commit();
        jsonResponse(true, ['reference' => $reference, 'payment_status' => 'Paid']);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Deletes an admin-selected booking and releases its held departure capacity. */
function deleteBooking(PDO $pdo): void
{
    requireRole('admin');
    $reference = requireString($_GET, 'reference', 32, 'Booking reference');
    $lookup = $pdo->prepare('SELECT departure_id FROM bookings WHERE reference = :reference');
    $lookup->execute(['reference' => $reference]);
    $departureId = $lookup->fetchColumn();
    if ($departureId === false) {
        jsonResponse(false, null, 'Booking not found.', 404);
    }

    $pdo->beginTransaction();
    try {
        $departure = $pdo->prepare('SELECT id FROM departures WHERE id = :id FOR UPDATE');
        $departure->execute(['id' => (int) $departureId]);
        $booking = $pdo->prepare('DELETE FROM bookings WHERE reference = :reference');
        $booking->execute(['reference' => $reference]);
        if ($booking->rowCount() !== 1) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Booking not found.', 404);
        }
        $pdo->commit();
        jsonResponse(true, ['deleted' => true]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Routes guest booking creation and all protected admin booking operations. */
function handleBookingsRequest(): void
{
    $pdo = database();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'GET') {
        listBookings($pdo);
        return;
    }

    requireCsrfToken();
    if ($method === 'POST') {
        $action = $_GET['action'] ?? 'create';
        $input = readJsonInput();
        if ($action === 'create') {
            createBooking($pdo, $input, false);
        }
        if ($action === 'admin-create') {
            requireRole('admin');
            createBooking($pdo, $input, true);
        }
        if ($action === 'status') {
            updateBookingStatus($pdo, $input);
        }
        if ($action === 'payment') {
            recordBookingPayment($pdo, $input);
        }
        jsonResponse(false, null, 'Booking action is not supported.', 400);
    }
    if ($method === 'DELETE') {
        deleteBooking($pdo);
    }

    header('Allow: GET, POST, DELETE');
    jsonResponse(false, null, 'Method not allowed.', 405);
}

try {
    handleBookingsRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
