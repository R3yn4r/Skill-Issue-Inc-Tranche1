/* Booking panel for the nation pages. Package details and departure availability come from the API;
   this phase still keeps the booking itself as a non-persisted concept. */
(function () {
  "use strict";

  const triggers = Array.from(document.querySelectorAll("[data-booking-open]"));
  if (triggers.length === 0) {
    return;
  }

  const MIN_TRAVELLERS = 1;
  const MAX_TRAVELLERS = 10;
  const DEFAULT_TRAVELLERS = 2;
  const CLOSE_DELAY = 220;
  const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  const PACKAGES = {};

  const ORDER = ["mondstadt", "liyue", "inazuma", "sumeru", "fontaine", "natlan", "snezhnaya"];

  const VIEW_TEXT = {
    form: {
      title: "Plan your expedition",
      subtitle: "Choose your travel details and review your selected package."
    },
    review: {
      title: "Review your booking",
      subtitle: "Check the details below. This is a fan-made concept, so nothing is sent or charged."
    },
    done: {
      title: "Booking concept complete",
      subtitle: "Thanks for planning an expedition with us."
    }
  };

  const state = {
    key: "mondstadt",
    travellers: DEFAULT_TRAVELLERS,
    view: "form"
  };

  let lastTrigger = null;
  let closeTimer = null;
  let inertElements = [];

  /* Builds the static markup. All text here is trusted; user input is only ever set with textContent. */
  function buildMarkup() {
    return `
      <div class="bk-backdrop" data-bk-close></div>
      <div class="bk-dialog" role="dialog" aria-modal="true" aria-labelledby="bk-title" aria-describedby="bk-subtitle" tabindex="-1" data-view="form">
        <button class="bk-close" type="button" data-bk-close aria-label="Close booking panel">&#10005;</button>

        <header class="bk-head">
          <p class="bk-kicker">Teyvat Travels / Booking</p>
          <h2 class="bk-title" id="bk-title" tabindex="-1">Plan your expedition</h2>
          <p class="bk-subtitle" id="bk-subtitle">Choose your travel details and review your selected package.</p>
        </header>

        <form class="bk-form" id="bk-form" novalidate>
          <div class="bk-grid">
            <div class="bk-col">

              <div data-bk-views="form">
                <section class="bk-section" aria-labelledby="bk-trip-title">
                  <div class="bk-section-head">
                    <h3 class="bk-h3" id="bk-trip-title">Your trip</h3>
                    <p class="bk-required-note">* Required fields</p>
                  </div>

                  <div class="bk-field">
                    <label class="bk-label" for="bk-destination">Destination <span aria-hidden="true">*</span></label>
                    <select class="bk-select" id="bk-destination" name="destination" required></select>
                  </div>

                  <div class="bk-row">
                    <div class="bk-field">
                      <label class="bk-label" for="bk-date">Departure date <span aria-hidden="true">*</span></label>
                      <input class="bk-input" type="date" id="bk-date" name="date" required autocomplete="off">
                      <p class="bk-error" id="bk-date-error" hidden></p>
                      <p class="bk-error" id="bk-api-error" role="alert" hidden></p>
                    </div>
                    <div class="bk-field">
                      <span class="bk-label" id="bk-travellers-label">Travellers <span aria-hidden="true">*</span></span>
                      <div class="bk-stepper" role="group" aria-labelledby="bk-travellers-label">
                        <button class="bk-stepper__btn" type="button" data-bk-step="-1" aria-label="Remove a traveller">&minus;</button>
                        <output class="bk-stepper__value" id="bk-travellers">2</output>
                        <button class="bk-stepper__btn" type="button" data-bk-step="1" aria-label="Add a traveller">+</button>
                      </div>
                    </div>
                  </div>
                </section>

                <section class="bk-section" aria-labelledby="bk-details-title">
                  <h3 class="bk-h3" id="bk-details-title">Traveller details</h3>
                  <p class="bk-section-note">Contact information for the lead traveller.</p>

                  <div class="bk-row">
                    <div class="bk-field">
                      <label class="bk-label" for="bk-first">First name <span aria-hidden="true">*</span></label>
                      <input class="bk-input" type="text" id="bk-first" name="first" required maxlength="60" autocomplete="given-name" placeholder="Enter first name">
                      <p class="bk-error" id="bk-first-error" hidden></p>
                    </div>
                    <div class="bk-field">
                      <label class="bk-label" for="bk-last">Last name <span aria-hidden="true">*</span></label>
                      <input class="bk-input" type="text" id="bk-last" name="last" required maxlength="60" autocomplete="family-name" placeholder="Enter last name">
                      <p class="bk-error" id="bk-last-error" hidden></p>
                    </div>
                  </div>

                  <div class="bk-row">
                    <div class="bk-field">
                      <label class="bk-label" for="bk-email">Email address <span aria-hidden="true">*</span></label>
                      <input class="bk-input" type="email" id="bk-email" name="email" required maxlength="120" autocomplete="email" placeholder="you@example.com">
                      <p class="bk-error" id="bk-email-error" hidden></p>
                    </div>
                    <div class="bk-field">
                      <label class="bk-label" for="bk-phone">Phone number <span aria-hidden="true">*</span></label>
                      <input class="bk-input" type="tel" id="bk-phone" name="phone" required maxlength="24" autocomplete="tel" placeholder="Enter phone number">
                      <p class="bk-error" id="bk-phone-error" hidden></p>
                    </div>
                  </div>

                  <div class="bk-field">
                    <label class="bk-label" for="bk-notes">Special requests (optional)</label>
                    <textarea class="bk-textarea" id="bk-notes" name="notes" maxlength="500" placeholder="Accessibility needs, dietary preferences, or anything else we should know."></textarea>
                  </div>

                  <div class="bk-field">
                    <label class="bk-check">
                      <input type="checkbox" id="bk-ack" name="ack" required>
                      <span>I understand this is a fan-made booking concept and no real booking or payment will be made.</span>
                    </label>
                    <p class="bk-error" id="bk-ack-error" hidden></p>
                  </div>
                </section>
              </div>

              <div data-bk-views="review">
                <h3 class="bk-h3">Your details</h3>
                <dl class="bk-review" id="bk-review-list"></dl>
              </div>

              <div class="bk-done" data-bk-views="done">
                <span class="bk-done__icon" aria-hidden="true">&#10003;</span>
                <p id="bk-done-message"></p>
              </div>
            </div>

            <aside class="bk-summary" data-bk-views="form review" aria-label="Selected package">
              <img class="bk-summary__img" id="bk-img" src="" alt="" decoding="async">
              <div class="bk-summary__body">
                <p class="bk-summary__region" id="bk-region"></p>
                <h3 class="bk-summary__title" id="bk-package-title"></h3>
                <p class="bk-summary__duration">
                  <svg class="bk-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4"></path></svg>
                  <span id="bk-duration"></span>
                </p>
                <p class="bk-summary__desc" id="bk-desc"></p>
                <div class="bk-stops-block">
                  <h4 class="bk-stops-title">Featured stops</h4>
                  <ul class="bk-stops" id="bk-stops"></ul>
                </div>
                <dl class="bk-prices">
                  <div><dt>Price per traveller</dt><dd id="bk-price"></dd></div>
                  <div><dt>Travellers</dt><dd id="bk-summary-travellers"></dd></div>
                </dl>
                <div class="bk-total">
                  <span>Estimated total</span>
                  <strong id="bk-total" aria-live="polite"></strong>
                </div>
                <p class="bk-total-note" id="bk-total-note"></p>
              </div>
            </aside>
          </div>

          <footer class="bk-foot">
            <div class="bk-foot__note" data-bk-views="form review">
              <p class="bk-foot__label">Fan-made booking concept</p>
              <p>No real booking or payment will be made.</p>
            </div>
            <div class="bk-foot__actions" data-bk-views="form">
              <button class="bk-btn bk-btn--ghost" type="button" data-bk-cancel>Cancel</button>
              <button class="bk-btn bk-btn--primary" type="submit">Review booking <span aria-hidden="true">&#8594;</span></button>
            </div>
            <div class="bk-foot__actions" data-bk-views="review">
              <button class="bk-btn bk-btn--ghost" type="button" data-bk-edit>Edit details</button>
              <button class="bk-btn bk-btn--primary" type="button" data-bk-confirm>Confirm booking concept</button>
            </div>
            <div class="bk-foot__actions" data-bk-views="done">
              <button class="bk-btn bk-btn--primary" type="button" data-bk-done>Close</button>
            </div>
          </footer>
        </form>
      </div>
    `;
  }

  const overlay = document.createElement("div");
  overlay.className = "bk-overlay";
  overlay.id = "bk-overlay";
  overlay.hidden = true;
  overlay.innerHTML = buildMarkup();
  document.body.appendChild(overlay);

  /* Looks up an element inside the dialog by id. */
  function byId(id) {
    return overlay.querySelector("#" + id);
  }

  const dialog = overlay.querySelector(".bk-dialog");
  const form = byId("bk-form");
  const els = {
    title: byId("bk-title"),
    subtitle: byId("bk-subtitle"),
    destination: byId("bk-destination"),
    date: byId("bk-date"),
    apiError: byId("bk-api-error"),
    travellers: byId("bk-travellers"),
    first: byId("bk-first"),
    last: byId("bk-last"),
    email: byId("bk-email"),
    phone: byId("bk-phone"),
    notes: byId("bk-notes"),
    ack: byId("bk-ack"),
    img: byId("bk-img"),
    region: byId("bk-region"),
    packageTitle: byId("bk-package-title"),
    duration: byId("bk-duration"),
    desc: byId("bk-desc"),
    stops: byId("bk-stops"),
    price: byId("bk-price"),
    summaryTravellers: byId("bk-summary-travellers"),
    total: byId("bk-total"),
    totalNote: byId("bk-total-note"),
    reviewList: byId("bk-review-list"),
    doneMessage: byId("bk-done-message")
  };
  const stepButtons = Array.from(overlay.querySelectorAll("[data-bk-step]"));
  const validatedFields = [els.date, els.first, els.last, els.email, els.phone, els.ack];

  /* Formats a number as pesos, such as 25000 to a peso sign and 25,000. */
  function formatPeso(amount) {
    return "₱" + amount.toLocaleString("en-PH");
  }

  /* Returns "traveller" or "travellers" for the given count. */
  function travellerWord(count) {
    return count === 1 ? "traveller" : "travellers";
  }

  /* Builds a YYYY-MM-DD string from a local date, which is the format date inputs use. */
  function toISODate(date) {
    return date.getFullYear() + "-" +
      String(date.getMonth() + 1).padStart(2, "0") + "-" +
      String(date.getDate()).padStart(2, "0");
  }

  /* Earliest bookable day is tomorrow, in the visitor's own time zone. */
  function tomorrowISO() {
    const date = new Date();
    date.setDate(date.getDate() + 1);
    return toISODate(date);
  }

  /* Turns a YYYY-MM-DD value into a readable date without a time zone shift. */
  function formatDate(value) {
    const parts = value.split("-").map(Number);
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString("en-PH", {
      weekday: "long",
      day: "numeric",
      month: "long",
      year: "numeric"
    });
  }

  /* Refreshes the package card, traveller count, and estimated total from the current choices. */
  function updateSummary() {
    const pkg = PACKAGES[state.key];

    if (!pkg) {
      return;
    }
    dialog.style.setProperty("--bk-accent", pkg.accent);
    els.img.src = window.TTPackagesApi.resolveAsset(pkg.image);
    els.img.alt = pkg.imageAlt;
    els.region.textContent = pkg.name;
    els.packageTitle.textContent = pkg.title;
    els.duration.textContent = pkg.duration;
    els.desc.textContent = pkg.description;
    els.price.textContent = formatPeso(pkg.price);
    els.total.textContent = formatPeso(pkg.price * state.travellers);
    els.travellers.textContent = state.travellers;
    els.summaryTravellers.textContent = state.travellers;
    els.totalNote.textContent = "Package price for " + state.travellers + " " +
      travellerWord(state.travellers) + ". No payment is collected.";

    els.stops.textContent = "";
    pkg.stops.forEach(function (stop) {
      const item = document.createElement("li");
      item.textContent = stop;
      els.stops.appendChild(item);
    });

    stepButtons.forEach(function (button) {
      const step = Number(button.dataset.bkStep);
      const atLimit = step < 0 ? state.travellers <= MIN_TRAVELLERS : state.travellers >= MAX_TRAVELLERS;
      button.setAttribute("aria-disabled", String(atLimit));
    });
  }

  /* Shows only the parts of the dialog that belong to the current step. */
  function setView(name) {
    state.view = name;
    dialog.dataset.view = name;

    overlay.querySelectorAll("[data-bk-views]").forEach(function (element) {
      element.hidden = element.dataset.bkViews.split(" ").indexOf(name) === -1;
    });

    els.title.textContent = VIEW_TEXT[name].title;
    els.subtitle.textContent = VIEW_TEXT[name].subtitle;
    dialog.scrollTop = 0;
  }

  /* Returns an error message for one field, or an empty string when it is valid. */
  function getError(field) {
    const value = field.value.trim();

    if (field === els.date) {
      if (!field.value) {
        return "Choose a departure date.";
      }
      return field.value < field.min ? "Choose a date after today." : "";
    }
    if (field === els.first) {
      return value ? "" : "Enter your first name.";
    }
    if (field === els.last) {
      return value ? "" : "Enter your last name.";
    }
    if (field === els.email) {
      if (!value) {
        return "Enter your email address.";
      }
      return EMAIL_PATTERN.test(value) ? "" : "Enter a valid email address, like you@example.com.";
    }
    if (field === els.phone) {
      if (!value) {
        return "Enter your phone number.";
      }
      const digits = value.replace(/\D/g, "");
      const looksValid = /^[+()\d\s.-]+$/.test(value) && digits.length >= 7 && digits.length <= 15;
      return looksValid ? "" : "Enter a valid phone number.";
    }
    if (field === els.ack) {
      return field.checked ? "" : "Please tick this box to continue.";
    }
    return "";
  }

  /* Shows or clears the inline error under a field and keeps aria attributes in sync. */
  function setFieldError(field, message) {
    const errorElement = byId(field.id + "-error");
    if (!errorElement) {
      return;
    }

    if (message) {
      errorElement.textContent = message;
      errorElement.hidden = false;
      field.setAttribute("aria-invalid", "true");
      field.setAttribute("aria-describedby", errorElement.id);
    } else {
      errorElement.textContent = "";
      errorElement.hidden = true;
      field.removeAttribute("aria-invalid");
      field.removeAttribute("aria-describedby");
    }
  }

  /* Re-checks a field the visitor is fixing, but only after it has been flagged. */
  function handleFieldEdit(event) {
    const field = event.currentTarget;
    if (field.getAttribute("aria-invalid") === "true") {
      setFieldError(field, getError(field));
    }
  }

  /* Adds one label and value row to the review list. */
  function addReviewRow(label, value, multiline) {
    const row = document.createElement("div");
    const term = document.createElement("dt");
    const description = document.createElement("dd");

    row.className = "bk-review__row";
    term.textContent = label;
    description.textContent = value;
    if (multiline) {
      description.className = "bk-review__multiline";
    }

    row.appendChild(term);
    row.appendChild(description);
    els.reviewList.appendChild(row);
  }

  /* Fills the review step with what the visitor entered. */
  function renderReview() {
    const pkg = PACKAGES[state.key];
    const notes = els.notes.value.trim();

    els.reviewList.textContent = "";
    addReviewRow("Destination", pkg.name);
    addReviewRow("Package", pkg.title);
    addReviewRow("Duration", pkg.duration);
    addReviewRow("Departure", formatDate(els.date.value));
    addReviewRow("Travellers", state.travellers + " " + travellerWord(state.travellers));
    addReviewRow("Lead traveller", els.first.value.trim() + " " + els.last.value.trim());
    addReviewRow("Email", els.email.value.trim());
    addReviewRow("Phone", els.phone.value.trim());
    addReviewRow("Special requests", notes || "None", true);
    addReviewRow("Estimated total", formatPeso(pkg.price * state.travellers));
  }

  /* Validates the form, then moves to the review step or focuses the first problem. */
  function handleSubmit(event) {
    event.preventDefault();
    if (state.view !== "form") {
      return;
    }

    let firstInvalid = null;
    validatedFields.forEach(function (field) {
      const message = getError(field);
      setFieldError(field, message);
      if (message && !firstInvalid) {
        firstInvalid = field;
      }
    });

    if (firstInvalid) {
      firstInvalid.focus();
      return;
    }

    renderReview();
    setView("review");
    els.title.focus({ preventScroll: true });
  }

  /* Completes the concept and shows the confirmation message. */
  function handleConfirm() {
    const pkg = PACKAGES[state.key];
    els.doneMessage.textContent = "Thank you, " + els.first.value.trim() + "! Your " + pkg.name +
      " expedition for " + state.travellers + " " + travellerWord(state.travellers) +
      ", departing " + formatDate(els.date.value) + ", is complete as a concept. " +
      "Nothing was booked, charged, or sent anywhere, because Teyvat Travels is a fan-made project.";
    setView("done");
    els.title.focus({ preventScroll: true });
  }

  /* Clears every field and returns the dialog to its first step. */
  function resetForm() {
    form.reset();
    state.travellers = DEFAULT_TRAVELLERS;
    validatedFields.forEach(function (field) {
      setFieldError(field, "");
    });
    els.destination.value = state.key;
    updateSummary();
    setView("form");
  }

  /* Makes everything behind the dialog unreachable by keyboard and screen readers. */
  function setBackgroundInert(on) {
    if (on) {
      inertElements = Array.from(document.body.children).filter(function (element) {
        return element !== overlay && element.tagName !== "SCRIPT" && !element.inert;
      });
      inertElements.forEach(function (element) {
        element.inert = true;
      });
    } else {
      inertElements.forEach(function (element) {
        element.inert = false;
      });
      inertElements = [];
    }
  }

  /* Opens the dialog for the destination named on the button that was pressed. */
  async function openPanel(trigger) {
    try {
      await refreshPackageData();
    } catch (error) {
      showPackageError(error.message || "Packages and departure dates could not be loaded.");
      return;
    }

    const requested = String(trigger.dataset.bookingDestination || "").toLowerCase();
    if (!PACKAGES[requested]) {
      showPackageError("This tour package is not currently available.");
      return;
    }

    lastTrigger = trigger;
    window.clearTimeout(closeTimer);

    if (state.view === "form") {
      state.key = requested;
      els.destination.value = requested;
    }

    els.date.min = tomorrowISO();
    populateAvailableDates();
    updateSummary();

    setBackgroundInert(true);
    document.documentElement.classList.add("bk-lock");
    overlay.hidden = false;
    window.requestAnimationFrame(function () {
      overlay.classList.add("is-open");
      (state.view === "form" ? els.destination : els.title).focus({ preventScroll: true });
    });
  }

  /* Closes the dialog and returns focus to the button that opened it. */
  function closePanel(reset) {
    overlay.classList.remove("is-open");
    setBackgroundInert(false);
    document.documentElement.classList.remove("bk-lock");

    if (reset) {
      resetForm();
    }

    if (lastTrigger) {
      lastTrigger.focus();
    }

    closeTimer = window.setTimeout(function () {
      overlay.hidden = true;
    }, CLOSE_DELAY);
  }

  /* Lists the focusable controls that are currently visible inside the dialog. */
  function getFocusable() {
    const selector = 'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return Array.from(dialog.querySelectorAll(selector)).filter(function (element) {
      return element.getClientRects().length > 0;
    });
  }

  /* Handles Escape, and keeps Tab cycling inside the open dialog. */
  function handleKeyDown(event) {
    if (overlay.hidden || !overlay.classList.contains("is-open")) {
      return;
    }

    if (event.key === "Escape") {
      event.preventDefault();
      closePanel(state.view === "done");
      return;
    }

    if (event.key !== "Tab") {
      return;
    }

    const focusable = getFocusable();
    if (focusable.length === 0) {
      return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement;

    if (!dialog.contains(active)) {
      event.preventDefault();
      first.focus();
    } else if (event.shiftKey && (active === first || active === dialog || active === els.title)) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && active === last) {
      event.preventDefault();
      first.focus();
    }
  }

  /* Switches the package card when another destination is chosen, and refreshes the available dates. */
  function handleDestinationChange() {
    state.key = els.destination.value;
    updateSummary();
    populateAvailableDates();
  }

  /* Shows package-service failures in the booking date area without losing the form. */
  function showPackageError(message) {
    els.apiError.textContent = message;
    els.apiError.hidden = false;
  }

  /* Converts package API records into the booking dialog's display model. */
  function setPackageRows(rows) {
    Object.keys(PACKAGES).forEach(function (key) {
      delete PACKAGES[key];
    });
    rows.forEach(function (packageRow) {
      const key = String(packageRow.nation).toLowerCase();
      PACKAGES[key] = {
        id: packageRow.package_id,
        name: packageRow.nation,
        accent: packageRow.accent,
        image: packageRow.image,
        imageAlt: packageRow.image_alt,
        title: packageRow.package_name,
        duration: packageRow.duration_days + " Days / " + packageRow.duration_nights + " Nights",
        price: Number(packageRow.base_price),
        description: packageRow.description,
        stops: packageRow.stops,
        nextAvailableDates: packageRow.next_available_dates
      };
    });

    const options = ORDER.filter(function (key) {
      return Boolean(PACKAGES[key]);
    }).map(function (key) {
      const option = document.createElement("option");
      option.value = key;
      option.textContent = PACKAGES[key].name;
      return option;
    });
    els.destination.replaceChildren.apply(els.destination, options);

    const requested = String(triggers[0].dataset.bookingDestination || "").toLowerCase();
    state.key = PACKAGES[requested] ? requested : (options.length ? options[0].value : "");
    els.destination.value = state.key;
  }

  /* Fetches the public package records and their next available departure dates. */
  async function refreshPackageData() {
    const rows = await window.TTPackagesApi.list(false);
    if (!Array.isArray(rows)) {
      throw new Error("The package service returned an invalid package list.");
    }
    setPackageRows(rows);
    if (!PACKAGES[state.key]) {
      throw new Error("No active tour packages are available.");
    }
    els.apiError.hidden = true;
  }

  /* Replaces the date field with available dates returned by the packages API. */
  function populateAvailableDates() {
    const pkg = PACKAGES[state.key];
    if (!pkg) {
      return;
    }
    const existingSelect = byId("bk-date-select");
    if (existingSelect) { existingSelect.remove(); }

    const upcoming = pkg.nextAvailableDates.filter(function (departure) {
      return departure.travel_date >= tomorrowISO() && departure.available_slots > 0;
    });

    const dateSelect = document.createElement("select");
    dateSelect.id = "bk-date-select";
    dateSelect.className = "bk-select";
    dateSelect.name = "date";
    dateSelect.setAttribute("aria-label", "Departure date");
    dateSelect.required = true;

    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = upcoming.length ? "Select departure date" : "No departure dates currently available";
    placeholder.disabled = true;
    placeholder.selected = true;
    dateSelect.appendChild(placeholder);

    upcoming.forEach(function (departure) {
      const option = document.createElement("option");
      option.value = departure.travel_date;
      const dateParts = departure.travel_date.split("-").map(Number);
      option.textContent = new Date(dateParts[0], dateParts[1] - 1, dateParts[2])
        .toLocaleDateString("en-PH", {
          weekday: "short", day: "numeric", month: "long", year: "numeric"
        }) + " — " + departure.available_slots + " slot" +
        (departure.available_slots === 1 ? "" : "s") + " left";
      option.dataset.remaining = String(departure.available_slots);
      dateSelect.appendChild(option);
    });

    els.date.parentNode.insertBefore(dateSelect, els.date);
    els.date.hidden = true;
    els.date.disabled = false;
    els.date.value = "";
    state.maxSlotsForDate = upcoming.length ? MAX_TRAVELLERS : 0;
    dateSelect.addEventListener("change", function () {
      els.date.value = dateSelect.value;
      const selected = dateSelect.options[dateSelect.selectedIndex];
      const remaining = parseInt(selected.dataset.remaining, 10);
      state.maxSlotsForDate = Math.min(remaining, MAX_TRAVELLERS);
      if (state.travellers > state.maxSlotsForDate) {
        state.travellers = state.maxSlotsForDate;
      }
      updateSummary();
      if (els.date.getAttribute("aria-invalid") === "true") {
        setFieldError(els.date, getError(els.date));
      }
    });
  }

  /* Clamps the traveller stepper against the remaining capacity for the selected date. */
  function getSlotsMax() {
    return (typeof state.maxSlotsForDate === "number" && state.maxSlotsForDate > 0)
      ? state.maxSlotsForDate
      : MAX_TRAVELLERS;
  }
  /* Wires everything up. */
  function initialize() {
    /* Extend state with the per-date slot cap. */
    state.maxSlotsForDate = MAX_TRAVELLERS;
    els.date.min = tomorrowISO();
    setView("form");

    triggers.forEach(function (trigger) {
      trigger.addEventListener("click", function () {
        openPanel(trigger).catch(function (error) {
          showPackageError(error.message || "Packages and departure dates could not be loaded.");
        });
      });
    });

    overlay.addEventListener("click", function (event) {
      const stepButton = event.target.closest("[data-bk-step]");
      if (stepButton) {
        const step = Number(stepButton.dataset.bkStep);
        const next = state.travellers + step;
        const max  = getSlotsMax();
        if (next >= MIN_TRAVELLERS && next <= max) {
          state.travellers = next;
          updateSummary();
        }
        return;
      }
      if (event.target.closest("[data-bk-cancel], [data-bk-done]")) {
        closePanel(true);
      } else if (event.target.closest("[data-bk-close]")) {
        closePanel(state.view === "done");
      } else if (event.target.closest("[data-bk-edit]")) {
        setView("form");
        els.destination.focus();
      } else if (event.target.closest("[data-bk-confirm]")) {
        handleConfirm();
      }
    });

    els.destination.addEventListener("change", handleDestinationChange);
    form.addEventListener("submit", handleSubmit);
    document.addEventListener("keydown", handleKeyDown);

    validatedFields.forEach(function (field) {
      field.addEventListener("input", handleFieldEdit);
      field.addEventListener("change", handleFieldEdit);
    });

    refreshPackageData().then(function () {
      updateSummary();
      populateAvailableDates();
    }).catch(function (error) {
      showPackageError(error.message || "Packages and departure dates could not be loaded.");
    });
  }

  /* Runs after the deferred document has been parsed. */
  initialize();
})();