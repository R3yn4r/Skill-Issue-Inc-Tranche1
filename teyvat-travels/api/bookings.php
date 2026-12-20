<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const INVOICE_DUE_DATE_RULE = [
    'days_after_booking' => 3,
    'days_before_departure' => 14,
];

/* Converts a database decimal price into integer cents without floating-point arithmetic. */
function priceToCents(string $price): int
{
    $parts = explode('.', $price, 2);
    return ((int) $parts[0] * 100) +
        (int) str_pad(substr($parts[1] ?? '0', 0, 2), 2, '0');
}

/* Creates a display-ready booking row from its customer, departure, package, and invoice records. */
function bookingView(array $row): array
{
    return [
        'booking_id' => (int) $row['booking_id'],
        'id' => (int) $row['booking_id'],
        'reference_no' => (string) $row['reference_no'],
        'reference' => (string) $row['reference_no'],
        'invoice_no' => (string) $row['invoice_no'],
        'invoiceNumber' => (string) $row['invoice_no'],
        'customer_id' => (int) $row['customer_id'],
        'customerType' => 'Customer',
        'client' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'contact_number' => (string) $row['contact_number'],
        'phone' => (string) $row['contact_number'],
        'package_id' => (int) $row['package_id'],
        'packageId' => (string) $row['package_id'],
        'package_code' => (string) $row['package_code'],
        'package_name' => (string) $row['package_name'],
        'nation' => (string) $row['nation'],
        'departure_id' => (int) $row['departure_id'],
        'travel_date' => (string) $row['departure_date'],
        'departure_date' => (string) $row['departure_date'],
        'travelDate' => (string) $row['departure_date'],
        'num_guests' => (int) $row['num_guests'],
        'guests' => (int) $row['num_guests'],
        'total' => (float) $row['total_amount'],
        'total_amount' => (float) $row['total_amount'],
        'total' => (float) $row['total_amount'],
        'amount_paid' => (float) $row['amount_paid'],
        'booking_status' => (string) $row['booking_status'],
        'bookingStatus' => (string) $row['booking_status'],
        'payment_status' => (string) $row['payment_status'],
        'paymentStatus' => (string) $row['payment_status'],
        'due_date' => (string) $row['due_date'],
        'reviewed_at' => $row['reviewed_at'] !== null ? (string) $row['reviewed_at'] : null,
        'created_at' => (string) $row['created_at'],
        'createdAt' => (string) $row['created_at'],
    ];
}

/* Generates a collision-checked server-side invoice or reference number. */
function newInvoiceIdentifier(PDO $pdo, string $column, string $prefix): string
{
    $lookupQueries = [
        'invoice_no' => 'SELECT invoice_id FROM invoices WHERE invoice_no = :value',
        'reference_no' => 'SELECT invoice_id FROM invoices WHERE reference_no = :value',
    ];
    if (!isset($lookupQueries[$column])) {
        throw new InvalidArgumentException('Unsupported invoice identifier column.');
    }
    $statement = $pdo->prepare($lookupQueries[$column]);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $number = $prefix . strtoupper(bin2hex(random_bytes(5)));
        $statement->execute(['value' => $number]);
        if (!$statement->fetch()) {
            return $number;
        }
    }
    throw new RuntimeException('Could not generate an available invoice identifier.');
}

/* Creates a customer booking, invoice, fare line, and every passenger in one locked transaction. */
function createBooking(PDO $pdo, array $input): void
{
    $session = requireLogin();
    $customerId = (int) $session['customer_id'];
    $departureId = requirePositiveInteger($input, 'departure_id', 'Departure', PHP_INT_MAX);
    $guestCount = requirePositiveInteger($input, 'num_guests', 'Guests', 100);
    $passengerInputs = $input['passengers'] ?? null;
    if (!is_array($passengerInputs) || count($passengerInputs) !== $guestCount) {
        jsonResponse(false, null, 'Enter exactly one passenger for each guest.', 422);
    }
    $passengers = [];
    foreach (array_values($passengerInputs) as $index => $passengerInput) {
        $passengers[] = validatePassengerFields($passengerInput, $index + 1);
    }
    $requestedPackageId = null;
    if (isset($input['package_id'])) {
        $requestedPackageId = filter_var($input['package_id'], FILTER_VALIDATE_INT);
        if ($requestedPackageId === false || $requestedPackageId < 1) {
            jsonResponse(false, null, 'Package is invalid.', 422);
        }
    }

    $pdo->beginTransaction();
    try {
        $departureQuery = $pdo->prepare(
            'SELECT d.departure_id, d.package_id, d.departure_date, d.total_slots, d.status,
                    p.package_name, p.base_price, p.max_group_size, p.status AS package_status
             FROM departures d
             JOIN tour_packages p ON p.package_id = d.package_id
             WHERE d.departure_id = :departure_id
             FOR UPDATE'
        );
        $departureQuery->execute(['departure_id' => $departureId]);
        $departure = $departureQuery->fetch();
        if (!$departure || ($requestedPackageId !== null &&
            (int) $departure['package_id'] !== (int) $requestedPackageId)) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Package or departure was not found.', 404);
        }
        if ($departure['status'] === 'Full') {
            $pdo->rollBack();
            jsonResponse(false, null, 'This departure is full.', 409);
        }
        if ($departure['package_status'] !== 'Active' || $departure['status'] !== 'Open' ||
            $departure['departure_date'] < date('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'This departure is not open for booking.', 422);
        }
        if ($guestCount > (int) $departure['max_group_size']) {
            $pdo->rollBack();
            jsonResponse(false, null, 'The guest count exceeds this package maximum group size.', 422);
        }

        $heldQuery = $pdo->prepare(
            'SELECT COALESCE(SUM(num_guests), 0)
             FROM bookings_reservations
             WHERE departure_id = :departure_id
               AND booking_status IN (\'Pending\', \'Confirmed\')'
        );
        $heldQuery->execute(['departure_id' => $departureId]);
        $available = (int) $departure['total_slots'] - (int) $heldQuery->fetchColumn();
        if ($guestCount > $available) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Only ' . max(0, $available) .
                ' slots remain for this departure.', 409);
        }

        $unitPriceCents = priceToCents((string) $departure['base_price']);
        $totalCents = $unitPriceCents * $guestCount;
        if ($totalCents > 9999999999) {
            $pdo->rollBack();
            jsonResponse(false, null, 'The invoice total exceeds the supported amount.', 422);
        }
        $totalAmount = intdiv($totalCents, 100) . '.' .
            str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT);
        $issued = new DateTimeImmutable('today');
        $bookingDue = $issued->modify('+' . INVOICE_DUE_DATE_RULE['days_after_booking'] . ' days');
        $departureDue = (new DateTimeImmutable((string) $departure['departure_date']))
            ->modify('-' . INVOICE_DUE_DATE_RULE['days_before_departure'] . ' days');
        $dueDate = $bookingDue < $departureDue ? $bookingDue : $departureDue;
        $invoiceNo = newInvoiceIdentifier($pdo, 'invoice_no', 'INV-');
        $referenceNo = newInvoiceIdentifier($pdo, 'reference_no', 'TT-');

        $bookingInsert = $pdo->prepare(
            'INSERT INTO bookings_reservations
              (customer_id, departure_id, reviewed_by, num_guests, booking_status)
             VALUES
              (:customer_id, :departure_id, NULL, :num_guests, \'Pending\')'
        );
        $bookingInsert->execute([
            'customer_id' => $customerId,
            'departure_id' => $departureId,
            'num_guests' => $guestCount,
        ]);
        $bookingId = (int) $pdo->lastInsertId();

        $invoiceInsert = $pdo->prepare(
            'INSERT INTO invoices
              (booking_id, invoice_no, issue_date, due_date, total_amount, amount_paid,
               payment_status, reference_no)
             VALUES
              (:booking_id, :invoice_no, :issue_date, :due_date, :total_amount, 0.00,
               \'Unpaid\', :reference_no)'
        );
        $invoiceInsert->execute([
            'booking_id' => $bookingId,
            'invoice_no' => $invoiceNo,
            'issue_date' => $issued->format('Y-m-d'),
            'due_date' => $dueDate->format('Y-m-d'),
            'total_amount' => $totalAmount,
            'reference_no' => $referenceNo,
        ]);
        $invoiceId = (int) $pdo->lastInsertId();

        $itemInsert = $pdo->prepare(
            'INSERT INTO invoice_items
              (invoice_id, description, quantity, unit_price, line_total)
             VALUES
              (:invoice_id, :description, :quantity, :unit_price, :line_total)'
        );
        $itemInsert->execute([
            'invoice_id' => $invoiceId,
            'description' => 'Package fare: ' . $departure['package_name'],
            'quantity' => $guestCount,
            'unit_price' => $departure['base_price'],
            'line_total' => $totalAmount,
        ]);

        $passengerInsert = $pdo->prepare(
            'INSERT INTO passengers (booking_id, full_name, age, contact_number, notes)
             VALUES (:booking_id, :full_name, :age, :contact_number, :notes)'
        );
        foreach ($passengers as $passenger) {
            $passengerInsert->execute($passenger + ['booking_id' => $bookingId]);
        }

        $newStatus = $guestCount === $available ? 'Full' : 'Open';
        $departureUpdate = $pdo->prepare(
            'UPDATE departures SET status = :status WHERE departure_id = :departure_id'
        );
        $departureUpdate->execute(['status' => $newStatus, 'departure_id' => $departureId]);
        $pdo->commit();

        jsonResponse(true, [
            'booking_id' => $bookingId,
            'invoice_no' => $invoiceNo,
            'reference_no' => $referenceNo,
            'departure_date' => (string) $departure['departure_date'],
            'num_guests' => $guestCount,
            'total_amount' => (float) $totalAmount,
            'due_date' => $dueDate->format('Y-m-d'),
            'booking_status' => 'Pending',
            'payment_status' => 'Unpaid',
        ], null, 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Lists and filters admin bookings with invoice references and live payment status. */
function listBookings(PDO $pdo): void
{
    requireRole('admin');
    $where = ['1 = 1'];
    $params = [];
    $status = $_GET['status'] ?? 'all';
    if ($status !== 'all') {
        if (!is_string($status) ||
            !in_array($status, ['Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected'], true)) {
            jsonResponse(false, null, 'Booking status filter is invalid.', 422);
        }
        $where[] = 'b.booking_status = :booking_status';
        $params['booking_status'] = $status;
    }
    $paymentStatus = $_GET['payment_status'] ?? 'all';
    if ($paymentStatus !== 'all') {
        if (!is_string($paymentStatus) ||
            !in_array($paymentStatus, ['Unpaid', 'Partially Paid', 'Paid', 'Overdue'], true)) {
            jsonResponse(false, null, 'Payment status filter is invalid.', 422);
        }
        $where[] = '(CASE WHEN i.amount_paid >= i.total_amount THEN \'Paid\'
                      WHEN i.due_date < CURDATE() THEN \'Overdue\'
                      WHEN i.amount_paid > 0 THEN \'Partially Paid\'
                      ELSE \'Unpaid\' END) = :payment_status';
        $params['payment_status'] = $paymentStatus;
    }
    $packageId = $_GET['package_id'] ?? null;
    if ($packageId !== null && $packageId !== '' && $packageId !== 'all') {
        $packageId = filter_var($packageId, FILTER_VALIDATE_INT);
        if ($packageId === false || $packageId < 1) {
            jsonResponse(false, null, 'Package filter is invalid.', 422);
        }
        $where[] = 'p.package_id = :package_id';
        $params['package_id'] = $packageId;
    }
    $dateFilters = [
        'date_from' => ['sql' => 'd.departure_date >= :date_from', 'parameter' => 'date_from'],
        'date_to' => ['sql' => 'd.departure_date <= :date_to', 'parameter' => 'date_to'],
    ];
    foreach ($dateFilters as $key => $filter) {
        $value = $_GET[$key] ?? null;
        if ($value !== null && $value !== '') {
            $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) {
                jsonResponse(false, null, 'A date filter is invalid.', 422);
            }
            $where[] = $filter['sql'];
            $params[$filter['parameter']] = $value;
        }
    }
    $search = $_GET['search'] ?? '';
    if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
        jsonResponse(false, null, 'Search text must be 100 characters or fewer.', 422);
    }
    if (trim($search) !== '') {
        $where[] = 'LOWER(CONCAT_WS(\' \', i.reference_no, i.invoice_no,
                     c.full_name, c.email, p.package_name, p.package_code)) LIKE :search';
        $params['search'] = '%' . mb_strtolower(trim($search), 'UTF-8') . '%';
    }
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
    $perPage = filter_var($_GET['per_page'] ?? 25, FILTER_VALIDATE_INT);
    if ($page === false || $page < 1 || $perPage === false || $perPage < 1 || $perPage > 100) {
        jsonResponse(false, null, 'Pagination values are invalid.', 422);
    }
    $sortColumns = [
        'client' => 'c.full_name',
        'travelDate' => 'd.departure_date',
        'guests' => 'b.num_guests',
        'total' => 'i.total_amount',
        'createdAt' => 'b.created_at',
        'bookingStatus' => 'b.booking_status',
    ];
    $sortDirections = [
        'asc' => 'ASC',
        'desc' => 'DESC',
    ];
    $sortKey = $_GET['sort'] ?? 'createdAt';
    $direction = $_GET['direction'] ?? 'desc';
    $directionKey = is_string($direction) ? strtolower($direction) : '';
    if (!is_string($sortKey) || !isset($sortColumns[$sortKey]) ||
        !isset($sortDirections[$directionKey])) {
        jsonResponse(false, null, 'Sort options are invalid.', 422);
    }

    $filterSql = implode(' AND ', $where);
    $count = $pdo->prepare(
        'SELECT COUNT(*)
         FROM bookings_reservations b
         JOIN customers c ON c.customer_id = b.customer_id
         JOIN departures d ON d.departure_id = b.departure_id
         JOIN tour_packages p ON p.package_id = d.package_id
         JOIN invoices i ON i.booking_id = b.booking_id
         WHERE ' . $filterSql
    );
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $statement = $pdo->prepare(
        'SELECT b.booking_id, b.customer_id, c.full_name, c.email, c.contact_number,
                d.departure_id, d.departure_date, p.package_id, p.package_code, p.package_name, p.nation,
                b.num_guests, b.booking_status, b.reviewed_at, b.created_at,
                i.invoice_no, i.reference_no, i.due_date, i.total_amount, i.amount_paid,
                CASE WHEN i.amount_paid >= i.total_amount THEN \'Paid\'
                     WHEN i.due_date < CURDATE() THEN \'Overdue\'
                     WHEN i.amount_paid > 0 THEN \'Partially Paid\'
                     ELSE \'Unpaid\' END AS payment_status
         FROM bookings_reservations b
         JOIN customers c ON c.customer_id = b.customer_id
         JOIN departures d ON d.departure_id = b.departure_id
         JOIN tour_packages p ON p.package_id = d.package_id
         JOIN invoices i ON i.booking_id = b.booking_id
         WHERE ' . $filterSql . '
         ORDER BY ' . $sortColumns[$sortKey] . ' ' . $sortDirections[$directionKey] . ', b.booking_id DESC
         LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $statement->bindValue(':' . $key, $value);
    }
    $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    $items = array_map('bookingView', $statement->fetchAll());
    jsonResponse(true, [
        'items' => $items,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ],
    ]);
}

/* Returns the authorized director detail view for one booking and its invoice items. */
function bookingDetails(PDO $pdo): void
{
    requireRole('admin');
    $bookingId = filter_var($_GET['booking_id'] ?? null, FILTER_VALIDATE_INT);
    if ($bookingId === false || $bookingId < 1) {
        jsonResponse(false, null, 'Booking ID is invalid.', 422);
    }

    $bookingQuery = $pdo->prepare(
        'SELECT b.booking_id, b.num_guests, b.booking_status, d.departure_date,
                i.invoice_id, i.invoice_no, i.due_date, i.total_amount, i.amount_paid,
                CASE WHEN i.amount_paid >= i.total_amount THEN \'Paid\'
                     WHEN i.due_date < CURDATE() THEN \'Overdue\'
                     WHEN i.amount_paid > 0 THEN \'Partially Paid\'
                     ELSE \'Unpaid\' END AS payment_status
         FROM bookings_reservations b
         JOIN departures d ON d.departure_id = b.departure_id
         JOIN invoices i ON i.booking_id = b.booking_id
         WHERE b.booking_id = :booking_id'
    );
    $bookingQuery->execute(['booking_id' => $bookingId]);
    $booking = $bookingQuery->fetch();
    if (!$booking) {
        jsonResponse(false, null, 'Booking was not found.', 404);
    }

    $passengerQuery = $pdo->prepare(
        'SELECT passenger_id, full_name, age, contact_number, notes
         FROM passengers WHERE booking_id = :booking_id ORDER BY passenger_id'
    );
    $passengerQuery->execute(['booking_id' => $bookingId]);
    $itemQuery = $pdo->prepare(
        'SELECT description, quantity, unit_price, line_total
         FROM invoice_items WHERE invoice_id = :invoice_id ORDER BY item_id'
    );
    $itemQuery->execute(['invoice_id' => $booking['invoice_id']]);

    jsonResponse(true, [
        'booking' => [
            'booking_id' => (int) $booking['booking_id'],
            'num_guests' => (int) $booking['num_guests'],
            'booking_status' => (string) $booking['booking_status'],
            'departure_date' => (string) $booking['departure_date'],
            'invoice_no' => (string) $booking['invoice_no'],
            'due_date' => (string) $booking['due_date'],
            'total_amount' => (float) $booking['total_amount'],
            'amount_paid' => (float) $booking['amount_paid'],
            'payment_status' => (string) $booking['payment_status'],
        ],
        'passengers' => $passengerQuery->fetchAll(),
        'items' => $itemQuery->fetchAll(),
    ]);
}

/* Edits one passenger without changing booking or invoice quantities. */
function updateBookingPassenger(PDO $pdo, array $input): void
{
    requireRole('admin');
    $passengerId = requirePositiveInteger($input, 'passenger_id', 'Passenger', PHP_INT_MAX);
    $passenger = validatePassengerFields($input, 1);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            'SELECT p.passenger_id, b.booking_status, d.departure_date
             FROM passengers p
             JOIN bookings_reservations b ON b.booking_id = p.booking_id
             JOIN departures d ON d.departure_id = b.departure_id
             WHERE p.passenger_id = :passenger_id FOR UPDATE'
        );
        $find->execute(['passenger_id' => $passengerId]);
        $current = $find->fetch();
        if (!$current) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Passenger was not found.', 404);
        }
        if (!in_array($current['booking_status'], ['Pending', 'Confirmed'], true) ||
            $current['departure_date'] < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Passengers can only be edited for active upcoming bookings.', 409);
        }
        $update = $pdo->prepare(
            'UPDATE passengers SET full_name = :full_name, age = :age,
             contact_number = :contact_number, notes = :notes
             WHERE passenger_id = :passenger_id'
        );
        $update->execute($passenger + ['passenger_id' => $passengerId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    jsonResponse(true, ['passenger_id' => $passengerId]);
}

/* Removes one unpaid passenger while atomically adjusting seats and fare quantities. */
function deleteBookingPassenger(PDO $pdo, array $input): void
{
    requireRole('admin');
    $passengerId = requirePositiveInteger($input, 'passenger_id', 'Passenger', PHP_INT_MAX);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            'SELECT p.passenger_id, b.booking_id, b.num_guests, b.departure_id,
                    b.booking_status, d.departure_date, d.total_slots, d.status AS departure_status,
                    i.invoice_id, i.total_amount, i.amount_paid
             FROM passengers p
             JOIN bookings_reservations b ON b.booking_id = p.booking_id
             JOIN departures d ON d.departure_id = b.departure_id
             JOIN invoices i ON i.booking_id = b.booking_id
             WHERE p.passenger_id = :passenger_id FOR UPDATE'
        );
        $find->execute(['passenger_id' => $passengerId]);
        $current = $find->fetch();
        if (!$current) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Passenger was not found.', 404);
        }
        if (!in_array($current['booking_status'], ['Pending', 'Confirmed'], true) ||
            $current['departure_date'] < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Passengers can only be removed from active upcoming bookings.', 409);
        }
        if ((float) $current['amount_paid'] > 0) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A passenger cannot be removed after any invoice payment has been recorded.', 409);
        }
        $guestCount = (int) $current['num_guests'];
        if ($guestCount <= 1) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A booking must keep at least one passenger.', 409);
        }

        $itemsQuery = $pdo->prepare(
            'SELECT item_id, description, quantity, unit_price
             FROM invoice_items WHERE invoice_id = :invoice_id ORDER BY item_id FOR UPDATE'
        );
        $itemsQuery->execute(['invoice_id' => $current['invoice_id']]);
        $items = $itemsQuery->fetchAll();
        $fareItem = null;
        foreach ($items as $item) {
            if (strpos((string) $item['description'], 'Package fare: ') === 0) {
                if ($fareItem !== null) {
                    $pdo->rollBack();
                    jsonResponse(false, null, 'The invoice has multiple package fare lines and cannot be adjusted safely.', 409);
                }
                $fareItem = $item;
            }
        }
        if ($fareItem === null && count($items) === 1) {
            $fareItem = $items[0];
        }
        if ($fareItem === null || (int) $fareItem['quantity'] !== $guestCount) {
            $pdo->rollBack();
            jsonResponse(false, null, 'The invoice items do not match the booking passenger count.', 409);
        }

        $newGuestCount = $guestCount - 1;
        $unitPriceCents = priceToCents((string) $fareItem['unit_price']);
        $totalCents = priceToCents((string) $current['total_amount']);
        if ($unitPriceCents < 0 || $totalCents < $unitPriceCents) {
            $pdo->rollBack();
            jsonResponse(false, null, 'The invoice total cannot be adjusted safely.', 409);
        }
        $newTotalCents = $totalCents - $unitPriceCents;
        $amount = static function (int $cents): string {
            return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        };

        $delete = $pdo->prepare('DELETE FROM passengers WHERE passenger_id = :passenger_id');
        $delete->execute(['passenger_id' => $passengerId]);
        $bookingUpdate = $pdo->prepare(
            'UPDATE bookings_reservations SET num_guests = :num_guests WHERE booking_id = :booking_id'
        );
        $bookingUpdate->execute([
            'num_guests' => $newGuestCount,
            'booking_id' => $current['booking_id'],
        ]);
        $itemUpdate = $pdo->prepare(
            'UPDATE invoice_items SET quantity = :quantity, line_total = :line_total WHERE item_id = :item_id'
        );
        $itemUpdate->execute([
            'quantity' => $newGuestCount,
            'line_total' => $amount($unitPriceCents * $newGuestCount),
            'item_id' => $fareItem['item_id'],
        ]);
        $invoiceUpdate = $pdo->prepare(
            'UPDATE invoices SET total_amount = :total_amount,
             payment_status = CASE WHEN due_date < CURDATE() THEN \'Overdue\' ELSE \'Unpaid\' END
             WHERE invoice_id = :invoice_id'
        );
        $invoiceUpdate->execute([
            'total_amount' => $amount($newTotalCents),
            'invoice_id' => $current['invoice_id'],
        ]);

        if ($current['departure_status'] !== 'Closed') {
            $heldQuery = $pdo->prepare(
                'SELECT COALESCE(SUM(num_guests), 0)
                 FROM bookings_reservations
                 WHERE departure_id = :departure_id AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $heldQuery->execute(['departure_id' => $current['departure_id']]);
            $heldSeats = (int) $heldQuery->fetchColumn();
            $departureUpdate = $pdo->prepare(
                'UPDATE departures SET status = :status WHERE departure_id = :departure_id'
            );
            $departureUpdate->execute([
                'status' => $heldSeats >= (int) $current['total_slots'] ? 'Full' : 'Open',
                'departure_id' => $current['departure_id'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    jsonResponse(true, [
        'passenger_id' => $passengerId,
        'num_guests' => $newGuestCount,
        'total_amount' => (float) $amount($newTotalCents),
    ]);
}

/* Updates an admin-reviewed booking status and stamps the reviewer and review time. */
function updateBookingStatus(PDO $pdo, array $input): void
{
    $admin = requireRole('admin');
    $reference = requireString($input, 'reference_no', 20, 'Booking reference');
    $status = $input['status'] ?? null;
    $statuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected'];
    if (!is_string($status) || !in_array($status, $statuses, true)) {
        jsonResponse(false, null, 'Booking status is invalid.', 422);
    }

    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            'SELECT b.booking_id, b.departure_id, b.booking_status, d.status AS departure_status,
                    d.total_slots, d.departure_date, b.num_guests, i.reference_no
             FROM bookings_reservations b
             JOIN departures d ON d.departure_id = b.departure_id
             JOIN invoices i ON i.booking_id = b.booking_id
             WHERE i.reference_no = :reference_no
             FOR UPDATE'
        );
        $find->execute(['reference_no' => $reference]);
        $booking = $find->fetch();
        if (!$booking) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Booking not found.', 404);
        }
        if ($status === 'Completed' && $booking['departure_date'] > date('Y-m-d')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A future departure cannot be marked completed.', 409);
        }
        if (in_array($status, ['Pending', 'Confirmed'], true)) {
            if ($booking['departure_status'] === 'Closed') {
                $pdo->rollBack();
                jsonResponse(false, null, 'This departure is closed and cannot hold bookings.', 409);
            }
            $held = $pdo->prepare(
                'SELECT COALESCE(SUM(num_guests), 0)
                 FROM bookings_reservations
                 WHERE departure_id = :departure_id
                   AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $held->execute(['departure_id' => (int) $booking['departure_id']]);
            $projectedHeld = (int) $held->fetchColumn();
            if (!in_array($booking['booking_status'], ['Pending', 'Confirmed'], true)) {
                $projectedHeld += (int) $booking['num_guests'];
            }
            if ($projectedHeld > (int) $booking['total_slots']) {
                $pdo->rollBack();
                jsonResponse(false, null, 'There is not enough remaining capacity for this booking status.', 409);
            }
        }
        $update = $pdo->prepare(
            'UPDATE bookings_reservations
             SET booking_status = :status, reviewed_by = :reviewed_by, reviewed_at = NOW()
             WHERE booking_id = :booking_id'
        );
        $update->execute([
            'status' => $status,
            'reviewed_by' => (int) $admin['admin_id'],
            'booking_id' => (int) $booking['booking_id'],
        ]);
        if ($booking['departure_status'] !== 'Closed' &&
            (in_array($booking['booking_status'], ['Pending', 'Confirmed'], true) !==
             in_array($status, ['Pending', 'Confirmed'], true))) {
            $remaining = $pdo->prepare(
                'SELECT COALESCE(SUM(num_guests), 0)
                 FROM bookings_reservations
                 WHERE departure_id = :departure_id
                   AND booking_id <> :booking_id
                   AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $remaining->execute([
                'departure_id' => (int) $booking['departure_id'],
                'booking_id' => (int) $booking['booking_id'],
            ]);
            $heldGuests = (int) $remaining->fetchColumn();
            if (in_array($status, ['Pending', 'Confirmed'], true)) {
                $heldGuests += (int) $booking['num_guests'];
            }
            $departureStatus = $heldGuests >= (int) $booking['total_slots']
                ? 'Full' : 'Open';
            $departureUpdate = $pdo->prepare(
                'UPDATE departures SET status = :status WHERE departure_id = :departure_id'
            );
            $departureUpdate->execute([
                'status' => $departureStatus,
                'departure_id' => (int) $booking['departure_id'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    jsonResponse(true, ['reference_no' => $reference, 'booking_status' => $status]);
}

/* Records an admin payment amount and derives the invoice's stored unpaid/partial/paid status. */
function recordBookingPayment(PDO $pdo, array $input): void
{
    requireRole('admin');
    $reference = requireString($input, 'reference_no', 20, 'Booking reference');
    $amountRaw = $input['amount_paid'] ?? null;
    if ((!is_string($amountRaw) && !is_int($amountRaw) && !is_float($amountRaw)) ||
        !preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/', (string) $amountRaw)) {
        jsonResponse(false, null, 'Paid amount must be a non-negative amount with up to two decimals.', 422);
    }
    $amount = number_format((float) $amountRaw, 2, '.', '');

    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            'SELECT invoice_id, total_amount FROM invoices
             WHERE reference_no = :reference_no FOR UPDATE'
        );
        $find->execute(['reference_no' => $reference]);
        $invoice = $find->fetch();
        if (!$invoice) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Invoice not found.', 404);
        }
        $amountCents = priceToCents($amount);
        $totalCents = priceToCents((string) $invoice['total_amount']);
        if ($amountCents > $totalCents) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Amount paid cannot exceed the invoice total.', 422);
        }
        $status = $amountCents >= $totalCents
            ? 'Paid'
            : ($amountCents > 0 ? 'Partially Paid' : 'Unpaid');
        $update = $pdo->prepare(
            'UPDATE invoices
             SET amount_paid = :amount_paid, payment_status = :payment_status
             WHERE invoice_id = :invoice_id'
        );
        $update->execute([
            'amount_paid' => $amount,
            'payment_status' => $status,
            'invoice_id' => (int) $invoice['invoice_id'],
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    jsonResponse(true, ['reference_no' => $reference, 'amount_paid' => (float) $amount, 'payment_status' => $status]);
}

/* Routes the customer booking transaction and admin queue/status/payment actions with CSRF on writes. */
function handleBookingsRequest(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $action = $_GET['action'] ?? '';

    /* Authorize protected booking routes before opening a database connection. */
    if ($method === 'GET') {
        requireRole('admin');
    } elseif ($method === 'POST' && $action === 'create') {
        requireLogin();
    } elseif (($method === 'POST' && in_array($action, ['status', 'payment', 'admin-create'], true)) ||
        (in_array($method, ['PUT', 'DELETE'], true) && $action === 'passenger')) {
        requireRole('admin');
    }

    $pdo = database();
    if ($method === 'GET') {
        if ($action === 'details') {
            bookingDetails($pdo);
        } else {
            listBookings($pdo);
        }
        return;
    }

    requireCsrfToken();
    if ($method === 'PUT' && $action === 'passenger') {
        updateBookingPassenger($pdo, readJsonInput());
        return;
    }
    if ($method === 'DELETE' && $action === 'passenger') {
        deleteBookingPassenger($pdo, readJsonInput());
        return;
    }
    if ($method === 'POST' && $action === 'create') {
        createBooking($pdo, readJsonInput());
        return;
    }
    if ($method === 'POST' && $action === 'status') {
        requireRole('admin');
        updateBookingStatus($pdo, readJsonInput());
        return;
    }
    if ($method === 'POST' && $action === 'payment') {
        requireRole('admin');
        recordBookingPayment($pdo, readJsonInput());
        return;
    }
    if ($method === 'POST' && $action === 'admin-create') {
        requireRole('admin');
        jsonResponse(false, null, 'Guest and staff-created bookings are not supported.', 422);
    }
    header('Allow: GET, POST, PUT, DELETE');
    jsonResponse(false, null, 'Method or action not supported.', 405);
}

try {
    handleBookingsRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
