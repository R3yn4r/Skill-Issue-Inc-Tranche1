<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Returns Director portal KPI cards and current booking/departure summaries from the ERD tables. */
function adminDashboard(): void
{
    requireRole('admin');
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        header('Allow: GET');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }

    $from = $_GET['from'] ?? '';
    $to = $_GET['to'] ?? '';
    $where = ['1 = 1'];
    $params = [];
    $dateFilters = [
        'from' => ['value' => $from, 'sql' => 'b.created_at >= :from'],
        'to' => ['value' => $to, 'sql' => 'b.created_at <= :to'],
    ];
    foreach ($dateFilters as $key => $filter) {
        $value = $filter['value'];
        if ($value !== '') {
            $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) {
                jsonResponse(false, null, 'Dashboard date range is invalid.', 422);
            }
            $where[] = $filter['sql'];
            $params[$key] = $value . ($key === 'to' ? ' 23:59:59' : ' 00:00:00');
        }
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        jsonResponse(false, null, 'Dashboard start date must not be after its end date.', 422);
    }

    $pdo = database();
    $filter = implode(' AND ', $where);
    $summaryQuery = $pdo->prepare(
        'SELECT COUNT(*) AS total_bookings,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Pending\' THEN 1 ELSE 0 END), 0) AS pending_bookings,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' THEN 1 ELSE 0 END), 0) AS confirmed_bookings,
                (SELECT COUNT(*) FROM tour_packages WHERE status = \'Active\') AS active_packages,
                COALESCE(SUM(i.amount_paid), 0) AS total_revenue,
                COALESCE(SUM(CASE WHEN i.payment_status = \'Paid\' THEN 1 ELSE 0 END), 0) AS paid_bookings,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' AND i.payment_status <> \'Paid\'
                                  THEN 1 ELSE 0 END), 0) AS awaiting_payment,
                (SELECT COUNT(*) FROM clients_inquiries WHERE inquiry_status = \'New\') AS new_inquiries
         FROM bookings_reservations b
         JOIN invoices i ON i.booking_id = b.booking_id
         WHERE ' . $filter
    );
    $summaryQuery->execute($params);
    $summary = $summaryQuery->fetch();

    $recentQuery = $pdo->prepare(
        'SELECT b.booking_id, i.reference_no, i.invoice_no,
                c.full_name AS client, c.email, b.booking_status,
                d.departure_date, p.package_code, p.nation, p.package_name, b.created_at
         FROM bookings_reservations b
         JOIN customers c ON c.customer_id = b.customer_id
         JOIN departures d ON d.departure_id = b.departure_id
         JOIN tour_packages p ON p.package_id = d.package_id
         JOIN invoices i ON i.booking_id = b.booking_id
         ORDER BY b.created_at DESC, b.booking_id DESC
         LIMIT 5'
    );
    $recentQuery->execute();
    $recent = array_map(static function (array $row): array {
        return [
            'bookingId' => (int) $row['booking_id'],
            'reference' => (string) $row['reference_no'],
            'invoiceNo' => (string) $row['invoice_no'],
            'client' => (string) $row['client'],
            'email' => (string) $row['email'],
            'bookingStatus' => (string) $row['booking_status'],
            'travelDate' => (string) $row['departure_date'],
            'packageCode' => (string) $row['package_code'],
            'nation' => (string) $row['nation'],
            'packageName' => (string) $row['package_name'],
            'createdAt' => (string) $row['created_at'],
        ];
    }, $recentQuery->fetchAll());

    $departuresQuery = $pdo->prepare(
        'SELECT d.departure_id, d.package_id, d.departure_date, d.total_slots, d.status,
                p.package_code, p.package_name, p.nation,
                COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' THEN b.num_guests ELSE 0 END), 0) AS confirmed_guests,
                COALESCE(SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                                  THEN b.num_guests ELSE 0 END), 0) AS held_guests
         FROM departures d
         JOIN tour_packages p ON p.package_id = d.package_id
         LEFT JOIN bookings_reservations b ON b.departure_id = d.departure_id
         WHERE d.departure_date >= CURDATE() AND d.status <> \'Closed\'
         GROUP BY d.departure_id, d.package_id, d.departure_date, d.total_slots, d.status,
                  p.package_code, p.package_name, p.nation
         ORDER BY d.departure_date ASC
         LIMIT 3'
    );
    $departuresQuery->execute();
    $departures = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['departure_id'],
            'packageId' => (int) $row['package_id'],
            'travelDate' => (string) $row['departure_date'],
            'capacity' => (int) $row['total_slots'],
            'status' => (string) $row['status'],
            'confirmed' => (int) $row['confirmed_guests'],
            'held' => (int) $row['held_guests'],
            'packageCode' => (string) $row['package_code'],
            'packageName' => (string) $row['package_name'],
            'nation' => (string) $row['nation'],
        ];
    }, $departuresQuery->fetchAll());

    jsonResponse(true, [
        'summary' => [
            'totalBookings' => (int) $summary['total_bookings'],
            'pendingBookings' => (int) $summary['pending_bookings'],
            'confirmedBookings' => (int) $summary['confirmed_bookings'],
            'activePackages' => (int) $summary['active_packages'],
            'totalRevenue' => (float) $summary['total_revenue'],
            'newInquiries' => (int) $summary['new_inquiries'],
            'paidTotal' => (float) $summary['total_revenue'],
            'paidBookings' => (int) $summary['paid_bookings'],
            'awaitingPayment' => (int) $summary['awaiting_payment'],
        ],
        'recentBookings' => $recent,
        'upcomingDepartures' => $departures,
    ]);
}

try {
    adminDashboard();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
