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
        '<br><span class="cust-status">' + escHtml(booking.booking_status) + '</span> · ' + escHtml(booking.reference) + '</div>';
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
    cancel.hidden = !(days > 3 && ["Pending", "Confirmed"].includes(booking.booking_status));
    document.getElementById("cust-booking-details").innerHTML =
      '<h2>' + escHtml(booking.package_name) + '</h2>' +
      '<p class="cust-card__copy">Reference: ' + escHtml(booking.reference) +
      '<br>Nation: ' + escHtml(booking.nation) +
      '<br>Departure: ' + escHtml(formatDate(booking.travel_date)) +
      '<br>Guests: ' + escHtml(booking.guests) +
      '<br>Total: ₱' + Number(booking.total_price).toLocaleString("en-PH") +
      '<br>Booking status: ' + escHtml(booking.booking_status) +
      '<br>Payment status: ' + escHtml(booking.payment_status) +
      '<br>Notes: ' + escHtml(booking.notes || "None") + '</p>';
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
          body: JSON.stringify({ id: selectedBooking.id })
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

  /* Loads and validates profile edits, password changes, and account deletion. */
  async function initializeProfile() {
    const data = await request(new URL("api/customer.php?action=profile", root).href, { headers: { Accept: "application/json" } });
    document.getElementById("cust-profile-name").value = data.full_name;
    document.getElementById("cust-profile-email").value = data.email;
    document.getElementById("cust-profile-phone").value = data.phone || "";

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
            email: String(form.get("email") || "").trim(),
            phone: String(form.get("phone") || "").trim()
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

    const deleteDialog = document.getElementById("cust-delete-dialog");
    document.getElementById("cust-delete-account").addEventListener("click", function () { deleteDialog.showModal(); });
    document.getElementById("cust-delete-close").addEventListener("click", function () { deleteDialog.close(); });
    document.getElementById("cust-delete-confirm").addEventListener("click", async function () {
      try {
        await request(new URL("api/customer.php?action=account", root).href, {
          method: "DELETE",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: "{}"
        });
        window.location.href = new URL("html/customer-signin.html", root).href;
      } catch (error) {
        document.getElementById("cust-profile-message").textContent = error.message;
        deleteDialog.close();
      }
    });
  }

  /* Sends and lists customer inquiries. */
  async function initializeInquiries() {
    async function load() {
      const rows = await request(new URL("api/customer.php?action=inquiries", root).href, { headers: { Accept: "application/json" } });
      const list = document.getElementById("cust-inquiries-list");
      list.textContent = "";
      if (rows.length === 0) {
        list.innerHTML = '<article class="cust-card">No inquiries yet.</article>';
        return;
      }
      rows.forEach(function (row) {
        const card = document.createElement("article");
        card.className = "cust-card";
        card.innerHTML = '<h3>' + escHtml(row.subject) + '</h3>' +
          '<p class="cust-card__copy">' + escHtml(row.message) + '</p>' +
          '<p class="cust-muted">Status: ' + escHtml(row.status) +
          (row.admin_reply ? '<br>Reply: ' + escHtml(row.admin_reply) : "") + '</p>';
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
            subject: String(form.get("subject") || "").trim(),
            booking_reference: String(form.get("booking_reference") || "").trim(),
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
