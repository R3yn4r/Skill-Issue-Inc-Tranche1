<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Returns the admin overview totals, recent bookings and upcoming departure capacity. */
function adminDashboard(): void
{
    requireRole('admin');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        header('Allow: GET');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }
    $pdo = database();

    $summaryQuery = $pdo->prepare(
        'SELECT
           (SELECT COUNT(*) FROM bookings) AS total_bookings,
           (SELECT COUNT(*) FROM bookings WHERE booking_status = \'Pending\') AS pending_bookings,
           (SELECT COUNT(*) FROM bookings WHERE booking_status = \'Confirmed\') AS confirmed_bookings,
           (SELECT COUNT(*) FROM inquiries WHERE status = \'New\') AS new_inquiries,
           (SELECT COUNT(*) FROM bookings
             WHERE booking_status = \'Confirmed\' AND payment_status = \'Pending\') AS awaiting_payment,
           (SELECT COUNT(*) FROM bookings WHERE payment_status = \'Paid\') AS paid_bookings,
           (SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE payment_status = \'Paid\') AS paid_total'
    );
    $summaryQuery->execute();
    $summary = $summaryQuery->fetch();

    $recentQuery = $pdo->prepare(
        'SELECT b.id, b.reference, b.user_id, b.guest_name AS client, b.email,
                b.booking_status, d.travel_date, p.code AS package_code, p.nation,
                p.name AS package_name, b.created_at
         FROM bookings b
         JOIN departures d ON d.id = b.departure_id
         JOIN packages p ON p.id = b.package_id
         ORDER BY b.created_at DESC, b.id DESC
         LIMIT 5'
    );
    $recentQuery->execute();
    $recent = array_map(static function (array $row): array {
        return [
            'reference' => (string) $row['reference'],
            'client' => (string) $row['client'],
            'email' => (string) $row['email'],
            'customerType' => $row['user_id'] === null ? 'Guest' : 'Registered customer',
            'bookingStatus' => (string) $row['booking_status'],
            'travelDate' => (string) $row['travel_date'],
            'packageCode' => (string) $row['package_code'],
            'nation' => (string) $row['nation'],
            'packageName' => (string) $row['package_name'],
            'createdAt' => (string) $row['created_at'],
        ];
    }, $recentQuery->fetchAll());

    $departuresQuery = $pdo->prepare(
        'SELECT d.id, d.package_id, d.travel_date, d.capacity, p.code AS package_code,
                p.name AS package_name, p.nation,
               COALESCE(SUM(CASE WHEN b.booking_status = \'Confirmed\' THEN b.guests ELSE 0 END), 0) AS confirmed_guests,
               COALESCE(SUM(CASE WHEN b.booking_status IN (\'Pending\', \'Confirmed\')
                                 THEN b.guests ELSE 0 END), 0) AS held_guests
         FROM departures d
         JOIN packages p ON p.id = d.package_id
         LEFT JOIN bookings b ON b.departure_id = d.id
         WHERE d.travel_date >= CURDATE() AND d.is_unavailable = 0
         GROUP BY d.id, d.package_id, d.travel_date, d.capacity, p.code, p.name, p.nation
         ORDER BY d.travel_date ASC
         LIMIT 3'
    );
    $departuresQuery->execute();
    $departures = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'packageId' => (int) $row['package_id'],
            'travelDate' => (string) $row['travel_date'],
            'capacity' => (int) $row['capacity'],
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
            'newInquiries' => (int) $summary['new_inquiries'],
            'awaitingPayment' => (int) $summary['awaiting_payment'],
            'paidBookings' => (int) $summary['paid_bookings'],
            'paidTotal' => (float) $summary['paid_total'],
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
