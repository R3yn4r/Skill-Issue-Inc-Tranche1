<?php
require_once __DIR__ . '/../../api/helpers.php';
requireCustomerPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My inquiries | Teyvat Travels</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../css/customer.css">
</head>
<body class="cust-page" data-cust-page="inquiries">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">Teyvat Travels</a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link" href="overview.php">Overview</a>
        <a class="cust-nav__link" href="bookings.php">My bookings</a>
        <a class="cust-nav__link" href="profile.php">My profile</a>
        <a class="cust-nav__link is-active" href="inquiries.php">My inquiries</a>
      </nav>
    </aside>
    <main class="cust-main">
      <header class="cust-heading"><div><p>Traveller account</p><h1>My inquiries</h1></div></header>
      <form class="cust-form" id="cust-inquiry-form">
        <div class="cust-field"><label class="cust-label" for="cust-inquiry-subject">Subject *</label><input class="cust-input" id="cust-inquiry-subject" name="subject" maxlength="160" required></div>
        <div class="cust-field"><label class="cust-label" for="cust-inquiry-reference">Booking reference (optional)</label><input class="cust-input" id="cust-inquiry-reference" name="booking_reference" maxlength="32"></div>
        <div class="cust-field"><label class="cust-label" for="cust-inquiry-message">Message *</label><textarea class="cust-textarea" id="cust-inquiry-message" name="message" maxlength="5000" required></textarea></div>
        <p class="cust-message" id="cust-inquiry-status"></p>
        <button class="cust-btn cust-btn--primary" type="submit">Send inquiry</button>
      </form>
      <h2 style="margin-top:32px">Past inquiries</h2>
      <section class="cust-list" id="cust-inquiries-list" style="margin-top:12px"></section>
    </main>
  </div>
  <script src="../../js/customer-account.js" defer></script>
</body>
</html>
