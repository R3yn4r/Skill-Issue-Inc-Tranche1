<?php
declare(strict_types=1);

$appRoot = dirname(__DIR__);
$baseUrl = rtrim(
    getenv('TT_TEST_BASE_URL') ?: 'http://localhost/Skill-Issue-Inc-Tranche1/teyvat-travels',
    '/'
);
$parsedBase = parse_url($baseUrl);
if (!is_array($parsedBase) ||
    !in_array(strtolower((string) ($parsedBase['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true) ||
    !in_array(strtolower((string) ($parsedBase['scheme'] ?? '')), ['http', 'https'], true)) {
    fwrite(STDERR, "Refusing to test a non-local URL.\n");
    exit(2);
}

$testConfigPath = $appRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'config.test.local.php';
if (!is_file($testConfigPath)) {
    fwrite(STDERR, "Missing tests/config.test.local.php. Create it using the test database settings in SETUP.md.\n");
    exit(2);
}

putenv('TT_ENV=test');
$_SERVER['TT_ENV'] = 'test';
try {
    $config = require $appRoot . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'config.php';
} catch (Throwable) {
    fwrite(STDERR, "Test database configuration is unavailable. Check the local test config and server log.\n");
    exit(2);
}
if (($config['name'] ?? null) !== 'teyvat_travels_test') {
    fwrite(STDERR, "Refusing to continue: test mode did not select teyvat_travels_test.\n");
    exit(2);
}

$testDsn = 'mysql:host=' . $config['host'] . ';dbname=teyvat_travels_test;charset=' . $config['charset'];
$pdo = new PDO($testDsn, $config['user'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
]);

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$existingTables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($existingTables as $tableName) {
    if (!is_string($tableName) || preg_match('/^[A-Za-z0-9_]+$/', $tableName) !== 1) {
        throw new RuntimeException('An unexpected table name was found in the test database.');
    }
    $pdo->exec('DROP TABLE IF EXISTS `' . $tableName . '`');
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$schema = file_get_contents($appRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
$seed = file_get_contents($appRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql');
if (!is_string($schema) || !is_string($seed)) {
    throw new RuntimeException('Could not read the database schema and seed files.');
}
$schema = preg_replace(
    '/CREATE DATABASE IF NOT EXISTS teyvat_travels\s+CHARACTER SET utf8mb4\s+COLLATE utf8mb4_unicode_ci;/i',
    '',
    $schema
);
$schema = preg_replace('/\bUSE\s+teyvat_travels\s*;/i', 'USE teyvat_travels_test;', $schema);
$seed = preg_replace('/\bUSE\s+teyvat_travels\s*;/i', 'USE teyvat_travels_test;', $seed);
if (!is_string($schema) || !is_string($seed) ||
    strpos($schema, 'USE teyvat_travels;') !== false ||
    strpos($seed, 'USE teyvat_travels;') !== false) {
    throw new RuntimeException('Could not safely redirect the seed SQL to the test database.');
}
$pdo->exec($schema);
$pdo->exec($seed);

function randomTestPassword(): string
{
    $bytes = random_bytes(34);
    $letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $digits = '0123456789';
    return $letters[ord($bytes[0]) % strlen($letters)] .
        $digits[ord($bytes[1]) % strlen($digits)] .
        bin2hex(substr($bytes, 2));
}

define('TT_TEST_ADMIN_EMAIL', 'admin@teyvattravels.test');
define('TT_TEST_CUSTOMER_EMAIL', 'traveller@teyvattravels.test');
define('TT_TEST_ADMIN_PASSWORD', randomTestPassword());
define('TT_TEST_CUSTOMER_PASSWORD', randomTestPassword());
define('TT_TEST_WRONG_PASSWORD', randomTestPassword());
define('TT_TEST_CHANGED_PASSWORD', randomTestPassword());

$testAccounts = $pdo->prepare(
    'INSERT INTO users (role, full_name, email, phone, password_hash)
     VALUES (:role, :full_name, :email, :phone, :password_hash)'
);
$testAccounts->execute([
    'role' => 'admin',
    'full_name' => 'Test Administrator',
    'email' => TT_TEST_ADMIN_EMAIL,
    'phone' => null,
    'password_hash' => password_hash(TT_TEST_ADMIN_PASSWORD, PASSWORD_DEFAULT),
]);
$testAccounts->execute([
    'role' => 'customer',
    'full_name' => 'Test Traveller',
    'email' => TT_TEST_CUSTOMER_EMAIL,
    'phone' => '+15551234567',
    'password_hash' => password_hash(TT_TEST_CUSTOMER_PASSWORD, PASSWORD_DEFAULT),
]);

$marker = 'TT_TEST_DB_MARKER_' . bin2hex(random_bytes(6));
$markerInsert = $pdo->prepare(
    'INSERT INTO packages
      (code, nation, name, description, stops, days, nights, base_price, max_group,
       image, image_alt, accent, nation_link, badge, status)
     VALUES
      (:code, :nation, :name, :description, :stops, :days, :nights, :base_price, :max_group,
       :image, :image_alt, :accent, :nation_link, :badge, :status)'
);
$markerInsert->execute([
    'code' => 'MOND-98',
    'nation' => 'Mondstadt',
    'name' => $marker,
    'description' => 'Test database routing marker.',
    'stops' => json_encode(['Test marker'], JSON_THROW_ON_ERROR),
    'days' => 1,
    'nights' => 0,
    'base_price' => '1.00',
    'max_group' => 1,
    'image' => 'assets/img/mondstadt.webp',
    'image_alt' => 'Test marker',
    'accent' => '#82d7bd',
    'nation_link' => 'html/nation-html/mondstadt.html',
    'badge' => 'Test marker',
    'status' => 'Active',
]);

$htaccessPath = $appRoot . DIRECTORY_SEPARATOR . '.htaccess';
$originalHtaccess = file_get_contents($htaccessPath);
if (!is_string($originalHtaccess)) {
    throw new RuntimeException('Could not read the app .htaccess file.');
}
$insertedApacheEnv = false;
if (preg_match('/^\s*SetEnv\s+TT_ENV\s+test\s*$/mi', $originalHtaccess) !== 1) {
    if (preg_match('/^\s*SetEnv\s+TT_ENV\b/im', $originalHtaccess) === 1) {
        throw new RuntimeException('Remove any non-test TT_ENV directive before running the suite.');
    }
    if (file_put_contents($htaccessPath, "# TT_TEST_RUNNER_BEGIN\r\nSetEnv TT_ENV test\r\n" . $originalHtaccess) === false) {
        throw new RuntimeException('Could not temporarily enable the test database for Apache.');
    }
    $insertedApacheEnv = true;
}

$cookieJars = [];
$cases = [];
$runtimeDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'teyvat-travels-tests-' . bin2hex(random_bytes(6));
if (!mkdir($runtimeDir, 0700, true) && !is_dir($runtimeDir)) {
    throw new RuntimeException('Could not create a private temporary directory for test cookies.');
}
$testDb = $pdo;
$GLOBALS['testDb'] = $pdo;
$GLOBALS['testBaseUrl'] = $baseUrl;
$GLOBALS['testAppRoot'] = $appRoot;
$GLOBALS['testRuntimeDir'] = $runtimeDir;
$GLOBALS['testCookieJars'] = &$cookieJars;

function assertTest(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

function testDb(): PDO
{
    return $GLOBALS['testDb'];
}

function dbOne(string $sql, array $params = []): ?array
{
    $statement = testDb()->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();
    return is_array($row) ? $row : null;
}

function dbValue(string $sql, array $params = [])
{
    $statement = testDb()->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

function requestHttp(?array $actor, string $method, string $path, ?array $body = null, ?string $token = null, bool $sendToken = true): array
{
    $url = $GLOBALS['testBaseUrl'] . '/' . ltrim($path, '/');
    $headers = ['Accept: application/json'];
    $options = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))][] = trim($parts[1]);
            }
            return $length;
        },
    ];
    $responseHeaders = [];
    if ($actor !== null && isset($actor['jar'])) {
        $options[CURLOPT_COOKIEFILE] = $actor['jar'];
        $options[CURLOPT_COOKIEJAR] = $actor['jar'];
    }
    if ($sendToken) {
        $effectiveToken = $token ?? ($actor['csrf'] ?? null);
        if (is_string($effectiveToken) && $effectiveToken !== '') {
            $options[CURLOPT_HTTPHEADER][] = 'X-CSRF-Token: ' . $effectiveToken;
        }
    }
    if ($body !== null) {
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } elseif (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = '{}';
    }
    $curl = curl_init();
    curl_setopt_array($curl, $options);
    $responseBody = curl_exec($curl);
    if ($responseBody === false) {
        $error = curl_error($curl);
        curl_close($curl);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $decoded = json_decode((string) $responseBody, true);
    return [
        'status' => $status,
        'body' => (string) $responseBody,
        'json' => is_array($decoded) ? $decoded : null,
        'headers' => $responseHeaders,
    ];
}

function responseData(array $response)
{
    return $response['json']['data'] ?? null;
}

function newCookieJar(): string
{
    $path = tempnam($GLOBALS['testRuntimeDir'], 'cookie-');
    if ($path === false) {
        throw new RuntimeException('Could not create a cookie jar.');
    }
    $GLOBALS['testCookieJars'][] = $path;
    return $path;
}

function responseCsrf(array $response): string
{
    $token = $response['json']['data']['csrf_token'] ?? null;
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('The API did not issue a CSRF token.');
    }
    return $token;
}

function loginActor(string $email, string $password): array
{
    $actor = ['jar' => newCookieJar(), 'csrf' => null, 'user' => null];
    $initial = requestHttp($actor, 'GET', 'api/auth/me.php');
    assertTest($initial['status'] === 200, 'Could not open a sign-in session.');
    $login = requestHttp($actor, 'POST', 'api/auth/login.php', [
        'email' => $email,
        'password' => $password,
    ], responseCsrf($initial));
    assertTest($login['status'] === 200, 'Seeded sign-in failed: ' . (string) ($login['json']['error'] ?? $login['status']));
    $actor['csrf'] = responseCsrf($login);
    $actor['user'] = $login['json']['data']['user'] ?? null;
    return $actor;
}

function anonymousActor(): array
{
    $actor = ['jar' => newCookieJar(), 'csrf' => null, 'user' => null];
    $initial = requestHttp($actor, 'GET', 'api/auth/me.php');
    assertTest($initial['status'] === 200, 'Could not start guest session.');
    $actor['csrf'] = responseCsrf($initial);
    return $actor;
}

function registerActor(
    string $email,
    string $name = 'Test Customer',
    string $phone = '+15551234567',
    ?string $password = null
): array
{
    $password = $password ?? randomTestPassword();
    $actor = ['jar' => newCookieJar(), 'csrf' => null, 'user' => null];
    $initial = requestHttp($actor, 'GET', 'api/auth/me.php');
    assertTest($initial['status'] === 200, 'Could not start registration session.');
    $registration = requestHttp($actor, 'POST', 'api/auth/register.php', [
        'full_name' => $name,
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
        'password_confirm' => $password,
    ], responseCsrf($initial));
    assertTest($registration['status'] === 201, 'Test customer registration failed: ' . (string) ($registration['json']['error'] ?? $registration['status']));
    $actor['csrf'] = responseCsrf($registration);
    $actor['user'] = $registration['json']['data']['user'] ?? null;
    return $actor;
}

function futureDate(int $days): string
{
    return (new DateTimeImmutable('today'))->modify('+' . $days . ' days')->format('Y-m-d');
}

function seedPackageId(string $code = 'MOND-01'): int
{
    return (int) dbValue('SELECT id FROM packages WHERE code = :code', ['code' => $code]);
}

function makeDeparture(array $admin, int $packageId, string $date, int $capacity, bool $unavailable = false): array
{
    return requestHttp($admin, 'POST', 'api/departures.php', [
        'package_id' => $packageId,
        'travel_date' => $date,
        'capacity' => $capacity,
        'is_unavailable' => $unavailable,
    ]);
}

function departureId(string $packageCode, string $date): int
{
    return (int) dbValue(
        'SELECT d.id FROM departures d JOIN packages p ON p.id = d.package_id
         WHERE p.code = :code AND d.travel_date = :date',
        ['code' => $packageCode, 'date' => $date]
    );
}

function customerBooking(?array $actor, int $packageId, int $departureId, int $guests = 1, array $overrides = []): array
{
    $isGuest = $actor === null;
    if ($isGuest) {
        $actor = anonymousActor();
    }
    $body = array_merge([
        'package_id' => $packageId,
        'departure_id' => $departureId,
        'guests' => $guests,
        'notes' => '',
    ], $overrides);
    if ($isGuest) {
        $body += [
            'guest_name' => 'Guest Test',
            'email' => 'guest-' . bin2hex(random_bytes(5)) . '@example.test',
            'phone' => '+15551234567',
        ];
    }
    return requestHttp($actor, 'POST', 'api/bookings.php', $body);
}

function createTestPackage(array $admin, string $code, string $name): array
{
    return requestHttp($admin, 'POST', 'api/packages.php', [
        'package_code' => $code,
        'nation' => 'Mondstadt',
        'package_name' => $name,
        'description' => 'Automated test package.',
        'stops' => ['Cider Lake'],
        'duration_days' => 2,
        'duration_nights' => 1,
        'base_price' => '321.50',
        'max_group_size' => 12,
    ]);
}

function apiError(array $response): string
{
    return (string) ($response['json']['error'] ?? $response['body']);
}

function isForbiddenResponse(array $response): bool
{
    return $response['status'] === 403 &&
        ($response['json']['ok'] ?? true) === false &&
        ($response['json']['error'] ?? null) === 'Forbidden';
}

function recordCase(array &$cases, int $number, string $name, callable $callback): void
{
    try {
        $reason = $callback();
        $cases[] = ['number' => $number, 'name' => $name, 'passed' => true, 'reason' => (string) $reason];
    } catch (Throwable $exception) {
        $cases[] = ['number' => $number, 'name' => $name, 'passed' => false, 'reason' => $exception->getMessage()];
    }
    $case = end($cases);
    printf(
        "%02d | %-45s | %s | %s\n",
        $case['number'],
        $case['name'],
        $case['passed'] ? 'PASS' : 'FAIL',
        preg_replace('/\s+/', ' ', $case['reason'])
    );
}

function sqlErrorLeak(string $body): bool
{
    return preg_match('/SQLSTATE|PDOException|Fatal error|Stack trace|\.php:\d+|C:\\\\laragon\\\\/i', $body) === 1;
}

function manualInsertDeparture(int $packageId, string $date, int $capacity, bool $unavailable = false): int
{
    $statement = testDb()->prepare(
        'INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
         VALUES (:package_id, :date, :capacity, :unavailable)'
    );
    $statement->execute([
        'package_id' => $packageId,
        'date' => $date,
        'capacity' => $capacity,
        'unavailable' => $unavailable ? 1 : 0,
    ]);
    return (int) testDb()->lastInsertId();
}

try {
    $httpMarker = requestHttp(null, 'GET', 'api/packages.php');
    assertTest(
        $httpMarker['status'] === 200 &&
        strpos($httpMarker['body'], $marker) !== false,
        'Apache did not return the test-only marker; no HTTP write tests were sent.'
    );
    echo "Test DB isolated: Apache returned the test-only marker before HTTP writes.\n";

    $admin = loginActor(TT_TEST_ADMIN_EMAIL, TT_TEST_ADMIN_PASSWORD);
    $customer = loginActor(TT_TEST_CUSTOMER_EMAIL, TT_TEST_CUSTOMER_PASSWORD);
    $GLOBALS['testAdmin'] = $admin;
    $GLOBALS['testCustomer'] = $customer;

    recordCase($cases, 1, 'Customer booking and server price', static function () use ($customer): string {
        $packageId = seedPackageId();
        $departureId = departureId('MOND-01', '2027-01-15');
        $response = customerBooking($customer, $packageId, $departureId, 2);
        assertTest($response['status'] === 201, 'Booking request was not accepted: ' . apiError($response));
        $data = responseData($response);
        $booking = dbOne('SELECT * FROM bookings WHERE reference = :reference', ['reference' => $data['reference']]);
        assertTest(is_array($booking), 'Booking was not persisted.');
        assertTest($booking['booking_status'] === 'Pending', 'New booking was not Pending.');
        assertTest((int) $booking['user_id'] === (int) $customer['user']['id'], 'Booking user_id does not match the customer.');
        assertTest((float) $booking['total_price'] === 25000.0, 'Server total did not equal 2 × the database package price.');
        $count = (int) dbValue('SELECT COUNT(*) FROM bookings WHERE reference = :reference', ['reference' => $data['reference']]);
        assertTest($count === 1 && preg_match('/^TT-\d{4}-[A-F0-9]{6}$/', $data['reference']) === 1, 'Reference was missing or not unique.');
        $GLOBALS['bookingOneReference'] = $data['reference'];
        return 'Pending booking saved to the signed-in customer at the server-calculated total with a unique reference.';
    });

    recordCase($cases, 2, 'Tampered price and status fields', static function () use ($customer): string {
        $packageId = seedPackageId();
        $departureId = departureId('MOND-01', '2027-01-15');
        $response = customerBooking($customer, $packageId, $departureId, 1, [
            'total_price' => 0.01,
            'package_price' => 0.01,
            'price' => 0.01,
            'status' => 'Confirmed',
            'booking_status' => 'Confirmed',
        ]);
        assertTest($response['status'] === 201, 'Tampered booking request was not accepted: ' . apiError($response));
        $data = responseData($response);
        $row = dbOne('SELECT total_price, booking_status FROM bookings WHERE reference = :reference', ['reference' => $data['reference']]);
        assertTest((float) $row['total_price'] === 12500.0, 'Client-supplied price altered the total.');
        assertTest($row['booking_status'] === 'Pending', 'Client-supplied status altered the booking state.');
        return 'Fake total/price/status values were ignored; total and Pending state came from the server.';
    });

    recordCase($cases, 3, 'Guest booking linked after registration', static function (): string {
        $packageId = seedPackageId();
        $departureId = departureId('MOND-01', '2027-02-19');
        $email = 'guest-link-' . bin2hex(random_bytes(4)) . '@example.test';
        $guestActor = anonymousActor();
        $guest = requestHttp($guestActor, 'POST', 'api/bookings.php', [
            'package_id' => $packageId,
            'departure_id' => $departureId,
            'guests' => 1,
            'guest_name' => 'Guest Link Test',
            'email' => $email,
            'phone' => '+15551234567',
        ]);
        assertTest($guest['status'] === 201, 'Guest booking failed: ' . apiError($guest));
        $reference = responseData($guest)['reference'];
        assertTest(dbValue('SELECT user_id FROM bookings WHERE reference = :reference', ['reference' => $reference]) === null, 'Guest booking was linked before registration.');
        $account = registerActor($email, 'Guest Link Test');
        $linkedUserId = (int) dbValue('SELECT user_id FROM bookings WHERE reference = :reference', ['reference' => $reference]);
        assertTest($linkedUserId === (int) $account['user']['id'], 'Guest booking was not linked to the new account.');
        return 'Unauthenticated booking succeeded; registering its email linked the old booking to the new user.';
    });

    recordCase($cases, 4, 'Capacity holds and released seats', static function () use ($admin, $customer): string {
        $packageId = seedPackageId();
        $date = futureDate(41);
        $created = makeDeparture($admin, $packageId, $date, 6);
        assertTest($created['status'] === 201, 'Could not create capacity test departure: ' . apiError($created));
        $departure = (int) responseData($created)['id'];
        $first = customerBooking($customer, $packageId, $departure, 2);
        assertTest($first['status'] === 201, 'First booking failed.');
        $firstReference = responseData($first)['reference'];
        $second = customerBooking(null, $packageId, $departure, 2);
        assertTest($second['status'] === 201, 'Second booking failed.');
        $secondReference = responseData($second)['reference'];
        $confirm = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $secondReference,
            'status' => 'Confirmed',
        ]);
        assertTest($confirm['status'] === 200, 'Pending booking could not be confirmed.');
        $third = customerBooking(null, $packageId, $departure, 2);
        assertTest($third['status'] === 201, 'Pending and Confirmed bookings did not both hold seats.');
        $overflow = customerBooking(null, $packageId, $departure, 1);
        assertTest($overflow['status'] === 409 && strpos(apiError($overflow), 'slots') !== false, 'Full departure did not return a clear 409.');
        $reject = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $firstReference,
            'status' => 'Rejected',
        ]);
        assertTest($reject['status'] === 200, 'Could not reject a booking to release its seats.');
        $afterRejected = customerBooking(null, $packageId, $departure, 2);
        assertTest($afterRejected['status'] === 201, 'Rejected bookings still held seats.');
        $cancel = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $secondReference,
            'status' => 'Cancelled',
        ]);
        assertTest($cancel['status'] === 200, 'Could not cancel a booking to release its seats.');
        $afterCancelled = customerBooking(null, $packageId, $departure, 2);
        assertTest($afterCancelled['status'] === 201, 'Cancelled bookings still held seats.');
        return 'Pending and Confirmed held capacity; full booking returned 409, while Rejected and Cancelled seats were reusable.';
    });

    recordCase($cases, 5, 'Concurrent last-seat race (10 requests)', static function () use ($admin, $customer): string {
        $packageId = seedPackageId('LIYU-02');
        $date = futureDate(62);
        $departureResponse = makeDeparture($admin, $packageId, $date, 11);
        assertTest($departureResponse['status'] === 201, 'Could not create race-test departure.');
        $departure = (int) responseData($departureResponse)['id'];
        $fill = customerBooking($customer, $packageId, $departure, 10);
        assertTest($fill['status'] === 201, 'Could not leave exactly one seat.');
        $actors = [];
        for ($index = 0; $index < 10; $index++) {
            $actors[] = registerActor(
                'race-' . $index . '-' . bin2hex(random_bytes(3)) . '@example.test',
                'Race Customer ' . $index
            );
        }
        $multi = curl_multi_init();
        $handles = [];
        foreach ($actors as $index => $actor) {
            $handle = curl_init();
            $headers = [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-CSRF-Token: ' . $actor['csrf'],
            ];
            curl_setopt_array($handle, [
                CURLOPT_URL => $GLOBALS['testBaseUrl'] . '/api/bookings.php',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode([
                    'package_id' => $packageId,
                    'departure_id' => $departure,
                    'guests' => 1,
                    'notes' => 'parallel-' . $index,
                ], JSON_THROW_ON_ERROR),
                CURLOPT_COOKIEFILE => $actor['jar'],
                CURLOPT_COOKIEJAR => $actor['jar'],
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 35,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }
        do {
            $multiStatus = curl_multi_exec($multi, $active);
            if ($active) {
                curl_multi_select($multi, 1.0);
            }
        } while ($active && $multiStatus === CURLM_OK);
        $statuses = [];
        foreach ($handles as $handle) {
            $statuses[] = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
        curl_multi_close($multi);
        $successes = count(array_filter($statuses, static function (int $status): bool {
            return $status === 201;
        }));
        $held = (int) dbValue(
            'SELECT COALESCE(SUM(guests), 0) FROM bookings
             WHERE departure_id = :id AND booking_status IN (\'Pending\', \'Confirmed\')',
            ['id' => $departure]
        );
        assertTest($successes === 1, 'Expected one 201 success; observed ' . $successes . ' across ' . implode(',', $statuses) . '.');
        assertTest($held === 11, 'Expected exactly 11 held seats after the race; observed ' . $held . '.');
        echo '     Race output: HTTP [' . implode(', ', $statuses) . ']; successes=' . $successes . '; held=' . $held . '/11' . PHP_EOL;
        return 'Ten parallel, separately authenticated requests raced for one remaining seat; exactly one won and the DB held 11/11.';
    });

    recordCase($cases, 6, 'Customer cancellation ownership and window', static function () use ($admin, $customer): string {
        $packageId = seedPackageId();
        $date = futureDate(44);
        $departureResponse = makeDeparture($admin, $packageId, $date, 3);
        $departure = (int) responseData($departureResponse)['id'];
        $own = customerBooking($customer, $packageId, $departure, 1);
        $otherActor = registerActor('cancel-owner-' . bin2hex(random_bytes(4)) . '@example.test');
        $other = customerBooking($otherActor, $packageId, $departure, 1);
        $cancelOwn = requestHttp($customer, 'POST', 'api/customer.php?action=cancel-booking', [
            'id' => (int) dbValue('SELECT id FROM bookings WHERE reference = :ref', ['ref' => responseData($own)['reference']]),
        ]);
        assertTest($cancelOwn['status'] === 200, 'Owner could not cancel an eligible booking.');
        $ownId = (int) dbValue('SELECT id FROM bookings WHERE reference = :ref', ['ref' => responseData($own)['reference']]);
        assertTest(dbValue('SELECT booking_status FROM bookings WHERE id = :id', ['id' => $ownId]) === 'Cancelled', 'Booking status was not updated.');
        $otherId = (int) dbValue('SELECT id FROM bookings WHERE reference = :ref', ['ref' => responseData($other)['reference']]);
        $cancelOther = requestHttp($customer, 'POST', 'api/customer.php?action=cancel-booking', ['id' => $otherId]);
        assertTest(isForbiddenResponse($cancelOther), 'Foreign booking cancellation did not return 403 Forbidden.');
        $nearDate = futureDate(2);
        $nearDepartureResponse = makeDeparture($admin, $packageId, $nearDate, 2);
        $nearDeparture = (int) responseData($nearDepartureResponse)['id'];
        $nearBooking = customerBooking($customer, $packageId, $nearDeparture, 1);
        $nearId = (int) dbValue('SELECT id FROM bookings WHERE reference = :ref', ['ref' => responseData($nearBooking)['reference']]);
        $tooLate = requestHttp($customer, 'POST', 'api/customer.php?action=cancel-booking', ['id' => $nearId]);
        assertTest($tooLate['status'] === 409, 'Cancellation inside the three-day cutoff was not blocked.');
        $adminList = requestHttp($admin, 'GET', 'api/bookings.php?status=Cancelled');
        $cancelledRows = responseData($adminList)['items'] ?? [];
        assertTest(count(array_filter($cancelledRows, static function (array $row) use ($own): bool {
            return $row['reference'] === responseData($own)['reference'] && $row['bookingStatus'] === 'Cancelled';
        })) === 1, 'Admin booking list did not show the customer cancellation.');
        return 'Own cancellation succeeded and appeared in admin list; another user’s booking returned 403 and the cutoff returned 409.';
    });

    recordCase($cases, 7, 'Admin booking transitions and payment', static function () use ($admin, $customer): string {
        $packageId = seedPackageId();
        $date = futureDate(95);
        $departureResponse = makeDeparture($admin, $packageId, $date, 8);
        $departure = (int) responseData($departureResponse)['id'];
        $make = static function (string $status) use ($customer, $admin, $packageId, $departure): string {
            $created = customerBooking($customer, $packageId, $departure, 1);
            assertTest($created['status'] === 201, 'Could not create transition booking.');
            $reference = responseData($created)['reference'];
            $changed = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
                'reference' => $reference,
                'status' => $status,
            ]);
            assertTest($changed['status'] === 200, 'Pending to ' . $status . ' was refused: ' . apiError($changed));
            return $reference;
        };
        $confirmed = $make('Confirmed');
        $rejected = $make('Rejected');
        $cancelled = $make('Cancelled');
        $pending = customerBooking($customer, $packageId, $departure, 1);
        $pendingRef = responseData($pending)['reference'];
        $badJump = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $pendingRef,
            'status' => 'Completed',
        ]);
        assertTest($badJump['status'] === 409, 'Pending to Completed was allowed.');
        $complete = customerBooking($customer, $packageId, $departure, 1);
        $completeRef = responseData($complete)['reference'];
        $completeId = (int) dbValue('SELECT departure_id FROM bookings WHERE reference = :ref', ['ref' => $completeRef]);
        testDb()->prepare('UPDATE departures SET travel_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id = :id')
            ->execute(['id' => $completeId]);
        $confirm = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $completeRef,
            'status' => 'Confirmed',
        ]);
        assertTest($confirm['status'] === 200, 'Could not confirm completion test booking.');
        $completed = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $completeRef,
            'status' => 'Completed',
        ]);
        assertTest($completed['status'] === 200, 'Confirmed past booking could not be completed.');
        $invalidReverse = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference' => $completeRef,
            'status' => 'Pending',
        ]);
        assertTest($invalidReverse['status'] === 409, 'Completed to Pending was allowed.');
        $paid = requestHttp($admin, 'POST', 'api/bookings.php?action=payment', ['reference' => $completeRef]);
        assertTest($paid['status'] === 200, 'Could not mark completed booking paid.');
        $paymentRow = dbOne('SELECT payment_status, payment_recorded_at FROM bookings WHERE reference = :ref', ['ref' => $completeRef]);
        assertTest($paymentRow['payment_status'] === 'Paid' && $paymentRow['payment_recorded_at'] !== null, 'Payment status or timestamp was not saved.');
        assertTest(dbValue('SELECT booking_status FROM bookings WHERE reference = :ref', ['ref' => $confirmed]) === 'Confirmed', 'Confirmed transition did not persist.');
        assertTest(dbValue('SELECT booking_status FROM bookings WHERE reference = :ref', ['ref' => $rejected]) === 'Rejected', 'Rejected transition did not persist.');
        assertTest(dbValue('SELECT booking_status FROM bookings WHERE reference = :ref', ['ref' => $cancelled]) === 'Cancelled', 'Cancelled transition did not persist.');
        return 'Pending→Confirmed/Rejected/Cancelled and past Confirmed→Completed worked; invalid jumps returned 409; paid timestamp persisted.';
    });

    recordCase($cases, 8, 'Departure create, edit, capacity and duplicate', static function () use ($admin, $customer): string {
        $packageId = seedPackageId();
        $date = futureDate(125);
        $created = makeDeparture($admin, $packageId, $date, 3);
        assertTest($created['status'] === 201, 'Could not add departure.');
        $id = (int) responseData($created)['id'];
        $edit = requestHttp($admin, 'PUT', 'api/departures.php?id=' . $id, [
            'capacity' => 4,
            'is_unavailable' => false,
        ]);
        assertTest($edit['status'] === 200 && (int) responseData($edit)['maxCapacity'] === 4, 'Capacity edit failed.');
        $booking = customerBooking($customer, $packageId, $id, 2);
        assertTest($booking['status'] === 201, 'Could not create booking for capacity floor test.');
        $lower = requestHttp($admin, 'PUT', 'api/departures.php?id=' . $id, [
            'capacity' => 1,
            'is_unavailable' => false,
        ]);
        assertTest($lower['status'] === 409, 'Capacity was lowered below held seats.');
        $unavailable = requestHttp($admin, 'PUT', 'api/departures.php?id=' . $id, [
            'capacity' => 4,
            'is_unavailable' => true,
        ]);
        assertTest($unavailable['status'] === 200 && responseData($unavailable)['isUnavailable'] === true, 'Departure could not be marked unavailable.');
        $duplicate = requestHttp($admin, 'POST', 'api/departures.php', [
            'package_id' => $packageId,
            'travel_date' => $date,
            'capacity' => 5,
            'is_unavailable' => true,
        ]);
        assertTest(in_array($duplicate['status'], [200, 409], true), 'Duplicate package/date was not handled safely.');
        assertTest((int) dbValue(
            'SELECT COUNT(*) FROM departures WHERE package_id = :package AND travel_date = :date',
            ['package' => $packageId, 'date' => $date]
        ) === 1, 'Duplicate package/date created another departure.');
        return 'Departure was added/edited/unavailable; lowering below held seats returned 409 and duplicate date did not add a row.';
    });

    recordCase($cases, 9, 'Admin package CRUD and publication', static function () use ($admin, $customer): string {
        $created = createTestPackage($admin, 'MOND-91', 'Automated Package One');
        assertTest($created['status'] === 201, 'Package create failed: ' . apiError($created));
        $packageId = (int) responseData($created)['package_id'];
        $duplicate = createTestPackage($admin, 'MOND-91', 'Duplicate Code');
        assertTest($duplicate['status'] === 409, 'Duplicate package code was accepted.');
        $updated = requestHttp($admin, 'PUT', 'api/packages.php?id=' . $packageId, [
            'package_name' => 'Automated Package Updated',
            'base_price' => '455.25',
        ]);
        assertTest($updated['status'] === 200 && responseData($updated)['package_name'] === 'Automated Package Updated', 'Package update failed.');
        $inactive = requestHttp($admin, 'POST', 'api/packages.php?action=status', [
            'id' => $packageId,
            'status' => 'Inactive',
        ]);
        assertTest($inactive['status'] === 200, 'Could not deactivate package.');
        $public = requestHttp(null, 'GET', 'api/packages.php');
        assertTest(count(array_filter(responseData($public), static function (array $row): bool {
            return $row['package_code'] === 'MOND-91';
        })) === 0, 'Inactive package remained in the public API.');
        $reactivate = requestHttp($admin, 'POST', 'api/packages.php?action=status', [
            'id' => $packageId,
            'status' => 'Active',
        ]);
        assertTest($reactivate['status'] === 200, 'Could not reactivate test package.');
        $date = futureDate(154);
        $departureResponse = makeDeparture($admin, $packageId, $date, 3);
        assertTest($departureResponse['status'] === 201, 'Could not add package departure.');
        $booking = customerBooking($customer, $packageId, (int) responseData($departureResponse)['id'], 1);
        assertTest($booking['status'] === 201, 'Could not create package booking.');
        $refused = requestHttp($admin, 'DELETE', 'api/packages.php?id=' . $packageId);
        assertTest($refused['status'] === 409, 'Package with booking history was deleted.');
        $empty = createTestPackage($admin, 'MOND-92', 'Automated Empty Package');
        assertTest($empty['status'] === 201, 'Could not create empty package for deletion.');
        $deleted = requestHttp($admin, 'DELETE', 'api/packages.php?id=' . responseData($empty)['package_id']);
        assertTest($deleted['status'] === 200, 'Package without references could not be deleted.');
        return 'Create/update/toggle/delete rules and public inactive filtering passed; duplicate code returned 409.';
    });

    recordCase($cases, 10, 'Inquiry create, admin reply and customer view', static function () use ($customer, $admin): string {
        $subject = 'Inquiry ' . bin2hex(random_bytes(4));
        $created = requestHttp($customer, 'POST', 'api/customer.php?action=inquiries', [
            'subject' => $subject,
            'message' => 'Please confirm this test inquiry.',
        ]);
        assertTest($created['status'] === 201, 'Customer inquiry failed: ' . apiError($created));
        $inquiry = dbOne('SELECT id, status FROM inquiries WHERE subject = :subject', ['subject' => $subject]);
        assertTest(is_array($inquiry) && $inquiry['status'] === 'New', 'Inquiry was not created as New.');
        $adminList = requestHttp($admin, 'GET', 'api/inquiries.php');
        $listed = array_filter(responseData($adminList)['items'] ?? [], static function (array $item) use ($inquiry): bool {
            return $item['id'] === (int) $inquiry['id'];
        });
        assertTest(count($listed) === 1, 'Admin inbox did not list the inquiry.');
        $reply = requestHttp($admin, 'POST', 'api/inquiries.php?action=update', [
            'reference' => 'INQ-' . $inquiry['id'],
            'status' => 'Responded',
            'admin_reply' => 'Thank you; this is the test reply.',
        ]);
        assertTest($reply['status'] === 200, 'Admin reply failed: ' . apiError($reply));
        $customerList = requestHttp($customer, 'GET', 'api/customer.php?action=inquiries');
        $visible = array_filter(responseData($customerList), static function (array $item) use ($inquiry): bool {
            return $item['id'] === (int) $inquiry['id'] &&
                $item['status'] === 'Responded' &&
                $item['admin_reply'] === 'Thank you; this is the test reply.';
        });
        assertTest(count($visible) === 1, 'Customer did not see the admin reply/status.');
        return 'Customer inquiry appeared in the admin inbox; reply and Responded status appeared in the customer view.';
    });

    recordCase($cases, 11, 'Profile edits, password and account deletion', static function () use ($admin): string {
        $email = 'profile-' . bin2hex(random_bytes(4)) . '@example.test';
        $actor = registerActor($email, 'Profile Before');
        $packageId = seedPackageId();
        $date = futureDate(170);
        $departureResponse = makeDeparture($admin, $packageId, $date, 3);
        $booking = customerBooking($actor, $packageId, (int) responseData($departureResponse)['id'], 1);
        assertTest($booking['status'] === 201, 'Could not create profile account booking.');
        $reference = responseData($booking)['reference'];
        $updatedEmail = 'profile-updated-' . bin2hex(random_bytes(4)) . '@example.test';
        $profile = requestHttp($actor, 'PUT', 'api/customer.php?action=profile', [
            'full_name' => 'Profile After',
            'phone' => '+15557654321',
            'email' => $updatedEmail,
        ]);
        assertTest($profile['status'] === 200, 'Profile update failed.');
        $duplicate = requestHttp($actor, 'PUT', 'api/customer.php?action=profile', [
            'full_name' => 'Profile After',
            'phone' => '+15557654321',
            'email' => TT_TEST_ADMIN_EMAIL,
        ]);
        assertTest($duplicate['status'] === 409, 'Duplicate email was accepted.');
        $badPassword = requestHttp($actor, 'PUT', 'api/customer.php?action=password', [
            'current_password' => TT_TEST_WRONG_PASSWORD,
            'new_password' => TT_TEST_CHANGED_PASSWORD,
        ]);
        assertTest($badPassword['status'] === 401, 'Password change accepted a wrong current password.');
        $goodPassword = requestHttp($actor, 'PUT', 'api/customer.php?action=password', [
            'current_password' => TT_TEST_CUSTOMER_PASSWORD,
            'new_password' => TT_TEST_CHANGED_PASSWORD,
        ]);
        assertTest($goodPassword['status'] === 200, 'Password change with current password failed.');
        $delete = requestHttp($actor, 'DELETE', 'api/customer.php?action=account');
        assertTest($delete['status'] === 200, 'Account deletion failed.');
        $row = dbOne('SELECT user_id FROM bookings WHERE reference = :ref', ['ref' => $reference]);
        assertTest(is_array($row) && $row['user_id'] === null, 'Account deletion did not preserve booking and clear user_id.');
        assertTest((int) dbValue('SELECT COUNT(*) FROM users WHERE email = :email', ['email' => $updatedEmail]) === 0, 'Deleted account still exists.');
        return 'Name/phone/email update worked, duplicate email and wrong current password were refused, new password accepted, and booking history remained unlinked.';
    });

    recordCase($cases, 12, 'Cross-account booking, inquiry and profile IDOR', static function () use ($customer, $admin): string {
        $other = registerActor('idor-' . bin2hex(random_bytes(4)) . '@example.test', 'IDOR Other');
        $packageId = seedPackageId();
        $date = futureDate(184);
        $departureResponse = makeDeparture($admin, $packageId, $date, 4);
        $otherBooking = customerBooking($other, $packageId, (int) responseData($departureResponse)['id'], 1);
        $reference = responseData($otherBooking)['reference'];
        $otherBookingId = (int) dbValue('SELECT id FROM bookings WHERE reference = :ref', ['ref' => $reference]);
        $otherInquiry = requestHttp($other, 'POST', 'api/customer.php?action=inquiries', [
            'subject' => 'IDOR private inquiry',
            'message' => 'Other customer private body.',
        ]);
        assertTest($otherInquiry['status'] === 201, 'Could not create second account inquiry.');
        $otherInquiryId = (int) dbValue('SELECT id FROM inquiries WHERE subject = :subject', ['subject' => 'IDOR private inquiry']);
        $crossCancel = requestHttp($customer, 'POST', 'api/customer.php?action=cancel-booking', ['id' => $otherBookingId]);
        assertTest(isForbiddenResponse($crossCancel), 'Foreign booking cancel did not return the standard 403 Forbidden response.');
        $foreignBookingRead = requestHttp($customer, 'GET', 'api/customer.php?action=bookings&id=' . $otherBookingId);
        assertTest(isForbiddenResponse($foreignBookingRead), 'Foreign booking read did not return the standard 403 Forbidden response.');
        $profile = requestHttp($customer, 'GET', 'api/customer.php?action=profile');
        assertTest($profile['status'] === 200, 'Customer could not read their own profile.');
        $originalProfile = responseData($profile);
        $foreignProfile = requestHttp($customer, 'GET', 'api/customer.php?action=profile&id=' . (int) $other['user']['id']);
        assertTest(isForbiddenResponse($foreignProfile), 'Foreign profile read did not return the standard 403 Forbidden response.');
        $foreignProfileBody = requestHttp($customer, 'GET', 'api/customer.php?action=profile', [
            'id' => (int) $other['user']['id'],
        ]);
        assertTest(isForbiddenResponse($foreignProfileBody), 'Foreign profile ID in a JSON body did not return 403 Forbidden.');
        $profileMutation = requestHttp($customer, 'PUT', 'api/customer.php?action=profile&id=' . (int) $other['user']['id'], [
            'id' => (int) $other['user']['id'],
            'full_name' => 'IDOR Attempt Only',
            'email' => $originalProfile['email'],
            'phone' => $originalProfile['phone'],
        ]);
        assertTest(isForbiddenResponse($profileMutation), 'Foreign profile update did not return the standard 403 Forbidden response.');
        assertTest(
            dbValue('SELECT full_name FROM users WHERE id = :id', ['id' => (int) $other['user']['id']]) === 'IDOR Other',
            'Customer A changed customer B’s profile.'
        );
        $missingBooking = requestHttp($customer, 'GET', 'api/customer.php?action=bookings&id=99999999');
        assertTest(isForbiddenResponse($missingBooking), 'Nonexistent booking ID did not return the same generic 403.');
        $pathBooking = requestHttp($customer, 'GET', 'api/customer.php/bookings/' . $otherBookingId . '?action=bookings');
        assertTest(isForbiddenResponse($pathBooking), 'Foreign booking ID in the URL path did not return 403 Forbidden.');
        $crossInquiryUpdate = requestHttp($customer, 'POST', 'api/inquiries.php?action=update', [
            'reference' => 'INQ-' . $otherInquiryId,
            'status' => 'Closed',
        ]);
        assertTest($crossInquiryUpdate['status'] === 403, 'Customer changed an inquiry through the admin endpoint.');
        $foreignInquiryBody = requestHttp($customer, 'POST', 'api/customer.php?action=inquiries', [
            'id' => $otherInquiryId,
            'subject' => 'Must not be created',
            'message' => 'Foreign inquiry ID in request body.',
        ]);
        assertTest(isForbiddenResponse($foreignInquiryBody), 'Foreign inquiry ID in a JSON body did not return 403 Forbidden.');
        $privateInquiries = requestHttp($customer, 'GET', 'api/customer.php?action=inquiries&id=' . (int) $otherInquiryId);
        assertTest(isForbiddenResponse($privateInquiries), 'Foreign inquiry read did not return the standard 403 Forbidden response.');
        $missingInquiry = requestHttp($customer, 'GET', 'api/customer.php?action=inquiries&id=99999999');
        assertTest(isForbiddenResponse($missingInquiry), 'Nonexistent inquiry ID did not return the same generic 403.');
        $missingProfile = requestHttp($customer, 'GET', 'api/customer.php?action=profile&id=99999999');
        assertTest(isForbiddenResponse($missingProfile), 'Nonexistent profile ID did not return the same generic 403.');
        assertTest(dbValue('SELECT booking_status FROM bookings WHERE id = :id', ['id' => $otherBookingId]) === 'Pending', 'IDOR attempt changed customer B’s booking.');
        assertTest(
            dbValue('SELECT full_name FROM users WHERE id = :id', ['id' => (int) $customer['user']['id']]) === $originalProfile['full_name'],
            'Foreign profile update changed the current account.'
        );
        return 'Foreign and nonexistent booking/inquiry/profile IDs in query, body and path returned the same 403 Forbidden response.';
    });

    recordCase($cases, 13, 'Admin API and page role guards', static function () use ($customer): string {
        $adminApiPaths = [
            'api/bookings.php',
            'api/packages.php?admin=1',
            'api/departures.php',
            'api/inquiries.php',
            'api/dashboard.php',
        ];
        foreach ($adminApiPaths as $path) {
            foreach ([null, $customer] as $actor) {
                $response = requestHttp($actor, 'GET', $path);
                assertTest(in_array($response['status'], [401, 403], true), $path . ' exposed data to ' . ($actor === null ? 'a visitor' : 'a customer') . ' (HTTP ' . $response['status'] . ').');
                assertTest(strpos($response['body'], '"ok":true') === false, $path . ' returned a successful data envelope.');
            }
        }
        $adminWrites = [
            ['POST', 'api/bookings.php?action=status', ['reference' => 'TT-0000-NOTFOUND', 'status' => 'Confirmed']],
            ['POST', 'api/bookings.php?action=payment', ['reference' => 'TT-0000-NOTFOUND']],
            ['POST', 'api/bookings.php?action=admin-create', ['ignored' => true]],
            ['POST', 'api/packages.php', ['ignored' => true]],
            ['POST', 'api/packages.php?action=status', ['id' => 1, 'status' => 'Inactive']],
            ['PUT', 'api/packages.php?id=1', ['ignored' => true]],
            ['DELETE', 'api/packages.php?id=999999', null],
            ['POST', 'api/departures.php', ['ignored' => true]],
            ['PUT', 'api/departures.php?id=1', ['ignored' => true]],
            ['DELETE', 'api/departures.php?id=999999', null],
            ['POST', 'api/inquiries.php?action=update', ['reference' => 'INQ-1', 'status' => 'Closed']],
        ];
        foreach ($adminWrites as [$method, $path, $body]) {
            foreach ([null, $customer] as $actor) {
                $response = requestHttp($actor, $method, $path, $body);
                assertTest(in_array($response['status'], [401, 403], true), $method . ' ' . $path . ' was not role-blocked for a ' . ($actor === null ? 'visitor' : 'customer') . '.');
            }
        }
        $adminPages = [
            'html/admin-html/admin-bookings.php',
            'html/admin-html/admin-availability.php',
            'html/admin-html/admin-dashboard.php',
            'html/admin-html/admin-inquiries.php',
            'html/admin-html/admin-package-edit.php',
            'html/admin-html/admin-packages.php',
            'html/admin-html/admin-payments.php',
        ];
        foreach ($adminPages as $path) {
            foreach ([null, $customer] as $actor) {
                $response = requestHttp($actor, 'GET', $path);
                assertTest($response['status'] === 302, $path . ' did not redirect an unauthenticated/customer request.');
                assertTest(($response['headers']['location'][0] ?? '') !== '', $path . ' redirect did not include a sign-in location.');
            }
        }
        return 'All 5 admin API read endpoints, admin mutation routes, and 7 admin pages denied customers/visitors or redirected to sign-in.';
    });

    recordCase($cases, 14, 'Missing and invalid CSRF on every write route', static function () use ($admin): string {
        $writes = [
            ['POST', 'api/auth/register.php', []],
            ['POST', 'api/auth/login.php', []],
            ['POST', 'api/auth/logout.php', []],
            ['POST', 'api/bookings.php', []],
            ['POST', 'api/bookings.php?action=admin-create', []],
            ['POST', 'api/bookings.php?action=status', []],
            ['POST', 'api/bookings.php?action=payment', []],
            ['DELETE', 'api/bookings.php?reference=TT-0000-NOTFOUND', null],
            ['POST', 'api/packages.php', []],
            ['POST', 'api/packages.php?action=status', []],
            ['PUT', 'api/packages.php?id=1', []],
            ['DELETE', 'api/packages.php?id=999999', null],
            ['POST', 'api/departures.php', []],
            ['PUT', 'api/departures.php?id=1', []],
            ['DELETE', 'api/departures.php?id=999999', null],
            ['POST', 'api/inquiries.php?action=update', []],
            ['POST', 'api/customer.php?action=cancel-booking', []],
            ['POST', 'api/customer.php?action=inquiries', []],
            ['PUT', 'api/customer.php?action=profile', []],
            ['PUT', 'api/customer.php?action=password', []],
            ['DELETE', 'api/customer.php?action=account', null],
            ['POST', 'api/track.php', []],
        ];
        foreach ($writes as [$method, $path, $body]) {
            $missing = requestHttp($admin, $method, $path, $body, null, false);
            assertTest($missing['status'] === 403, 'Missing CSRF token accepted by ' . $method . ' ' . $path . '.');
            $wrong = requestHttp($admin, $method, $path, $body, 'wrong-token', true);
            assertTest($wrong['status'] === 403, 'Wrong CSRF token accepted by ' . $method . ' ' . $path . '.');
        }
        return count($writes) . ' write routes rejected both missing and incorrect tokens (44 blocked requests).';
    });

    recordCase($cases, 15, 'Login throttling and generic failures', static function (): string {
        testDb()->exec('DELETE FROM auth_login_attempts');
        $anonymous = ['jar' => newCookieJar(), 'csrf' => null];
        $initial = requestHttp($anonymous, 'GET', 'api/auth/me.php');
        $token = responseCsrf($initial);
        $knownWrong = requestHttp($anonymous, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_ADMIN_EMAIL,
            'password' => TT_TEST_WRONG_PASSWORD,
        ], $token);
        assertTest($knownWrong['status'] === 401, 'Known-email wrong password did not return 401.');
        testDb()->exec('DELETE FROM auth_login_attempts');
        $unknownWrong = requestHttp($anonymous, 'POST', 'api/auth/login.php', [
            'email' => 'not-a-user-' . bin2hex(random_bytes(3)) . '@example.test',
            'password' => TT_TEST_WRONG_PASSWORD,
        ], $token);
        assertTest($unknownWrong['status'] === 401, 'Unknown-email wrong password did not return 401.');
        assertTest(apiError($knownWrong) === apiError($unknownWrong), 'Login errors reveal whether an email exists.');
        testDb()->exec('DELETE FROM auth_login_attempts');
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $wrong = requestHttp($anonymous, 'POST', 'api/auth/login.php', [
                'email' => TT_TEST_ADMIN_EMAIL,
                'password' => TT_TEST_WRONG_PASSWORD,
            ], $token);
            assertTest($wrong['status'] === 401, 'Wrong password attempt ' . $attempt . ' was blocked too early.');
        }
        $sixth = requestHttp($anonymous, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_ADMIN_EMAIL,
            'password' => TT_TEST_WRONG_PASSWORD,
        ], $token);
        assertTest($sixth['status'] === 429, 'Sixth wrong password attempt was not throttled.');
        assertTest(strpos(apiError($sixth), 'Too many') !== false, 'Throttle response was unclear.');
        testDb()->exec('UPDATE auth_login_attempts SET attempted_at = DATE_SUB(NOW(), INTERVAL 16 MINUTE)');
        $correct = requestHttp($anonymous, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_ADMIN_EMAIL,
            'password' => TT_TEST_ADMIN_PASSWORD,
        ], $token);
        assertTest($correct['status'] === 200, 'Correct login after the throttle window failed.');
        return 'Sixth consecutive wrong password returned 429; known/unknown email failures matched, and login worked after expiry.';
    });

    recordCase($cases, 16, 'SQL injection input and error leakage', static function () use ($admin, $customer): string {
        $payloads = ["' OR 1=1 --", '"; DROP TABLE users; --'];
        $packageId = seedPackageId();
        $date = futureDate(202);
        $depResponse = makeDeparture($admin, $packageId, $date, 4);
        $departure = (int) responseData($depResponse)['id'];
        $tableCountBefore = (int) dbValue('SELECT COUNT(*) FROM users');
        foreach ($payloads as $payload) {
            $login = requestHttp($customer, 'POST', 'api/auth/login.php', [
                'email' => TT_TEST_CUSTOMER_EMAIL,
                'password' => $payload,
            ]);
            assertTest(in_array($login['status'], [401, 422], true) && !sqlErrorLeak($login['body']), 'Login injection caused an error leak or authentication.');
            $search = requestHttp($admin, 'GET', 'api/bookings.php?search=' . rawurlencode($payload));
            assertTest($search['status'] === 200 && !sqlErrorLeak($search['body']), 'Booking search injection failed unsafely.');
            $filter = requestHttp($admin, 'GET', 'api/bookings.php?status=' . rawurlencode($payload));
            assertTest($filter['status'] === 422 && !sqlErrorLeak($filter['body']), 'Status-filter injection was not rejected cleanly.');
            $booking = customerBooking($customer, $packageId, $departure, 1, ['notes' => $payload]);
            assertTest($booking['status'] === 201, 'SQL-shaped booking note was not safely stored.');
            $reference = responseData($booking)['reference'];
            assertTest(dbValue('SELECT notes FROM bookings WHERE reference = :ref', ['ref' => $reference]) === $payload, 'Booking note did not round-trip as data.');
            $inquiry = requestHttp($customer, 'POST', 'api/customer.php?action=inquiries', [
                'subject' => 'SQL test ' . bin2hex(random_bytes(2)),
                'message' => $payload,
            ]);
            assertTest($inquiry['status'] === 201 && !sqlErrorLeak($inquiry['body']), 'Inquiry injection caused an error leak.');
        }
        assertTest((int) dbValue('SELECT COUNT(*) FROM users') === $tableCountBefore, 'SQL injection changed user rows.');
        assertTest((int) dbValue('SELECT COUNT(*) FROM packages') >= 8, 'SQL injection damaged the packages table.');
        return 'Login/search/filter/note/inquiry injection strings were rejected or stored as data; no SQL/path errors or table damage.';
    });

    recordCase($cases, 17, 'XSS payloads and rendered-text safety', static function () use ($admin): string {
        $htmlName = '<img src=x onerror=alert(1)>';
        $scriptNote = '<script>alert(1)</script>';
        $actor = registerActor('xss-' . bin2hex(random_bytes(4)) . '@example.test', $htmlName);
        $packageId = seedPackageId();
        $date = futureDate(215);
        $departureResponse = makeDeparture($admin, $packageId, $date, 4);
        $booking = customerBooking($actor, $packageId, (int) responseData($departureResponse)['id'], 1, ['notes' => $scriptNote]);
        assertTest($booking['status'] === 201, 'XSS booking failed.');
        $reference = responseData($booking)['reference'];
        assertTest(responseData($booking)['guest_name'] === $htmlName, 'Booking API transformed the submitted name unexpectedly.');
        $adminBookings = requestHttp($admin, 'GET', 'api/bookings.php?search=' . rawurlencode($reference));
        $listed = responseData($adminBookings)['items'][0] ?? null;
        assertTest(is_array($listed) && $listed['client'] === $htmlName && $listed['notes'] === $scriptNote, 'Raw admin API did not preserve the test payload as plain data.');
        $inquiry = requestHttp($actor, 'POST', 'api/customer.php?action=inquiries', [
            'subject' => $htmlName,
            'message' => $scriptNote,
        ]);
        assertTest($inquiry['status'] === 201, 'XSS inquiry creation failed.');
        $files = [
            'admin bookings table/dialog' => $GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'admin-bookings.js',
            'dashboard' => $GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'admin-overview.js',
            'customer pages' => $GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'customer-account.js',
            'admin inquiry view' => $GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'admin-inquiries.js',
        ];
        foreach ($files as $label => $path) {
            $source = file_get_contents($path);
            assertTest(is_string($source) && $source !== '', 'Could not inspect ' . $label . ' rendering code.');
            if (strpos($label, 'admin bookings') === 0 || $label === 'dashboard' || $label === 'admin inquiry view') {
                assertTest(strpos($source, 'textContent') !== false, $label . ' has no textContent rendering path.');
            } else {
                assertTest(strpos($source, 'escHtml(') !== false || strpos($source, 'textContent') !== false, $label . ' lacks an escaping/text sink.');
            }
        }
        $bookingSource = file_get_contents($files['admin bookings table/dialog']);
        assertTest(
            strpos($bookingSource, 'client.textContent = booking.client') !== false &&
            strpos($bookingSource, 'byId("detail-client").textContent = booking.client') !== false,
            'Admin booking table or details dialog does not render the client name as text.'
        );
        return 'API retained both payloads as text; booking table/dialog, dashboard, customer, and inquiry renderers use safe text/escaping sinks.';
    });

    recordCase($cases, 18, 'Session rotation, logout and cookie flags', static function (): string {
        $actor = ['jar' => newCookieJar(), 'csrf' => null];
        $before = requestHttp($actor, 'GET', 'api/auth/me.php');
        $sessionId = null;
        foreach ($before['headers']['set-cookie'] ?? [] as $cookie) {
            if (preg_match('/PHPSESSID=([^;]+)/i', $cookie, $matches)) {
                $sessionId = $matches[1];
                assertTest(stripos($cookie, 'httponly') !== false && stripos($cookie, 'samesite=lax') !== false, 'Session cookie lacks HttpOnly or SameSite.');
            }
        }
        assertTest(is_string($sessionId), 'Initial session cookie was not set.');
        $login = requestHttp($actor, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_CUSTOMER_EMAIL,
            'password' => TT_TEST_CUSTOMER_PASSWORD,
        ], responseCsrf($before));
        assertTest($login['status'] === 200, 'Session test login failed.');
        $afterId = null;
        foreach ($login['headers']['set-cookie'] ?? [] as $cookie) {
            if (preg_match('/PHPSESSID=([^;]+)/i', $cookie, $matches)) {
                $afterId = $matches[1];
                assertTest(stripos($cookie, 'httponly') !== false && stripos($cookie, 'samesite=lax') !== false, 'Rotated session cookie lacks HttpOnly or SameSite.');
            }
        }
        assertTest(is_string($afterId) && $afterId !== $sessionId, 'Session identifier did not change after login.');
        $actor['csrf'] = responseCsrf($login);
        $adminResponse = requestHttp($actor, 'GET', 'api/dashboard.php');
        assertTest($adminResponse['status'] === 403, 'Customer session accessed the admin dashboard.');
        $logout = requestHttp($actor, 'POST', 'api/auth/logout.php');
        assertTest($logout['status'] === 200, 'Logout failed.');
        $me = requestHttp($actor, 'GET', 'api/auth/me.php');
        assertTest(($me['json']['data']['authenticated'] ?? true) === false, 'Logout left the session authenticated.');
        return 'Session ID rotated at login; cookies were HttpOnly/SameSite=Lax; customer role was denied admin and logout invalidated the session.';
    });

    recordCase($cases, 19, 'Sensitive files and backup direct access', static function (): string {
        $paths = [
            'api/config.php',
            'api/config.local.php',
            'api/config.example.php',
            'database/schema.sql',
            'database/seed.sql',
            'database/create-admin.php',
            'tests/',
            'tests/run-all.php',
            'tests/config.test.local.php',
            '_backup/',
            '_backup/signin.html',
            'logs/',
            '.env',
            '.env.local',
            'backup.sql',
            'SETUP.md',
            'DATABASE.txt',
            '../.git/config',
            '../.git/HEAD',
            '../.gitignore',
            '../.gitattributes',
        ];
        foreach ($paths as $path) {
            $response = requestHttp(null, 'GET', $path);
            assertTest(in_array($response['status'], [403, 404], true), $path . ' was readable over HTTP (status ' . $response['status'] . ').');
            assertTest($response['status'] !== 200 || $response['body'] === '', $path . ' returned content.');
        }
        return 'Config, database, test, log, documentation, Git metadata and backup paths returned only 403/404.';
    });

    recordCase($cases, 20, 'Database error response hides internals', static function () use ($customer): string {
        $packageId = seedPackageId();
        $departureId = manualInsertDeparture($packageId, futureDate(236), 2);
        $trigger = 'tt_test_error_' . bin2hex(random_bytes(4));
        $logPath = $GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php-errors.log';
        $logExisted = is_file($logPath);
        $logBefore = $logExisted ? file_get_contents($logPath) : null;
        testDb()->exec(
            'CREATE TRIGGER `' . $trigger . '` BEFORE INSERT ON bookings FOR EACH ROW
             SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'TT_TEST_DATABASE_ERROR\''
        );
        try {
            $response = customerBooking($customer, $packageId, $departureId, 1);
            assertTest($response['status'] === 500, 'Forced database error did not return HTTP 500.');
            assertTest(!sqlErrorLeak($response['body']), 'Database response exposed SQL, a file path, or a stack trace.');
            assertTest(strpos($response['body'], 'TT_TEST_DATABASE_ERROR') === false, 'Database error detail reached the client.');
        } finally {
            testDb()->exec('DROP TRIGGER IF EXISTS `' . $trigger . '`');
            if ($logExisted && is_string($logBefore)) {
                file_put_contents($logPath, $logBefore);
            } elseif (is_file($logPath)) {
                unlink($logPath);
            }
        }
        return 'A test-only trigger forced a database failure; API returned generic 500 without SQL/path/stack details.';
    });

    recordCase($cases, 21, 'Input length, guest, date and ID limits', static function (): string {
        $packageId = seedPackageId();
        $validDeparture = manualInsertDeparture($packageId, futureDate(248), 20);
        $pastDate = (new DateTimeImmutable('yesterday'))->format('Y-m-d');
        while ((int) dbValue(
            'SELECT COUNT(*) FROM departures WHERE package_id = :package AND travel_date = :date',
            ['package' => $packageId, 'date' => $pastDate]
        ) > 0) {
            $pastDate = (new DateTimeImmutable($pastDate))->modify('-1 day')->format('Y-m-d');
        }
        $pastDeparture = manualInsertDeparture($packageId, $pastDate, 3);
        $unavailableDeparture = manualInsertDeparture($packageId, futureDate(249), 3, true);
        $base = [
            'package_id' => $packageId,
            'departure_id' => $validDeparture,
            'guest_name' => 'Input Limit Test',
            'email' => 'limits-' . bin2hex(random_bytes(4)) . '@example.test',
            'phone' => '+15551234567',
            'guests' => 1,
        ];
        $invalid = [
            ['long name', array_merge($base, ['guest_name' => str_repeat('N', 121)])],
            ['long notes', array_merge($base, ['notes' => str_repeat('n', 1001)])],
            ['zero guests', array_merge($base, ['guests' => 0])],
            ['negative guests', array_merge($base, ['guests' => -1])],
            ['group too large', array_merge($base, ['guests' => 13])],
            ['past departure', array_merge($base, ['departure_id' => $pastDeparture])],
            ['unavailable departure', array_merge($base, ['departure_id' => $unavailableDeparture])],
            ['invalid email', array_merge($base, ['email' => 'not-an-email'])],
            ['invalid package id', array_merge($base, ['package_id' => 99999999])],
        ];
        $guest = anonymousActor();
        $unexpectedStatuses = [];
        $responses = [];
        foreach ($invalid as [$label, $body]) {
            $response = requestHttp($guest, 'POST', 'api/bookings.php', $body);
            $responses[$label] = $response;
            if (!in_array($response['status'], [400, 422], true)) {
                $unexpectedStatuses[] = $label . ' returned ' . $response['status'];
            }
        }
        assertTest($unexpectedStatuses === [], 'Expected 400/422 only: ' . implode('; ', $unexpectedStatuses) . '.');
        assertTest(
            ($responses['invalid package id']['json']['data']['field'] ?? null) === 'departure_id',
            'Invalid package/departure response omitted its departure_id field.'
        );
        assertTest(
            strpos(apiError($responses['past departure']), 'past') !== false &&
            strpos(apiError($responses['unavailable departure']), 'unavailable') !== false,
            'Past/unavailable departure errors were not clear.'
        );
        return 'Length/guest/email validation and invalid package, past, and unavailable departures returned 400/422 with clear errors.';
    });
} catch (Throwable $exception) {
    fwrite(STDERR, 'SETUP/ISOLATION ERROR: ' . $exception->getMessage() . PHP_EOL);
    $cases[] = ['number' => 0, 'name' => 'Test setup and database isolation', 'passed' => false, 'reason' => $exception->getMessage()];
} finally {
    if ($insertedApacheEnv) {
        $current = file_get_contents($htaccessPath);
        $prefix = "# TT_TEST_RUNNER_BEGIN\r\nSetEnv TT_ENV test\r\n";
        if (is_string($current) && strpos($current, $prefix) === 0) {
            file_put_contents($htaccessPath, substr($current, strlen($prefix)));
        } elseif (is_string($current)) {
            $current = preg_replace('/^# TT_TEST_RUNNER_BEGIN\r?\nSetEnv TT_ENV test\r?\n/', '', $current, 1);
            file_put_contents($htaccessPath, (string) $current);
        }
    }
    foreach ($cookieJars as $jar) {
        if (is_file($jar)) {
            unlink($jar);
        }
    }
    if (isset($runtimeDir) && is_dir($runtimeDir)) {
        rmdir($runtimeDir);
    }
}

$passed = count(array_filter($cases, static function (array $case): bool {
    return $case['passed'];
}));
$failed = count($cases) - $passed;
printf("\nResult: %d passed, %d failed.\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
