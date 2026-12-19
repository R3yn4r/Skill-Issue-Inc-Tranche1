<?php
require_once __DIR__ . '/../../api/helpers.php';
requireCustomerPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Account overview | Teyvat Travels</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../css/customer.css">
</head>
<body class="cust-page" data-cust-page="overview">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">Teyvat Travels</a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link is-active" href="overview.php">Overview</a>
        <a class="cust-nav__link" href="bookings.php">My bookings</a>
        <a class="cust-nav__link" href="profile.php">My profile</a>
        <a class="cust-nav__link" href="inquiries.php">My inquiries</a>
      </nav>
    </aside>
    <main class="cust-main">
      <header class="cust-heading">
        <div><p>Traveller account</p><h1>Welcome, <span id="cust-welcome-name"></span></h1></div>
        <button class="cust-btn" type="button" data-cust-signout>Sign out</button>
      </header>
      <section class="cust-grid" id="cust-overview-stats" aria-label="Booking summary"></section>
      <section class="cust-card" style="margin-top:16px" id="cust-next-trip"></section>
    </main>
  </div>
  <script src="../../js/customer-account.js" defer></script>
</body>
</html>
