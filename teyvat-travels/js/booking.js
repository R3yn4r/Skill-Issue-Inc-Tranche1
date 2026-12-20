/* Booking panel for nation pages. Package data and booking requests are handled by the PHP API. */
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

  const PACKAGES = {};

  const VIEW_TEXT = {
    form: {
      title: "Plan your expedition",
      subtitle: "Choose your travel details and review your selected package."
    },
    review: {
      title: "Review your booking",
      subtitle: "Check the details below before sending your booking request."
    },
    done: {
      title: "Booking request received",
      subtitle: "Your request is saved and is awaiting confirmation."
    }
  };

  const state = {
    key: "mondstadt",
    travellers: DEFAULT_TRAVELLERS,
    view: "form",
    csrfToken: "",
    currentUser: null,
    selectedDepartureId: null,
    submitting: false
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
                      <label class="bk-label" for="bk-date-trigger">Departure date <span aria-hidden="true">*</span></label>
                      <div class="bk-date-picker" id="bk-date-picker">
                        <button class="bk-date-trigger" type="button" id="bk-date-trigger"
                          aria-haspopup="grid" aria-controls="bk-calendar" aria-expanded="false">
                          <span id="bk-date-label">Select departure date</span>
                          <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m3 6 5 5 5-5"></path></svg>
                        </button>
                        <div class="bk-calendar" id="bk-calendar" hidden>
                          <div class="bk-calendar__head">
                            <h4 class="bk-calendar__month" id="bk-calendar-month" aria-live="polite"></h4>
                            <div class="bk-calendar__controls">
                              <button class="bk-calendar__nav" type="button" id="bk-calendar-prev" aria-label="Previous month">
                                <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m10 3-5 5 5 5"></path></svg>
                              </button>
                              <button class="bk-calendar__nav" type="button" id="bk-calendar-next" aria-label="Next month">
                                <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m6 3 5 5-5 5"></path></svg>
                              </button>
                            </div>
                          </div>
                          <div class="bk-calendar__grid" id="bk-calendar-days" role="grid" aria-labelledby="bk-calendar-month"></div>
                          <ul class="bk-calendar__legend" aria-label="Calendar legend">
                            <li class="bk-calendar__legend--available">Open departure</li>
                            <li class="bk-calendar__legend--unavailable">Not available</li>
                          </ul>
                          <p class="bk-calendar__status" id="bk-calendar-status" aria-live="polite"></p>
                        </div>
                        <input class="bk-date-value" type="date" id="bk-date" name="date" required autocomplete="off" hidden>
                      </div>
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
                  <h3 class="bk-h3" id="bk-details-title">Passenger details</h3>
                  <p class="bk-section-note">Enter one passenger for each guest.</p>
                  <div id="bk-passengers"></div>

                  <div class="bk-field">
                    <label class="bk-check">
                      <input type="checkbox" id="bk-ack" name="ack" required>
                      <span>I understand this request is subject to confirmation by Teyvat Travels.</span>
                    </label>
                    <p class="bk-error" id="bk-ack-error" hidden></p>
                  </div>
                </section>
              </div>

              <div data-bk-views="review">
                <h3 class="bk-h3">Passengers and booking details</h3>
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
              <p class="bk-foot__label">Booking request</p>
              <p>Your trip is not confirmed until the team reviews your request.</p>
            </div>
            <div class="bk-foot__actions" data-bk-views="form">
              <button class="bk-btn bk-btn--ghost" type="button" data-bk-cancel>Cancel</button>
              <button class="bk-btn bk-btn--primary" type="submit">Review booking <span aria-hidden="true">&#8594;</span></button>
            </div>
            <div class="bk-foot__actions" data-bk-views="review">
              <button class="bk-btn bk-btn--ghost" type="button" data-bk-edit>Edit details</button>
              <button class="bk-btn bk-btn--primary" type="button" data-bk-confirm>Send booking request</button>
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
    datePicker: byId("bk-date-picker"),
    dateTrigger: byId("bk-date-trigger"),
    dateLabel: byId("bk-date-label"),
    calendar: byId("bk-calendar"),
    calendarMonth: byId("bk-calendar-month"),
    calendarDays: byId("bk-calendar-days"),
    calendarPrev: byId("bk-calendar-prev"),
    calendarNext: byId("bk-calendar-next"),
    calendarStatus: byId("bk-calendar-status"),
    apiError: byId("bk-api-error"),
    travellers: byId("bk-travellers"),
    passengers: byId("bk-passengers"),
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
  const validatedFields = [els.date, els.ack];
  let passengerFields = [];
  let passengerDisclosures = [];
  let availableDepartures = [];
  let calendarMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);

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
    syncPassengerForms();
  }

  /* Builds one ERD-shaped passenger form for each selected guest in the nation booking panel. */
  function syncPassengerForms() {
    if (passengerFields.length === state.travellers) {
      return;
    }
    els.passengers.textContent = "";
    passengerFields = [];
    passengerDisclosures = [];
    for (let index = 0; index < state.travellers; index += 1) {
      const disclosure = document.createElement("details");
      disclosure.className = "bk-section bk-passenger";
      disclosure.open = true;
      const summary = document.createElement("summary");
      summary.className = "bk-passenger__summary";
      const summaryName = document.createElement("span");
      summaryName.className = "bk-passenger__name";
      const summaryState = document.createElement("span");
      summaryState.className = "bk-passenger__state";
      summary.appendChild(summaryName);
      summary.appendChild(summaryState);
      disclosure.appendChild(summary);

      const fieldset = document.createElement("fieldset");
      fieldset.className = "bk-passenger__fields";
      const legend = document.createElement("legend");
      legend.className = "bk-passenger__legend";
      legend.textContent = "Passenger " + (index + 1) + " details";
      fieldset.appendChild(legend);

      const passenger = {};
      [
        ["full_name", "Full name", "text", 60],
        ["age", "Age", "number", 3],
        ["contact_number", "Contact number", "tel", 15],
        ["notes", "Notes (optional)", "text", 255]
      ].forEach(function (fieldDefinition) {
        const key = fieldDefinition[0];
        const label = document.createElement("label");
        label.className = "bk-label";
        const input = document.createElement(key === "notes" ? "textarea" : "input");
        const id = "bk-passenger-" + (index + 1) + "-" + key;
        input.className = key === "notes" ? "bk-textarea" : "bk-input";
        input.id = id;
        input.name = id;
        input.maxLength = fieldDefinition[3];
        if (key !== "notes") {
          input.type = fieldDefinition[2];
        }
        if (key === "age") {
          input.min = "0";
          input.max = "120";
          input.inputMode = "numeric";
        }
        if (key !== "notes") {
          input.required = true;
        }
        label.htmlFor = id;
        label.textContent = fieldDefinition[1] + (key === "notes" ? "" : " *");
        const error = document.createElement("p");
        error.className = "bk-error";
        error.id = id + "-error";
        error.hidden = true;
        input.addEventListener("input", function (event) {
          handleFieldEdit(event);
          updatePassengerSummary(passenger, index);
        });
        fieldset.appendChild(label);
        fieldset.appendChild(input);
        fieldset.appendChild(error);
        passenger[key] = input;
      });
      disclosure.appendChild(fieldset);
      els.passengers.appendChild(disclosure);
      passengerFields.push(passenger);
      passengerDisclosures.push({
        summaryName: summaryName,
        summaryState: summaryState
      });
      updatePassengerSummary(passenger, index);
    }
  }

  /* Keeps each disclosure heading useful while the traveller details are being entered. */
  function updatePassengerSummary(passenger, index) {
    const disclosure = passengerDisclosures[index];
    if (!disclosure) {
      return;
    }
    const complete = ["full_name", "age", "contact_number"].every(function (key) {
      return !getPassengerError(passenger[key]);
    });
    const name = passenger.full_name.value.trim();
    disclosure.summaryName.textContent = name || "Passenger " + (index + 1);
    disclosure.summaryState.textContent = complete ? "Complete" : "Details needed";
    disclosure.summaryState.classList.toggle("is-complete", complete);
  }

  /* Validates one dynamically generated passenger field before the booking review step. */
  function getPassengerError(field) {
    const value = field.value.trim();
    if (field.name.indexOf("-full_name") !== -1) {
      return value ? "" : "Enter the passenger's full name.";
    }
    if (field.name.indexOf("-age") !== -1) {
      const age = Number(value);
      return /^\d+$/.test(value) && age >= 0 && age <= 120
        ? "" : "Enter an age from 0 to 120.";
    }
    if (field.name.indexOf("-contact_number") !== -1) {
      const digits = value.replace(/\D/g, "");
      return /^[+()\d\s.-]+$/.test(value) && digits.length >= 7 && digits.length <= 15
        ? "" : "Enter a contact number with 7 to 15 digits.";
    }
    return value.length <= 255 ? "" : "Notes must be 255 characters or fewer.";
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
    if (field === els.ack) {
      return field.checked ? "" : "Please tick this box to continue.";
    }
    return "";
  }

  /* Shows or clears the inline error under a field and keeps aria attributes in sync. */
  function setFieldError(field, message) {
    const errorElement = byId(field.id + "-error");
    const control = field === els.date ? els.dateTrigger : field;
    if (!errorElement) {
      return;
    }

    if (message) {
      errorElement.textContent = message;
      errorElement.hidden = false;
      control.setAttribute("aria-invalid", "true");
      control.setAttribute("aria-describedby", errorElement.id);
    } else {
      errorElement.textContent = "";
      errorElement.hidden = true;
      control.removeAttribute("aria-invalid");
      control.removeAttribute("aria-describedby");
    }
  }

  /* Re-checks a field the visitor is fixing, but only after it has been flagged. */
  function handleFieldEdit(event) {
    const field = event.currentTarget;
    if (field.getAttribute("aria-invalid") === "true") {
      setFieldError(field, field.name.indexOf("bk-passenger-") === 0
        ? getPassengerError(field) : getError(field));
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

    els.reviewList.textContent = "";
    addReviewRow("Destination", pkg.name);
    addReviewRow("Package", pkg.title);
    addReviewRow("Duration", pkg.duration);
    addReviewRow("Departure", formatDate(els.date.value));
    addReviewRow("Travellers", state.travellers + " " + travellerWord(state.travellers));
    passengerFields.forEach(function (passenger, index) {
      addReviewRow("Passenger " + (index + 1), passenger.full_name.value.trim() +
        ", age " + passenger.age.value + ", " + passenger.contact_number.value.trim());
      if (passenger.notes.value.trim()) {
        addReviewRow("Passenger notes", passenger.notes.value.trim(), true);
      }
    });
    addReviewRow("Invoice number", "Assigned after the booking request is saved");
    addReviewRow("Line item", "Package fare: " + pkg.title);
    addReviewRow("Quantity", state.travellers + " " + travellerWord(state.travellers));
    addReviewRow("Price per traveller", formatPeso(pkg.price));
    addReviewRow("Line total", formatPeso(pkg.price * state.travellers));
    addReviewRow("Estimated invoice total", formatPeso(pkg.price * state.travellers));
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
    passengerFields.forEach(function (passenger) {
      Object.keys(passenger).forEach(function (key) {
        const field = passenger[key];
        const message = getPassengerError(field);
        setFieldError(field, message);
        if (message && !firstInvalid) {
          firstInvalid = field;
        }
      });
    });

    if (firstInvalid) {
      const passengerDisclosure = firstInvalid.closest(".bk-passenger");
      if (passengerDisclosure) {
        passengerDisclosure.open = true;
      }
      (firstInvalid === els.date ? els.dateTrigger : firstInvalid).focus();
      return;
    }

    renderReview();
    setView("review");
    els.title.focus({ preventScroll: true });
  }

  /* Creates the booking with server-validated availability and displays its saved reference. */
  async function handleConfirm() {
    const pkg = PACKAGES[state.key];
    const confirmButton = overlay.querySelector("[data-bk-confirm]");
    if (!pkg || !state.selectedDepartureId || state.submitting) {
      showPackageError("Choose an available departure date before sending your request.");
      return;
    }
    state.submitting = true;
    confirmButton.disabled = true;
    els.apiError.hidden = true;
    const payload = {
      package_id: pkg.id,
      departure_id: state.selectedDepartureId,
      num_guests: state.travellers,
      passengers: passengerFields.map(function (passenger) {
        return {
          full_name: passenger.full_name.value.trim(),
          age: Number(passenger.age.value),
          contact_number: passenger.contact_number.value.trim(),
          notes: passenger.notes.value.trim()
        };
      })
    };

    try {
      const response = await fetch("../../api/bookings.php?action=create", {
        method: "POST",
        credentials: "same-origin",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-CSRF-Token": state.csrfToken
        },
        body: JSON.stringify(payload)
      });
      const result = await response.json();
      if (!response.ok || !result || result.ok !== true) {
        throw new Error(result && result.error ? result.error : "Your booking request could not be saved.");
      }
      const saved = result.data;
      els.doneMessage.textContent = "Your booking for " + pkg.name + " on " +
        formatDate(els.date.value) + " is Pending. Reference: " + saved.reference_no +
        ". Invoice: " + saved.invoice_no + ". Total: " + formatPeso(saved.total_amount) +
        ". Payment is due by " + formatDate(saved.due_date) + ".";
      setView("done");
      els.title.focus({ preventScroll: true });
    } catch (error) {
      setView("form");
      showPackageError(error.message || "Your booking request could not be saved.");
    } finally {
      state.submitting = false;
      confirmButton.disabled = false;
    }
  }

  /* Clears every field and returns the dialog to its first step. */
  function resetForm() {
    form.reset();
    state.travellers = DEFAULT_TRAVELLERS;
    state.selectedDepartureId = null;
    state.maxSlotsForDate = PACKAGES[state.key]
      ? Math.min(MAX_TRAVELLERS, PACKAGES[state.key].maxGroupSize)
      : MAX_TRAVELLERS;
    els.dateLabel.textContent = "Select departure date";
    els.calendarStatus.textContent = "Choose an open departure date.";
    closeCalendar(false);
    passengerFields = [];
    els.passengers.textContent = "";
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
    if (!state.currentUser) {
      window.location.href = "../customer-signin.html";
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
      if (!els.calendar.hidden) {
        closeCalendar(true);
        return;
      }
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
        maxGroupSize: Number(packageRow.max_group_size),
        description: packageRow.description,
        stops: packageRow.stops,
        nextAvailableDates: packageRow.next_available_dates
      };
    });

    const options = Object.keys(PACKAGES).map(function (key) {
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
    const sessionResponse = await fetch("../../api/auth/me.php", {
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    });
    const sessionResult = await sessionResponse.json();
    if (!sessionResponse.ok || !sessionResult || sessionResult.ok !== true) {
      throw new Error(sessionResult && sessionResult.error
        ? sessionResult.error : "Your booking session could not be checked.");
    }
    state.csrfToken = sessionResult.data.csrf_token || "";
    state.currentUser = sessionResult.data.authenticated &&
      sessionResult.data.user && sessionResult.data.user.role === "customer"
      ? sessionResult.data.user : null;
    if (!PACKAGES[state.key]) {
      throw new Error("No active tour packages are available.");
    }
    els.apiError.hidden = true;
  }

  /* Updates the customer calendar from this package's open departures. */
  function populateAvailableDates() {
    const pkg = PACKAGES[state.key];
    if (!pkg) {
      return;
    }
    state.selectedDepartureId = null;
    const upcoming = (Array.isArray(pkg.nextAvailableDates) ? pkg.nextAvailableDates : []).filter(function (departure) {
      return departure.travel_date >= tomorrowISO() && departure.available_slots > 0;
    });
    availableDepartures = upcoming.slice().sort(function (left, right) {
      return left.travel_date.localeCompare(right.travel_date);
    });
    els.date.value = "";
    els.dateLabel.textContent = "Select departure date";
    closeCalendar(false);
    state.maxSlotsForDate = availableDepartures.length
      ? Math.min(MAX_TRAVELLERS, pkg.maxGroupSize) : 0;
    calendarMonth = availableDepartures.length
      ? departureMonth(availableDepartures[0].travel_date)
      : new Date(new Date().getFullYear(), new Date().getMonth(), 1);
    els.calendarStatus.textContent = availableDepartures.length
      ? "Choose an open departure date."
      : "No upcoming departures are currently available.";
    renderCalendar();
    if (els.dateTrigger.getAttribute("aria-invalid") === "true") {
      setFieldError(els.date, getError(els.date));
    }
  }

  function departureMonth(value) {
    const parts = value.split("-").map(Number);
    return new Date(parts[0], parts[1] - 1, 1);
  }

  function closeCalendar(restoreFocus) {
    els.calendar.hidden = true;
    els.dateTrigger.setAttribute("aria-expanded", "false");
    if (restoreFocus) {
      els.dateTrigger.focus();
    }
  }

  function positionCalendar() {
    const triggerBounds = els.dateTrigger.getBoundingClientRect();
    const dialogBounds = dialog.getBoundingClientRect();
    const spaceBelow = dialogBounds.bottom - triggerBounds.bottom - 8;
    const spaceAbove = triggerBounds.top - dialogBounds.top - 8;
    const opensAbove = spaceBelow < els.calendar.offsetHeight && spaceAbove > spaceBelow;
    const availableSpace = Math.max(120, opensAbove ? spaceAbove : spaceBelow);

    els.calendar.classList.toggle("bk-calendar--above", opensAbove);
    els.calendar.style.maxHeight = availableSpace + "px";
  }

  function renderCalendar() {
    const year = calendarMonth.getFullYear();
    const month = calendarMonth.getMonth();
    const firstOfMonth = new Date(year, month, 1);
    const earliestMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
    const latestMonth = availableDepartures.length
      ? departureMonth(availableDepartures[availableDepartures.length - 1].travel_date)
      : earliestMonth;
    const monthIndex = year * 12 + month;
    const earliestIndex = earliestMonth.getFullYear() * 12 + earliestMonth.getMonth();
    const latestIndex = latestMonth.getFullYear() * 12 + latestMonth.getMonth();

    els.calendarMonth.textContent = firstOfMonth.toLocaleDateString("en-PH", {
      month: "long",
      year: "numeric"
    });
    els.calendarPrev.disabled = monthIndex <= earliestIndex;
    els.calendarNext.disabled = monthIndex >= latestIndex;
    els.calendarDays.textContent = "";

    ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].forEach(function (weekday) {
      const heading = document.createElement("span");
      heading.className = "bk-calendar__weekday";
      heading.setAttribute("role", "columnheader");
      heading.textContent = weekday;
      els.calendarDays.appendChild(heading);
    });

    const today = toISODate(new Date());
    for (let index = 0; index < 42; index += 1) {
      const date = new Date(year, month, 1 - firstOfMonth.getDay() + index);
      const isoDate = toISODate(date);
      const inMonth = date.getMonth() === month;
      const departure = inMonth ? availableDepartures.find(function (item) {
        return item.travel_date === isoDate;
      }) : null;
      const day = document.createElement(departure ? "button" : "div");
      day.className = "bk-calendar__day";
      day.setAttribute("role", "gridcell");

      if (!inMonth) {
        day.classList.add("bk-calendar__day--outside");
        day.setAttribute("aria-hidden", "true");
      } else {
        const isToday = isoDate === today;
        const isSelected = isoDate === els.date.value;
        if (isToday) {
          day.classList.add("bk-calendar__day--today");
        }
        if (departure) {
          day.type = "button";
          day.classList.add("bk-calendar__day--available");
          if (isSelected) {
            day.classList.add("bk-calendar__day--selected");
            day.setAttribute("aria-pressed", "true");
          } else {
            day.setAttribute("aria-pressed", "false");
          }
          day.setAttribute("aria-label", formatDate(isoDate) + ", " +
            departure.available_slots + " " +
            (departure.available_slots === 1 ? "slot" : "slots") + " left");
          day.addEventListener("click", function () {
            els.date.value = departure.travel_date;
            els.dateLabel.textContent = formatDate(departure.travel_date);
            state.selectedDepartureId = Number(departure.id);
            state.maxSlotsForDate = Math.min(
              Number(departure.available_slots),
              MAX_TRAVELLERS,
              PACKAGES[state.key].maxGroupSize
            );
            if (state.travellers > state.maxSlotsForDate) {
              state.travellers = state.maxSlotsForDate;
            }
            els.calendarStatus.textContent = departure.available_slots + " " +
              (departure.available_slots === 1 ? "slot remains" : "slots remain") +
              " for this departure.";
            renderCalendar();
            closeCalendar(false);
            updateSummary();
            if (els.dateTrigger.getAttribute("aria-invalid") === "true") {
              setFieldError(els.date, getError(els.date));
            }
          });
        } else {
          day.classList.add("bk-calendar__day--unavailable");
          day.setAttribute("aria-label", formatDate(isoDate) + ", not available");
        }

        const number = document.createElement("span");
        number.className = "bk-calendar__number";
        number.textContent = String(date.getDate());
        day.appendChild(number);

        if (departure) {
          const availability = document.createElement("span");
          availability.className = "bk-calendar__availability";
          availability.textContent = departure.available_slots + " left";
          day.appendChild(availability);
        }
      }

      if (!inMonth) {
        const number = document.createElement("span");
        number.className = "bk-calendar__number";
        number.textContent = String(date.getDate());
        day.appendChild(number);
      }
      els.calendarDays.appendChild(day);
    }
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

    els.dateTrigger.addEventListener("click", function () {
      const isOpening = els.calendar.hidden;
      els.calendar.hidden = !isOpening;
      els.dateTrigger.setAttribute("aria-expanded", String(isOpening));
      if (isOpening) {
        renderCalendar();
        positionCalendar();
      }
    });
    els.calendarPrev.addEventListener("click", function () {
      calendarMonth = new Date(calendarMonth.getFullYear(), calendarMonth.getMonth() - 1, 1);
      renderCalendar();
    });
    els.calendarNext.addEventListener("click", function () {
      calendarMonth = new Date(calendarMonth.getFullYear(), calendarMonth.getMonth() + 1, 1);
      renderCalendar();
    });

    triggers.forEach(function (trigger) {
      trigger.addEventListener("click", function () {
        openPanel(trigger).catch(function (error) {
          showPackageError(error.message || "Packages and departure dates could not be loaded.");
        });
      });
    });

    overlay.addEventListener("click", function (event) {
      if (!els.datePicker.contains(event.target) && !els.calendar.hidden) {
        closeCalendar(false);
      }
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