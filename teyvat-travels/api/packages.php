<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Returns a package row in the common JSON shape consumed by public and admin pages. */
function packageResponse(array $row, PDO $pdo): array
{
    $stops = json_decode((string) $row['stops'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($stops)) {
        throw new RuntimeException('Stored package stops are not a JSON array.');
    }

    $dateStatement = $pdo->prepare(
        'SELECT d.id, d.travel_date, d.capacity,
                d.capacity - COALESCE(SUM(
                    CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                         THEN b.guests ELSE 0 END
                ), 0) AS available_slots
         FROM departures d
         LEFT JOIN bookings b ON b.departure_id = d.id
         WHERE d.package_id = :package_id
           AND d.travel_date >= CURDATE()
           AND d.is_unavailable = 0
         GROUP BY d.id, d.travel_date, d.capacity
         HAVING available_slots > 0
         ORDER BY d.travel_date ASC
         LIMIT 5'
    );
    $dateStatement->execute(['package_id' => (int) $row['id']]);
    $dates = array_map(static function (array $date): array {
        return [
            'id' => (int) $date['id'],
            'travel_date' => $date['travel_date'],
            'capacity' => (int) $date['capacity'],
            'available_slots' => (int) $date['available_slots'],
        ];
    }, $dateStatement->fetchAll());

    return [
        'package_id' => (int) $row['id'],
        'package_code' => $row['code'],
        'nation' => $row['nation'],
        'package_name' => $row['name'],
        'description' => $row['description'],
        'stops' => $stops,
        'duration_days' => (int) $row['days'],
        'duration_nights' => (int) $row['nights'],
        'base_price' => (float) $row['base_price'],
        'max_group_size' => (int) $row['max_group'],
        'image' => $row['image'],
        'image_alt' => $row['image_alt'],
        'accent' => $row['accent'],
        'nation_link' => $row['nation_link'],
        'badge' => $row['badge'],
        'status' => $row['status'],
        'next_available_dates' => $dates,
    ];
}

/* Validates package fields and applies server-owned defaults for nation presentation. */
function validatePackageInput(array $input, ?array $existing = null): array
{
    $nations = [
        'Mondstadt' => ['MOND', 'assets/img/mondstadt.webp', 'The green highlands and clear blue skies of Mondstadt', '#82d7bd', 'Most popular'],
        'Liyue' => ['LIYU', 'assets/img/liyue.jpeg', 'Warm sunset over the rocky peaks and valleys of Liyue', '#e7bd69', 'Harbor & heritage'],
        'Inazuma' => ['INAZ', 'assets/img/inazuma.webp', 'Inazuma\'s island architecture framed by glowing cherry blossoms', '#c59bed', 'Island escape'],
        'Sumeru' => ['SUME', 'assets/img/sumeru.webp', 'A great tree rises above Sumeru\'s green hills and waterfalls', '#a6d46c', 'Rainforest retreat'],
        'Fontaine' => ['FONT', 'assets/img/fontaine.webp', 'The luminous towers and blue waters of Fontaine', '#7ed9e7', 'Arts & innovation'],
        'Natlan' => ['NATL', 'assets/img/natlan.webp', 'Natlan\'s sunlit volcanic plains and distant mesas', '#ff936d', 'Volcanic adventure'],
        'Snezhnaya' => ['SNEZ', 'assets/img/snezhnaya.webp', 'A frozen Snezhnaya skyline beneath a deep blue, starry sky', '#a6ddf3', 'Winter expedition'],
    ];

    $nation = requireString($input, 'nation', 32, 'Nation');
    if (!isset($nations[$nation])) {
        jsonResponse(false, null, 'Choose one of the seven supported nations.', 422);
    }

    $code = strtoupper(requireString($input, 'package_code', 10, 'Package code'));
    if (!preg_match('/^[A-Z]{4}-[0-9]{2}$/', $code) || strpos($code, $nations[$nation][0] . '-') !== 0) {
        jsonResponse(false, null, 'Use the four-letter nation prefix and two digits, such as MOND-01.', 422);
    }

    $stops = $input['stops'] ?? null;
    if ($stops === null && isset($input['featured_stops']) && is_string($input['featured_stops'])) {
        $stops = array_map('trim', explode(',', $input['featured_stops']));
    }
    if (!is_array($stops)) {
        jsonResponse(false, null, 'Featured stops must be a list of text values.', 422);
    }
    $stops = array_values(array_filter($stops, static function ($stop): bool {
        return is_string($stop) && trim($stop) !== '';
    }));
    $stops = array_map(static function (string $stop): string {
        return trim($stop);
    }, $stops);
    if (count($stops) < 1 || count($stops) > 20) {
        jsonResponse(false, null, 'Add between 1 and 20 featured stops.', 422);
    }
    foreach ($stops as $stop) {
        if (mb_strlen($stop, 'UTF-8') > 120) {
            jsonResponse(false, null, 'Each featured stop must be 120 characters or fewer.', 422);
        }
    }

    $days = requirePositiveInteger($input, 'duration_days', 'Days', 30);
    $nightsInput = $input['duration_nights'] ?? null;
    $nights = filter_var($nightsInput, FILTER_VALIDATE_INT);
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

    $nationPage = 'html/nation-html/' . strtolower($nation) . '.html';
    if ($nation === 'Mondstadt') {
        $nationPage = 'html/nation-html/mondstadt.html';
    }
    $presentation = $nations[$nation];
    return [
        'code' => $code,
        'nation' => $nation,
        'name' => requireString($input, 'package_name', 100, 'Package name'),
        'description' => requireString($input, 'description', 2000, 'Description'),
        'stops' => $stops,
        'days' => $days,
        'nights' => $nights,
        'base_price' => number_format($price, 2, '.', ''),
        'max_group' => $maxGroup,
        'image' => $existing['image'] ?? $presentation[1],
        'image_alt' => $existing['image_alt'] ?? $presentation[2],
        'accent' => $existing['accent'] ?? $presentation[3],
        'nation_link' => $existing['nation_link'] ?? $nationPage,
        'badge' => $existing['badge'] ?? $presentation[4],
        'status' => $status,
    ];
}

/* Handles public package reads and role-protected catalog mutations. */
function handlePackagesRequest(): void
{
    $pdo = database();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    requireCsrfToken();

    if ($method === 'GET') {
        $adminView = isset($_GET['admin']) && $_GET['admin'] === '1';
        if ($adminView) {
            requireRole('admin');
            $statement = $pdo->prepare('SELECT * FROM packages ORDER BY id ASC');
            $statement->execute();
        } else {
            $statement = $pdo->prepare('SELECT * FROM packages WHERE status = :status ORDER BY id ASC');
            $statement->execute(['status' => 'Active']);
        }
        $rows = $statement->fetchAll();
        $packages = array_map(static function (array $row) use ($pdo): array {
            return packageResponse($row, $pdo);
        }, $rows);
        jsonResponse(true, $packages);
    }

    if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'status') {
        requireRole('admin');
        $input = readJsonInput();
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        $status = $input['status'] ?? null;
        if (!is_string($status) || !in_array($status, ['Active', 'Inactive'], true)) {
            jsonResponse(false, null, 'Package status must be Active or Inactive.', 422);
        }
        $statement = $pdo->prepare('UPDATE packages SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $id]);
        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT id FROM packages WHERE id = :id');
            $exists->execute(['id' => $id]);
            if (!$exists->fetch()) {
                jsonResponse(false, null, 'Package not found.', 404);
            }
        }
        $fetch = $pdo->prepare('SELECT * FROM packages WHERE id = :id');
        $fetch->execute(['id' => $id]);
        jsonResponse(true, packageResponse($fetch->fetch(), $pdo));
    }

    if ($method === 'POST') {
        requireRole('admin');
        $package = validatePackageInput(readJsonInput());
        $statement = $pdo->prepare(
            'INSERT INTO packages
              (code, nation, name, description, stops, days, nights, base_price,
              max_group, image, image_alt, accent, nation_link, badge, status)
             VALUES
              (:code, :nation, :name, :description, :stops, :days, :nights, :base_price,
              :max_group, :image, :image_alt, :accent, :nation_link, :badge, :status)'
        );
        try {
            $statement->execute([
                'code' => $package['code'],
                'nation' => $package['nation'],
                'name' => $package['name'],
                'description' => $package['description'],
                'stops' => json_encode($package['stops'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'days' => $package['days'],
                'nights' => $package['nights'],
                'base_price' => $package['base_price'],
                'max_group' => $package['max_group'],
                'image' => $package['image'],
                'image_alt' => $package['image_alt'],
                'accent' => $package['accent'],
                'nation_link' => $package['nation_link'],
                'badge' => $package['badge'],
                'status' => $package['status'],
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                jsonResponse(false, null, 'That package code is already in use.', 409);
            }
            throw $exception;
        }
        $fetch = $pdo->prepare('SELECT * FROM packages WHERE id = :id');
        $fetch->execute(['id' => (int) $pdo->lastInsertId()]);
        jsonResponse(true, packageResponse($fetch->fetch(), $pdo), null, 201);
    }

    if ($method === 'PUT') {
        requireRole('admin');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        $find = $pdo->prepare('SELECT * FROM packages WHERE id = :id');
        $find->execute(['id' => $id]);
        $existing = $find->fetch();
        if (!$existing) {
            jsonResponse(false, null, 'Package not found.', 404);
        }
        $input = readJsonInput();
        $merged = [
            'package_code' => $input['package_code'] ?? $existing['code'],
            'nation' => $input['nation'] ?? $existing['nation'],
            'package_name' => $input['package_name'] ?? $existing['name'],
            'description' => $input['description'] ?? $existing['description'],
            'stops' => $input['stops'] ?? json_decode($existing['stops'], true, 512, JSON_THROW_ON_ERROR),
            'duration_days' => $input['duration_days'] ?? $existing['days'],
            'duration_nights' => $input['duration_nights'] ?? $existing['nights'],
            'base_price' => $input['base_price'] ?? $existing['base_price'],
            'max_group_size' => $input['max_group_size'] ?? $existing['max_group'],
            'status' => $input['status'] ?? $existing['status'],
        ];
        $package = validatePackageInput($merged, $existing);
        $statement = $pdo->prepare(
            'UPDATE packages
             SET code = :code, nation = :nation, name = :name, description = :description,
                 stops = :stops, days = :days, nights = :nights, base_price = :base_price,
                 max_group = :max_group, image = :image, image_alt = :image_alt, accent = :accent,
                 nation_link = :nation_link, badge = :badge, status = :status
             WHERE id = :id'
        );
        try {
            $statement->execute([
                'code' => $package['code'],
                'nation' => $package['nation'],
                'name' => $package['name'],
                'description' => $package['description'],
                'stops' => json_encode($package['stops'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'days' => $package['days'],
                'nights' => $package['nights'],
                'base_price' => $package['base_price'],
                'max_group' => $package['max_group'],
                'image' => $package['image'],
                'image_alt' => $package['image_alt'],
                'accent' => $package['accent'],
                'nation_link' => $package['nation_link'],
                'badge' => $package['badge'],
                'status' => $package['status'],
                'id' => $id,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                jsonResponse(false, null, 'That package code is already in use.', 409);
            }
            throw $exception;
        }
        $fetch = $pdo->prepare('SELECT * FROM packages WHERE id = :id');
        $fetch->execute(['id' => $id]);
        jsonResponse(true, packageResponse($fetch->fetch(), $pdo));
    }

    if ($method === 'DELETE') {
        requireRole('admin');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            jsonResponse(false, null, 'A valid package id is required.', 422);
        }
        $statement = $pdo->prepare('DELETE FROM packages WHERE id = :id');
        try {
            $statement->execute(['id' => $id]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                jsonResponse(false, null, 'This package has departures or bookings and cannot be deleted. Deactivate it instead.', 409);
            }
            throw $exception;
        }
        if ($statement->rowCount() === 0) {
            jsonResponse(false, null, 'Package not found.', 404);
        }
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
