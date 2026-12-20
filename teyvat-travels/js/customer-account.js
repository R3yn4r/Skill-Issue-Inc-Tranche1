/* Customer account pages: overview, bookings, profile, and inquiries. */
(function () {
  "use strict";

  const root = new URL("../", document.currentScript.src);
  const page = document.body.dataset.custPage;
  let csrfToken = "";
  let meUser = null;

  /* Gets CSRF state and the signed-in customer for all account actions. */
  async function initializeSession() {
    const data = await request(new URL("api/auth/me.php", root).href, { headers: { Accept: "application/json" } });
    csrfToken = data.csrf_token;
    if (!data.authenticated || data.user.role !== "customer") {
      window.location.href = new URL("html/customer-signin.html", root).href;
      return false;
    }
    meUser = data.user;
    setCustomerIdentity();
    return true;
  }

  /* Sends a JSON API request and returns response data or a safe error. */
  async function request(url, options) {
    const response = await fetch(url, Object.assign({ credentials: "same-origin" }, options || {}));
    let result;
    try { result = await response.json(); } catch (error) { throw new Error("The server returned an invalid response."); }
    if (!response.ok || result.ok !== true) throw new Error(result.error || "The request could not be completed.");
    return result.data;
  }

  /* Escape text before inserting API values into account markup. */
  function escHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }

  /* Signs out through the server and returns to customer sign-in. */
  async function signOut() {
    try {
      await request(new URL("api/auth/logout.php", root).href, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
        body: "{}"
      });
    } catch (error) {}
    window.location.href = new URL("html/customer-signin.html", root).href;
  }

  /* Formats a database date for account display without timezone shifts. */
  function formatDate(value) {
    const parts = String(value).split("-").map(Number);
    if (parts.length !== 3 || parts.some(function (part) { return !Number.isFinite(part); })) return "Date unavailable";
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString("en-PH", {
      weekday: "short", day: "numeric", month: "long", year: "numeric"
    });
  }

  function setCustomerIdentity() {
    const fullName = String(meUser.full_name || "Traveller").trim() || "Traveller";
    const initials = fullName.split(/\s+/).slice(0, 2).map(function (part) {
      return part.charAt(0);
    }).join("").toUpperCase();
    document.querySelectorAll("[data-cust-name]").forEach(function (element) {
      element.textContent = fullName;
    });
    document.querySelectorAll("[data-cust-topbar-name]").forEach(function (element) {
      element.textContent = fullName.split(/\s+/)[0];
    });
    document.querySelectorAll("[data-cust-initials]").forEach(function (element) {
      element.textContent = initials;
    });
    const welcome = document.getElementById("cust-welcome-name");
    if (welcome) welcome.textContent = fullName.split(/\s+/)[0];
  }

  function formatMoney(value) {
    const amount = Number(value);
    return Number.isFinite(amount) ? "₱" + amount.toLocaleString("en-PH", { maximumFractionDigits: 0 }) : "N/A";
  }

  function statusClass(value) {
    return String(value || "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
  }

  function setText(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = String(value == null ? "" : value);
  }

  /* Counts local calendar days until an upcoming departure. */
  function daysUntil(value) {
    const parts = String(value).split("-").map(Number);
    if (parts.length !== 3 || parts.some(function (part) { return !Number.isFinite(part); })) return null;
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const departure = new Date(parts[0], parts[1] - 1, parts[2]);
    return Math.max(0, Math.ceil((departure - today) / 86400000));
  }

  function renderOverviewInquiries(rows, packages) {
    const list = document.getElementById("cust-overview-inquiries");
    if (!rows.length) {
      list.innerHTML = '<p class="cust-muted">No inquiries yet. Send a message if you need help with a trip.</p>';
      return;
    }
    list.innerHTML = rows.slice(0, 3).map(function (row) {
      const pkg = packages.find(function (item) {
        return Number(item.package_id) === Number(row.package_id);
      });
      const title = pkg ? pkg.package_name : (row.package_id ? "Trip inquiry" : "General inquiry");
      const preview = String(row.message || "").replace(/\s+/g, " ").trim();
      const excerpt = preview.length > 110 ? preview.slice(0, 107) + "..." : preview;
      return '<article class="cust-inquiry-update"><div class="cust-inquiry-update__meta"><strong>' +
        escHtml(title) + '</strong><span class="cust-status cust-status--' + statusClass(row.inquiry_status) + '">' +
        escHtml(row.inquiry_status) + '</span></div><p>' + escHtml(excerpt) + '</p><p>' +
        escHtml(formatDate(String(row.submitted_at).slice(0, 10))) + '</p></article>';
    }).join("");
  }

  function renderFollowingTrip(booking) {
    const section = document.getElementById("cust-following-trip");
    if (!booking) {
      section.hidden = true;
      return;
    }
    section.hidden = false;
    section.innerHTML = '<p class="cust-eyebrow">Following departure</p><h2>' + escHtml(booking.package_name) +
      '</h2><p class="cust-card__copy">' + escHtml(booking.nation) + ' · ' +
      escHtml(formatDate(booking.departure_date)) + '</p><span class="cust-next-trip__countdown">Booking ' +
      escHtml(booking.reference_no) + '</span>';
  }

  /* Loads account overview counts, upcoming trips, and inquiry updates. */
  async function initializeOverview() {
    const data = await request(new URL("api/customer.php?action=overview", root).href, {
      headers: { Accept: "application/json" }
    });
    const counts = data.counts;
    document.getElementById("cust-overview-stats").innerHTML =
      '<article class="cust-card cust-stat-card"><span class="cust-stat-card__label">Total bookings</span><strong class="cust-stat-card__value">' +
      Number(counts.total) + '</strong><span class="cust-stat-card__note">Reservations on your account</span></article>' +
      '<article class="cust-card cust-stat-card"><span class="cust-stat-card__label">Upcoming trips</span><strong class="cust-stat-card__value">' +
      Number(counts.upcoming) + '</strong><span class="cust-stat-card__note">Confirmed and pending departures</span></article>' +
      '<article class="cust-card cust-stat-card"><span class="cust-stat-card__label">Cancelled bookings</span><strong class="cust-stat-card__value">' +
      Number(counts.cancelled) + '</strong><span class="cust-stat-card__note">Past cancellations</span></article>';

    const next = document.getElementById("cust-next-trip");
    if (!data.next_trip) {
      next.innerHTML = '<p class="cust-eyebrow">Next upcoming trip</p><h2>No upcoming trips yet</h2>' +
        '<p class="cust-card__copy">Your next journey starts with a destination you love.</p>' +
        '<a class="cust-btn cust-btn--primary" href="../../index.html">Explore destinations</a>';
    } else {
      const trip = data.next_trip;
      const days = daysUntil(trip.travel_date);
      next.innerHTML = '<p class="cust-eyebrow">Next upcoming trip</p><h2>' + escHtml(trip.package_name) +
        '</h2><div class="cust-next-trip__meta"><span>' + escHtml(trip.nation) + '</span><span>' +
        escHtml(formatDate(trip.travel_date)) + '</span><span>Booking ' + escHtml(trip.reference) +
        '</span></div><span class="cust-next-trip__countdown">' +
        (days === null ? "Departure date unavailable" : days === 0 ? "Departure day" : days + " days to go") +
        '</span><br><a class="cust-btn cust-btn--quiet" href="bookings.php">View my bookings</a>';
    }

    try {
      const upcoming = await request(new URL("api/customer.php?action=bookings&filter=upcoming", root).href, {
        headers: { Accept: "application/json" }
      });
      const remainingTrips = upcoming.filter(function (booking) {
        return String(booking.reference_no) !== String(data.next_trip && data.next_trip.reference);
      }).sort(function (left, right) {
        return String(left.departure_date).localeCompare(String(right.departure_date));
      });
      renderFollowingTrip(remainingTrips[0] || null);
    } catch (error) {
      const following = document.getElementById("cust-following-trip");
      following.hidden = false;
      following.innerHTML = '<p class="cust-error" role="alert">' + escHtml(error.message) + '</p>';
    }

    try {
      const results = await Promise.all([
        request(new URL("api/customer.php?action=inquiries", root).href, { headers: { Accept: "application/json" } }),
        request(new URL("api/packages.php", root).href, { headers: { Accept: "application/json" } })
      ]);
      renderOverviewInquiries(results[0], results[1]);
    } catch (error) {
      document.getElementById("cust-overview-inquiries").innerHTML =
        '<p class="cust-error" role="alert">' + escHtml(error.message) + '</p>';
    }
  }

  let bookings = [];
  let selectedBooking = null;
  let activeBookingFilter = "all";
  let bookingRequestId = 0;
  let paymentTimer = null;

  /* Loads the customer booking list for a selected filter tab. */
  async function loadBookings(filter) {
    activeBookingFilter = filter;
    const requestId = ++bookingRequestId;
    const message = document.getElementById("cust-bookings-message");
    const list = document.getElementById("cust-bookings-list");
    const title = {
      all: "All reservations",
      upcoming: "Upcoming trips",
      past: "Past trips",
      cancelled: "Cancelled bookings"
    };
    message.textContent = "";
    document.getElementById("cust-bookings-title").textContent = title[filter] || title.all;
    try {
      const rows = await request(new URL("api/customer.php?action=bookings&filter=" + encodeURIComponent(filter), root).href, {
        headers: { Accept: "application/json" }
      });
      if (requestId !== bookingRequestId) return;
      bookings = rows;
      document.getElementById("cust-bookings-count").textContent =
        bookings.length + (bookings.length === 1 ? " booking" : " bookings");
      renderBookings();
    } catch (error) {
      if (requestId !== bookingRequestId) return;
      message.textContent = error.message;
      document.getElementById("cust-bookings-count").textContent = "0 bookings";
      list.innerHTML = '<tr class="cust-empty-row"><td colspan="8">Bookings could not be loaded.</td></tr>';
    }
  }

  /* Renders customer reservations into the accessible bookings table. */
  function renderBookings() {
    const list = document.getElementById("cust-bookings-list");
    list.textContent = "";
    if (bookings.length === 0) {
      list.innerHTML = '<tr class="cust-empty-row"><td colspan="8">No bookings match this filter.</td></tr>';
      return;
    }
    bookings.forEach(function (booking) {
      const row = document.createElement("tr");
      row.innerHTML =
        '<td class="cust-table__package"><strong>' + escHtml(booking.package_name) + '</strong><span>' +
        escHtml(booking.nation) + '</span></td><td class="cust-table__reference">' +
        escHtml(booking.reference_no) + '</td><td>' + escHtml(formatDate(booking.departure_date)) +
        '</td><td>' + Number(booking.num_guests) + '</td><td class="cust-table__total">' +
        escHtml(formatMoney(booking.total_amount)) + '</td><td><span class="cust-status cust-status--' +
        statusClass(booking.booking_status) + '">' + escHtml(booking.booking_status) + '</span></td>' +
        '<td><span class="cust-status cust-status--' + statusClass(booking.payment_status) + '">' +
        escHtml(booking.payment_status) + '</span></td>';
      const actionCell = document.createElement("td");
      actionCell.className = "cust-table__action";
      const button = document.createElement("button");
      button.className = "cust-btn";
      button.type = "button";
      button.textContent = "View details";
      button.setAttribute("aria-label", "View details for " + String(booking.package_name || "booking"));
      button.addEventListener("click", function () { openBooking(booking); });
      actionCell.appendChild(button);
      row.appendChild(actionCell);
      list.appendChild(row);
    });
  }

  function renderPassengerRows(passengers) {
    const body = document.getElementById("cust-detail-passengers");
    body.textContent = "";
    if (!passengers.length) {
      body.innerHTML = '<tr class="cust-empty-row"><td colspan="4">Passenger details are not available.</td></tr>';
      return;
    }
    passengers.forEach(function (passenger) {
      const row = document.createElement("tr");
      [passenger.full_name, passenger.age, passenger.contact_number, passenger.notes || "—"].forEach(function (value) {
        const cell = document.createElement("td");
        cell.textContent = String(value == null ? "—" : value);
        row.appendChild(cell);
      });
      body.appendChild(row);
    });
  }

  function renderPaymentCountdown(booking) {
    const countdown = document.getElementById("cust-detail-countdown");
    const total = Number(booking.total_amount) || 0;
    const paid = Number(booking.amount_paid) || 0;
    countdown.classList.remove("cust-countdown--overdue");
    if (paid >= total || booking.payment_status === "Paid") {
      countdown.textContent = "Paid in full.";
      return;
    }
    const parts = String(booking.due_date || "").split("-").map(Number);
    if (parts.length !== 3 || parts.some(function (part) { return !Number.isFinite(part); })) {
      countdown.textContent = "Payment deadline unavailable.";
      return;
    }
    const deadline = new Date(parts[0], parts[1] - 1, parts[2] + 1).getTime();
    const remaining = deadline - Date.now();
    if (remaining <= 0 || booking.payment_status === "Overdue") {
      countdown.textContent = "Overdue — payment deadline passed.";
      countdown.classList.add("cust-countdown--overdue");
      return;
    }
    const seconds = Math.floor(remaining / 1000);
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const remainder = seconds % 60;
    countdown.textContent = "Time remaining: " + days + "d " +
      String(hours).padStart(2, "0") + "h " + String(minutes).padStart(2, "0") +
      "m " + String(remainder).padStart(2, "0") + "s";
  }

  function startPaymentCountdown(booking) {
    window.clearInterval(paymentTimer);
    renderPaymentCountdown(booking);
    if (booking.payment_status !== "Paid" && booking.payment_status !== "Overdue" &&
        Number(booking.amount_paid) < Number(booking.total_amount)) {
      paymentTimer = window.setInterval(function () {
        renderPaymentCountdown(booking);
        if (document.getElementById("cust-detail-countdown").classList.contains("cust-countdown--overdue")) {
          window.clearInterval(paymentTimer);
          paymentTimer = null;
        }
      }, 1000);
    }
  }

  function setPassengerMessage(text, success) {
    const message = document.getElementById("cust-passenger-message");
    message.textContent = text;
    message.classList.toggle("cust-message--success", Boolean(success));
  }

  function startPassengerEdit(booking) {
    const body = document.getElementById("cust-passenger-edit-rows");
    const editor = document.getElementById("cust-passenger-editor");
    const formMessage = document.getElementById("cust-passenger-form-message");
    body.textContent = "";
    formMessage.textContent = "";
    (Array.isArray(booking.passengers) ? booking.passengers : []).forEach(function (passenger, index) {
      const row = document.createElement("tr");
      [
        ["full_name", "text", 60],
        ["age", "number", 3],
        ["contact_number", "tel", 15],
        ["notes", "text", 255]
      ].forEach(function (field) {
        const cell = document.createElement("td");
        const input = document.createElement(field[0] === "notes" ? "textarea" : "input");
        input.className = field[0] === "notes" ? "cust-textarea" : "cust-input";
        if (field[0] !== "notes") input.type = field[1];
        input.name = "passenger-" + index + "-" + field[0];
        input.dataset.field = field[0];
        input.maxLength = field[2];
        input.value = String(passenger[field[0]] == null ? "" : passenger[field[0]]);
        input.setAttribute("aria-label", "Passenger " + (index + 1) + " " + field[0].replace("_", " "));
        if (field[0] !== "notes") input.required = true;
        if (field[0] === "age") {
          input.min = "0";
          input.max = "120";
          input.step = "1";
        }
        cell.appendChild(input);
        row.appendChild(cell);
      });
      body.appendChild(row);
    });
    editor.hidden = false;
    document.getElementById("cust-passenger-edit").hidden = true;
    setPassengerMessage("", false);
  }

  async function savePassengerEdit(event) {
    event.preventDefault();
    if (!selectedBooking) return;
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    const submit = form.querySelector('button[type="submit"]');
    const message = document.getElementById("cust-passenger-form-message");
    const rows = Array.from(document.querySelectorAll("#cust-passenger-edit-rows tr"));
    const passengers = rows.map(function (row) {
      const passenger = {};
      row.querySelectorAll("[data-field]").forEach(function (field) {
        passenger[field.dataset.field] = field.value.trim();
      });
      passenger.age = Number(passenger.age);
      return passenger;
    });
    submit.disabled = true;
    message.textContent = "";
    try {
      await request(new URL("api/customer.php?action=passengers", root).href, {
        method: "PUT",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
        body: JSON.stringify({ booking_id: selectedBooking.booking_id, passengers: passengers })
      });
      selectedBooking.passengers = passengers;
      renderPassengerRows(passengers);
      document.getElementById("cust-passenger-editor").hidden = true;
      document.getElementById("cust-passenger-edit").hidden = false;
      setPassengerMessage("Passenger details updated.", true);
    } catch (error) {
      message.textContent = error.message;
    } finally {
      submit.disabled = false;
    }
  }

  /* Shows one booking in a native details dialog and enables cancellation if allowed. */
  function openBooking(booking) {
    selectedBooking = booking;
    const dialog = document.getElementById("cust-booking-dialog");
    const cancel = document.getElementById("cust-booking-cancel");
    const status = document.getElementById("cust-detail-status");
    const image = document.getElementById("cust-detail-image");
    const total = Number(booking.total_amount) || 0;
    const paid = Number(booking.amount_paid) || 0;
    const guests = Number(booking.num_guests) || 0;
    const durationDays = Number(booking.duration_days);
    const durationNights = Number(booking.duration_nights);
    cancel.hidden = booking.booking_status !== "Pending";
    const passengerEditButton = document.getElementById("cust-passenger-edit");
    const passengerEditor = document.getElementById("cust-passenger-editor");
    const departureDays = daysUntil(booking.departure_date);
    passengerEditButton.hidden = departureDays === null || departureDays < 7 ||
      !["Pending", "Confirmed"].includes(booking.booking_status);
    passengerEditor.hidden = true;
    setPassengerMessage("", false);

    setText("cust-detail-reference", "Reference " + booking.reference_no + " · Invoice " + booking.invoice_no);
    setText("cust-detail-destination", booking.nation);
    setText("cust-detail-departure", formatDate(booking.departure_date));
    setText("cust-detail-duration", Number.isFinite(durationDays) ?
      durationDays + " days" + (Number.isFinite(durationNights) && durationNights > 0 ? " · " + durationNights + " nights" : "") :
      "Duration not available");
    setText("cust-detail-travellers", guests + (guests === 1 ? " traveller" : " travellers"));
    setText("cust-detail-package-name", booking.package_name);
    setText("cust-detail-description", booking.description || "Package details are not available.");
    setText("cust-detail-side-nation", booking.nation);
    setText("cust-detail-side-copy", booking.image_alt || "Explore the landscapes of " + booking.nation + ".");
    setText("cust-detail-unit", formatMoney(booking.base_price));
    setText("cust-detail-guests", guests + (guests === 1 ? " traveller" : " travellers"));
    setText("cust-detail-paid", formatMoney(paid));
    setText("cust-detail-due", formatMoney(Math.max(0, total - paid)));
    setText("cust-detail-total", formatMoney(total));
    setText("cust-detail-payment", "Payment status: " + booking.payment_status + " · Due date: " + formatDate(booking.due_date));
    startPaymentCountdown(booking);
    status.className = "cust-status cust-status--" + statusClass(booking.booking_status);
    status.textContent = booking.booking_status;

    if (booking.image) {
      image.src = new URL(booking.image, root).href;
      image.alt = booking.image_alt || (booking.nation + " destination");
      image.hidden = false;
    } else {
      image.removeAttribute("src");
      image.alt = "";
      image.hidden = true;
    }

    const stops = document.getElementById("cust-detail-stops");
    stops.textContent = "";
    const stopNames = String(booking.featured_stops || "").split(/[;\r\n]+/).map(function (stop) {
      return stop.trim();
    }).filter(Boolean);
    (stopNames.length ? stopNames : ["Itinerary details are not available."]).forEach(function (stop) {
      const item = document.createElement("li");
      item.textContent = stop;
      stops.appendChild(item);
    });

    const passengerRows = Array.isArray(booking.passengers) ? booking.passengers : [];
    renderPassengerRows(passengerRows);

    const items = document.getElementById("cust-detail-items");
    items.textContent = "";
    (Array.isArray(booking.items) ? booking.items : []).forEach(function (line) {
      const item = document.createElement("li");
      item.textContent = line.description + " · " + line.quantity + " x " +
        formatMoney(line.unit_price) + " = " + formatMoney(line.line_total);
      items.appendChild(item);
    });
    dialog.showModal();
  }

  /* Initializes booking tabs, details, and confirmed cancellation. */
  function initializeBookings() {
    const dialog = document.getElementById("cust-booking-dialog");
    function closeDialog() {
      if (dialog.open) dialog.close();
      window.clearInterval(paymentTimer);
      paymentTimer = null;
    }
    document.getElementById("cust-booking-close").addEventListener("click", closeDialog);
    document.getElementById("cust-booking-close-bottom").addEventListener("click", closeDialog);
    document.getElementById("cust-passenger-edit").addEventListener("click", function () {
      if (selectedBooking) startPassengerEdit(selectedBooking);
    });
    document.getElementById("cust-passenger-edit-cancel").addEventListener("click", function () {
      document.getElementById("cust-passenger-editor").hidden = true;
      document.getElementById("cust-passenger-edit").hidden = false;
      setPassengerMessage("", false);
    });
    document.getElementById("cust-passenger-form").addEventListener("submit", savePassengerEdit);
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) closeDialog();
    });
    dialog.addEventListener("close", function () {
      window.clearInterval(paymentTimer);
      paymentTimer = null;
    });
    document.getElementById("cust-booking-cancel").addEventListener("click", async function () {
      if (!selectedBooking || !window.confirm("Cancel this booking? This cannot be undone.")) return;
      try {
        await request(new URL("api/customer.php?action=cancel-booking", root).href, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({ booking_id: selectedBooking.booking_id })
        });
        closeDialog();
        await loadBookings(activeBookingFilter);
      } catch (error) {
        document.getElementById("cust-bookings-message").textContent = error.message;
      }
    });
    document.querySelectorAll("[data-cust-filter]").forEach(function (tab) {
      tab.addEventListener("click", function () {
        document.querySelectorAll("[data-cust-filter]").forEach(function (item) {
          item.classList.toggle("is-active", item === tab);
          item.setAttribute("aria-pressed", item === tab ? "true" : "false");
        });
        loadBookings(tab.dataset.custFilter);
      });
    });
    loadBookings("all");
  }

  /* Loads the editable customer fields and wires profile and password updates. */
  async function initializeProfile() {
    const data = await request(new URL("api/customer.php?action=profile", root).href, { headers: { Accept: "application/json" } });
    document.getElementById("cust-profile-name").value = data.full_name;
    document.getElementById("cust-profile-email").value = data.email;
    document.getElementById("cust-profile-contact").value = data.contact_number;
    setText("cust-profile-summary-email", data.email);
    setText("cust-profile-summary-contact", data.contact_number);

    document.getElementById("cust-profile-form").addEventListener("submit", async function (event) {
      event.preventDefault();
      const message = document.getElementById("cust-profile-message");
      const form = new FormData(event.currentTarget);
      const fullName = String(form.get("full_name") || "").trim();
      try {
        await request(new URL("api/customer.php?action=profile", root).href, {
          method: "PUT",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({
            full_name: fullName,
            contact_number: String(form.get("contact_number") || "").trim()
          })
        });
        meUser.full_name = fullName;
        setCustomerIdentity();
        setText("cust-profile-summary-contact", String(form.get("contact_number") || "").trim());
        message.className = "cust-message cust-message--success";
        message.textContent = "Profile updated.";
      } catch (error) {
        message.className = "cust-message";
        message.textContent = error.message;
      }
    });

    document.getElementById("cust-password-form").addEventListener("submit", async function (event) {
      event.preventDefault();
      const message = document.getElementById("cust-password-message");
      const formElement = event.currentTarget;
      const form = new FormData(formElement);
      const password = String(form.get("new_password") || "");
      if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
        message.textContent = "Password must contain at least 8 characters, a letter, and a number.";
        return;
      }
      try {
        await request(new URL("api/customer.php?action=password", root).href, {
          method: "PUT",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({
            current_password: String(form.get("current_password") || ""),
            new_password: password
          })
        });
        message.className = "cust-message cust-message--success";
        message.textContent = "Password changed.";
        formElement.reset();
      } catch (error) {
        message.className = "cust-message";
        message.textContent = error.message;
      }
    });

  }

  /* Sends and lists customer inquiries. */
  async function initializeInquiries() {
    const packageSelect = document.getElementById("cust-inquiry-package");
    const message = document.getElementById("cust-inquiry-status");
    let packages = [];
    try {
      packages = await request(new URL("api/packages.php", root).href, {
        headers: { Accept: "application/json" }
      });
      packages.forEach(function (pkg) {
        const option = document.createElement("option");
        option.value = String(pkg.package_id);
        option.textContent = pkg.package_name;
        packageSelect.appendChild(option);
      });
    } catch (error) {
      message.textContent = error.message;
    }

    async function load() {
      const list = document.getElementById("cust-inquiries-list");
      list.textContent = "";
      let rows;
      try {
        rows = await request(new URL("api/customer.php?action=inquiries", root).href, {
          headers: { Accept: "application/json" }
        });
      } catch (error) {
        const problem = document.createElement("article");
        problem.className = "cust-card cust-inquiry-card";
        problem.setAttribute("role", "alert");
        problem.textContent = error.message;
        list.appendChild(problem);
        return;
      }
      if (rows.length === 0) {
        const empty = document.createElement("article");
        empty.className = "cust-card cust-inquiry-card";
        empty.textContent = "No inquiries yet. Send a message if you need help with a trip.";
        list.appendChild(empty);
        return;
      }
      rows.forEach(function (row) {
        const card = document.createElement("article");
        card.className = "cust-card cust-inquiry-card";
        const heading = document.createElement("div");
        heading.className = "cust-inquiry-card__heading";
        const title = document.createElement("h3");
        const packageRow = packages.find(function (pkg) {
          return Number(pkg.package_id) === Number(row.package_id);
        });
        title.textContent = packageRow ? packageRow.package_name : "General inquiry";
        const body = document.createElement("p");
        body.className = "cust-inquiry-card__message";
        body.textContent = row.message;
        const status = document.createElement("span");
        status.className = "cust-status cust-status--" + statusClass(row.inquiry_status);
        status.textContent = row.inquiry_status;
        const date = document.createElement("p");
        date.className = "cust-inquiry-card__date";
        date.textContent = "Submitted " + formatDate(String(row.submitted_at).slice(0, 10));
        heading.appendChild(title);
        heading.appendChild(status);
        card.appendChild(heading);
        card.appendChild(body);
        card.appendChild(date);
        list.appendChild(card);
      });
    }
    document.getElementById("cust-inquiry-form").addEventListener("submit", async function (event) {
      event.preventDefault();
      const formElement = event.currentTarget;
      const form = new FormData(formElement);
      try {
        await request(new URL("api/customer.php?action=inquiries", root).href, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({
            package_id: String(form.get("package_id") || ""),
            message: String(form.get("message") || "").trim()
          })
        });
        message.className = "cust-message cust-message--success";
        message.textContent = "Inquiry sent.";
        formElement.reset();
        await load();
      } catch (error) {
        message.className = "cust-message";
        message.textContent = error.message;
      }
    });
    await load();
  }

  /* Starts the account page after a server-side guard has confirmed the session. */
  async function initialize() {
    if (!(await initializeSession())) return;
    document.querySelectorAll("[data-cust-signout]").forEach(function (button) {
      button.addEventListener("click", signOut);
    });
    if (page === "overview") await initializeOverview();
    if (page === "bookings") initializeBookings();
    if (page === "profile") await initializeProfile();
    if (page === "inquiries") await initializeInquiries();
  }

  initialize();
})();
