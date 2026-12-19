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
    if (parts.length !== 3) return "";
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString("en-PH", {
      weekday: "short", day: "numeric", month: "long", year: "numeric"
    });
  }

  /* Counts local calendar days until an upcoming departure. */
  function daysUntil(value) {
    const parts = String(value).split("-").map(Number);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const departure = new Date(parts[0], parts[1] - 1, parts[2]);
    return Math.max(0, Math.ceil((departure - today) / 86400000));
  }

  /* Loads account overview counts and the next upcoming trip. */
  async function initializeOverview() {
    const welcome = document.getElementById("cust-welcome-name");
    welcome.textContent = meUser.full_name.split(/\s+/)[0];
    const data = await request(new URL("api/customer.php?action=overview", root).href, { headers: { Accept: "application/json" } });
    document.getElementById("cust-overview-stats").innerHTML =
      '<article class="cust-card"><span class="cust-card__label">Total bookings</span><strong class="cust-card__value">' + data.counts.total +
      '</strong></article><article class="cust-card"><span class="cust-card__label">Upcoming trips</span><strong class="cust-card__value">' +
      data.counts.upcoming + '</strong></article><article class="cust-card"><span class="cust-card__label">Cancelled</span><strong class="cust-card__value">' +
      data.counts.cancelled + '</strong></article>';
    const next = document.getElementById("cust-next-trip");
    if (!data.next_trip) {
      next.innerHTML = '<h2>No upcoming trip</h2><p class="cust-card__copy">Choose a nation and plan your next expedition.</p>';
      return;
    }
    const trip = data.next_trip;
    next.innerHTML =
      '<p class="cust-card__label">Next upcoming trip</p><h2>' + escHtml(trip.package_name) + '</h2>' +
      '<p class="cust-card__copy">' + escHtml(trip.nation) + ' · ' + escHtml(formatDate(trip.travel_date)) +
      '<br><strong>' + daysUntil(trip.travel_date) + ' days to go</strong></p>';
  }

  let bookings = [];
  let selectedBooking = null;

  /* Loads the customer booking list for a selected filter tab. */
  async function loadBookings(filter) {
    const message = document.getElementById("cust-bookings-message");
    message.textContent = "";
    try {
      bookings = await request(new URL("api/customer.php?action=bookings&filter=" + encodeURIComponent(filter), root).href, {
        headers: { Accept: "application/json" }
      });
      renderBookings();
    } catch (error) {
      message.textContent = error.message;
    }
  }

  /* Renders booking cards and details actions. */
  function renderBookings() {
    const list = document.getElementById("cust-bookings-list");
    list.textContent = "";
    if (bookings.length === 0) {
      list.innerHTML = '<article class="cust-card">No bookings match this filter.</article>';
      return;
    }
    bookings.forEach(function (booking) {
      const card = document.createElement("article");
      card.className = "cust-card cust-booking";
      const left = document.createElement("div");
      left.innerHTML = '<div class="cust-booking__title">' + escHtml(booking.package_name) + '</div>' +
        '<div class="cust-booking__meta">' + escHtml(booking.nation) + ' · ' + escHtml(formatDate(booking.travel_date)) +
        '<br><span class="cust-status">' + escHtml(booking.booking_status) + '</span> · ' + escHtml(booking.reference_no) + '</div>';
      const button = document.createElement("button");
      button.className = "cust-btn";
      button.type = "button";
      button.textContent = "View details";
      button.addEventListener("click", function () { openBooking(booking); });
      card.appendChild(left);
      card.appendChild(button);
      list.appendChild(card);
    });
  }

  /* Shows one booking in a native details dialog and enables cancellation if allowed. */
  function openBooking(booking) {
    selectedBooking = booking;
    const dialog = document.getElementById("cust-booking-dialog");
    const cancel = document.getElementById("cust-booking-cancel");
    const parts = String(booking.travel_date).split("-").map(Number);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const departure = new Date(parts[0], parts[1] - 1, parts[2]);
    const days = Math.ceil((departure - today) / 86400000);
    cancel.hidden = booking.booking_status !== "Pending";
    const itemLines = (booking.items || []).map(function (item) {
      return '<br>' + escHtml(item.description) + ': ' + escHtml(item.quantity) +
        ' × ₱' + Number(item.unit_price).toLocaleString("en-PH") +
        ' = ₱' + Number(item.line_total).toLocaleString("en-PH");
    }).join("");
    const passengerLines = (booking.passengers || []).map(function (passenger) {
      return '<br>' + escHtml(passenger.full_name) + ' (age ' + escHtml(passenger.age) + ')';
    }).join("");
    document.getElementById("cust-booking-details").innerHTML =
      '<h2>' + escHtml(booking.package_name) + '</h2>' +
      '<p class="cust-card__copy">Reference: ' + escHtml(booking.reference_no) +
      '<br>Invoice: ' + escHtml(booking.invoice_no) +
      '<br>Nation: ' + escHtml(booking.nation) +
      '<br>Departure: ' + escHtml(formatDate(booking.travel_date)) +
      '<br>Guests: ' + escHtml(booking.num_guests) +
      '<br>Total: ₱' + Number(booking.total_amount).toLocaleString("en-PH") +
      itemLines +
      '<br>Invoice due: ' + escHtml(formatDate(booking.due_date)) +
      '<br>Booking status: ' + escHtml(booking.booking_status) +
      '<br>Payment status: ' + escHtml(booking.payment_status) +
      '<br>Passengers: ' + (passengerLines || "<br>None") + '</p>';
    dialog.showModal();
  }

  /* Initializes booking tabs, details, and confirmed cancellation. */
  function initializeBookings() {
    document.getElementById("cust-booking-close").addEventListener("click", function () {
      document.getElementById("cust-booking-dialog").close();
    });
    document.getElementById("cust-booking-cancel").addEventListener("click", async function () {
      if (!selectedBooking || !window.confirm("Cancel this booking? This cannot be undone.")) return;
      try {
        await request(new URL("api/customer.php?action=cancel-booking", root).href, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({ booking_id: selectedBooking.booking_id })
        });
        document.getElementById("cust-booking-dialog").close();
        loadBookings(document.querySelector(".cust-tab.is-active").dataset.custFilter);
      } catch (error) {
        document.getElementById("cust-bookings-message").textContent = error.message;
      }
    });
    document.querySelectorAll("[data-cust-filter]").forEach(function (tab) {
      tab.addEventListener("click", function () {
        document.querySelectorAll("[data-cust-filter]").forEach(function (item) { item.classList.toggle("is-active", item === tab); });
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

    document.getElementById("cust-profile-form").addEventListener("submit", async function (event) {
      event.preventDefault();
      const message = document.getElementById("cust-profile-message");
      const form = new FormData(event.currentTarget);
      try {
        await request(new URL("api/customer.php?action=profile", root).href, {
          method: "PUT",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify({
            full_name: String(form.get("full_name") || "").trim(),
            contact_number: String(form.get("contact_number") || "").trim()
          })
        });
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
      const form = new FormData(event.currentTarget);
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
        event.currentTarget.reset();
      } catch (error) {
        message.className = "cust-message";
        message.textContent = error.message;
      }
    });

  }

  /* Sends and lists customer inquiries. */
  async function initializeInquiries() {
    const packages = await request(new URL("api/packages.php", root).href, {
      headers: { Accept: "application/json" }
    });
    const packageSelect = document.getElementById("cust-inquiry-package");
    packages.forEach(function (pkg) {
      const option = document.createElement("option");
      option.value = String(pkg.package_id);
      option.textContent = pkg.package_name;
      packageSelect.appendChild(option);
    });

    async function load() {
      const rows = await request(new URL("api/customer.php?action=inquiries", root).href, { headers: { Accept: "application/json" } });
      const list = document.getElementById("cust-inquiries-list");
      list.textContent = "";
      if (rows.length === 0) {
        const empty = document.createElement("article");
        empty.className = "cust-card";
        empty.textContent = "No inquiries yet.";
        list.appendChild(empty);
        return;
      }
      rows.forEach(function (row) {
        const card = document.createElement("article");
        card.className = "cust-card";
        const title = document.createElement("h3");
        const packageRow = packages.find(function (pkg) {
          return Number(pkg.package_id) === Number(row.package_id);
        });
        title.textContent = packageRow ? packageRow.package_name : "General inquiry";
        const body = document.createElement("p");
        body.className = "cust-card__copy";
        body.textContent = row.message;
        const status = document.createElement("p");
        status.className = "cust-muted";
        status.textContent = "Status: " + row.inquiry_status +
          " · Submitted " + formatDate(String(row.submitted_at).slice(0, 10));
        card.appendChild(title);
        card.appendChild(body);
        card.appendChild(status);
        list.appendChild(card);
      });
    }
    document.getElementById("cust-inquiry-form").addEventListener("submit", async function (event) {
      event.preventDefault();
      const message = document.getElementById("cust-inquiry-status");
      const form = new FormData(event.currentTarget);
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
        event.currentTarget.reset();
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
