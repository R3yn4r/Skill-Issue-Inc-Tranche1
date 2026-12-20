<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Validates a future calendar date from the administrator's availability page. */
function requireDepartureDate(array $input, string $key): string
{
    $value = requireString($input, $key, 10, 'Departure date');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || $value <= date('Y-m-d')) {
        jsonResponse(false, null, 'Departure date must be a valid future date.', 422);
    }
    return $value;
}

/* Lists ERD departures, held customer counts, and invoice references for the admin calendar. */
function listDepartures(PDO $pdo): void
{
    requireRole('admin');
    if (($_GET['action'] ?? '') === 'reservations') {
        $packageId = filter_var($_GET['package_id'] ?? null, FILTER_VALIDATE_INT);
        $dateValue = $_GET['date'] ?? null;
        $date = is_string($dateValue)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue)
            : false;
        if ($packageId === false || $packageId < 1 || !$date ||
            $date->format('Y-m-d') !== $dateValue) {
            jsonResponse(false, null, 'Package and valid departure date are required.', 422);
        }
        $statement = $pdo->prepare(
            'SELECT i.reference_no AS reference, c.full_name AS client,
                    b.num_guests AS guests, b.booking_status
             FROM bookings_reservations b
             JOIN customers c ON c.customer_id = b.customer_id
             JOIN invoices i ON i.booking_id = b.booking_id
             JOIN departures d ON d.departure_id = b.departure_id
             WHERE d.package_id = :package_id AND d.departure_date = :departure_date
               AND b.booking_status IN (\'Pending\', \'Confirmed\')
             ORDER BY b.created_at ASC'
        );
        $statement->execute([
            'package_id' => $packageId,
            'departure_date' => $dateValue,
        ]);
        jsonResponse(true, $statement->fetchAll());
    }

    $where = ['1 = 1'];
    $params = [];
    if (isset($_GET['package_id'])) {
        $packageId = filter_var($_GET['package_id'], FILTER_VALIDATE_INT);
        if ($packageId === false || $packageId < 1) {
            jsonResponse(false, null, 'Package filter is invalid.', 422);
        }
        $where[] = 'd.package_id = :package_id';
        $params['package_id'] = $packageId;
    }
    $dateFilters = [
        'from' => ['sql' => 'd.departure_date >= :from', 'parameter' => 'from'],
        'to' => ['sql' => 'd.departure_date <= :to', 'parameter' => 'to'],
    ];
    foreach ($dateFilters as $key => $filter) {
        $value = $_GET[$key] ?? null;
        if ($value !== null && $value !== '') {
            $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) {
                jsonResponse(false, null, 'Departure date range is invalid.', 422);
            }
            $where[] = $filter['sql'];
            $params[$filter['parameter']] = $value;
        }
    }

    $statement = $pdo->prepare(
        'SELECT d.departure_id, d.package_id, d.departure_date, d.total_slots, d.status,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Pending\' THEN b.num_guests ELSE 0 END), 0) AS pending_guests,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' THEN b.num_guests ELSE 0 END), 0) AS confirmed_guests,
                COALESCE(SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                                  THEN b.num_guests ELSE 0 END), 0) AS held_guests
         FROM departures d
         LEFT JOIN bookings_reservations b ON b.departure_id = d.departure_id
         WHERE ' . implode(' AND ', $where) . '
         GROUP BY d.departure_id, d.package_id, d.departure_date, d.total_slots, d.status
         ORDER BY d.departure_date ASC'
    );
    $statement->execute($params);
    $rows = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['departure_id'],
            'departure_id' => (int) $row['departure_id'],
            'packageId' => (string) $row['package_id'],
            'package_id' => (int) $row['package_id'],
            'date' => (string) $row['departure_date'],
            'departure_date' => (string) $row['departure_date'],
            'maxCapacity' => (int) $row['total_slots'],
            'total_slots' => (int) $row['total_slots'],
            'status' => (string) $row['status'],
            'isUnavailable' => $row['status'] === 'Closed',
            'pending' => (int) $row['pending_guests'],
            'confirmed' => (int) $row['confirmed_guests'],
            'held' => (int) $row['held_guests'],
        ];
    }, $statement->fetchAll());
    jsonResponse(true, $rows);
}

/* Creates or updates a departure while locking its package and preserving held seats. */
function saveDeparture(PDO $pdo, array $input): void
{
    requireRole('admin');
    $packageId = requirePositiveInteger($input, 'package_id', 'Package', PHP_INT_MAX);
    $departureDate = requireDepartureDate($input, 'departure_date');
    $totalSlots = requirePositiveInteger($input, 'total_slots', 'Total slots', 1000000);
    $status = $input['status'] ?? 'Open';
    if (!is_string($status) || !in_array($status, ['Open', 'Full', 'Closed'], true)) {
        jsonResponse(false, null, 'Departure status must be Open, Full, or Closed.', 422);
    }

    $pdo->beginTransaction();
    try {
        $package = $pdo->prepare(
            'SELECT package_id FROM tour_packages WHERE package_id = :package_id FOR UPDATE'
        );
        $package->execute(['package_id' => $packageId]);
        if (!$package->fetch()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Package not found.', 404);
        }
        $existing = $pdo->prepare(
            'SELECT departure_id FROM departures
             WHERE package_id = :package_id AND departure_date = :departure_date
             LIMIT 1 FOR UPDATE'
        );
        $existing->execute([
            'package_id' => $packageId,
            'departure_date' => $departureDate,
        ]);
        $departureId = $existing->fetchColumn();
        $created = $departureId === false;
        $held = 0;
        if (!$created) {
            $heldQuery = $pdo->prepare(
                'SELECT COALESCE(SUM(num_guests), 0)
                 FROM bookings_reservations
                 WHERE departure_id = :departure_id
                   AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $heldQuery->execute(['departure_id' => (int) $departureId]);
            $held = (int) $heldQuery->fetchColumn();
        }
        if ($totalSlots < $held) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Total slots cannot be lower than the ' . $held .
                ' guests held by Pending and Confirmed bookings.', 409);
        }

        if ($created) {
            $insert = $pdo->prepare(
                'INSERT INTO departures (package_id, departure_date, total_slots, status)
                 VALUES (:package_id, :departure_date, :total_slots, :status)'
            );
            $insert->execute([
                'package_id' => $packageId,
                'departure_date' => $departureDate,
                'total_slots' => $totalSlots,
                'status' => $status,
            ]);
            $departureId = (int) $pdo->lastInsertId();
        } else {
            $update = $pdo->prepare(
                'UPDATE departures SET total_slots = :total_slots, status = :status
                 WHERE departure_id = :departure_id'
            );
            $update->execute([
                'total_slots' => $totalSlots,
                'status' => $status,
                'departure_id' => (int) $departureId,
            ]);
        }
        $pdo->commit();
        jsonResponse(true, [
            'id' => (int) $departureId,
            'departure_id' => (int) $departureId,
            'packageId' => (string) $packageId,
            'package_id' => $packageId,
            'date' => $departureDate,
            'departure_date' => $departureDate,
            'maxCapacity' => $totalSlots,
            'total_slots' => $totalSlots,
            'status' => $status,
            'isUnavailable' => $status === 'Closed',
            'held' => $held,
        ], null, $created ? 201 : 200);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Updates an existing departure's status or slot total without reducing capacity below held guests. */
function updateDeparture(PDO $pdo, int $departureId, array $input): void
{
    requireRole('admin');
    $totalSlots = requirePositiveInteger($input, 'total_slots', 'Total slots', 1000000);
    $status = $input['status'] ?? null;
    if (!is_string($status) || !in_array($status, ['Open', 'Full', 'Closed'], true)) {
        jsonResponse(false, null, 'Departure status must be Open, Full, or Closed.', 422);
    }

    $pdo->beginTransaction();
    try {
        $departure = $pdo->prepare(
            'SELECT departure_id FROM departures WHERE departure_id = :id FOR UPDATE'
        );
        $departure->execute(['id' => $departureId]);
        if (!$departure->fetch()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Departure not found.', 404);
        }
        $heldQuery = $pdo->prepare(
            'SELECT COALESCE(SUM(num_guests), 0)
             FROM bookings_reservations
             WHERE departure_id = :id
               AND booking_status IN (\'Pending\', \'Confirmed\')'
        );
        $heldQuery->execute(['id' => $departureId]);
        $held = (int) $heldQuery->fetchColumn();
        if ($totalSlots < $held) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Total slots cannot be lower than the ' . $held .
                ' guests held by Pending and Confirmed bookings.', 409);
        }
        $update = $pdo->prepare(
            'UPDATE departures SET total_slots = :total_slots, status = :status
             WHERE departure_id = :departure_id'
        );
        $update->execute([
            'total_slots' => $totalSlots,
            'status' => $status,
            'departure_id' => $departureId,
        ]);
        $pdo->commit();
        jsonResponse(true, [
            'id' => $departureId,
            'departure_id' => $departureId,
            'maxCapacity' => $totalSlots,
            'total_slots' => $totalSlots,
            'status' => $status,
            'isUnavailable' => $status === 'Closed',
            'held' => $held,
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Deletes an unbooked departure after locking it to avoid racing a new reservation. */
function deleteDeparture(PDO $pdo, int $departureId): void
{
    requireRole('admin');
    $pdo->beginTransaction();
    try {
        $check = $pdo->prepare(
            'SELECT departure_id FROM departures WHERE departure_id = :departure_id FOR UPDATE'
        );
        $check->execute(['departure_id' => $departureId]);
        if (!$check->fetch()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Departure not found.', 404);
        }
        $bookings = $pdo->prepare(
            'SELECT COUNT(*) FROM bookings_reservations WHERE departure_id = :departure_id'
        );
        $bookings->execute(['departure_id' => $departureId]);
        if ((int) $bookings->fetchColumn() > 0) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A departure with booking history cannot be deleted.', 409);
        }
        $delete = $pdo->prepare(
            'DELETE FROM departures WHERE departure_id = :departure_id'
        );
        $delete->execute(['departure_id' => $departureId]);
        $pdo->commit();
        jsonResponse(true, ['deleted' => true]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Routes the admin calendar's read and mutation operations through role and CSRF guards. */
function handleDeparturesRequest(): void
{
    /* Departures and reservation data are admin-only; authorize before database work. */
    requireRole('admin');
    $pdo = database();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'GET') {
        listDepartures($pdo);
        return;
    }
    requireCsrfToken();
    if ($method === 'POST') {
        saveDeparture($pdo, readJsonInput());
        return;
    }
    if ($method === 'PUT') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid departure id is required.', 422);
        }
        updateDeparture($pdo, $id, readJsonInput());
        return;
    }
    if ($method === 'DELETE') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid departure id is required.', 422);
        }
        deleteDeparture($pdo, $id);
        return;
    }
    header('Allow: GET, POST, PUT, DELETE');
    jsonResponse(false, null, 'Method not allowed.', 405);
}

try {
    handleDeparturesRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
