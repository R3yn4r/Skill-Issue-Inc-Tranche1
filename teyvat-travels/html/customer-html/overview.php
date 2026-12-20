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
  <link rel="stylesheet" href="../../css/customer.css?v=<?= filemtime(__DIR__ . '/../../css/customer.css') ?>">
</head>
<body class="cust-page" data-cust-page="overview">
  <div class="cust-shell">
    <aside class="cust-sidebar">
      <a class="cust-brand" href="../../index.html">
        <span class="cust-brand__title">Teyvat Travels</span>
        <span class="cust-brand__eyebrow">Traveller account</span>
      </a>
      <nav class="cust-nav" aria-label="Customer account navigation">
        <a class="cust-nav__link is-active" href="overview.php" aria-current="page">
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
        <p class="cust-breadcrumb"><span>Traveller account</span><span aria-hidden="true">/</span><span>Overview</span></p>
        <div class="cust-topbar__meta">
          <time class="cust-topbar__date" data-cust-date></time>
          <span class="cust-topbar__account" data-cust-topbar-name>Traveller</span>
        </div>
      </div>
      <header class="cust-page-heading">
        <p class="cust-greeting" id="cust-greeting"></p>
        <h1>Welcome, <span id="cust-welcome-name"></span></h1>
        <p>Review your upcoming trips, reservations, and messages in one place.</p>
      </header>
      <section class="cust-stats-grid" id="cust-overview-stats" aria-label="Booking summary" aria-busy="true">
        <article class="cust-card cust-stat-card cust-skeleton" aria-hidden="true"></article>
        <article class="cust-card cust-stat-card cust-skeleton" aria-hidden="true"></article>
        <article class="cust-card cust-stat-card cust-skeleton" aria-hidden="true"></article>
      </section>
      <div class="cust-overview-layout">
        <div class="cust-overview-main">
          <section class="cust-card cust-next-trip" id="cust-next-trip" aria-busy="true">
            <div class="cust-skeleton cust-skeleton--trip" aria-hidden="true"></div>
          </section>
          <section class="cust-card cust-following-trip" id="cust-following-trip" hidden></section>
        </div>
        <aside class="cust-card cust-overview-inquiries">
          <div class="cust-section-heading">
            <div><h2>Inquiry updates</h2><p>Latest questions and reply status.</p></div>
          </div>
          <div class="cust-overview-inquiries__list" id="cust-overview-inquiries" aria-busy="true">
            <div class="cust-skeleton cust-skeleton--inquiry" aria-hidden="true"></div>
            <div class="cust-skeleton cust-skeleton--inquiry" aria-hidden="true"></div>
          </div>
          <a class="cust-btn cust-btn--quiet" href="inquiries.php">See my inquiries</a>
        </aside>
      </div>
      <section class="cust-quick-actions" aria-labelledby="cust-quick-actions-title">
        <div class="cust-section-heading">
          <div><h2 id="cust-quick-actions-title">Quick actions</h2><p>Everything you need for your next journey.</p></div>
        </div>
        <div class="cust-quick-actions__grid">
          <a class="cust-card cust-action-card" href="../../index.html#packages">
            <span class="cust-action-card__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="8.5"/></svg></span>
            <span><strong>Book a new trip</strong><small>Explore destinations and packages</small></span><span class="cust-action-card__arrow" aria-hidden="true">→</span>
          </a>
          <a class="cust-card cust-action-card" href="bookings.php">
            <span class="cust-action-card__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16m-11 5h6"/></svg></span>
            <span><strong>View my invoices</strong><small>See bookings and payment details</small></span><span class="cust-action-card__arrow" aria-hidden="true">→</span>
          </a>
          <a class="cust-card cust-action-card" href="inquiries.php">
            <span class="cust-action-card__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v13H9l-5 3V5Z"/><path d="M8 10h8m-8 4h5"/></svg></span>
            <span><strong>Contact support</strong><small>Get help from our travel team</small></span><span class="cust-action-card__arrow" aria-hidden="true">→</span>
          </a>
        </div>
      </section>
      <section class="cust-explore" id="cust-explore-packages" aria-labelledby="cust-explore-title" aria-busy="true">
        <div class="cust-section-heading">
          <div><h2 id="cust-explore-title">Explore more</h2><p>A few journeys to inspire your next trip.</p></div>
          <a class="cust-btn cust-btn--quiet" href="../../index.html#packages">View all packages</a>
        </div>
        <div class="cust-explore__grid" id="cust-explore-list">
          <article class="cust-card cust-package-card cust-package-card--skeleton cust-skeleton" aria-hidden="true"></article>
          <article class="cust-card cust-package-card cust-package-card--skeleton cust-skeleton" aria-hidden="true"></article>
          <article class="cust-card cust-package-card cust-package-card--skeleton cust-skeleton" aria-hidden="true"></article>
        </div>
      </section>
    </main>
  </div>
  <script src="../../js/customer-account.js?v=<?= filemtime(__DIR__ . '/../../js/customer-account.js') ?>" defer></script>
</body>
</html>
