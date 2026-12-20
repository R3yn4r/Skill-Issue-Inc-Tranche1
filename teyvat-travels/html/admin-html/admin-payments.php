<?php
require_once __DIR__ . "/../../api/helpers.php";
requireAdminPage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Payments | Teyvat Travels Admin</title>
  <link rel="icon" href="../../assets/img/skill-issue-logo.svg" type="image/svg+xml">
  <link rel="stylesheet" href="../../css/admin.css?v=<?= filemtime(__DIR__ . '/../../css/admin.css') ?>">
</head>
<body class="ad-page">
  <a class="ad-skip" href="#ad-main">Skip to content</a>

  <div class="ad-app">
    <aside class="ad-sidebar" id="ad-sidebar" aria-label="Admin sidebar">
      <a class="ad-brand" href="admin-dashboard.php" aria-label="Teyvat Travels operations desk">
        <span class="ad-brand__name">Teyvat Travels</span>
        <span class="ad-brand__tag">Operations desk</span>
      </a>

      <nav class="ad-nav" aria-label="Admin navigation">
        <a class="ad-nav__link" href="admin-dashboard.php">Overview</a>
        <a class="ad-nav__link" href="admin-packages.php">Tour packages</a>
        <a class="ad-nav__link" href="admin-availability.php">Availability</a>
        <a class="ad-nav__link" href="admin-bookings.php">Bookings</a>
        <a class="ad-nav__link" href="admin-inquiries.php">Inquiries</a>
        <a class="ad-nav__link" href="admin-payments.php" aria-current="page">Payments</a>
      </nav>

      <div class="ad-side-note">
        <strong>One workspace. Seven nations.</strong>
        <p>Packages, travellers and reservations — all in one place.</p>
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
          <a class="ad-user__link ad-user__link--quiet" href="../signin.html" id="admin-signout">Sign out</a>
        </div>
      </div>
    </aside>
    <div class="ad-scrim" id="ad-scrim" hidden></div>

    <div class="ad-body">
      <header class="ad-topbar">
        <div class="ad-topbar__left">
          <button class="ad-menu-btn" id="ad-menu-btn" type="button" aria-label="Open navigation menu" aria-controls="ad-sidebar" aria-expanded="false"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
          <p class="ad-crumb">Admin / Payments</p>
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
            <h1 class="ad-title">Payment tracking</h1>
            <p class="ad-lead">Record payment status for confirmed bookings and keep a clear record trail.</p>
          </div>
          <button type="button" class="ad-btn" id="payments-download-csv" disabled>Export payments</button>
        </header>

        <p class="ad-error payments-storage-error" id="payments-storage-error" role="alert" hidden></p>

        <!-- Stats -->
        <section class="ad-stats" aria-label="Payment summary">
          <article class="ad-card ad-stat">
            <p class="ad-stat__label">Payments recorded</p>
            <p class="ad-stat__value" id="payments-recorded">₱0</p>
            <p class="ad-stat__note">Total across paid bookings</p>
          </article>
          <article class="ad-card ad-stat">
            <p class="ad-stat__label">Outstanding confirmed</p>
            <p class="ad-stat__value" id="payments-outstanding">₱0</p>
            <p class="ad-stat__note">Confirmed bookings still pending</p>
          </article>
          <article class="ad-card ad-stat">
            <p class="ad-stat__label">Paid bookings</p>
            <p class="ad-stat__value" id="payments-paid-count">0</p>
            <p class="ad-stat__note">Marked as paid</p>
          </article>
        </section>

        <div class="payments-layout">
          <!-- Payments table -->
          <section class="ad-card payments-card" aria-labelledby="payments-heading">
            <h2 class="ad-card__title" id="payments-heading">Confirmed booking payments</h2>

            <div class="payments-toolbar">
              <label class="payments-search">
                <span class="ad-sr-only">Search client, booking or package</span>
                <input type="search" id="payments-search" placeholder="Search client, booking or package" autocomplete="off">
              </label>
              <label class="payments-filter">
                <span class="ad-sr-only">Filter by payment status</span>
                <select id="payments-status">
                  <option value="all">All statuses</option>
                  <option value="Paid">Paid</option>
                  <option value="Pending">Pending</option>
                </select>
              </label>
            </div>

            <div class="ad-tablewrap">
              <table class="ad-table payments-table">
                <thead>
                  <tr>
                    <th scope="col">Client / Booking</th>
                    <th scope="col">Package</th>
                    <th scope="col">Travel date</th>
                    <th scope="col">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col">Action</th>
                  </tr>
                </thead>
                <tbody id="payments-rows"></tbody>
              </table>
            </div>

            <p class="ad-empty" id="payments-empty" hidden>No confirmed or completed bookings yet. They will appear here once a booking is confirmed.</p>
            <p class="ad-empty" id="payments-filter-empty" hidden>No payments match your search or filter.</p>
            <p class="ad-foot" id="payments-count" aria-live="polite"></p>
          </section>

          <!-- Receipt preview -->
          <aside class="ad-card payment-receipt-card" aria-labelledby="receipt-heading">
            <div class="payments-receipt-head">
              <h2 class="ad-card__title" id="receipt-heading">Payment record</h2>
              <span class="ad-pill ad-pill--pending" id="payment-receipt-status">Pending</span>
            </div>

            <p class="ad-empty" id="payment-receipt-empty">Select a booking to preview its payment record.</p>

            <div class="payments-receipt" id="payment-receipt" hidden>
              <div class="payments-receipt-brand">
                <p class="payments-receipt-name">Teyvat Travels</p>
                <p class="ad-cell-sub">Skill Issue Inc.</p>
              </div>

              <p class="ad-eyebrow">Payment status record</p>
              <p class="payments-receipt-ref" id="payment-receipt-reference"></p>

              <dl class="payments-receipt-grid">
                <div>
                  <dt>Client</dt>
                  <dd id="payment-receipt-client"></dd>
                </div>
                <div>
                  <dt>Guests</dt>
                  <dd id="payment-receipt-guests"></dd>
                </div>
              </dl>

              <p class="payments-receipt-package" id="payment-receipt-package"></p>
              <p class="ad-cell-sub">Travel date: <span id="payment-receipt-travel-date"></span></p>

              <p class="payments-receipt-amount" id="payment-receipt-amount"></p>
              <p class="ad-cell-sub">Status recorded: <span id="payment-receipt-recorded"></span></p>

              <div class="payments-receipt-actions">
                <button type="button" class="ad-btn ad-btn--primary" id="payment-record-button" hidden>Record payment</button>
                <button type="button" class="ad-btn ad-btn--primary" id="payment-download-button" disabled>Download record</button>
              </div>
              <p class="ad-note">Administrative record only. This demo does not process or verify payments.</p>
            </div>
          </aside>
        </div>
      </main>
    </div>
  </div>

  <div class="ad-toast" id="payments-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-payments.js?v=overdue-status-1" defer></script>
  <script>
    window.addEventListener("DOMContentLoaded", function () {
      /* Waits for the API-backed data before drawing the payment records view. */
      window.TTAdmin.data.ready
        .then(function () { return window.TTAdmin.data.loadPackages(); })
        .then(function (packages) { window.TTAdminPayments.render(packages); })
        .catch(function (error) {
          window.TTAdmin.ui.toast(error.message || "Payment records could not be loaded.", true);
        });
    });
  </script>
</body>
</html>