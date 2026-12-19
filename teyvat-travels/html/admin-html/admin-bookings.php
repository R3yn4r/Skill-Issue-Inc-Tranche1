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
  <title>Bookings | Teyvat Travels Admin</title>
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
        <a class="ad-nav__link" href="admin-dashboard.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg><span>Overview</span></a>
        <a class="ad-nav__link" href="admin-packages.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></svg><span>Tour packages</span></a>
        <a class="ad-nav__link" href="admin-availability.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><span>Availability</span></a>
        <a class="ad-nav__link" href="admin-bookings.php" aria-current="page"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/></svg><span>Bookings</span></a>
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
          <p class="ad-crumb">Admin / Bookings</p>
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

      <main class="ad-main bookings-main" id="ad-main">
       <div id="view-admin-bookings">
        <header class="ad-pagehead bookings-pagehead">
          <div>
            <h1 class="ad-title">Bookings &amp; reservations</h1>
            <p class="ad-lead">Review requests and keep confirmation and payment status in view.</p>
          </div>
          <div class="bookings-page-actions">
            <button class="ad-btn" type="button" id="bookings-add" disabled>+ Add booking</button>
            <button class="ad-btn" type="button" id="bookings-export" disabled>Export list</button>
          </div>
        </header>

        <p class="ad-error bookings-storage-error" id="bookings-storage-error" role="alert" hidden></p>

        <section class="ad-stats" aria-label="Booking summary">
          <article class="ad-stat">
            <p class="ad-stat__label">Total bookings</p>
            <p class="ad-stat__value" id="strip-total">0</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">Pending</p>
            <p class="ad-stat__value" id="strip-pending">0</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">Confirmed</p>
            <p class="ad-stat__value" id="strip-confirmed">0</p>
          </article>
          <article class="ad-stat">
            <p class="ad-stat__label">Confirmed revenue</p>
            <p class="ad-stat__value" id="strip-revenue">&#8369;0</p>
          </article>
        </section>

        <div class="bookings-filters" role="search" aria-label="Filter bookings">
          <div class="ad-field-icon bookings-search">
            <svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input class="ad-input" id="bookings-search" type="search" placeholder="Search client name or booking reference" aria-label="Search client name or booking reference" autocomplete="off">
          </div>
          <select class="ad-select" id="bookings-status" aria-label="Filter by booking status">
            <option value="all">All booking statuses</option>
            <option value="Pending">Pending</option>
            <option value="Confirmed">Confirmed</option>
            <option value="Cancelled">Cancelled</option>
            <option value="Completed">Completed</option>
            <option value="Rejected">Rejected</option>
          </select>
          <select class="ad-select" id="bookings-date" aria-label="Filter by travel date">
            <option value="all">All travel dates</option>
          </select>
          <p class="bookings-summary" id="bookings-summary" aria-live="polite"></p>
        </div>

        <section class="ad-card bookings-card" aria-label="Booking list">
          <div class="ad-tablewrap bookings-table-wrap" id="bookings-table-wrap">
            <table class="ad-table bookings-table">
              <colgroup>
                <col class="bookings-col-client"><col class="bookings-col-package"><col class="bookings-col-date"><col class="bookings-col-guests">
                <col class="bookings-col-total"><col class="bookings-col-booking"><col class="bookings-col-payment"><col class="bookings-col-action">
              </colgroup>
              <thead>
                <tr>
                  <th scope="col" data-sort="client" tabindex="0" aria-sort="none">Client / booking</th>
                  <th scope="col">Package</th>
                  <th scope="col" data-sort="travelDate" tabindex="0" aria-sort="none">Travel date</th>
                  <th scope="col" data-sort="guests" tabindex="0" aria-sort="none">Guests</th>
                  <th scope="col" data-sort="total" tabindex="0" aria-sort="none">Total</th>
                  <th scope="col">Booking</th>
                  <th scope="col">Payment</th>
                  <th scope="col">Action</th>
                </tr>
              </thead>
              <tbody id="bookings-rows"></tbody>
            </table>
          </div>
          <p class="ad-empty bookings-empty" id="bookings-empty" hidden></p>
          <p class="bookings-filter-empty" id="bookings-filter-empty" hidden>No bookings match these filters. <button class="ad-link bookings-clear-filters" type="button" id="bookings-clear-filters">Clear filters</button></p>
          <div class="bookings-card-footer">
            <span id="bookings-count" aria-live="polite"></span>
            <span>Pending and confirmed bookings hold seats.</span>
          </div>
        </section>
       </div>
      </main>
    </div>
  </div>

  <!-- Booking detail: manage status, payment and booking history -->
  <dialog class="ad-dialog bookings-dialog" id="booking-detail-dialog" aria-labelledby="detail-client">
    <button class="bookings-dialog-close" type="button" id="booking-detail-close" aria-label="Close booking details">&times;</button>
    <h2 class="ad-dialog__title" id="detail-client"></h2>
    <p class="ad-card__sub" id="detail-reference"></p>
    <p class="ad-error bookings-dialog-message" id="booking-detail-message" role="alert" hidden></p>
    <dl class="booking-detail-list">
      <div><dt>Package</dt><dd id="detail-package"></dd></div>
      <div><dt>Customer type</dt><dd id="detail-customer-type"></dd></div>
      <div><dt>Email</dt><dd id="detail-email"></dd></div>
      <div><dt>Phone</dt><dd id="detail-phone"></dd></div>
      <div><dt>Travel date</dt><dd id="detail-date"></dd></div>
      <div><dt>Guests</dt><dd id="detail-guests"></dd></div>
      <div><dt>Total</dt><dd id="detail-total"></dd></div>
      <div><dt>Booking status</dt><dd id="detail-booking-status"></dd></div>
      <div><dt>Payment status</dt><dd id="detail-payment-status"></dd></div>
      <div><dt>Requested on</dt><dd id="detail-created"></dd></div>
    </dl>
    <div class="bookings-dialog-actions">
      <button class="ad-btn ad-btn--danger" type="button" id="detail-reject">Reject</button>
      <button class="ad-btn ad-btn--primary" type="button" id="detail-confirm">Confirm booking</button>
      <button class="ad-btn" type="button" id="detail-cancel-booking">Cancel booking</button>
      <button class="ad-btn" type="button" id="detail-complete">Mark completed</button>
      <button class="ad-btn" type="button" id="detail-paid">Mark paid</button>
      <button class="ad-btn ad-btn--danger" type="button" id="detail-delete">Delete booking</button>
    </div>
  </dialog>

  <!-- Add a booking by hand -->
  <dialog class="ad-dialog bookings-dialog" id="booking-add-dialog" aria-labelledby="booking-add-title">
    <button class="bookings-dialog-close" type="button" id="booking-add-close" aria-label="Close add booking">&times;</button>
    <h2 class="ad-dialog__title" id="booking-add-title">Add booking</h2>
    <p class="ad-card__sub">New bookings start as Pending until you confirm them.</p>
    <form id="booking-add-form" novalidate>
      <div class="booking-add-fields">
        <div>
          <label class="ad-label" for="booking-add-client">Client name</label>
          <input class="ad-input" id="booking-add-client" type="text" autocomplete="off" maxlength="120">
        </div>
        <div>
          <label class="ad-label" for="booking-add-email">Client email</label>
          <input class="ad-input" id="booking-add-email" type="email" autocomplete="email" maxlength="254">
        </div>
        <div>
          <label class="ad-label" for="booking-add-phone">Client phone</label>
          <input class="ad-input" id="booking-add-phone" type="tel" autocomplete="tel" maxlength="24">
        </div>
        <div>
          <label class="ad-label" for="booking-add-package">Tour package</label>
          <select class="ad-select" id="booking-add-package"></select>
        </div>
        <div>
          <label class="ad-label" for="booking-add-date">Travel date</label>
          <input class="ad-input" id="booking-add-date" type="date">
        </div>
        <div>
          <label class="ad-label" for="booking-add-guests">Guests</label>
          <input class="ad-input" id="booking-add-guests" type="number" inputmode="numeric" min="1" step="1" value="1">
        </div>
      </div>
      <p class="ad-error bookings-dialog-message" id="booking-add-error" role="alert" hidden></p>
      <div class="bookings-dialog-actions">
        <button class="ad-btn" type="button" id="booking-add-cancel">Cancel</button>
        <button class="ad-btn ad-btn--primary" type="submit" id="booking-add-submit">Add booking</button>
      </div>
    </form>
  </dialog>

  <div class="ad-toast" id="ad-toast" role="status" aria-live="polite"></div>
  <div class="ad-toast" id="bookings-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-availability.js" defer></script>
  <script src="../../js/admin-bookings.js" defer></script>
  <script>
    window.addEventListener("DOMContentLoaded", function () {
      /* Waits for the database and package APIs before showing the booking tools. */
      window.TTAdmin.data.ready
        .then(function () { return window.TTAdmin.data.loadPackages(); })
        .then(function (packages) {
          window.TTAdminBookings.render(packages);
        })
        .catch(function (error) {
          window.TTAdmin.ui.toast(error.message || "Booking data could not be loaded.", true);
        });
      /* Lets keyboard users sort: Enter or Space on a column heading acts like a click. */
      document.querySelectorAll(".bookings-table th[data-sort]").forEach(function (th) {
        th.addEventListener("keydown", function (event) {
          if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            th.click();
          }
        });
      });
    });
  </script>
</body>
</html>