<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Tracks a guest or public booking using a reference and matching email. */
function trackBooking(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        jsonResponse(false, null, 'Method not allowed.', 405);
    }
    requireCsrfToken();
    $input = readJsonInput();
    $reference = requireString($input, 'reference', 32, 'Booking reference');
    $email = requireValidEmail($input, 'email', 'Email');

    $pdo = database();
    $statement = $pdo->prepare(
        'SELECT b.reference, b.guests, b.total_price, b.booking_status, b.payment_status,
                b.created_at, d.travel_date, p.code AS package_code, p.name AS package_name,
                p.nation
         FROM bookings b
         JOIN departures d ON d.id = b.departure_id
         JOIN packages p ON p.id = b.package_id
         WHERE b.reference = :reference AND LOWER(b.email) = LOWER(:email)'
    );
    $statement->execute(['reference' => $reference, 'email' => $email]);
    $booking = $statement->fetch();
    if (!$booking) {
        jsonResponse(false, null, 'No booking matches that reference and email.', 404);
    }
    jsonResponse(true, $booking);
}

try {
    trackBooking();
} catch (Throwable $exception) {
    respondToApiFailure($exception);
}
