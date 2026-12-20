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
  <link rel="stylesheet" href="../../css/customer.css?v=<?= filemtime(__DIR__ . '/../../css/customer.css') ?>">
</head>
<body class="cust-page" data-cust-page="profile">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">
        <span class="cust-brand__title">Teyvat Travels</span>
        <span class="cust-brand__eyebrow">Traveller account</span>
      </a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link" href="overview.php">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><rect x="13.5" y="13.5" width="7" height="7" rx="1"/></svg>
          <span>Overview</span>
        </a>
        <a class="cust-nav__link" href="bookings.php">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17"/></svg>
          <span>My bookings</span>
        </a>
        <a class="cust-nav__link" href="inquiries.php">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16v12H9l-5 3v-15Z"/><path d="M8 10h8M8 14h5"/></svg>
          <span>My inquiries</span>
        </a>
        <a class="cust-nav__link is-active" href="profile.php" aria-current="page">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 20c.7-3.5 3.4-5.5 7.5-5.5s6.8 2 7.5 5.5"/></svg>
          <span>My profile</span>
        </a>
      </nav>
      <div class="cust-sidebar__footer">
        <div class="cust-user">
          <span class="cust-avatar" data-cust-initials aria-hidden="true">TT</span>
          <span class="cust-user__meta"><strong data-cust-name>Traveller</strong><small>Traveller</small></span>
        </div>
        <button class="cust-btn cust-btn--sidebar" type="button" data-cust-signout>Sign out</button>
      </div>
    </aside>
    <main class="cust-main">
      <div class="cust-topbar">
        <p class="cust-breadcrumb"><span>Traveller account</span><span aria-hidden="true">/</span><span>My profile</span></p>
        <div class="cust-topbar__meta">
          <time class="cust-topbar__date" data-cust-date></time>
          <span class="cust-topbar__account" data-cust-topbar-name>Traveller</span>
        </div>
      </div>
      <header class="cust-page-heading">
        <h1>My profile</h1>
        <p>Manage your name and contact details for future trips.</p>
      </header>
      <div class="cust-profile-layout">
        <section class="cust-card cust-profile-card">
          <div class="cust-section-heading"><div><h2>Personal details</h2><p>Review the contact information for your traveller account.</p></div></div>
          <form class="cust-form" id="cust-profile-form">
            <div class="cust-profile-fields">
              <div class="cust-field"><label class="cust-label" for="cust-profile-name">Display name *</label><input class="cust-input" id="cust-profile-name" name="full_name" maxlength="60" required></div>
              <div class="cust-field"><label class="cust-label" for="cust-profile-email">Email address</label><input class="cust-input" id="cust-profile-email" type="email" readonly></div>
              <div class="cust-field cust-profile-fields__wide"><label class="cust-label" for="cust-profile-contact">Contact number *</label><input class="cust-input" id="cust-profile-contact" name="contact_number" type="tel" maxlength="15" required></div>
            </div>
            <div class="cust-form-footer">
              <p>Email and phone are used to keep you updated about your trips.</p>
              <button class="cust-btn cust-btn--primary" type="submit">Save changes</button>
            </div>
            <p class="cust-message" id="cust-profile-message" aria-live="polite"></p>
          </form>
        </section>
        <aside class="cust-card cust-profile-summary">
          <h2>Account summary</h2>
          <p class="cust-eyebrow">Signed in as</p>
          <strong class="cust-profile-summary__name" data-cust-name>Traveller</strong>
          <div class="cust-profile-summary__divider"></div>
          <h3>Contact information</h3>
          <div class="cust-profile-summary__detail"><span>Email address</span><strong id="cust-profile-summary-email"></strong></div>
          <div class="cust-profile-summary__detail"><span>Contact number</span><strong id="cust-profile-summary-contact"></strong></div>
        </aside>
      </div>
      <section class="cust-card cust-password-card">
        <div class="cust-section-heading"><div><h2>Change password</h2><p>Choose a password with at least eight characters, including a letter and a number.</p></div></div>
        <form class="cust-form" id="cust-password-form">
          <div class="cust-profile-fields">
            <div class="cust-field"><label class="cust-label" for="cust-current-password">Current password *</label><input class="cust-input" id="cust-current-password" name="current_password" type="password" autocomplete="current-password" required></div>
            <div class="cust-field"><label class="cust-label" for="cust-new-password">New password *</label><input class="cust-input" id="cust-new-password" name="new_password" type="password" autocomplete="new-password" minlength="8" required></div>
          </div>
          <p class="cust-message" id="cust-password-message" aria-live="polite"></p>
          <button class="cust-btn" type="submit">Change password</button>
        </form>
      </section>
    </main>
  </div>
  <script src="../../js/customer-account.js?v=<?= filemtime(__DIR__ . '/../../js/customer-account.js') ?>" defer></script>
</body>
</html>
