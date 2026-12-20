<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Formats an inquiry row for the admin inbox without unsupported subject/reply fields. */
function inquiryView(array $row): array
{
    return [
        'client_id' => (int) $row['client_id'],
        'id' => (int) $row['client_id'],
        'full_name' => (string) $row['full_name'],
        'client' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'contact_number' => (string) $row['contact_number'],
        'message' => (string) $row['message'],
        'package_id' => $row['package_id'] !== null ? (int) $row['package_id'] : null,
        'package_code' => $row['package_code'] !== null ? (string) $row['package_code'] : '',
        'package_name' => $row['package_name'] !== null ? (string) $row['package_name'] : '',
        'inquiry_status' => (string) $row['inquiry_status'],
        'status' => (string) $row['inquiry_status'],
        'submitted_at' => (string) $row['submitted_at'],
        'createdAt' => (string) $row['submitted_at'],
    ];
}

/* Lists and filters ERD inquiries for the administrator's inbox. */
function listInquiries(PDO $pdo): void
{
    requireRole('admin');
    $where = ['1 = 1'];
    $params = [];
    $status = $_GET['status'] ?? 'all';
    if ($status !== 'all') {
        if (!is_string($status) || !in_array($status, ['New', 'Responded', 'Closed'], true)) {
            jsonResponse(false, null, 'Inquiry status filter is invalid.', 422);
        }
        $where[] = 'i.inquiry_status = :inquiry_status';
        $params['inquiry_status'] = $status;
    }
    $search = $_GET['search'] ?? '';
    if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
        jsonResponse(false, null, 'Search text must be 100 characters or fewer.', 422);
    }
    if (trim($search) !== '') {
        $where[] = 'LOWER(CONCAT_WS(\' \', i.full_name, i.email, i.contact_number,
                     i.message, p.package_code, p.package_name)) LIKE :search';
        $params['search'] = '%' . mb_strtolower(trim($search), 'UTF-8') . '%';
    }
    $statement = $pdo->prepare(
        'SELECT i.client_id, i.full_name, i.email, i.contact_number, i.message,
                i.package_id, i.inquiry_status, i.submitted_at,
                p.package_code, p.package_name
         FROM clients_inquiries i
         LEFT JOIN tour_packages p ON p.package_id = i.package_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY i.submitted_at DESC, i.client_id DESC'
    );
    $statement->execute($params);
    $items = array_map('inquiryView', $statement->fetchAll());
    $countsQuery = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                SUM(CASE WHEN inquiry_status = \'New\' THEN 1 ELSE 0 END) AS new_count,
                SUM(CASE WHEN inquiry_status = \'Responded\' THEN 1 ELSE 0 END) AS responded_count,
                SUM(CASE WHEN inquiry_status = \'Closed\' THEN 1 ELSE 0 END) AS closed_count
         FROM clients_inquiries'
    );
    $countsQuery->execute();
    $counts = $countsQuery->fetch();
    jsonResponse(true, [
        'items' => $items,
        'counts' => [
            'total' => (int) $counts['total'],
            'new' => (int) ($counts['new_count'] ?? 0),
            'responded' => (int) ($counts['responded_count'] ?? 0),
            'closed' => (int) ($counts['closed_count'] ?? 0),
        ],
    ]);
}

/* Creates a guest inquiry or links a signed-in customer inquiry to the optional package. */
function createInquiry(PDO $pdo, array $input): void
{
    startSafeSession();
    $customerId = null;
    if (isset($_SESSION['customer_id']) && ($_SESSION['customer_role'] ?? null) === 'customer') {
        $customerId = (int) $_SESSION['customer_id'];
        $customerQuery = $pdo->prepare(
            'SELECT full_name, email, contact_number FROM customers WHERE customer_id = :customer_id'
        );
        $customerQuery->execute(['customer_id' => $customerId]);
        $customer = $customerQuery->fetch();
        if (!$customer) {
            jsonResponse(false, null, 'Customer account not found.', 404);
        }
        $name = (string) $customer['full_name'];
        $email = (string) $customer['email'];
        $contact = (string) $customer['contact_number'];
    } else {
        $name = requireString($input, 'full_name', 60, 'Full name');
        $email = requireValidEmail($input, 'email', 'Email');
        $contact = requireString($input, 'contact_number', 15, 'Contact number');
        $digits = preg_replace('/\D/', '', $contact);
        if (!preg_match('/^[+()\d\s.-]+$/', $contact) ||
            !is_string($digits) || strlen($digits) < 7 || strlen($digits) > 15) {
            jsonResponse(false, null, 'Contact number must contain 7 to 15 digits.', 422);
        }
    }
    $message = requireString($input, 'message', 5000, 'Message');
    $packageId = null;
    if (isset($input['package_id']) && $input['package_id'] !== '') {
        $packageId = filter_var($input['package_id'], FILTER_VALIDATE_INT);
        if ($packageId === false || $packageId < 1) {
            jsonResponse(false, null, 'Package is invalid.', 422);
        }
        $packageCheck = $pdo->prepare(
            'SELECT package_id FROM tour_packages
             WHERE package_id = :package_id AND status = :status'
        );
        $packageCheck->execute(['package_id' => $packageId, 'status' => 'Active']);
        if (!$packageCheck->fetch()) {
            jsonResponse(false, null, 'Package not found or inactive.', 404);
        }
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
        'full_name' => $name,
        'email' => $email,
        'contact_number' => $contact,
        'message' => $message,
    ]);
    jsonResponse(true, ['client_id' => (int) $pdo->lastInsertId()], null, 201);
}

/* Changes only inquiry_status for an administrator, as the ERD has no reply columns. */
function updateInquiry(PDO $pdo, array $input): void
{
    requireRole('admin');
    $id = filter_var($input['client_id'] ?? ($input['id'] ?? null), FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        jsonResponse(false, null, 'A valid inquiry id is required.', 422);
    }
    $status = $input['inquiry_status'] ?? ($input['status'] ?? null);
    if (!is_string($status) || !in_array($status, ['New', 'Responded', 'Closed'], true)) {
        jsonResponse(false, null, 'Inquiry status is invalid.', 422);
    }
    $statement = $pdo->prepare(
        'UPDATE clients_inquiries SET inquiry_status = :inquiry_status WHERE client_id = :client_id'
    );
    $statement->execute(['inquiry_status' => $status, 'client_id' => $id]);
    if ($statement->rowCount() === 0) {
        $exists = $pdo->prepare('SELECT client_id FROM clients_inquiries WHERE client_id = :client_id');
        $exists->execute(['client_id' => $id]);
        if (!$exists->fetch()) {
            jsonResponse(false, null, 'Inquiry not found.', 404);
        }
    }
    jsonResponse(true, ['client_id' => $id, 'inquiry_status' => $status]);
}

/* Routes guest/customer inquiry submission and admin inbox operations with CSRF on every write. */
function handleInquiriesRequest(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $action = $_GET['action'] ?? '';

    /* Authorize inbox reads and status updates before opening a database connection. */
    if ($method === 'GET' || ($method === 'POST' && $action === 'update')) {
        requireRole('admin');
    }

    $pdo = database();
    if ($method === 'GET') {
        listInquiries($pdo);
        return;
    }
    if ($method === 'POST') {
        requireCsrfToken();
        $input = readJsonInput();
        if ($action === 'update') {
            updateInquiry($pdo, $input);
        } else {
            createInquiry($pdo, $input);
        }
        return;
    }
    header('Allow: GET, POST');
    jsonResponse(false, null, 'Method or action not supported.', 405);
}

try {
    handleInquiriesRequest();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
