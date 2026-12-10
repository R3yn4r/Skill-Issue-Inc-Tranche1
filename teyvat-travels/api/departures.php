<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Validates a calendar date supplied to the admin departure calendar. */
function requireDepartureDate(array $input, string $key): string
{
    $value = requireString($input, $key, 10, 'Travel date');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || $value <= date('Y-m-d')) {
        jsonResponse(false, null, 'Travel date must be a valid future date.', 422);
    }
    return $value;
}

/* Lists a package's scheduled dates and held guest counts for the admin calendar. */
function listDepartures(PDO $pdo): void
{
    requireRole('admin');
    $action = $_GET['action'] ?? '';
    if ($action === 'reservations') {
        $packageId = filter_var($_GET['package_id'] ?? null, FILTER_VALIDATE_INT);
        $dateValue = $_GET['date'] ?? null;
        if ($packageId === false || $packageId < 1 || !is_string($dateValue)) {
            jsonResponse(false, null, 'Package and travel date are required.', 422);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
        if (!$date || $date->format('Y-m-d') !== $dateValue) {
            jsonResponse(false, null, 'Travel date is invalid.', 422);
        }
        $statement = $pdo->prepare(
            'SELECT b.reference, b.guest_name AS client, b.guests, b.booking_status
             FROM bookings b
             JOIN departures d ON d.id = b.departure_id
             WHERE d.package_id = :package_id AND d.travel_date = :travel_date
               AND b.booking_status IN (\'Pending\', \'Confirmed\')
             ORDER BY b.created_at ASC'
        );
        $statement->execute(['package_id' => $packageId, 'travel_date' => $dateValue]);
        $rows = array_map(static function (array $row): array {
            return [
                'reference' => (string) $row['reference'],
                'client' => (string) $row['client'],
                'guests' => (int) $row['guests'],
                'bookingStatus' => (string) $row['booking_status'],
            ];
        }, $statement->fetchAll());
        jsonResponse(true, $rows);
    }

    $packageId = $_GET['package_id'] ?? null;
    if ($packageId !== null) {
        $packageId = filter_var($packageId, FILTER_VALIDATE_INT);
        if ($packageId === false || $packageId < 1) {
            jsonResponse(false, null, 'Package filter is invalid.', 422);
        }
    }
    $where = ['1 = 1'];
    $params = [];
    if ($packageId !== null) {
        $where[] = 'd.package_id = :package_id';
        $params['package_id'] = $packageId;
    }
    foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
        $value = $_GET[$key] ?? null;
        if ($value !== null && $value !== '') {
            if (!is_string($value)) {
                jsonResponse(false, null, 'Departure date range is invalid.', 422);
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                jsonResponse(false, null, 'Departure date range is invalid.', 422);
            }
            $where[] = 'd.travel_date ' . $operator . ' :' . $key;
            $params[$key] = $value;
        }
    }

    $statement = $pdo->prepare(
        'SELECT d.id, d.package_id, d.travel_date, d.capacity, d.is_unavailable,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Pending\' THEN b.guests ELSE 0 END), 0) AS pending_guests,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' THEN b.guests ELSE 0 END), 0) AS confirmed_guests,
                COALESCE(SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                                  THEN b.guests ELSE 0 END), 0) AS held_guests
         FROM departures d
         LEFT JOIN bookings b ON b.departure_id = d.id
         WHERE ' . implode(' AND ', $where) . '
         GROUP BY d.id, d.package_id, d.travel_date, d.capacity, d.is_unavailable
         ORDER BY d.travel_date ASC'
    );
    $statement->execute($params);
    $rows = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'packageId' => (string) $row['package_id'],
            'date' => (string) $row['travel_date'],
            'maxCapacity' => (int) $row['capacity'],
            'isUnavailable' => (bool) $row['is_unavailable'],
            'pending' => (int) $row['pending_guests'],
            'confirmed' => (int) $row['confirmed_guests'],
            'held' => (int) $row['held_guests'],
        ];
    }, $statement->fetchAll());
    jsonResponse(true, $rows);
}

/* Saves or creates a departure after checking held bookings against its capacity. */
function saveDeparture(PDO $pdo, array $input): void
{
    requireRole('admin');
    $packageId = requirePositiveInteger($input, 'package_id', 'Package', PHP_INT_MAX);
    $travelDate = requireDepartureDate($input, 'travel_date');
    $capacity = requirePositiveInteger($input, 'capacity', 'Capacity', 1000);
    $unavailable = $input['is_unavailable'] ?? false;
    if (!is_bool($unavailable)) {
        jsonResponse(false, null, 'Unavailable must be true or false.', 422);
    }

    $pdo->beginTransaction();
    try {
        $existing = $pdo->prepare(
            'SELECT id FROM departures
             WHERE package_id = :package_id AND travel_date = :travel_date
             FOR UPDATE'
        );
        $existing->execute(['package_id' => $packageId, 'travel_date' => $travelDate]);
        $departureId = $existing->fetchColumn();
        if ($departureId === false) {
            $package = $pdo->prepare('SELECT id FROM packages WHERE id = :id FOR UPDATE');
            $package->execute(['id' => $packageId]);
            if (!$package->fetch()) {
                $pdo->rollBack();
                jsonResponse(false, null, 'Package not found.', 404);
            }
            $existing->execute(['package_id' => $packageId, 'travel_date' => $travelDate]);
            $departureId = $existing->fetchColumn();
        }
        $created = $departureId === false;
        $held = 0;
        if ($departureId !== false) {
            $count = $pdo->prepare(
                'SELECT COALESCE(SUM(guests), 0)
                 FROM bookings
                 WHERE departure_id = :id
                   AND booking_status IN (\'Pending\', \'Confirmed\')'
            );
            $count->execute(['id' => (int) $departureId]);
            $held = (int) $count->fetchColumn();
        }
        if ($capacity < $held) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Capacity cannot be lower than the ' . $held .
                ' guests held by pending and confirmed bookings.', 409);
        }

        if ($departureId === false) {
            $insert = $pdo->prepare(
                'INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
                 VALUES (:package_id, :travel_date, :capacity, :is_unavailable)'
            );
            $insert->execute([
                'package_id' => $packageId,
                'travel_date' => $travelDate,
                'capacity' => $capacity,
                'is_unavailable' => $unavailable ? 1 : 0,
            ]);
            $departureId = (int) $pdo->lastInsertId();
        } else {
            $update = $pdo->prepare(
                'UPDATE departures
                 SET capacity = :capacity, is_unavailable = :is_unavailable
                 WHERE id = :id'
            );
            $update->execute([
                'capacity' => $capacity,
                'is_unavailable' => $unavailable ? 1 : 0,
                'id' => (int) $departureId,
            ]);
        }
        $pdo->commit();
        jsonResponse(true, [
            'id' => (int) $departureId,
            'packageId' => (string) $packageId,
            'date' => $travelDate,
            'maxCapacity' => $capacity,
            'isUnavailable' => $unavailable,
            'held' => $held,
        ], null, $created ? 201 : 200);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Edits an existing departure without lowering capacity below currently held seats. */
function updateDeparture(PDO $pdo, int $departureId, array $input): void
{
    requireRole('admin');
    $capacity = requirePositiveInteger($input, 'capacity', 'Capacity', 1000);
    $unavailable = $input['is_unavailable'] ?? false;
    if (!is_bool($unavailable)) {
        jsonResponse(false, null, 'Unavailable must be true or false.', 422);
    }

    $pdo->beginTransaction();
    try {
        $departure = $pdo->prepare(
            'SELECT id FROM departures WHERE id = :id FOR UPDATE'
        );
        $departure->execute(['id' => $departureId]);
        if (!$departure->fetch()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Departure not found.', 404);
        }
        $count = $pdo->prepare(
            'SELECT COALESCE(SUM(guests), 0)
             FROM bookings
             WHERE departure_id = :id
               AND booking_status IN (\'Pending\', \'Confirmed\')'
        );
        $count->execute(['id' => $departureId]);
        $held = (int) $count->fetchColumn();
        if ($capacity < $held) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Capacity cannot be lower than the ' . $held .
                ' guests held by pending and confirmed bookings.', 409);
        }
        $update = $pdo->prepare(
            'UPDATE departures
             SET capacity = :capacity, is_unavailable = :is_unavailable
             WHERE id = :id'
        );
        $update->execute([
            'capacity' => $capacity,
            'is_unavailable' => $unavailable ? 1 : 0,
            'id' => $departureId,
        ]);
        $pdo->commit();
        jsonResponse(true, [
            'id' => $departureId,
            'maxCapacity' => $capacity,
            'isUnavailable' => $unavailable,
            'held' => $held,
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Deletes a departure only when no booking references it. */
function deleteDeparture(PDO $pdo, int $departureId): void
{
    requireRole('admin');
    $pdo->beginTransaction();
    try {
        $check = $pdo->prepare('SELECT id FROM departures WHERE id = :id FOR UPDATE');
        $check->execute(['id' => $departureId]);
        if (!$check->fetch()) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Departure not found.', 404);
        }
        $bookings = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE departure_id = :id');
        $bookings->execute(['id' => $departureId]);
        if ((int) $bookings->fetchColumn() > 0) {
            $pdo->rollBack();
            jsonResponse(false, null, 'A departure with booking history cannot be deleted.', 409);
        }
        $delete = $pdo->prepare('DELETE FROM departures WHERE id = :id');
        $delete->execute(['id' => $departureId]);
        $pdo->commit();
        jsonResponse(true, ['deleted' => true]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/* Routes the admin calendar's read and mutation operations through role-guarded methods. */
function handleDeparturesRequest(): void
{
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
