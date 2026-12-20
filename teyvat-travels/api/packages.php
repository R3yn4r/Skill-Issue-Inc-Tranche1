<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/nations.php';

/* Converts ERD package rows into the shared catalog, booking-panel, and admin-page response shape. */
function packageResponse(array $row, PDO $pdo): array
{
    $nations = nationPresentationMap();
    $nation = (string) $row['nation'];
    if (!isset($nations[$nation])) {
        throw new RuntimeException('Stored package has an unsupported nation.');
    }

    $stops = array_values(array_filter(array_map(
        'trim',
        preg_split('/[;\r\n]+/', (string) $row['featured_stops']) ?: []
    ), static function (string $stop): bool {
        return $stop !== '';
    }));

    $dateStatement = $pdo->prepare(
        'SELECT d.departure_id, d.departure_date, d.total_slots,
                d.total_slots - COALESCE(SUM(
                    CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                         THEN b.num_guests ELSE 0 END
                ), 0) AS available_slots
         FROM departures d
         LEFT JOIN bookings_reservations b ON b.departure_id = d.departure_id
         WHERE d.package_id = :package_id
           AND d.departure_date >= CURDATE()
           AND d.status = :status
         GROUP BY d.departure_id, d.departure_date, d.total_slots
         HAVING available_slots > 0
         ORDER BY d.departure_date ASC
         LIMIT 5'
    );
    $dateStatement->execute([
        'package_id' => (int) $row['package_id'],
        'status' => 'Open',
    ]);
    $dates = array_map(static function (array $date): array {
        return [
            'id' => (int) $date['departure_id'],
            'departure_id' => (int) $date['departure_id'],
            'travel_date' => (string) $date['departure_date'],
            'departure_date' => (string) $date['departure_date'],
            'capacity' => (int) $date['total_slots'],
            'total_slots' => (int) $date['total_slots'],
            'available_slots' => (int) $date['available_slots'],
        ];
    }, $dateStatement->fetchAll());

    return [
        'package_id' => (int) $row['package_id'],
        'package_code' => (string) $row['package_code'],
        'created_by' => (int) $row['created_by'],
        'nation' => $nation,
        'package_name' => (string) $row['package_name'],
        'description' => (string) $row['description'],
        'featured_stops' => (string) $row['featured_stops'],
        'stops' => $stops,
        'duration_days' => (int) $row['duration_days'],
        'duration_nights' => (int) $row['duration_nights'],
        'base_price' => (float) $row['base_price'],
        'max_group_size' => (int) $row['max_group_size'],
        'status' => (string) $row['status'],
        'image' => $nations[$nation]['image'],
        'image_alt' => $nations[$nation]['image_alt'],
        'accent' => $nations[$nation]['accent'],
        'nation_link' => $nations[$nation]['nation_link'],
        'next_available_dates' => $dates,
    ];
}

/* Validates admin package input and keeps nation presentation outside the database. */
function validatePackageInput(array $input, ?array $existing = null): array
{
    $nations = nationPresentationMap();
    $nation = requireString($input, 'nation', 20, 'Nation');
    if (!isset($nations[$nation])) {
        jsonResponse(false, null, 'Choose one of the seven supported nations.', 422);
    }

    $code = strtoupper(requireString($input, 'package_code', 10, 'Package code'));
    if (!preg_match('/^[A-Z]{4}-[0-9]{2}$/', $code) ||
        strpos($code, $nations[$nation]['code_prefix'] . '-') !== 0) {
        jsonResponse(false, null, 'Use the four-letter nation prefix and two digits, such as MOND-01.', 422);
    }

    $stopsInput = $input['featured_stops'] ?? ($input['stops'] ?? null);
    if (is_array($stopsInput)) {
        $stops = array_values(array_filter(array_map(static function ($stop): string {
            return is_string($stop) ? trim($stop) : '';
        }, $stopsInput), static function (string $stop): bool {
            return $stop !== '';
        }));
    } elseif (is_string($stopsInput)) {
        $stops = array_values(array_filter(array_map(
            'trim',
            preg_split('/[;\r\n,]+/', $stopsInput) ?: []
        ), static function (string $stop): bool {
            return $stop !== '';
        }));
    } else {
        jsonResponse(false, null, 'Featured stops must be a list of text values.', 422);
    }
    if (count($stops) < 1 || count($stops) > 20) {
        jsonResponse(false, null, 'Add between 1 and 20 featured stops.', 422);
    }
    foreach ($stops as $stop) {
        if (mb_strlen($stop, 'UTF-8') > 120) {
            jsonResponse(false, null, 'Each featured stop must be 120 characters or fewer.', 422);
        }
    }

    $days = requirePositiveInteger($input, 'duration_days', 'Days', 30);
    $nights = filter_var($input['duration_nights'] ?? null, FILTER_VALIDATE_INT);
    if ($nights === false || $nights < 0 || $nights > $days) {
        jsonResponse(false, null, 'Nights must be a whole number from 0 to the number of days.', 422);
    }
    $maxGroup = requirePositiveInteger($input, 'max_group_size', 'Maximum group size', 100);

    $priceRaw = $input['base_price'] ?? null;
    if ((!is_string($priceRaw) && !is_int($priceRaw) && !is_float($priceRaw)) ||
        !preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/', (string) $priceRaw)) {
        jsonResponse(false, null, 'Base price must be a positive amount with up to two decimals.', 422);
    }
    $price = (float) $priceRaw;
    if ($price <= 0 || $price > 99999999.99) {
        jsonResponse(false, null, 'Base price is outside the allowed range.', 422);
    }

    $status = $input['status'] ?? ($existing['status'] ?? 'Active');
    if (!is_string($status) || !in_array($status, ['Active', 'Inactive'], true)) {
        jsonResponse(false, null, 'Package status must be Active or Inactive.', 422);
    }

    return [
        'package_code' => $code,
        'nation' => $nation,
        'package_name' => requireString($input, 'package_name', 100, 'Package name'),
        'description' => requireString($input, 'description', 2000, 'Description'),
        'featured_stops' => implode('; ', $stops),
        'duration_days' => $days,
        'duration_nights' => $nights,
        'base_price' => number_format($price, 2, '.', ''),
        'max_group_size' => $maxGroup,
        'status' => $status,
    ];
}

/* Handles public package reads and role-protected ERD package mutations. */
function handlePackagesRequest(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $adminView = isset($_GET['admin']) && $_GET['admin'] === '1';

    /* Authorize administrative package reads and all mutations before database work. */
    if (($method === 'GET' && $adminView) ||
        in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        requireRole('admin');
    }

    $pdo = database();
    requireCsrfToken();

    if ($method === 'GET') {
        if ($adminView) {
            requireRole('admin');
            $statement = $pdo->prepare('SELECT * FROM tour_packages ORDER BY package_id ASC');
            $statement->execute();
        } else {
            $statement = $pdo->prepare(
                'SELECT * FROM tour_packages WHERE status = :status ORDER BY package_id ASC'
            );
            $statement->execute(['status' => 'Active']);
        }
        $rows = $statement->fetchAll();
        $packages = array_map(static function (array $row) use ($pdo): array {
            return packageResponse($row, $pdo);
        }, $rows);
        jsonResponse(true, $packages);
    }

    if ($method === 'POST' && ($_GET['action'] ?? '') === 'status') {
        requireRole('admin');
        $input = readJsonInput();
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $input['status'] ?? null;
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        if (!is_string($status) || !in_array($status, ['Active', 'Inactive'], true)) {
            jsonResponse(false, null, 'Package status must be Active or Inactive.', 422);
        }
        $update = $pdo->prepare(
            'UPDATE tour_packages SET status = :status WHERE package_id = :id'
        );
        $update->execute(['status' => $status, 'id' => $id]);
        $fetch = $pdo->prepare('SELECT * FROM tour_packages WHERE package_id = :id');
        $fetch->execute(['id' => $id]);
        $row = $fetch->fetch();
        if (!$row) {
            jsonResponse(false, null, 'Package not found.', 404);
        }
        jsonResponse(true, packageResponse($row, $pdo));
    }

    if ($method === 'POST') {
        requireRole('admin');
        $package = validatePackageInput(readJsonInput());
        $adminId = (int) $_SESSION['admin_id'];
        $statement = $pdo->prepare(
            'INSERT INTO tour_packages
              (package_code, created_by, nation, package_name, description, featured_stops,
               duration_days, duration_nights, base_price, max_group_size, status)
             VALUES
              (:package_code, :created_by, :nation, :package_name, :description, :featured_stops,
               :duration_days, :duration_nights, :base_price, :max_group_size, :status)'
        );
        try {
            $statement->execute($package + ['created_by' => $adminId]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                jsonResponse(false, null, 'That package code is already in use.', 409);
            }
            throw $exception;
        }
        $fetch = $pdo->prepare('SELECT * FROM tour_packages WHERE package_id = :id');
        $fetch->execute(['id' => (int) $pdo->lastInsertId()]);
        jsonResponse(true, packageResponse($fetch->fetch(), $pdo), null, 201);
    }

    if ($method === 'PUT') {
        requireRole('admin');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        $find = $pdo->prepare('SELECT * FROM tour_packages WHERE package_id = :id');
        $find->execute(['id' => $id]);
        $existing = $find->fetch();
        if (!$existing) {
            jsonResponse(false, null, 'Package not found.', 404);
        }
        $input = readJsonInput();
        $merged = [
            'package_code' => $input['package_code'] ?? $existing['package_code'],
            'nation' => $input['nation'] ?? $existing['nation'],
            'package_name' => $input['package_name'] ?? $existing['package_name'],
            'description' => $input['description'] ?? $existing['description'],
            'featured_stops' => $input['featured_stops'] ?? $input['stops'] ?? $existing['featured_stops'],
            'duration_days' => $input['duration_days'] ?? $existing['duration_days'],
            'duration_nights' => $input['duration_nights'] ?? $existing['duration_nights'],
            'base_price' => $input['base_price'] ?? $existing['base_price'],
            'max_group_size' => $input['max_group_size'] ?? $existing['max_group_size'],
            'status' => $input['status'] ?? $existing['status'],
        ];
        $package = validatePackageInput($merged, $existing);
        $package['id'] = $id;
        $statement = $pdo->prepare(
            'UPDATE tour_packages
             SET package_code = :package_code, nation = :nation, package_name = :package_name,
                 description = :description, featured_stops = :featured_stops,
                 duration_days = :duration_days, duration_nights = :duration_nights,
                 base_price = :base_price, max_group_size = :max_group_size, status = :status
             WHERE package_id = :id'
        );
        try {
            $statement->execute($package);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                jsonResponse(false, null, 'That package code is already in use.', 409);
            }
            throw $exception;
        }
        $fetch = $pdo->prepare('SELECT * FROM tour_packages WHERE package_id = :id');
        $fetch->execute(['id' => $id]);
        jsonResponse(true, packageResponse($fetch->fetch(), $pdo));
    }

    if ($method === 'DELETE') {
        requireRole('admin');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        $find = $pdo->prepare('SELECT package_id FROM tour_packages WHERE package_id = :id');
        $find->execute(['id' => $id]);
        if (!$find->fetch()) {
            jsonResponse(false, null, 'Package not found.', 404);
        }
        $references = $pdo->prepare(
            'SELECT
               (SELECT COUNT(*) FROM departures WHERE package_id = :departure_package_id) +
               (SELECT COUNT(*) FROM bookings_reservations b
                JOIN departures d ON d.departure_id = b.departure_id
                WHERE d.package_id = :booking_package_id) AS reference_count'
        );
        $references->execute([
            'departure_package_id' => $id,
            'booking_package_id' => $id,
        ]);
        if ((int) $references->fetchColumn() > 0) {
            jsonResponse(false, null, 'This package has departures or bookings and cannot be deleted. Deactivate it instead.', 409);
        }
        $statement = $pdo->prepare('DELETE FROM tour_packages WHERE package_id = :id');
        $statement->execute(['id' => $id]);
        jsonResponse(true, ['deleted' => true]);
    }

    header('Allow: GET, POST, PUT, DELETE');
    jsonResponse(false, null, 'Method not allowed.', 405);
}

try {
    handlePackagesRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
