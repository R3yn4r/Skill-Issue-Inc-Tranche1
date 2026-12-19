<?php
require_once __DIR__ . '/../../api/helpers.php';
requireCustomerPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My bookings | Teyvat Travels</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../css/customer.css">
</head>
<body class="cust-page" data-cust-page="bookings">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">Teyvat Travels</a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link" href="overview.php">Overview</a>
        <a class="cust-nav__link is-active" href="bookings.php">My bookings</a>
        <a class="cust-nav__link" href="profile.php">My profile</a>
        <a class="cust-nav__link" href="inquiries.php">My inquiries</a>
      </nav>
    </aside>
    <main class="cust-main">
      <header class="cust-heading"><div><p>Traveller account</p><h1>My bookings</h1></div></header>
      <div class="cust-tabs" role="tablist" aria-label="Booking filters">
        <button class="cust-tab is-active" type="button" data-cust-filter="all">All</button>
        <button class="cust-tab" type="button" data-cust-filter="upcoming">Upcoming</button>
        <button class="cust-tab" type="button" data-cust-filter="past">Past</button>
        <button class="cust-tab" type="button" data-cust-filter="cancelled">Cancelled</button>
      </div>
      <p class="cust-error" id="cust-bookings-message" role="alert"></p>
      <section class="cust-list" id="cust-bookings-list"></section>
      <dialog class="cust-dialog" id="cust-booking-dialog">
        <div id="cust-booking-details"></div>
        <div class="cust-actions" style="margin-top:18px">
          <button class="cust-btn" type="button" id="cust-booking-close">Close</button>
          <button class="cust-btn cust-btn--danger" type="button" id="cust-booking-cancel" hidden>Cancel booking</button>
        </div>
      </dialog>
    </main>
  </div>
  <script src="../../js/customer-account.js" defer></script>
</body>
</html>
