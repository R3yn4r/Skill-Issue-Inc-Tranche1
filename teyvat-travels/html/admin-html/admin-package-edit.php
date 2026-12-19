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
  <title>Edit package | Teyvat Travels Admin</title>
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
        <a class="ad-nav__link" href="admin-packages.php" aria-current="page"><svg class="ad-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></svg><span>Tour packages</span></a>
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
          <p class="ad-crumb">Admin / Tour packages</p>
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
            <p class="ad-eyebrow"><a href="admin-packages.php">Tour packages</a> / <span id="ep-crumb-code"></span></p>
            <h1 class="ad-title" id="ep-title">Edit tour package</h1>
          </div>
          <div class="ad-pagehead__actions" id="ep-actions">
            <a class="ad-btn ad-btn--large" id="ep-cancel" href="admin-packages.php">Cancel</a>
            <button class="ad-btn ad-btn--primary ad-btn--large" id="ep-save" type="button">Save changes</button>
          </div>
        </header>

        <section class="ad-card ad-card__pad" id="ep-missing" hidden>
          <h2 class="ad-card__title">We could not find that package</h2>
          <p class="ad-card__sub">The link may be old, or the package was deleted.</p>
          <p style="margin-top:16px"><a class="ad-btn" href="admin-packages.php">Back to tour packages</a></p>
        </section>

        <div class="ad-edit" id="ep-layout">
          <form class="ad-card ad-card__pad" id="ep-form" novalidate aria-labelledby="ep-form-title">
            <h2 class="ad-card__title" id="ep-form-title">Package information</h2>

            <div class="ad-form-grid">
              <div class="ad-field">
                <label class="ad-label" for="ep-nation">Nation *</label>
                <select class="ad-select" id="ep-nation" name="nation" required></select>
                <p class="ad-error" id="ep-nation-error" hidden></p>
              </div>

              <div class="ad-field">
                <label class="ad-label" for="ep-code">Package code *</label>
                <input class="ad-input" id="ep-code" name="package_code" type="text" required maxlength="10" autocomplete="off" spellcheck="false" aria-describedby="ep-code-hint">
                <p class="ad-hint" id="ep-code-hint"></p>
                <p class="ad-error" id="ep-code-error" hidden></p>
              </div>

              <div class="ad-field ad-field--full">
                <label class="ad-label" for="ep-name">Package name *</label>
                <input class="ad-input" id="ep-name" name="package_name" type="text" required maxlength="100" autocomplete="off">
                <p class="ad-error" id="ep-name-error" hidden></p>
              </div>

              <div class="ad-field ad-field--full">
                <label class="ad-label" for="ep-desc">Description *</label>
                <textarea class="ad-textarea" id="ep-desc" name="description" required rows="3"></textarea>
                <p class="ad-error" id="ep-desc-error" hidden></p>
              </div>

              <div class="ad-field ad-field--full">
                <label class="ad-label" for="ep-stops">Featured stops *</label>
                <textarea class="ad-textarea" id="ep-stops" name="featured_stops" required rows="3"></textarea>
                <p class="ad-error" id="ep-stops-error" hidden></p>
              </div>

              <div class="ad-field">
                <label class="ad-label" for="ep-days">Duration &mdash; days *</label>
                <input class="ad-input" id="ep-days" name="duration_days" type="text" inputmode="numeric" required maxlength="2" autocomplete="off">
                <p class="ad-error" id="ep-days-error" hidden></p>
              </div>

              <div class="ad-field">
                <label class="ad-label" for="ep-nights">Duration &mdash; nights *</label>
                <input class="ad-input" id="ep-nights" name="duration_nights" type="text" inputmode="numeric" required maxlength="2" autocomplete="off">
                <p class="ad-error" id="ep-nights-error" hidden></p>
              </div>

              <div class="ad-field">
                <label class="ad-label" for="ep-price">Base price per person (PHP) *</label>
                <input class="ad-input" id="ep-price" name="base_price" type="text" inputmode="decimal" required maxlength="13" autocomplete="off">
                <p class="ad-error" id="ep-price-error" hidden></p>
              </div>

              <div class="ad-field">
                <label class="ad-label" for="ep-max">Maximum group size *</label>
                <input class="ad-input" id="ep-max" name="max_group_size" type="text" inputmode="numeric" required maxlength="3" autocomplete="off">
                <p class="ad-error" id="ep-max-error" hidden></p>
              </div>
            </div>

            <p class="ad-foot">Days and nights are stored independently. Capacity applies to each tour date.</p>
          </form>

          <div class="ad-side-col">
            <section class="ad-card ad-card__pad" aria-label="Public preview">
              <img class="ad-preview__img" id="ep-img" src="" alt="" width="640" height="256">
              <p class="ad-preview__kicker" id="ep-kicker"></p>
              <h2 class="ad-preview__title" id="ep-ptitle"></h2>
              <p class="ad-preview__price" id="ep-pprice"></p>
              <p class="ad-preview__meta" id="ep-pmeta"></p>
              <ul class="ad-preview__stops" id="ep-pstops" aria-label="Featured stops"></ul>
            </section>

            <section class="ad-card ad-card__pad" aria-labelledby="ep-dates-title">
              <h2 class="ad-card__title" id="ep-dates-title" style="margin-bottom:8px">Available dates</h2>
              <p class="ad-card__sub" id="ep-dates-note"></p>
              <div class="ad-dates" id="ep-dates"></div>
              <a class="ad-btn" id="ep-manage" href="admin-availability.php">Manage availability <span aria-hidden="true">&#8594;</span></a>
            </section>

            <section class="ad-card ad-card__pad" aria-labelledby="ep-pub-title">
              <div class="ad-pub__head">
                <h2 class="ad-card__title" id="ep-pub-title">Publication</h2>
                <span class="ad-pill" id="ep-status-pill">Active</span>
              </div>
              <p class="ad-card__sub" id="ep-pub-text"></p>
              <div class="ad-pub__actions">
                <button class="ad-btn" id="ep-toggle" type="button">Deactivate</button>
                <button class="ad-btn ad-btn--danger" id="ep-delete" type="button">Delete package</button>
              </div>
              <p class="ad-pub__msg" id="ep-pub-msg" role="alert" hidden></p>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>

  <!-- Confirm dialog used by Deactivate, Delete and Cancel. -->
  <dialog class="ad-dialog" id="ad-confirm" aria-labelledby="ad-confirm-title">
    <h2 class="ad-dialog__title" id="ad-confirm-title" data-confirm-title></h2>
    <p class="ad-dialog__text" data-confirm-text></p>
    <div class="ad-dialog__actions">
      <button class="ad-btn" type="button" onclick="this.closest('dialog').close('cancel')">Cancel</button>
      <button class="ad-btn ad-btn--primary" type="button" data-confirm-ok>Confirm</button>
    </div>
  </dialog>

  <div class="ad-toast" id="ad-toast" role="status" aria-live="polite"></div>

  <script src="../../js/packages-api.js" defer></script>
  <script src="../../js/admin-data.js" defer></script>
  <script src="../../js/admin-common.js" defer></script>
  <script src="../../js/admin-package-edit.js" defer></script>
</body>
</html>
