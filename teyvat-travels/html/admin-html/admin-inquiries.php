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
  <title>Inquiries | Teyvat Travels Admin</title>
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
        <a class="ad-nav__link" href="admin-bookings.php"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/></svg><span>Bookings</span></a>
        <a class="ad-nav__link" href="admin-inquiries.php" aria-current="page"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg><span>Inquiries</span></a>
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
          <p class="ad-crumb">Admin / Inquiries</p>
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

      <main class="ad-main inquiries-main" id="ad-main">
        <header class="ad-pagehead">
          <div>
            <h1 class="ad-title">Client inquiries</h1>
            <p class="ad-lead">One inbox for traveller questions, context and follow-up.</p>
          </div>
        </header>

        <p class="ad-error inquiries-storage-error" id="inquiries-storage-error" role="alert" hidden></p>

        <div class="inquiries-layout">
          <!-- Inbox -->
          <section class="ad-card inquiries-list-card" aria-labelledby="inquiries-title">
            <div class="inquiries-head">
              <div class="inquiries-head__row">
                <h2 class="ad-card__title" id="inquiries-title">All inquiries</h2>
                <span class="inquiries-total" id="inquiries-total" aria-label="Total inquiries">0</span>
              </div>
              <p class="ad-card__sub inquiries-summary"><span id="inquiries-new">0</span> New &middot; <span id="inquiries-responded">0</span> Responded &middot; <span id="inquiries-closed">0</span> Closed</p>
              <div class="inquiries-filters" role="search" aria-label="Filter inquiries">
                <div class="ad-field-icon">
                  <svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                  <input class="ad-input" id="inquiries-search" type="search" placeholder="Search inquiries" aria-label="Search inquiries" autocomplete="off">
                </div>
                <select class="ad-select" id="inquiries-status" aria-label="Filter by status">
                  <option value="all">All statuses</option>
                  <option value="New">New</option>
                  <option value="Responded">Responded</option>
                  <option value="Closed">Closed</option>
                </select>
              </div>
            </div>
            <div class="inquiries-list" id="inquiries-list"></div>
            <p class="ad-empty inquiries-empty" id="inquiries-empty" hidden>No inquiries yet. Questions sent from the public website will appear here.</p>
            <p class="ad-empty inquiries-empty" id="inquiries-filter-empty" hidden>No inquiries match these filters.</p>
            <p class="ad-foot inquiries-count" id="inquiries-count" aria-live="polite"></p>
          </section>

          <!-- Selected inquiry -->
          <section class="ad-card ad-card__pad inquiries-detail-card" aria-label="Selected inquiry">
            <p class="ad-empty" id="inquiry-detail-empty">Select an inquiry to read it and prepare a reply.</p>

            <div id="inquiry-detail" hidden>
              <div class="inquiry-head">
                <div>
                  <h2 class="ad-card__title inquiry-client" id="inquiry-client"></h2>
                  <p class="ad-card__sub" id="inquiry-reference"></p>
                </div>
                <span class="ad-pill" id="inquiry-status"></span>
              </div>
              <p class="inquiry-created" id="inquiry-created"></p>
              <div class="inquiry-message" id="inquiry-message"></div>

              <div class="inquiry-suggest" id="inquiry-suggestions">
                <h3 class="ad-card__title">Suggested replies</h3>
                <p class="ad-card__sub">Choose a topic, then review the response before sending.</p>
                <div class="inquiry-chips">
                  <button class="ad-btn" type="button" data-reply-template="pricing">Pricing</button>
                  <button class="ad-btn" type="button" data-reply-template="group">Group size</button>
                  <button class="ad-btn" type="button" data-reply-template="availability">Availability</button>
                </div>
              </div>

              <div class="inquiry-reply">
                <label class="ad-label" for="inquiry-reply">Reply message</label>
                <textarea class="ad-textarea" id="inquiry-reply" rows="6" maxlength="2000" aria-describedby="inquiry-reply-note"></textarea>
                <div class="inquiry-actions">
                  <button class="ad-btn ad-btn--danger" type="button" id="inquiry-close">Close inquiry</button>
                  <button class="ad-btn" type="button" id="inquiry-reopen" hidden>Reopen inquiry</button>
                  <button class="ad-btn" type="button" id="inquiry-save-draft">Save draft</button>
                  <button class="ad-btn" type="button" id="inquiry-mark-responded">Mark as responded</button>
                  <a class="ad-btn ad-btn--primary" id="inquiry-email-draft">Open email draft <span aria-hidden="true">&#8594;</span></a>
                </div>
                <p class="ad-foot" id="inquiry-reply-note">The email draft opens in your mail app and nothing is sent from this page. After you send it, choose Mark as responded to move this inquiry from New to Responded.</p>
              </div>
            </div>
          </section>

          <!-- Client record and package -->
          <div class="inquiry-side" id="inquiry-context" hidden>
            <section class="ad-card ad-card__pad" aria-labelledby="inquiry-record-title">
              <p class="inquiry-kicker" id="inquiry-record-title">Client record</p>
              <dl class="inquiry-facts">
                <div><dt>Email address</dt><dd id="inquiry-email"></dd></div>
                <div><dt>Contact number</dt><dd id="inquiry-phone"></dd></div>
              </dl>
              <div class="inquiry-booking" id="inquiry-booking-context" hidden>
                <p class="inquiry-fact-label">Linked booking</p>
                <p class="inquiry-booking__ref" id="inquiry-booking-reference"></p>
                <a class="ad-btn inquiry-booking__link" id="inquiry-booking-link" href="admin-bookings.php" hidden>View booking <span aria-hidden="true">&#8594;</span></a>
              </div>
            </section>

            <section class="ad-card ad-card__pad" aria-labelledby="inquiry-package-title">
              <p class="inquiry-kicker" id="inquiry-package-title">Related package</p>
              <p class="inquiry-package" id="inquiry-package"></p>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>

  <div class="ad-toast" id="ad-toast" role="status" aria-live="polite"></div>
  <div class="ad-toast" id="inquiries-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-inquiries.js" defer></script>
  <script>
    window.addEventListener("DOMContentLoaded", function () {
      /* Waits for API data before rendering database inquiries and package labels. */
      window.TTAdmin.data.ready
        .then(function () { return window.TTAdmin.data.loadPackages(); })
        .then(function (packages) { window.TTAdminInquiries.render(packages); })
        .catch(function (error) {
          window.TTAdmin.ui.toast(error.message || "Inquiries could not be loaded.", true);
        });

      /* Updates the Closed count when the API-rendered New and Responded counts change. */
      var total = document.getElementById("inquiries-total");
      var fresh = document.getElementById("inquiries-new");
      var responded = document.getElementById("inquiries-responded");
      var closed = document.getElementById("inquiries-closed");
      var syncClosed = function () {
        var all = Number(total.textContent);
        var rest = all - Number(fresh.textContent) - Number(responded.textContent);
        closed.textContent = Number.isFinite(rest) && rest >= 0 ? String(rest) : "\u2014";
      };
      var watcher = new MutationObserver(syncClosed);
      [total, fresh, responded].forEach(function (node) {
        watcher.observe(node, { childList: true, characterData: true, subtree: true });
      });
      syncClosed();
    });
  </script>
</body>
</html>