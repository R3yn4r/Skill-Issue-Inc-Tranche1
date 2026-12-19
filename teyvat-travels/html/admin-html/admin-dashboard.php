<?php
require_once __DIR__ . "/../../api/helpers.php";
requireAdminPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#0d1b1b">
  <title>Overview | Teyvat Travels Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../css/admin.css">
</head>
<body class="ad-page">
  <a class="ad-skip" href="#ad-main">Skip to content</a>

  <div class="ad-app">
    <!-- Sidebar: identical on every admin page. On phones it slides in from the left. -->
    <aside class="ad-sidebar" id="ad-sidebar" aria-label="Admin sidebar">
      <a class="ad-brand" href="admin-dashboard.php" aria-label="Teyvat Travels operations desk">
        <span class="ad-brand__name">Teyvat Travels</span>
        <span class="ad-brand__tag">Operations desk</span>
      </a>

      <nav class="ad-nav" aria-label="Admin navigation">
        <a class="ad-nav__link" href="admin-dashboard.php" aria-current="page"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg><span>Overview</span></a>
        <a class="ad-nav__link" href="admin-packages.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></svg><span>Tour packages</span></a>
        <a class="ad-nav__link" href="admin-availability.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><span>Availability</span></a>
        <a class="ad-nav__link" href="admin-bookings.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/></svg><span>Bookings</span></a>
        <a class="ad-nav__link" href="admin-inquiries.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg><span>Inquiries</span></a>
        <a class="ad-nav__link" href="admin-payments.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18M16 15h2"/></svg><span>Payments</span></a>
      </nav>

      <div class="ad-side-note">
        <strong>One workspace. Seven nations.</strong>
        Packages, travellers and reservations &mdash; all in one place.
      </div>

      <div class="ad-user">
        <div class="ad-user__row">
          <img class="ad-avatar" src="../../assets/img/director.jpg" alt="" width="30" height="30">
          <div>
            <p class="ad-user__name">Charles Paule</p>
            <p class="ad-user__role">Director / Admin</p>
          </div>
        </div>
        <div class="ad-user__links">
          <a class="ad-user__link" href="../../index.html">View public website <span aria-hidden="true">&#8599;</span></a>
          <a class="ad-user__link ad-user__link--quiet" href="../signin.html">Sign out</a>
        </div>
      </div>
    </aside>
    <div class="ad-scrim" id="ad-scrim" hidden></div>

    <div class="ad-body">
      <header class="ad-topbar">
        <div class="ad-topbar__left">
          <button class="ad-menu-btn" id="ad-menu-btn" type="button" aria-label="Open navigation menu" aria-controls="ad-sidebar" aria-expanded="false"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
          <p class="ad-crumb">Admin / Overview</p>
        </div>

        <div class="ad-search" role="search">
          <svg class="ad-icon ad-search__icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input class="ad-search__input" id="ad-search" type="search" placeholder="Search bookings, clients or packages"
                 autocomplete="off" role="combobox" aria-label="Search bookings, clients or packages"
                 aria-expanded="false" aria-controls="ad-search-results" aria-autocomplete="list">
          <ul class="ad-search__results" id="ad-search-results" role="listbox" aria-label="Search results" hidden></ul>
        </div>

        <div class="ad-topbar__right">
          <span class="ad-demo">Demo workspace</span>
          <a class="ad-bell" href="admin-dashboard.php#attention" aria-label="Items that need your attention"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 7H4s2-1 2-7M10 20a2 2 0 0 0 4 0"/></svg><span class="ad-bell__dot" aria-hidden="true"></span></a>
          <img class="ad-avatar" src="../../assets/img/director.jpg" alt="Charles Paule" width="30" height="30">
        </div>
      </header>

      <main class="ad-main" id="ad-main">
        <header class="ad-pagehead">
          <div>
            <h1 class="ad-title">A clear view of every journey</h1>
            <p class="ad-lead">Review requests, monitor capacity, and keep every traveller moving.</p>
          </div>
          <p class="ad-date" id="ov-today">Today</p>
        </header>

        <section class="ad-stats" aria-label="Summary">
          <article class="ad-stat">
            <p class="ad-stat__label">Pending requests</p>
            <p class="ad-stat__value" id="ov-pending">0</p>
            <p class="ad-stat__note">Awaiting your review</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">Confirmed bookings</p>
            <p class="ad-stat__value" id="ov-confirmed">0</p>
            <p class="ad-stat__note">Upcoming reservations</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">New inquiries</p>
            <p class="ad-stat__value" id="ov-inquiries">0</p>
            <p class="ad-stat__note">Messages needing a response</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">Payments recorded</p>
            <p class="ad-stat__value" id="ov-payments">&#8369;0</p>
            <p class="ad-stat__note" id="ov-payments-note">Across 0 paid bookings</p>
          </article>
        </section>

        <div class="ad-overview">
          <section class="ad-card ad-card__pad" aria-labelledby="ov-recent-title">
            <div class="ad-card__head">
              <div>
                <h2 class="ad-card__title" id="ov-recent-title">Recent booking requests</h2>
                <p class="ad-card__sub">Your latest traveller reservations</p>
              </div>
              <a class="ad-btn ad-btn--primary" href="admin-bookings.php">Review bookings <span aria-hidden="true">&#8594;</span></a>
            </div>
            <div class="ad-tablewrap">
              <table class="ad-table">
                <colgroup><col style="width:34%"><col style="width:22%"><col style="width:24%"><col style="width:20%"></colgroup>
                <thead>
                  <tr><th scope="col">Client / reference</th><th scope="col">Nation</th><th scope="col">Travel date</th><th scope="col">Status</th></tr>
                </thead>
                <tbody id="ov-recent"></tbody>
              </table>
            </div>
            <p class="ad-foot" id="ov-recent-note"></p>
          </section>

          <div class="ad-side-stack">
            <section class="ad-card ad-card__pad" id="attention" aria-labelledby="ov-attn-title">
              <h2 class="ad-card__title" id="ov-attn-title">Needs your attention</h2>
              <div class="ad-attn">
                <a class="ad-attn__row" href="admin-bookings.php">
                  <div><p class="ad-attn__label">Booking requests</p><p class="ad-attn__hint">Approve, reject or reschedule</p></div>
                  <span class="ad-attn__count ad-attn__count--gold" id="ov-attn-pending">0</span>
                </a>
                <a class="ad-attn__row" href="admin-inquiries.php">
                  <div><p class="ad-attn__label">New inquiries</p><p class="ad-attn__hint">Reply from your shared inbox</p></div>
                  <span class="ad-attn__count ad-attn__count--mint" id="ov-attn-inquiries">0</span>
                </a>
                <a class="ad-attn__row" href="admin-payments.php">
                  <div><p class="ad-attn__label">Pending payment</p><p class="ad-attn__hint">Confirmed booking awaiting payment</p></div>
                  <span class="ad-attn__count ad-attn__count--gold" id="ov-attn-payment">0</span>
                </a>
              </div>
            </section>

            <section class="ad-card ad-card__pad" aria-labelledby="ov-dep-title">
              <h2 class="ad-card__title" id="ov-dep-title">Next departures</h2>
              <ul class="ad-departures" id="ov-departures"></ul>
              <p class="ad-foot" id="ov-departures-note"></p>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>


  <div class="ad-toast" id="ad-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-overview.js" defer></script>
</body>
</html>
