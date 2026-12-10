<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Returns a database inquiry using the fields consumed by the admin inbox. */
function inquiryView(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'reference' => 'INQ-' . (int) $row['id'],
        'client' => (string) $row['client'],
        'email' => (string) $row['email'],
        'phone' => (string) $row['phone'],
        'message' => (string) $row['message'],
        'bookingReference' => $row['booking_reference'] !== null
            ? (string) $row['booking_reference'] : '',
        'packageId' => $row['package_id'] !== null ? (string) $row['package_id'] : '',
        'packageCode' => $row['package_code'] !== null ? (string) $row['package_code'] : '',
        'packageName' => $row['package_name'] !== null ? (string) $row['package_name'] : '',
        'status' => (string) $row['status'],
        'replyDraft' => $row['admin_reply'] !== null ? (string) $row['admin_reply'] : '',
        'repliedAt' => $row['replied_at'] !== null ? (string) $row['replied_at'] : null,
        'createdAt' => (string) $row['created_at'],
    ];
}

/* Lists and filters inquiries for an authenticated admin inbox. */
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
        $where[] = 'i.status = :status';
        $params['status'] = $status;
    }
    $search = $_GET['search'] ?? '';
    if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
        jsonResponse(false, null, 'Search text must be 100 characters or fewer.', 422);
    }
    if (trim($search) !== '') {
        $where[] = 'LOWER(CONCAT_WS(\' \', i.name, i.email, i.message, i.booking_reference, p.code, p.name)) LIKE :search';
        $params['search'] = '%' . mb_strtolower(trim($search), 'UTF-8') . '%';
    }

    $statement = $pdo->prepare(
        'SELECT i.id, i.name AS client, i.email, COALESCE(u.phone, \'\') AS phone,
                i.message, i.booking_reference, i.status, i.admin_reply, i.replied_at, i.created_at,
                p.id AS package_id, p.code AS package_code, p.name AS package_name
         FROM inquiries i
         LEFT JOIN users u ON u.id = i.user_id
         LEFT JOIN bookings b ON b.reference = i.booking_reference
         LEFT JOIN packages p ON p.id = b.package_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY i.created_at DESC, i.id DESC'
    );
    $statement->execute($params);
    $items = array_map('inquiryView', $statement->fetchAll());

    $countsQuery = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = \'New\' THEN 1 ELSE 0 END) AS new_count,
                SUM(CASE WHEN status = \'Responded\' THEN 1 ELSE 0 END) AS responded_count,
                SUM(CASE WHEN status = \'Closed\' THEN 1 ELSE 0 END) AS closed_count
         FROM inquiries'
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

/* Saves an admin reply or changes the status of an inquiry in the database. */
function updateInquiry(PDO $pdo, array $input): void
{
    requireRole('admin');
    $reference = requireString($input, 'reference', 20, 'Inquiry reference');
    if (!preg_match('/^INQ-([1-9][0-9]*)$/', $reference, $matches)) {
        jsonResponse(false, null, 'Inquiry reference is invalid.', 422);
    }
    $id = filter_var($matches[1], FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        jsonResponse(false, null, 'Inquiry reference is invalid.', 422);
    }

    $status = $input['status'] ?? null;
    if ($status !== null && (!is_string($status) ||
        !in_array($status, ['New', 'Responded', 'Closed'], true))) {
        jsonResponse(false, null, 'Inquiry status is invalid.', 422);
    }
    $reply = $input['admin_reply'] ?? null;
    if ($reply !== null && (!is_string($reply) || mb_strlen($reply, 'UTF-8') > 2000)) {
        jsonResponse(false, null, 'Reply must be 2000 characters or fewer.', 422);
    }
    if ($status === null && $reply === null) {
        jsonResponse(false, null, 'Provide a reply or inquiry status to update.', 422);
    }

    $pdo->beginTransaction();
    try {
        $existing = $pdo->prepare(
            'SELECT status, admin_reply FROM inquiries WHERE id = :id FOR UPDATE'
        );
        $existing->execute(['id' => $id]);
        $current = $existing->fetch();
        if (!$current) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Inquiry not found.', 404);
        }
        $nextStatus = $status ?? (string) $current['status'];
        $nextReply = $reply !== null ? trim($reply) : $current['admin_reply'];
        if ($nextStatus === 'Responded' && (!is_string($nextReply) || trim($nextReply) === '')) {
            $pdo->rollBack();
            jsonResponse(false, null, 'Add a reply before marking the inquiry as responded.', 422);
        }

        $statement = $pdo->prepare(
            'UPDATE inquiries
             SET status = :status,
                 admin_reply = :admin_reply,
                 replied_at = CASE
                   WHEN :responded_status = \'Responded\' THEN COALESCE(replied_at, NOW())
                   WHEN :new_status = \'New\' THEN NULL
                   ELSE replied_at
                 END
             WHERE id = :id'
        );
        $statement->execute([
            'status' => $nextStatus,
            'admin_reply' => $nextReply === null || trim((string) $nextReply) === '' ? null : $nextReply,
            'responded_status' => $nextStatus,
            'new_status' => $nextStatus,
            'id' => $id,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    jsonResponse(true, ['updated' => true, 'reference' => $reference]);
}

/* Routes the admin-only inquiry list and reply operations. */
function handleInquiriesRequest(): void
{
    $pdo = database();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'GET') {
        listInquiries($pdo);
        return;
    }
    requireCsrfToken();
    if ($method === 'POST' && ($_GET['action'] ?? '') === 'update') {
        updateInquiry($pdo, readJsonInput());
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
