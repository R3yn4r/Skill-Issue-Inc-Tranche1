<?php
require_once __DIR__ . '/../../api/helpers.php';
requireCustomerPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My profile | Teyvat Travels</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../css/customer.css">
</head>
<body class="cust-page" data-cust-page="profile">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">Teyvat Travels</a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link" href="overview.php">Overview</a>
        <a class="cust-nav__link" href="bookings.php">My bookings</a>
        <a class="cust-nav__link is-active" href="profile.php">My profile</a>
        <a class="cust-nav__link" href="inquiries.php">My inquiries</a>
      </nav>
    </aside>
    <main class="cust-main">
      <header class="cust-heading"><div><p>Traveller account</p><h1>My profile</h1></div></header>
      <form class="cust-form" id="cust-profile-form">
        <div class="cust-field"><label class="cust-label" for="cust-profile-name">Full name *</label><input class="cust-input" id="cust-profile-name" name="full_name" maxlength="120" required></div>
        <div class="cust-field"><label class="cust-label" for="cust-profile-email">Email *</label><input class="cust-input" id="cust-profile-email" name="email" type="email" maxlength="254" required></div>
        <div class="cust-field"><label class="cust-label" for="cust-profile-phone">Phone</label><input class="cust-input" id="cust-profile-phone" name="phone" type="tel" maxlength="24"></div>
        <p class="cust-message" id="cust-profile-message"></p>
        <button class="cust-btn cust-btn--primary" type="submit">Save profile</button>
      </form>
      <section class="cust-card" style="margin-top:24px">
        <h2>Change password</h2>
        <form class="cust-form" id="cust-password-form" style="margin-top:14px">
          <div class="cust-field"><label class="cust-label" for="cust-current-password">Current password *</label><input class="cust-input" id="cust-current-password" name="current_password" type="password" required></div>
          <div class="cust-field"><label class="cust-label" for="cust-new-password">New password *</label><input class="cust-input" id="cust-new-password" name="new_password" type="password" minlength="8" required></div>
          <p class="cust-message" id="cust-password-message"></p>
          <button class="cust-btn" type="submit">Change password</button>
        </form>
      </section>
      <section class="cust-card" style="margin-top:24px">
        <h2>Delete account</h2>
        <p class="cust-card__copy">Your bookings will remain in the system but will no longer be linked to this account.</p>
        <button class="cust-btn cust-btn--danger" id="cust-delete-account" type="button" style="margin-top:14px">Delete account</button>
      </section>
    </main>
  </div>
  <dialog class="cust-dialog" id="cust-delete-dialog">
    <h2>Delete your account?</h2>
    <p>This cannot be undone. Your bookings and inquiry history will remain.</p>
    <div class="cust-actions" style="margin-top:18px">
      <button class="cust-btn" type="button" id="cust-delete-close">Keep account</button>
      <button class="cust-btn cust-btn--danger" type="button" id="cust-delete-confirm">Delete account</button>
    </div>
  </dialog>
  <script src="../../js/customer-account.js" defer></script>
</body>
</html>
