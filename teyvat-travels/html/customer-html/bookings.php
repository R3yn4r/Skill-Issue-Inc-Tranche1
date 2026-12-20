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
  <link rel="stylesheet" href="../../css/customer.css?v=<?= filemtime(__DIR__ . '/../../css/customer.css') ?>">
</head>
<body class="cust-page" data-cust-page="bookings">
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
        <a class="cust-nav__link is-active" href="bookings.php" aria-current="page">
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
        <p class="cust-breadcrumb"><span>Traveller account</span><span aria-hidden="true">/</span><span>My bookings</span></p>
        <div class="cust-topbar__meta">
          <time class="cust-topbar__date" data-cust-date></time>
          <span class="cust-topbar__account" data-cust-topbar-name>Traveller</span>
        </div>
      </div>
      <header class="cust-page-heading">
        <h1>My bookings</h1>
        <p>Review your reservations and departure details.</p>
      </header>
      <div class="cust-tabs" role="group" aria-label="Booking filters">
        <button class="cust-tab is-active" type="button" data-cust-filter="all" aria-pressed="true">All</button>
        <button class="cust-tab" type="button" data-cust-filter="upcoming" aria-pressed="false">Upcoming</button>
        <button class="cust-tab" type="button" data-cust-filter="past" aria-pressed="false">Past</button>
        <button class="cust-tab" type="button" data-cust-filter="cancelled" aria-pressed="false">Cancelled</button>
      </div>
      <p class="cust-error" id="cust-bookings-message" role="alert"></p>
      <section class="cust-card cust-bookings-panel" aria-label="Booking list">
        <div class="cust-section-heading">
          <div><h2 id="cust-bookings-title">All reservations</h2><p>Your reservations and departure details.</p></div>
          <span class="cust-count-chip" id="cust-bookings-count">0 bookings</span>
        </div>
        <div class="cust-table-wrap">
          <table class="cust-table">
            <thead>
              <tr><th scope="col">Package / destination</th><th scope="col">Booking reference</th><th scope="col">Departure</th><th scope="col">Travellers</th><th scope="col">Total</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col"><span class="cust-visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody id="cust-bookings-list"></tbody>
          </table>
        </div>
        <p class="cust-table-note">Select a reservation to view its invoice and passenger details.</p>
      </section>
      <dialog class="cust-dialog" id="cust-booking-dialog">
        <div class="cust-dialog__inner">
          <header class="cust-dialog__header">
            <div><p class="cust-eyebrow" id="cust-detail-reference"></p><h2>Booking details</h2></div>
            <button class="cust-dialog__close" type="button" id="cust-booking-close" aria-label="Close booking details">×</button>
          </header>
          <div class="cust-details-layout">
            <div class="cust-details-main">
              <section class="cust-card cust-detail-card">
                <div class="cust-section-heading"><h3>Reservation information</h3><span class="cust-status" id="cust-detail-status"></span></div>
                <dl class="cust-detail-grid">
                  <div><dt>Destination</dt><dd id="cust-detail-destination"></dd></div>
                  <div><dt>Departure date</dt><dd id="cust-detail-departure"></dd></div>
                  <div><dt>Duration</dt><dd id="cust-detail-duration"></dd></div>
                  <div><dt>Travellers</dt><dd id="cust-detail-travellers"></dd></div>
                </dl>
              </section>
              <section class="cust-card cust-detail-card">
                <h3>Package information</h3>
                <h4 id="cust-detail-package-name"></h4>
                <p class="cust-card__copy" id="cust-detail-description"></p>
                <div class="cust-detail-list">
                  <h4>Featured stops</h4>
                  <ol id="cust-detail-stops"></ol>
                </div>
                <div class="cust-detail-list">
                  <div class="cust-section-heading">
                    <h4>Passengers</h4>
                    <button class="cust-btn cust-btn--quiet" type="button" id="cust-passenger-edit" hidden>Edit passenger details</button>
                  </div>
                  <div class="cust-table-wrap">
                    <table class="cust-table" aria-label="Passenger details">
                      <thead><tr><th scope="col">Name</th><th scope="col">Age</th><th scope="col">Contact</th><th scope="col">Notes</th></tr></thead>
                      <tbody id="cust-detail-passengers"></tbody>
                    </table>
                  </div>
                  <p class="cust-message" id="cust-passenger-message" role="status"></p>
                  <div id="cust-passenger-editor" hidden>
                    <form id="cust-passenger-form">
                      <div class="cust-table-wrap">
                        <table class="cust-table" aria-label="Edit passenger details">
                          <thead><tr><th scope="col">Name</th><th scope="col">Age</th><th scope="col">Contact</th><th scope="col">Notes</th></tr></thead>
                          <tbody id="cust-passenger-edit-rows"></tbody>
                        </table>
                      </div>
                      <p class="cust-error" id="cust-passenger-form-message" role="alert"></p>
                      <div class="cust-dialog__actions">
                        <button class="cust-btn cust-btn--quiet" type="button" id="cust-passenger-edit-cancel">Cancel</button>
                        <button class="cust-btn cust-btn--primary" type="submit">Save passenger details</button>
                      </div>
                    </form>
                  </div>
                </div>
              </section>
            </div>
            <aside class="cust-details-aside">
              <section class="cust-card cust-destination-card">
                <img id="cust-detail-image" alt="" hidden>
                <p class="cust-eyebrow">Destination preview</p>
                <h3 id="cust-detail-side-nation"></h3>
                <p class="cust-card__copy" id="cust-detail-side-copy"></p>
              </section>
              <section class="cust-card cust-price-card">
                <h3>Price summary</h3>
                <dl>
                  <div><dt>Price per traveller</dt><dd id="cust-detail-unit"></dd></div>
                  <div><dt>Travellers</dt><dd id="cust-detail-guests"></dd></div>
                  <div><dt>Amount paid</dt><dd id="cust-detail-paid"></dd></div>
                  <div><dt>Balance due</dt><dd id="cust-detail-due"></dd></div>
                </dl>
                <div class="cust-price-card__total"><span>Invoice total</span><strong id="cust-detail-total"></strong></div>
                <p class="cust-muted" id="cust-detail-payment"></p>
                <p class="cust-countdown" id="cust-detail-countdown" role="timer" aria-live="off"></p>
                <ul class="cust-price-card__items" id="cust-detail-items"></ul>
              </section>
            </aside>
          </div>
          <footer class="cust-dialog__actions">
            <button class="cust-btn cust-btn--quiet" type="button" id="cust-booking-close-bottom">Back to my bookings</button>
            <button class="cust-btn cust-btn--danger" type="button" id="cust-booking-cancel" hidden>Cancel booking</button>
          </footer>
        </div>
      </dialog>
    </main>
  </div>
  <script src="../../js/customer-account.js?v=<?= filemtime(__DIR__ . '/../../js/customer-account.js') ?>" defer></script>
</body>
</html>
