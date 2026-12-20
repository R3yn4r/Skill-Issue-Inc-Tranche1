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
  <link rel="stylesheet" href="../../css/customer.css?v=<?= filemtime(__DIR__ . '/../../css/customer.css') ?>">
</head>
<body class="cust-page" data-cust-page="inquiries">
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
        <a class="cust-nav__link is-active" href="inquiries.php" aria-current="page">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16v12H9l-5 3v-15Z"/><path d="M8 10h8M8 14h5"/></svg>
          <span>My inquiries</span>
        </a>
        <a class="cust-nav__link" href="profile.php">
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
        <p class="cust-breadcrumb"><span>Traveller account</span><span aria-hidden="true">/</span><span>My inquiries</span></p>
        <div class="cust-topbar__meta">
          <time class="cust-topbar__date" data-cust-date></time>
          <span class="cust-topbar__account" data-cust-topbar-name>Traveller</span>
        </div>
      </div>
      <header class="cust-page-heading">
        <h1>My inquiries</h1>
        <p>Follow up on your questions or send a new message to the travel team.</p>
      </header>
      <div class="cust-inquiry-layout">
        <section class="cust-card cust-inquiry-history">
          <div class="cust-section-heading"><div><h2>Inquiry history</h2><p>Questions you have sent to the travel team.</p></div></div>
          <section class="cust-list" id="cust-inquiries-list" aria-live="polite"></section>
        </section>
        <section class="cust-card cust-inquiry-compose">
          <div class="cust-section-heading"><div><h2>New inquiry</h2><p>Ask about a booking, destination, or upcoming trip.</p></div></div>
          <form class="cust-form" id="cust-inquiry-form">
            <div class="cust-field"><label class="cust-label" for="cust-inquiry-package">Destination or package <span>(optional)</span></label><select class="cust-input" id="cust-inquiry-package" name="package_id"><option value="">General inquiry</option></select></div>
            <div class="cust-field"><label class="cust-label" for="cust-inquiry-message">Message *</label><textarea class="cust-textarea" id="cust-inquiry-message" name="message" maxlength="5000" placeholder="Write your question here..." required></textarea></div>
            <p class="cust-message" id="cust-inquiry-status" aria-live="polite"></p>
            <button class="cust-btn cust-btn--primary" type="submit">Send inquiry</button>
          </form>
        </section>
      </div>
    </main>
  </div>
  <script src="../../js/customer-account.js?v=<?= filemtime(__DIR__ . '/../../js/customer-account.js') ?>" defer></script>
</body>
</html>
