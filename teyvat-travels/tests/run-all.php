<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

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
    fwrite(STDERR, "Missing tests/config.test.local.php. Create it using the test database settings in README.md.\n");
    exit(2);
}

putenv('TT_ENV=test');
$_SERVER['TT_ENV'] = 'test';
try {
    $config = require $appRoot . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'config.php';
} catch (Throwable $exception) {
    fwrite(STDERR, "Test database configuration is unavailable.\n");
    exit(2);
}
if (($config['name'] ?? null) !== 'teyvat_travels_test' ||
    !in_array(strtolower((string) ($config['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true) ||
    ($config['user'] ?? null) !== 'teyvat_test') {
    fwrite(STDERR, "Refusing to continue: test mode requires local teyvat_travels_test access as teyvat_test.\n");
    exit(2);
}

$pdo = new PDO(
    'mysql:host=' . $config['host'] . ';dbname=teyvat_travels_test;charset=' . $config['charset'],
    $config['user'],
    $config['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]
);
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec(
    'DROP TABLE IF EXISTS invoice_items, invoices, passengers, clients_inquiries,
     bookings_reservations, departures, tour_packages, customers, users_admins, login_attempts'
);
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$schema = file_get_contents($appRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
$seed = file_get_contents($appRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql');
 $seedDemo = file_get_contents($appRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed-demo.sql');
if (!is_string($schema) || !is_string($seed) || !is_string($seedDemo)) {
    throw new RuntimeException('Could not read the schema and seed files.');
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
    throw new RuntimeException('Could not safely redirect SQL to the test database.');
}
$pdo->exec($schema);

function randomTestPassword(): string
{
    $bytes = random_bytes(34);
    $letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $digits = '0123456789';
    return $letters[ord($bytes[0]) % strlen($letters)] .
        $digits[ord($bytes[1]) % strlen($digits)] . bin2hex(substr($bytes, 2));
}

define('TT_TEST_ADMIN_USERNAME', 'test_admin');
define('TT_TEST_ADMIN_EMAIL', 'admin@teyvattravels.test');
define('TT_TEST_CUSTOMER_EMAIL', 'traveller@teyvattravels.test');
define('TT_TEST_ADMIN_PASSWORD', randomTestPassword());
define('TT_TEST_CUSTOMER_PASSWORD', randomTestPassword());

$adminInsert = $pdo->prepare(
    'INSERT INTO users_admins (username, password_hash, email, role)
     VALUES (:username, :password_hash, :email, :role)'
);
$adminInsert->execute([
    'username' => TT_TEST_ADMIN_USERNAME,
    'password_hash' => password_hash(TT_TEST_ADMIN_PASSWORD, PASSWORD_DEFAULT),
    'email' => TT_TEST_ADMIN_EMAIL,
    'role' => 'Director',
]);
$testAdminId = (int) $pdo->lastInsertId();
$seed = preg_replace('/\bUSE\s+teyvat_travels_test\s*;/i', '', $seed);
$pdo->exec((string) $seed);
$seedDemo = preg_replace('/\bUSE\s+teyvat_travels\s*;/i', '', $seedDemo);
$pdo->exec((string) $seedDemo);
$customerInsert = $pdo->prepare(
    'INSERT INTO customers (full_name, email, contact_number, password_hash)
     VALUES (:full_name, :email, :contact_number, :password_hash)'
);
$customerInsert->execute([
    'full_name' => 'Test Traveller',
    'email' => TT_TEST_CUSTOMER_EMAIL,
    'contact_number' => '+15551234567',
    'password_hash' => password_hash(TT_TEST_CUSTOMER_PASSWORD, PASSWORD_DEFAULT),
]);

$marker = 'TT_TEST_DB_MARKER_' . bin2hex(random_bytes(6));
$markerInsert = $pdo->prepare(
    'INSERT INTO tour_packages
      (package_code, created_by, nation, package_name, description, featured_stops,
       duration_days, duration_nights, base_price, max_group_size, status)
     VALUES (:code, :admin, :nation, :name, :description, :stops,
       :days, :nights, :price, :group_size, :status)'
);
$markerInsert->execute([
    'code' => 'MOND-98',
    'admin' => $testAdminId,
    'nation' => 'Mondstadt',
    'name' => $marker,
    'description' => 'Test database routing marker.',
    'stops' => 'Test marker',
    'days' => 1,
    'nights' => 0,
    'price' => '1.00',
    'group_size' => 1,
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

$runtimeDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'teyvat-travels-tests-' . bin2hex(random_bytes(6));
if (!mkdir($runtimeDir, 0700, true) && !is_dir($runtimeDir)) {
    throw new RuntimeException('Could not create a private test-cookie directory.');
}
$cookieJars = [];
$cases = [];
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

function dbOne(string $sql, array $params = []): ?array
{
    $statement = $GLOBALS['testDb']->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();
    return is_array($row) ? $row : null;
}

function dbValue(string $sql, array $params = [])
{
    $statement = $GLOBALS['testDb']->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

function cookieJar(): string
{
    $path = tempnam($GLOBALS['testRuntimeDir'], 'cookie-');
    if ($path === false) {
        throw new RuntimeException('Could not create a test cookie jar.');
    }
    $GLOBALS['testCookieJars'][] = $path;
    return $path;
}

function requestHttp(?array $actor, string $method, string $path, ?array $body = null, bool $sendToken = true): array
{
    $headers = ['Accept: application/json'];
    $options = [
        CURLOPT_URL => $GLOBALS['testBaseUrl'] . '/' . ltrim($path, '/'),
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
    if ($actor !== null) {
        $options[CURLOPT_COOKIEFILE] = $actor['jar'];
        $options[CURLOPT_COOKIEJAR] = $actor['jar'];
        if ($sendToken && !empty($actor['csrf'])) {
            $options[CURLOPT_HTTPHEADER][] = 'X-CSRF-Token: ' . $actor['csrf'];
        }
    }
    if ($body !== null) {
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } elseif (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = '{}';
    }
    $curl = curl_init();
    curl_setopt_array($curl, $options);
    $bodyText = curl_exec($curl);
    if ($bodyText === false) {
        $error = curl_error($curl);
        curl_close($curl);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $json = json_decode((string) $bodyText, true);
    return [
        'status' => $status,
        'body' => (string) $bodyText,
        'json' => is_array($json) ? $json : null,
        'headers' => $responseHeaders,
    ];
}

function responseData(array $response)
{
    return $response['json']['data'] ?? null;
}

function assertJsonApiResponse(array $response, string $context): void
{
    assertTest($response['status'] < 500, $context . ' returned HTTP ' . $response['status'] . '.');
    assertTest(is_array($response['json']), $context . ' did not return valid JSON.');
}

function csrfToken(array $response): string
{
    $token = responseData($response)['csrf_token'] ?? null;
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('The API did not issue a CSRF token.');
    }
    return $token;
}

function anonymousActor(): array
{
    $actor = ['jar' => cookieJar(), 'csrf' => ''];
    $initial = requestHttp($actor, 'GET', 'api/auth/me.php');
    $actor['csrf'] = csrfToken($initial);
    return $actor;
}

function loginActor(string $endpoint, array $body): array
{
    $actor = anonymousActor();
    $login = requestHttp($actor, 'POST', $endpoint, $body);
    assertTest($login['status'] === 200, 'Sign-in failed: ' . (string) ($login['json']['error'] ?? $login['status']));
    $actor['csrf'] = csrfToken($login);
    return $actor;
}

function registerActor(string $email, string $name = 'Test Customer'): array
{
    $password = randomTestPassword();
    $actor = anonymousActor();
    $response = requestHttp($actor, 'POST', 'api/auth/register.php', [
        'full_name' => $name,
        'email' => $email,
        'contact_number' => '+15557654321',
        'password' => $password,
        'password_confirm' => $password,
    ]);
    assertTest($response['status'] === 201, 'Customer registration failed.');
    $actor['csrf'] = csrfToken($response);
    return $actor;
}

function futureDate(int $days): string
{
    return (new DateTimeImmutable('today'))->modify('+' . $days . ' days')->format('Y-m-d');
}

function packageId(string $code = 'MOND-01'): int
{
    return (int) dbValue('SELECT package_id FROM tour_packages WHERE package_code = :code', ['code' => $code]);
}

function makeDeparture(array $admin, int $package, int $slots, ?int $days = null): int
{
    $offset = $days ?? random_int(40, 260);
    $date = futureDate($offset);
    while ((int) dbValue(
        'SELECT COUNT(*) FROM departures WHERE package_id = :package_id AND departure_date = :departure_date',
        ['package_id' => $package, 'departure_date' => $date]
    ) > 0) {
        $date = futureDate(++$offset);
    }
    $response = requestHttp($admin, 'POST', 'api/departures.php', [
        'package_id' => $package,
        'departure_date' => $date,
        'total_slots' => $slots,
        'status' => 'Open',
    ]);
    assertTest($response['status'] === 201, 'Could not create a test departure: ' . (string) ($response['json']['error'] ?? ''));
    return (int) responseData($response)['departure_id'];
}

function passenger(int $number = 1): array
{
    return [
        'full_name' => 'Test Passenger ' . $number,
        'age' => 30,
        'contact_number' => '+15551234567',
        'notes' => '',
    ];
}

function createBooking(array $customer, int $package, int $departure, int $guests = 1, array $extra = []): array
{
    $passengers = [];
    for ($index = 1; $index <= $guests; $index++) {
        $passengers[] = passenger($index);
    }
    return requestHttp($customer, 'POST', 'api/bookings.php?action=create', array_merge([
        'package_id' => $package,
        'departure_id' => $departure,
        'num_guests' => $guests,
        'passengers' => $passengers,
    ], $extra));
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
    printf("%02d | %-43s | %s | %s\n", $case['number'], $case['name'],
        $case['passed'] ? 'PASS' : 'FAIL', preg_replace('/\s+/', ' ', $case['reason']));
}

try {
    $markerResponse = requestHttp(null, 'GET', 'api/packages.php');
    assertTest($markerResponse['status'] === 200 && strpos($markerResponse['body'], $marker) !== false,
        'Apache did not return the test-only marker; no HTTP write tests were sent.');
    echo "Test DB isolated: Apache returned the test-only marker before HTTP writes.\n";
    $admin = loginActor('api/auth/admin-login.php', [
        'username' => TT_TEST_ADMIN_USERNAME,
        'password' => TT_TEST_ADMIN_PASSWORD,
    ]);
    $customer = loginActor('api/auth/login.php', [
        'email' => TT_TEST_CUSTOMER_EMAIL,
        'password' => TT_TEST_CUSTOMER_PASSWORD,
    ]);

    recordCase($cases, 1, 'ERD tables and column names', static function (): string {
        $tables = $GLOBALS['testDb']->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $expected = ['users_admins', 'customers', 'tour_packages', 'departures',
            'bookings_reservations', 'passengers', 'invoices', 'invoice_items',
            'clients_inquiries', 'login_attempts'];
        assertTest(count(array_diff($expected, $tables)) === 0, 'An ERD table or login_attempts is missing.');
        assertTest(count(array_diff($tables, $expected)) === 0, 'The schema contains an unsupported table.');
        return 'All nine ERD tables and the one permitted login_attempts table exist.';
    });

    recordCase($cases, 2, 'Seven canonical seeded packages', static function (): string {
        $rows = $GLOBALS['testDb']->query('SELECT package_code FROM tour_packages WHERE package_code <> \'MOND-98\'')->fetchAll(PDO::FETCH_COLUMN);
        sort($rows);
        $expected = ['FONT-05', 'INAZ-03', 'LIYU-02', 'MOND-01', 'NATL-06', 'SNEZ-07', 'SUME-04'];
        assertTest($rows === $expected, 'The seven canonical package codes do not match.');
        return 'All seven required package codes are seeded.';
    });

    recordCase($cases, 3, 'Admin sign-in uses username', static function () use ($admin): string {
        $me = requestHttp($admin, 'GET', 'api/auth/me.php');
        assertTest(($me['json']['data']['actor'] ?? '') === 'admin', 'The admin session was not recognized.');
        assertTest(($me['json']['data']['user']['role'] ?? '') === 'Director', 'The admin role did not persist.');
        return 'Username sign-in established the isolated Director session.';
    });

    recordCase($cases, 4, 'Customer sign-in uses email', static function () use ($customer): string {
        $me = requestHttp($customer, 'GET', 'api/auth/me.php');
        assertTest(($me['json']['data']['actor'] ?? '') === 'customer', 'The customer session was not recognized.');
        assertTest(($me['json']['data']['user']['contact_number'] ?? '') === '+15551234567', 'Customer contact number was not returned.');
        return 'Email sign-in established the separate customer session.';
    });

    recordCase($cases, 5, 'Customer registration requires contact number', static function (): string {
        $actor = anonymousActor();
        $response = requestHttp($actor, 'POST', 'api/auth/register.php', [
            'full_name' => 'Missing Contact',
            'email' => 'missing-' . bin2hex(random_bytes(3)) . '@example.test',
            'password' => 'ValidPass123',
            'password_confirm' => 'ValidPass123',
        ]);
        assertTest($response['status'] === 422, 'Registration accepted a missing contact number.');
        return 'Missing required contact number receives a clear 422 validation response.';
    });

    recordCase($cases, 6, 'Admin and customer endpoints stay isolated', static function () use ($admin, $customer): string {
        assertTest(requestHttp($customer, 'GET', 'api/dashboard.php')['status'] === 403, 'Customer accessed admin data.');
        $adminProfileStatus = requestHttp($admin, 'GET', 'api/customer.php?action=profile')['status'];
        assertTest(in_array($adminProfileStatus, [401, 403], true), 'Admin unexpectedly accessed the customer profile with status ' . $adminProfileStatus . '.');
        return 'Each role is denied access to the other portal.';
    });

    recordCase($cases, 23, 'Director login by username and email', static function (): string {
        $byUsername = loginActor('api/auth/admin-login.php', [
            'username' => TT_TEST_ADMIN_USERNAME,
            'password' => TT_TEST_ADMIN_PASSWORD,
        ]);
        assertTest(($byUsername['csrf'] ?? '') !== '', 'Username login did not establish a session.');
        $byEmail = loginActor('api/auth/admin-login.php', [
            'username' => TT_TEST_ADMIN_EMAIL,
            'password' => TT_TEST_ADMIN_PASSWORD,
        ]);
        $me = requestHttp($byEmail, 'GET', 'api/auth/me.php');
        assertTest(($me['json']['data']['actor'] ?? '') === 'admin', 'Email login did not establish an admin session.');
        return 'Director login accepts both the username and email of a users_admins row.';
    });

    recordCase($cases, 24, 'Wrong credentials and throttling are generic', static function (): string {
        $unknownCustomer = anonymousActor();
        $unknown = requestHttp($unknownCustomer, 'POST', 'api/auth/login.php', [
            'email' => 'missing-' . bin2hex(random_bytes(4)) . '@example.test',
            'password' => 'WrongPassword123',
        ]);
        $wrongCustomer = anonymousActor();
        $wrong = requestHttp($wrongCustomer, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_CUSTOMER_EMAIL,
            'password' => 'WrongPassword123',
        ]);
        assertTest($unknown['status'] === 401 && $wrong['status'] === 401, 'Customer wrong credentials did not return 401.');
        assertTest(($unknown['json']['error'] ?? '') === ($wrong['json']['error'] ?? ''),
            'Unknown and known customer accounts returned different errors.');

        $unknownDirector = anonymousActor();
        $unknownAdmin = requestHttp($unknownDirector, 'POST', 'api/auth/admin-login.php', [
            'username' => 'missing-director',
            'password' => 'WrongPassword123',
        ]);
        $wrongDirector = anonymousActor();
        $wrongAdmin = requestHttp($wrongDirector, 'POST', 'api/auth/admin-login.php', [
            'username' => TT_TEST_ADMIN_USERNAME,
            'password' => 'WrongPassword123',
        ]);
        assertTest(($unknownAdmin['json']['error'] ?? '') === 'Wrong username or password' &&
            ($wrongAdmin['json']['error'] ?? '') === 'Wrong username or password',
            'Unknown and wrong director credentials do not use the required generic message.');

        $GLOBALS['testDb']->exec('DELETE FROM login_attempts');
        for ($index = 0; $index < 5; $index++) {
            $actor = anonymousActor();
            requestHttp($actor, 'POST', 'api/auth/admin-login.php', [
                'username' => 'not-a-director',
                'password' => 'WrongPassword123',
            ]);
        }
        $throttled = anonymousActor();
        $throttledResponse = requestHttp($throttled, 'POST', 'api/auth/admin-login.php', [
            'username' => TT_TEST_ADMIN_USERNAME,
            'password' => TT_TEST_ADMIN_PASSWORD,
        ]);
        assertTest($throttledResponse['status'] === 429, 'Director throttling did not return 429.');

        $GLOBALS['testDb']->exec('DELETE FROM login_attempts');
        for ($index = 0; $index < 5; $index++) {
            $actor = anonymousActor();
            requestHttp($actor, 'POST', 'api/auth/login.php', [
                'email' => 'throttle-' . $index . '@example.test',
                'password' => 'WrongPassword123',
            ]);
        }
        $customerThrottle = anonymousActor();
        $customerThrottleResponse = requestHttp($customerThrottle, 'POST', 'api/auth/login.php', [
            'email' => TT_TEST_CUSTOMER_EMAIL,
            'password' => TT_TEST_CUSTOMER_PASSWORD,
        ]);
        assertTest($customerThrottleResponse['status'] === 429, 'Customer throttling did not return 429.');
        $GLOBALS['testDb']->exec('DELETE FROM login_attempts');
        return 'Both unknown/wrong credential pairs are generic and both forms throttle after failures.';
    });

    recordCase($cases, 25, 'Director demo seed and cross-role HTML guard', static function () use ($customer): string {
        $director = dbOne(
            'SELECT username, email, role, password_hash FROM users_admins WHERE username = :username',
            ['username' => 'director']
        );
        assertTest(is_array($director), 'The demo director row is missing.');
        assertTest($director['email'] === 'skillissueincteyvat@gmail.com' && $director['role'] === 'Director',
            'The demo director identity or role is wrong.');
        assertTest($director['password_hash'] === '$2y$10$cbRP3qVk0rwZwIdoXYBgUOpHIp0A5YYtDsTPr1DAPzL.fl8AuNOU2',
            'The demo director hash was not used exactly.');
        $demoCustomer = dbOne(
            'SELECT email, password_hash FROM customers WHERE email = :email',
            ['email' => 'customer@teyvat.test']
        );
        assertTest(is_array($demoCustomer), 'The demo customer row is missing.');
        assertTest((string) $demoCustomer['password_hash'] === '$2y$10$v.xtPLedsUA/4Re3YBq0reBJ0W2YducdpEoZz3lPM/baohrKcEoxi',
            'The demo customer hash was not used exactly.');

        $html = requestHttp($customer, 'GET', 'html/admin-html/admin-dashboard.php');
        assertTest($html['status'] === 403, 'A customer session opened a director HTML page.');
        return 'Demo accounts are seeded safely; customer sessions receive 403 on director HTML.';
    });

    recordCase($cases, 26, 'Sign-in redirect and tab behavior', static function (): string {
        $customerHtml = file_get_contents($GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'html' . DIRECTORY_SEPARATOR . 'customer-signin.html');
        $directorHtml = file_get_contents($GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'html' . DIRECTORY_SEPARATOR . 'signin.html');
        $customerJs = file_get_contents($GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'customer-auth.js');
        $directorJs = file_get_contents($GLOBALS['testAppRoot'] . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'signin.js');
        assertTest(is_string($customerHtml) && is_string($directorHtml) &&
            is_string($customerJs) && is_string($directorJs), 'Sign-in source could not be read.');
        assertTest(strpos($customerJs, 'replaceState') !== false &&
            strpos($customerJs, 'aria-selected') !== false,
            'Customer tabs do not update the URL and aria-selected state.');
        assertTest(strpos($customerJs, 'data.actor === "customer"') !== false &&
            strpos($directorJs, 'data.actor === "admin"') !== false,
            'Already-signed-in redirect logic is missing.');
        assertTest(strpos($directorHtml, 'Keep me signed in') === false &&
            strpos($customerHtml, 'Keep me signed in') === false,
            'A remember-me checkbox remains on a sign-in page.');
        return 'Both sign-in pages redirect existing sessions and customer tab state follows ?tab.';
    });

    recordCase($cases, 7, 'CSRF protects every write route', static function () use ($admin, $customer): string {
        $writes = [
            [$admin, 'POST', 'api/auth/admin-login.php', []],
            [$customer, 'POST', 'api/auth/login.php', []],
            [$customer, 'POST', 'api/auth/register.php', []],
            [$customer, 'POST', 'api/auth/logout.php', []],
            [$customer, 'POST', 'api/bookings.php?action=create', []],
            [$admin, 'POST', 'api/bookings.php?action=status', []],
            [$admin, 'POST', 'api/bookings.php?action=payment', []],
            [$admin, 'PUT', 'api/bookings.php?action=passenger', []],
            [$admin, 'DELETE', 'api/bookings.php?action=passenger', []],
            [$admin, 'POST', 'api/packages.php', []],
            [$admin, 'POST', 'api/packages.php?action=status', []],
            [$admin, 'PUT', 'api/packages.php?id=1', []],
            [$admin, 'DELETE', 'api/packages.php?id=1', null],
            [$admin, 'POST', 'api/departures.php', []],
            [$admin, 'PUT', 'api/departures.php?id=1', []],
            [$admin, 'DELETE', 'api/departures.php?id=1', null],
            [$admin, 'POST', 'api/inquiries.php?action=update', []],
            [$anonymous = anonymousActor(), 'POST', 'api/inquiries.php', []],
            [$customer, 'POST', 'api/customer.php?action=cancel-booking', []],
            [$customer, 'PUT', 'api/customer.php?action=passengers', []],
            [$customer, 'PUT', 'api/customer.php?action=profile', []],
            [$customer, 'PUT', 'api/customer.php?action=password', []],
            [$customer, 'POST', 'api/customer.php?action=inquiries', []],
        ];
        foreach ($writes as [$actor, $method, $path, $body]) {
            $response = requestHttp($actor, $method, $path, $body, false);
            assertTest($response['status'] === 403, $method . ' ' . $path . ' missing-CSRF status was ' . $response['status'] . ' instead of 403.');
        }
        return count($writes) . ' admin, customer, authentication and inquiry writes rejected missing CSRF tokens.';
    });

    recordCase($cases, 8, 'Nation presentation map is shared by APIs', static function (): string {
        $map = requestHttp(null, 'GET', 'api/nations.php');
        $packages = requestHttp(null, 'GET', 'api/packages.php');
        assertTest($map['status'] === 200 && count(responseData($map)) === 7, 'Nation map did not contain seven nations.');
        $package = responseData($packages)[0] ?? [];
        assertTest(isset($package['image'], $package['accent'], $package['nation_link']), 'Package response omitted shared nation presentation.');
        return 'Seven nation presentation entries are returned and package views use their mapped fields.';
    });

    recordCase($cases, 9, 'Package CRUD and creator foreign key', static function () use ($admin): string {
        $created = requestHttp($admin, 'POST', 'api/packages.php', [
            'package_code' => 'MOND-91', 'nation' => 'Mondstadt', 'package_name' => 'Test CRUD',
            'description' => 'CRUD test package.', 'featured_stops' => ['Cider Lake'],
            'duration_days' => 2, 'duration_nights' => 1, 'base_price' => '321.50',
            'max_group_size' => 5,
        ]);
        assertTest($created['status'] === 201, 'Package create failed.');
        $id = (int) responseData($created)['package_id'];
        assertTest((int) dbValue('SELECT created_by FROM tour_packages WHERE package_id = :id', ['id' => $id]) === 1,
            'Package creator was not the signed-in admin.');
        $duplicate = requestHttp($admin, 'POST', 'api/packages.php', [
            'package_code' => 'MOND-91', 'nation' => 'Mondstadt', 'package_name' => 'Duplicate',
            'description' => 'Duplicate.', 'featured_stops' => ['Cider Lake'],
            'duration_days' => 2, 'duration_nights' => 1, 'base_price' => '10.00', 'max_group_size' => 5,
        ]);
        assertTest($duplicate['status'] === 409, 'Duplicate package code was accepted.');
        $delete = requestHttp($admin, 'DELETE', 'api/packages.php?id=' . $id);
        assertTest($delete['status'] === 200, 'Unreferenced package could not be deleted.');
        return 'Package creation records created_by; duplicate code is refused and an unreferenced package can be deleted.';
    });

    recordCase($cases, 10, 'Departure status and slot floor', static function () use ($admin): string {
        $id = makeDeparture($admin, packageId(), 4);
        $edit = requestHttp($admin, 'PUT', 'api/departures.php?id=' . $id, [
            'total_slots' => 3, 'status' => 'Closed',
        ]);
        assertTest($edit['status'] === 200 && responseData($edit)['status'] === 'Closed', 'Departure status edit failed.');
        $invalid = requestHttp($admin, 'PUT', 'api/departures.php?id=' . $id, [
            'total_slots' => 0, 'status' => 'Open',
        ]);
        assertTest($invalid['status'] === 422, 'Invalid departure slot count was accepted.');
        return 'Departure CRUD uses total_slots and the Open/Full/Closed status values.';
    });

    recordCase($cases, 11, 'Guest bookings are rejected', static function (): string {
        $actor = anonymousActor();
        $departure = makeDeparture(loginActor('api/auth/admin-login.php', [
            'username' => TT_TEST_ADMIN_USERNAME, 'password' => TT_TEST_ADMIN_PASSWORD,
        ]), packageId(), 2);
        $response = requestHttp($actor, 'POST', 'api/bookings.php?action=create', [
            'departure_id' => $departure, 'num_guests' => 1, 'passengers' => [passenger()],
        ]);
        assertTest($response['status'] === 401, 'An unauthenticated guest booking was accepted.');
        return 'Booking creation requires a customer session; guest booking is no longer supported.';
    });

    recordCase($cases, 12, 'Booking invoice and passengers are atomic', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 4, 45);
        $response = createBooking($customer, $package, $departure, 2);
        assertTest($response['status'] === 201, 'Valid customer booking failed.');
        $data = responseData($response);
        $invoice = dbOne(
            'SELECT i.*, b.booking_status FROM invoices i JOIN bookings_reservations b
             ON b.booking_id = i.booking_id WHERE i.reference_no = :reference',
            ['reference' => $data['reference_no']]
        );
        assertTest(is_array($invoice) && $invoice['booking_status'] === 'Pending', 'Booking/invoice transaction was incomplete.');
        assertTest((float) $invoice['total_amount'] === 25000.0 && (float) $invoice['amount_paid'] === 0.0,
            'Invoice total was not calculated from the package price.');
        assertTest((int) dbValue('SELECT COUNT(*) FROM invoice_items WHERE invoice_id = :id', ['id' => $invoice['invoice_id']]) === 1,
            'The booking fare invoice item was not created.');
        assertTest((int) dbValue('SELECT COUNT(*) FROM passengers WHERE booking_id = :id', ['id' => $invoice['booking_id']]) === 2,
            'One passenger per guest was not created.');
        $expectedDue = (new DateTimeImmutable('today'))->modify('+3 days')->format('Y-m-d');
        assertTest($invoice['due_date'] === $expectedDue, 'Due date did not apply the 3-day rule for a distant departure.');
        $nearDeparture = makeDeparture($admin, $package, 2, 10);
        $nearBooking = createBooking($customer, $package, $nearDeparture, 1);
        $nearInvoice = dbOne('SELECT due_date FROM invoices WHERE booking_id = :id',
            ['id' => responseData($nearBooking)['booking_id']]);
        $earlyDue = (new DateTimeImmutable(futureDate(10)))->modify('-14 days')->format('Y-m-d');
        assertTest($nearInvoice['due_date'] === $earlyDue, 'Due date did not use 14 days before a near departure.');
        return 'One transaction creates booking/invoice/items/passengers; the server applies the sooner of both due-date rules.';
    });

    recordCase($cases, 13, 'Client totals and status cannot be trusted', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 3);
        $response = createBooking($customer, $package, $departure, 1, [
            'total_amount' => '0.01', 'amount_paid' => '999999.99', 'booking_status' => 'Confirmed',
        ]);
        assertTest($response['status'] === 201, 'Tampered client fields should not prevent a valid booking.');
        $row = dbOne('SELECT i.total_amount, i.amount_paid, b.booking_status
            FROM invoices i JOIN bookings_reservations b ON b.booking_id = i.booking_id
            WHERE i.booking_id = :id', ['id' => responseData($response)['booking_id']]);
        assertTest((float) $row['total_amount'] === 12500.0 && (float) $row['amount_paid'] === 0.0 &&
            $row['booking_status'] === 'Pending', 'Client-supplied amount/status changed server data.');
        return 'Invoice amount, paid amount and booking status are calculated/assigned by the server.';
    });

    recordCase($cases, 14, 'Locked capacity and released slots', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 1);
        $first = createBooking($customer, $package, $departure, 1);
        assertTest($first['status'] === 201, 'First slot booking failed.');
        $full = createBooking($customer, $package, $departure, 1);
        assertTest($full['status'] === 409, 'Pending booking did not hold the final slot; status was ' . $full['status'] .
            ', error ' . (string) ($full['json']['error'] ?? '') . '.');
        $reject = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference_no' => responseData($first)['reference_no'], 'status' => 'Rejected',
        ]);
        assertTest($reject['status'] === 200, 'Admin could not reject a booking.');
        $available = createBooking($customer, $package, $departure, 1);
        assertTest($available['status'] === 201, 'Rejected booking continued to hold capacity.');

        $raceDeparture = makeDeparture($admin, $package, 1);
        $actors = [];
        for ($index = 0; $index < 5; $index++) {
            $actors[] = registerActor('race-' . $index . '-' . bin2hex(random_bytes(3)) . '@example.test');
        }
        $multi = curl_multi_init();
        $handles = [];
        foreach ($actors as $actor) {
            $handle = curl_init();
            curl_setopt_array($handle, [
                CURLOPT_URL => $GLOBALS['testBaseUrl'] . '/api/bookings.php?action=create',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'X-CSRF-Token: ' . $actor['csrf'],
                ],
                CURLOPT_POSTFIELDS => json_encode([
                    'package_id' => $package,
                    'departure_id' => $raceDeparture,
                    'num_guests' => 1,
                    'passengers' => [passenger()],
                ], JSON_THROW_ON_ERROR),
                CURLOPT_COOKIEFILE => $actor['jar'],
                CURLOPT_COOKIEJAR => $actor['jar'],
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
        assertTest(count(array_filter($statuses, static function (int $status): bool {
            return $status === 201;
        })) === 1, 'Concurrent booking attempts did not produce exactly one winner.');
        assertTest((int) dbValue(
            'SELECT COALESCE(SUM(num_guests), 0) FROM bookings_reservations
             WHERE departure_id = :id AND booking_status IN (\'Pending\', \'Confirmed\')',
            ['id' => $raceDeparture]
        ) === 1, 'Concurrent requests overbooked the final slot.');
        return 'Pending holds capacity, rejection frees slots, and five concurrent sessions cannot overbook the last seat.';
    });

    recordCase($cases, 15, 'Admin status review metadata', static function () use ($admin, $customer): string {
        $departure = makeDeparture($admin, packageId(), 2);
        $booking = createBooking($customer, packageId(), $departure, 1);
        $response = requestHttp($admin, 'POST', 'api/bookings.php?action=status', [
            'reference_no' => responseData($booking)['reference_no'], 'status' => 'Confirmed',
        ]);
        assertTest($response['status'] === 200, 'Admin status update failed.');
        $row = dbOne('SELECT reviewed_by, reviewed_at FROM bookings_reservations WHERE booking_id = :id',
            ['id' => responseData($booking)['booking_id']]);
        assertTest((int) $row['reviewed_by'] === 1 && $row['reviewed_at'] !== null, 'Review metadata did not persist.');
        return 'Admin status updates write reviewed_by and reviewed_at.';
    });

    recordCase($cases, 16, 'Payment limits and derived status', static function () use ($admin, $customer): string {
        $departure = makeDeparture($admin, packageId(), 2);
        $booking = createBooking($customer, packageId(), $departure, 1);
        $reference = responseData($booking)['reference_no'];
        $partial = requestHttp($admin, 'POST', 'api/bookings.php?action=payment', [
            'reference_no' => $reference, 'amount_paid' => '100.00',
        ]);
        assertTest($partial['status'] === 200 && responseData($partial)['payment_status'] === 'Partially Paid',
            'Partial payment status was not derived.');
        $tooMuch = requestHttp($admin, 'POST', 'api/bookings.php?action=payment', [
            'reference_no' => $reference, 'amount_paid' => '12500.01',
        ]);
        assertTest($tooMuch['status'] === 422, 'Overpayment was accepted.');
        return 'Partial payment status is calculated and payments above total_amount are rejected.';
    });

    recordCase($cases, 17, 'Customer ownership and Pending cancellation', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 3);
        $own = createBooking($customer, $package, $departure, 1);
        $other = registerActor('idor-' . bin2hex(random_bytes(4)) . '@example.test');
        $foreign = createBooking($other, $package, $departure, 1);
        $read = requestHttp($customer, 'GET', 'api/customer.php?action=bookings&id=' .
            responseData($foreign)['booking_id']);
        assertTest($read['status'] === 404, 'Foreign booking ID did not return 404.');
        $cancel = requestHttp($customer, 'POST', 'api/customer.php?action=cancel-booking', [
            'booking_id' => responseData($own)['booking_id'],
        ]);
        assertTest($cancel['status'] === 200, 'Customer could not cancel own Pending booking.');
        return 'Foreign booking IDs return 404 and the owner can cancel a Pending booking.';
    });

    recordCase($cases, 18, 'Passenger count validation and editing', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 3);
        $booking = createBooking($customer, $package, $departure, 2);
        $id = responseData($booking)['booking_id'];
        $invalid = requestHttp($customer, 'PUT', 'api/customer.php?action=passengers', [
            'booking_id' => $id, 'passengers' => [passenger()],
        ]);
        assertTest($invalid['status'] === 422, 'Passenger list count could differ from num_guests.');
        $valid = requestHttp($customer, 'PUT', 'api/customer.php?action=passengers', [
            'booking_id' => $id, 'passengers' => [passenger(1), passenger(2)],
        ]);
        assertTest($valid['status'] === 200, 'Valid passenger replacement failed.');
        return 'Passenger edit requires exactly num_guests rows and accepts a valid replacement.';
    });

    recordCase($cases, 19, 'Guest inquiry and admin status update', static function () use ($admin): string {
        $guest = anonymousActor();
        $created = requestHttp($guest, 'POST', 'api/inquiries.php', [
            'full_name' => 'Guest Inquiry', 'email' => 'guest-' . bin2hex(random_bytes(3)) . '@example.test',
            'contact_number' => '+15551234567', 'message' => 'A guest question.',
        ]);
        assertTest($created['status'] === 201, 'Guest inquiry creation failed.');
        $id = (int) responseData($created)['client_id'];
        assertTest(dbValue('SELECT customer_id FROM clients_inquiries WHERE client_id = :id', ['id' => $id]) === null,
            'Guest inquiry was linked to a customer.');
        $updated = requestHttp($admin, 'POST', 'api/inquiries.php?action=update', [
            'client_id' => $id, 'inquiry_status' => 'Responded',
        ]);
        assertTest($updated['status'] === 200, 'Admin inquiry status update failed.');
        assertTest(dbValue('SELECT inquiry_status FROM clients_inquiries WHERE client_id = :id', ['id' => $id]) === 'Responded',
            'Inquiry status did not persist.');
        return 'Guest inquiry has a nullable customer link and admin can change only its status.';
    });

    recordCase($cases, 20, 'Customer inquiry and profile fields', static function () use ($admin, $customer): string {
        $inquiry = requestHttp($customer, 'POST', 'api/customer.php?action=inquiries', [
            'package_id' => packageId(), 'message' => 'A linked customer question.',
        ]);
        assertTest($inquiry['status'] === 201, 'Linked customer inquiry creation failed.');
        $profile = requestHttp($customer, 'PUT', 'api/customer.php?action=profile', [
            'full_name' => 'Updated Traveller', 'contact_number' => 'bad',
        ]);
        assertTest($profile['status'] === 422, 'Invalid contact number was accepted.');
        $valid = requestHttp($customer, 'PUT', 'api/customer.php?action=profile', [
            'full_name' => 'Updated Traveller', 'contact_number' => '+15557654321',
        ]);
        assertTest($valid['status'] === 200, 'Valid profile update failed.');
        return 'Customer inquiry links to the account; profile accepts only valid name/contact updates.';
    });

    recordCase($cases, 21, 'Overdue status is computed on read', static function () use ($admin, $customer): string {
        $departure = makeDeparture($admin, packageId(), 2);
        $booking = createBooking($customer, packageId(), $departure, 1);
        $id = (int) responseData($booking)['booking_id'];
        $GLOBALS['testDb']->prepare('UPDATE invoices SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE booking_id = :id')
            ->execute(['id' => $id]);
        $list = requestHttp($customer, 'GET', 'api/customer.php?action=bookings');
        $match = array_values(array_filter(responseData($list), static function (array $row) use ($id): bool {
            return (int) $row['booking_id'] === $id;
        }));
        assertTest(count($match) === 1 && $match[0]['payment_status'] === 'Overdue',
            'Overdue was not reflected dynamically on read.');
        return 'An unpaid invoice past due_date reports Overdue on read without a scheduled job.';
    });

    recordCase($cases, 22, 'Director passenger and invoice management', static function () use ($admin, $customer): string {
        $package = packageId();
        $departure = makeDeparture($admin, $package, 2, 45);
        $created = createBooking($customer, $package, $departure, 2);
        assertTest($created['status'] === 201, 'Booking for director passenger management failed.');
        $bookingId = (int) responseData($created)['booking_id'];
        $invoice = dbOne(
            'SELECT invoice_id, total_amount FROM invoices WHERE booking_id = :booking_id',
            ['booking_id' => $bookingId]
        );
        $passengerQuery = $GLOBALS['testDb']->prepare(
            'SELECT passenger_id FROM passengers WHERE booking_id = :booking_id ORDER BY passenger_id'
        );
        $passengerQuery->execute(['booking_id' => $bookingId]);
        $passengerIds = $passengerQuery->fetchAll(PDO::FETCH_COLUMN);
        assertTest(count($passengerIds) === 2, 'The initial passenger count was incorrect.');

        $details = requestHttp($admin, 'GET', 'api/bookings.php?action=details&booking_id=' . $bookingId);
        $detailData = responseData($details);
        assertTest($details['status'] === 200 && count($detailData['passengers'] ?? []) === 2,
            'Director booking details did not include passengers.');
        assertTest(($detailData['booking']['invoice_no'] ?? '') === responseData($created)['invoice_no'] &&
            count($detailData['items'] ?? []) === 1, 'Invoice reference or line items were missing.');
        assertTest(requestHttp($customer, 'GET', 'api/bookings.php?action=details&booking_id=' . $bookingId)['status'] === 403,
            'A customer accessed the director booking detail route.');

        $updated = requestHttp($admin, 'PUT', 'api/bookings.php?action=passenger', [
            'passenger_id' => (int) $passengerIds[0],
            'full_name' => 'Director Edited Passenger',
            'age' => 31,
            'contact_number' => '+15551234567',
            'notes' => 'Updated by director.',
        ]);
        assertTest($updated['status'] === 200 &&
            dbValue('SELECT full_name FROM passengers WHERE passenger_id = :id', ['id' => (int) $passengerIds[0]]) ===
                'Director Edited Passenger', 'Director passenger edit did not persist.');

        $removed = requestHttp($admin, 'DELETE', 'api/bookings.php?action=passenger', [
            'passenger_id' => (int) $passengerIds[1],
        ]);
        assertTest($removed['status'] === 200, 'Director passenger delete failed.');
        $fare = dbOne(
            'SELECT quantity, unit_price, line_total FROM invoice_items WHERE invoice_id = :invoice_id',
            ['invoice_id' => $invoice['invoice_id']]
        );
        $newTotal = (float) $fare['unit_price'];
        assertTest((int) dbValue('SELECT num_guests FROM bookings_reservations WHERE booking_id = :id', ['id' => $bookingId]) === 1,
            'Booking guest count was not decremented.');
        assertTest((int) $fare['quantity'] === 1 && (float) $fare['line_total'] === $newTotal &&
            (float) dbValue('SELECT total_amount FROM invoices WHERE invoice_id = :id', ['id' => $invoice['invoice_id']]) === $newTotal,
            'Invoice quantity or total was not reduced with the passenger.');
        assertTest(dbValue('SELECT status FROM departures WHERE departure_id = :id', ['id' => $departure]) === 'Open',
            'Released passenger seat did not reopen departure capacity.');
        $lastPassenger = (int) dbValue(
            'SELECT passenger_id FROM passengers WHERE booking_id = :booking_id',
            ['booking_id' => $bookingId]
        );
        assertTest(requestHttp($admin, 'DELETE', 'api/bookings.php?action=passenger', [
            'passenger_id' => $lastPassenger,
        ])['status'] === 409, 'Director removed the last passenger.');

        $paidDeparture = makeDeparture($admin, $package, 2, 45);
        $paidBooking = createBooking($customer, $package, $paidDeparture, 2);
        $paidId = (int) responseData($paidBooking)['booking_id'];
        requestHttp($admin, 'POST', 'api/bookings.php?action=payment', [
            'reference_no' => responseData($paidBooking)['reference_no'], 'amount_paid' => '1.00',
        ]);
        $paidPassenger = (int) dbValue(
            'SELECT passenger_id FROM passengers WHERE booking_id = :booking_id ORDER BY passenger_id LIMIT 1',
            ['booking_id' => $paidId]
        );
        assertTest(requestHttp($admin, 'DELETE', 'api/bookings.php?action=passenger', [
            'passenger_id' => $paidPassenger,
        ])['status'] === 409, 'Director removed a passenger after payment.');
        assertTest((int) dbValue('SELECT COUNT(*) FROM passengers WHERE booking_id = :booking_id', ['booking_id' => $paidId]) === 2,
            'Rejected paid passenger removal changed the passenger list.');
        return 'Director detail shows invoice and passengers; edits persist, and unpaid deletes adjust booking, fare, total and capacity while paid/last-passenger deletes are blocked.';
    });

    recordCase($cases, 27, 'Catalog and booking filter combinations', static function () use ($admin, $customer): string {
        $check = static function (string $endpoint, array $query, string $context, array $actor) use (&$responses): void {
            $path = $endpoint;
            if ($query) {
                $path .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            }
            $response = requestHttp($actor, 'GET', $path);
            assertJsonApiResponse($response, $context);
            $responses++;
        };
        $responses = 0;
        $check('api/packages.php', [], 'Public catalog', anonymousActor());
        $check('api/packages.php', ['admin' => '1'], 'Admin catalog', $admin);

        $bookingFilters = [
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'package_id' => packageId(),
            'date_from' => date('Y-m-d'),
            'date_to' => futureDate(90),
            'search' => ' %_\\\"旅客',
        ];
        $filterKeys = array_keys($bookingFilters);
        for ($mask = 0; $mask < (1 << count($filterKeys)); $mask++) {
            $query = [];
            foreach ($filterKeys as $index => $key) {
                if (($mask & (1 << $index)) !== 0) {
                    $query[$key] = $bookingFilters[$key];
                }
            }
            $check('api/bookings.php', $query, 'Admin bookings filter subset ' . $mask, $admin);
        }

        $bookingStatuses = ['all', 'Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected'];
        $paymentStatuses = ['all', 'Unpaid', 'Partially Paid', 'Paid', 'Overdue'];
        foreach ($bookingStatuses as $status) {
            $check('api/bookings.php', ['status' => $status], 'Booking status ' . $status, $admin);
        }
        foreach ($paymentStatuses as $status) {
            $check('api/bookings.php', ['payment_status' => $status], 'Payment status ' . $status, $admin);
        }
        foreach ($bookingStatuses as $status) {
            foreach ($paymentStatuses as $paymentStatus) {
                $check('api/bookings.php', [
                    'status' => $status,
                    'payment_status' => $paymentStatus,
                ], 'Booking/payment status combination ' . $status . '/' . $paymentStatus, $admin);
            }
        }

        foreach (['', '  ', 'ordinary search', ' %_\\\\\"<>旅客'] as $search) {
            $check('api/bookings.php', ['search' => $search], 'Booking search input', $admin);
        }
        $longSearch = requestHttp($admin, 'GET', 'api/bookings.php?' .
            http_build_query(['search' => str_repeat('x', 101)], '', '&', PHP_QUERY_RFC3986));
        assertJsonApiResponse($longSearch, 'Long booking search');
        assertTest($longSearch['status'] === 422, 'Long booking search did not return 422.');
        $responses++;

        foreach (['', 'all', 'upcoming', 'past', 'cancelled'] as $filter) {
            $check('api/customer.php', ['action' => 'bookings', 'filter' => $filter],
                'Customer booking filter ' . ($filter === '' ? '(empty)' : $filter), $customer);
        }

        foreach (['client', 'travelDate', 'guests', 'total', 'createdAt', 'bookingStatus'] as $sort) {
            foreach (['asc', 'desc'] as $direction) {
                $check('api/bookings.php', [
                    'status' => 'Pending',
                    'payment_status' => 'Unpaid',
                    'package_id' => packageId(),
                    'date_from' => date('Y-m-d'),
                    'date_to' => futureDate(90),
                    'search' => ' %_\\\\\"<>',
                    'page' => 2,
                    'per_page' => 1,
                    'sort' => $sort,
                    'direction' => $direction,
                ], 'Booking sort/paging combination ' . $sort . '/' . $direction, $admin);
            }
        }
        foreach ([['page' => 1], ['page' => 2], ['per_page' => 1], ['per_page' => 100],
                  ['page' => 2, 'per_page' => 1]] as $paging) {
            $check('api/bookings.php', $paging, 'Booking paging', $admin);
        }
        $check('api/bookings.php', [
            'status' => '',
            'payment_status' => '',
            'package_id' => '',
            'date_from' => '',
            'date_to' => '',
            'search' => '',
        ], 'Empty optional booking filters', $admin);
        assertTest($responses >= 100, 'The booking matrix did not exercise the expected filter combinations.');
        return $responses . ' catalog/booking/customer-booking requests returned valid JSON without HTTP 500 across filters, statuses, sorts, search edge cases and paging.';
    });

    recordCase($cases, 28, 'Inquiry departure and dashboard filter combinations', static function () use ($admin): string {
        $responses = 0;
        $check = static function (string $endpoint, array $query, string $context) use ($admin, &$responses): void {
            $path = $endpoint;
            if ($query) {
                $path .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            }
            $response = requestHttp($admin, 'GET', $path);
            assertJsonApiResponse($response, $context);
            $responses++;
        };

        $inquiryStatuses = ['all', 'New', 'Responded', 'Closed'];
        foreach ($inquiryStatuses as $status) {
            $check('api/inquiries.php', ['status' => $status], 'Inquiry status ' . $status);
        }
        foreach (['', '  ', 'question', ' %_\\\\\"<>旅客'] as $search) {
            $check('api/inquiries.php', ['search' => $search], 'Inquiry search input');
        }
        foreach ($inquiryStatuses as $status) {
            $check('api/inquiries.php', ['status' => $status, 'search' => ' %_\\\\\"<>旅客'],
                'Inquiry status/search combination ' . $status);
        }
        $longInquirySearch = requestHttp($admin, 'GET', 'api/inquiries.php?' .
            http_build_query(['search' => str_repeat('x', 101)], '', '&', PHP_QUERY_RFC3986));
        assertJsonApiResponse($longInquirySearch, 'Long inquiry search');
        assertTest($longInquirySearch['status'] === 422, 'Long inquiry search did not return 422.');
        $responses++;

        $departureFilters = [
            'package_id' => packageId(),
            'from' => date('Y-m-d'),
            'to' => futureDate(90),
        ];
        $departureKeys = array_keys($departureFilters);
        for ($mask = 0; $mask < (1 << count($departureKeys)); $mask++) {
            $query = [];
            foreach ($departureKeys as $index => $key) {
                if (($mask & (1 << $index)) !== 0) {
                    $query[$key] = $departureFilters[$key];
                }
            }
            $check('api/departures.php', $query, 'Departure filter subset ' . $mask);
        }
        $check('api/departures.php', ['from' => '', 'to' => ''], 'Empty departure date filters');
        $check('api/departures.php', [
            'action' => 'reservations',
            'package_id' => packageId(),
            'date' => futureDate(90),
        ], 'Departure reservations lookup');

        $dashboardFilters = [
            'from' => date('Y-m-d'),
            'to' => date('Y-m-d'),
        ];
        $dashboardKeys = array_keys($dashboardFilters);
        for ($mask = 0; $mask < (1 << count($dashboardKeys)); $mask++) {
            $query = [];
            foreach ($dashboardKeys as $index => $key) {
                if (($mask & (1 << $index)) !== 0) {
                    $query[$key] = $dashboardFilters[$key];
                }
            }
            $check('api/dashboard.php', $query, 'Dashboard date filter subset ' . $mask);
        }
        $check('api/dashboard.php', ['from' => '', 'to' => ''], 'Empty dashboard date filters');

        $dashboardSummaryResponse = requestHttp($admin, 'GET', 'api/dashboard.php');
        assertJsonApiResponse($dashboardSummaryResponse, 'Dashboard summary fields');
        $dashboardData = responseData($dashboardSummaryResponse);
        $dashboardSummary = is_array($dashboardData) ? ($dashboardData['summary'] ?? null) : null;
        if (!is_array($dashboardSummary)) {
            throw new RuntimeException('Dashboard summary fields were missing.');
        }
        foreach (['newInquiries', 'paidTotal', 'paidBookings', 'awaitingPayment'] as $field) {
            assertTest(
                isset($dashboardSummary[$field]) && is_numeric($dashboardSummary[$field]),
                'Dashboard summary field ' . $field . ' was missing or non-numeric.'
            );
        }
        $expectedNewInquiries = (int) dbValue(
            'SELECT COUNT(*) FROM clients_inquiries WHERE inquiry_status = \'New\''
        );
        $expectedPaidBookings = (int) dbValue(
            'SELECT COUNT(*) FROM invoices WHERE payment_status = \'Paid\''
        );
        $expectedAwaitingPayment = (int) dbValue(
            'SELECT COUNT(*) FROM bookings_reservations b
             JOIN invoices i ON i.booking_id = b.booking_id
             WHERE b.booking_status = \'Confirmed\' AND i.payment_status <> \'Paid\''
        );
        $expectedPaidTotal = (float) dbValue('SELECT COALESCE(SUM(amount_paid), 0) FROM invoices');
        assertTest(
            (int) $dashboardSummary['newInquiries'] === $expectedNewInquiries &&
            (int) $dashboardSummary['paidBookings'] === $expectedPaidBookings &&
            (int) $dashboardSummary['awaitingPayment'] === $expectedAwaitingPayment &&
            abs((float) $dashboardSummary['paidTotal'] - $expectedPaidTotal) < 0.01,
            'Dashboard summary values did not match the test database.'
        );

        foreach ([
            ['api/bookings.php', ['status' => 'invalid']],
            ['api/bookings.php', ['date_from' => 'not-a-date']],
            ['api/bookings.php', ['page' => 0]],
            ['api/bookings.php', ['per_page' => 101]],
            ['api/bookings.php', ['sort' => 'invalid']],
            ['api/inquiries.php', ['status' => 'invalid']],
            ['api/departures.php', ['from' => 'not-a-date']],
            ['api/departures.php', ['package_id' => '']],
            ['api/dashboard.php', ['from' => 'not-a-date']],
            ['api/dashboard.php', ['from' => futureDate(2), 'to' => date('Y-m-d')]],
        ] as $invalid) {
            $check($invalid[0], $invalid[1], 'Invalid filter input');
        }
        assertTest($responses >= 35, 'The inquiry/departure/dashboard matrix did not exercise enough filter cases.');
        return $responses . ' inquiry, departure and dashboard requests returned valid JSON without HTTP 500 across filter subsets, statuses, date ranges, empty and invalid inputs.';
    });

    recordCase($cases, 29, 'Passenger reads and direct-file access guards', static function () use ($admin, $customer): string {
        $bookingId = (int) dbValue(
            'SELECT booking_id FROM bookings_reservations WHERE customer_id = :customer_id ORDER BY booking_id DESC LIMIT 1',
            ['customer_id' => dbValue('SELECT customer_id FROM customers WHERE email = :email', ['email' => TT_TEST_CUSTOMER_EMAIL])]
        );
        assertTest($bookingId > 0, 'No test booking is available for passenger reads.');
        $detail = requestHttp($admin, 'GET', 'api/bookings.php?action=details&booking_id=' . $bookingId);
        assertJsonApiResponse($detail, 'Admin passenger detail');
        $customerBookings = requestHttp($customer, 'GET', 'api/customer.php?action=bookings&filter=all');
        assertJsonApiResponse($customerBookings, 'Customer passenger booking list');

        foreach ([
            '../.git/config',
            'api/config.local.php',
            'database/seed.sql',
            'tests/run-all.php',
            'logs/',
        ] as $path) {
            $response = requestHttp(null, 'GET', $path);
            assertTest(in_array($response['status'], [403, 404], true),
                'Direct access to ' . $path . ' returned HTTP ' . $response['status'] . '.');
        }
        return 'Passenger-bearing responses are valid JSON; .git/config, local config, seed SQL, test runner and logs are denied with 403/404.';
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
    if (is_dir($runtimeDir)) {
        rmdir($runtimeDir);
    }
}

$passed = count(array_filter($cases, static function (array $case): bool {
    return $case['passed'];
}));
$failed = count($cases) - $passed;
printf("\nResult: %d passed, %d failed.\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
