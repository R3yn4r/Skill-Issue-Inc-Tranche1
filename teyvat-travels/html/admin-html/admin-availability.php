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
  <title>Availability | Teyvat Travels Admin</title>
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
        <a class="ad-nav__link" href="admin-availability.php" aria-current="page"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><span>Availability</span></a>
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
      <header class="ad-topbar av-topbar">
        <div class="ad-topbar__left">
          <button class="ad-menu-btn" id="ad-menu-btn" type="button" aria-label="Open navigation menu" aria-controls="ad-sidebar" aria-expanded="false"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
          <p class="ad-crumb">Admin / Availability</p>
        </div>

        <div class="ad-search av-global-search" role="search">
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

      <main class="ad-main av-main" id="ad-main">
        <header class="ad-pagehead">
          <div>
            <h1 class="ad-title">Availability &amp; capacity</h1>
            <p class="ad-lead">Manage tour dates, capacity and unavailable departures.</p>
          </div>
        </header>

        <p class="ad-error av-storage-error" id="av-storage-error" role="alert" hidden></p>

        <section class="ad-card ad-card__pad av-no-packages" id="av-no-packages" hidden>
          <p class="ad-empty">No active tour packages yet. Add or activate a package in <a class="ad-link" href="admin-packages.php">Tour packages</a> first.</p>
        </section>

        <div class="av-filters" id="av-filters" role="group" aria-label="Choose a nation and package">
          <div class="av-filter">
            <label class="ad-label" for="av-nation">Nation</label>
            <select class="ad-select" id="av-nation"></select>
          </div>
          <div class="av-filter">
            <label class="ad-label" for="av-package">Package</label>
            <select class="ad-select" id="av-package"></select>
          </div>
        </div>

        <div class="av-layout" id="av-content">
          <section class="ad-card av-calendar-card" aria-labelledby="av-month-title">
            <div class="av-calendar-head">
              <h2 class="ad-card__title" id="av-month-title" aria-live="polite"></h2>
              <div class="av-month-controls">
                <button class="ad-btn av-month-button" type="button" id="av-prev-month" aria-label="Previous month">&lsaquo;</button>
                <button class="ad-btn av-month-button" type="button" id="av-next-month" aria-label="Next month">&rsaquo;</button>
              </div>
            </div>
            <div class="av-calendar" id="av-calendar" role="grid" aria-labelledby="av-month-title"></div>
            <ul class="av-legend" aria-label="Calendar key">
              <li class="av-legend__available">Available</li>
              <li class="av-legend__unavailable">Unavailable</li>
              <li>Not scheduled</li>
            </ul>
          </section>

          <div class="av-side">
            <section class="ad-card ad-card__pad" aria-labelledby="av-selected-date">
              <p class="av-kicker" id="av-selected-label"></p>
              <h2 class="av-selected-date" id="av-selected-date"></h2>
              <p class="ad-card__sub av-package-name" id="av-selected-package"></p>

              <div class="av-stats" aria-label="Capacity for the selected date">
                <article class="ad-stat">
                  <p class="ad-stat__value" id="av-maximum">0</p>
                  <p class="ad-stat__label">Maximum</p>
                </article>
                <article class="ad-stat">
                  <p class="ad-stat__value" id="av-confirmed">0</p>
                  <p class="ad-stat__label">Confirmed</p>
                </article>
                <article class="ad-stat">
                  <p class="ad-stat__value" id="av-slots-left">0</p>
                  <p class="ad-stat__label">Slots left</p>
                </article>
              </div>

              <form id="av-form" novalidate>
                <div class="av-capacity-field">
                  <label class="ad-label" for="av-capacity">Maximum guests for this date</label>
                  <input class="ad-input" id="av-capacity" type="number" inputmode="numeric" min="1" step="1" aria-describedby="av-capacity-error">
                  <p class="ad-error" id="av-capacity-error" role="alert" hidden></p>
                </div>
                <div class="av-capacity-field">
                  <label class="ad-label" for="av-status">Departure status</label>
                  <select class="ad-select" id="av-status">
                    <option value="Open">Open</option>
                    <option value="Full">Full</option>
                    <option value="Closed">Closed</option>
                  </select>
                </div>
                <p class="ad-pub__msg av-confirmed-warning" id="av-confirmed-warning" hidden>Existing Pending and Confirmed bookings will remain when the departure status changes.</p>
                <button class="ad-btn ad-btn--primary av-save-button" type="submit" id="av-save">Save availability</button>
              </form>
            </section>

            <section class="ad-card av-reservations" aria-labelledby="av-reservations-title">
              <h2 class="ad-card__title" id="av-reservations-title">Reservations on this date</h2>
              <p class="ad-empty av-reservations-empty" id="av-no-reservations">No reservations for this date.</p>
              <ul class="av-reservation-list" id="av-reservations" hidden></ul>
              <p class="av-impact" id="av-impact" hidden></p>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>

  <div class="ad-toast" id="ad-toast" role="status" aria-live="polite"></div>
  <div class="ad-toast" id="av-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-availability.js" defer></script>
  <script>
    /* Waits for server data and active packages before showing the Availability calendar. */
    window.addEventListener("DOMContentLoaded", function () {
      window.TTAdmin.data.ready
        .then(function () { return window.TTAdmin.data.loadPackages(); })
        .then(function (packages) { window.TTAdminAvailability.render(packages); })
        .catch(function (error) {
          window.TTAdmin.ui.toast(error.message || "Availability could not be loaded.", true);
        });
    });
  </script>
</body>
</html>