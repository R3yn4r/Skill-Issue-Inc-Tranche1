/* Loads SQL-computed dashboard totals and recent activity for the admin overview. */
(function () {
  "use strict";

  const data = window.TTAdmin.data;
  const el = window.TTAdmin.ui.el;
  const toast = window.TTAdmin.ui.toast;

  /* Sets visible dashboard copy without inserting untrusted HTML. */
  function setText(id, value) {
    const node = document.getElementById(id);
    if (node) {
      node.textContent = String(value);
    }
  }

  /* Returns a status pill class for the overview's recent booking rows. */
  function pillClass(status) {
    if (status === "Pending") {
      return "ad-pill ad-pill--pending";
    }
    if (status === "Rejected" || status === "Cancelled") {
      return "ad-pill ad-pill--bad";
    }
    return "ad-pill";
  }

  /* Renders the four overview summary values and attention counts from SQL totals. */
  function renderStats(summary) {
    setText("ov-pending", summary.pendingBookings);
    setText("ov-confirmed", summary.confirmedBookings);
    setText("ov-inquiries", summary.newInquiries);
    setText("ov-payments", data.formatPeso(summary.paidTotal));
    setText("ov-payments-note", "Across " + summary.paidBookings + " paid " +
      (summary.paidBookings === 1 ? "booking" : "bookings"));
    setText("ov-attn-pending", summary.pendingBookings);
    setText("ov-attn-inquiries", summary.newInquiries);
    setText("ov-attn-payment", summary.awaitingPayment);
  }

  /* Renders the five newest database bookings with their required customer and invoice references. */
  function renderRecent(bookings) {
    const body = document.getElementById("ov-recent");
    body.textContent = "";
    bookings.forEach(function (booking) {
      const row = document.createElement("tr");
      const client = el("td", "ad-td-main");
      client.appendChild(el("p", "ad-cell-strong", booking.client));
      client.appendChild(el("p", "ad-cell-sub",
        booking.reference + " · " + booking.customerType));
      row.appendChild(client);
      const nation = el("td", "", booking.nation);
      nation.dataset.label = "Nation";
      row.appendChild(nation);
      const date = el("td", "ad-cell-small", data.formatDate(booking.travelDate));
      date.dataset.label = "Travel date";
      row.appendChild(date);
      const status = el("td");
      status.dataset.label = "Status";
      status.appendChild(el("span", pillClass(booking.bookingStatus), booking.bookingStatus));
      row.appendChild(status);
      body.appendChild(row);
    });
    setText("ov-recent-note", bookings.length
      ? "Showing the " + bookings.length + " most recent booking requests."
      : "No booking requests yet.");
  }

  /* Renders three upcoming departures using each departure's actual capacity. */
  function renderDepartures(departures) {
    const list = document.getElementById("ov-departures");
    list.textContent = "";
    departures.forEach(function (item) {
      const percent = item.capacity > 0
        ? Math.min(100, Math.round((item.held / item.capacity) * 100)) : 0;
      const row = document.createElement("li");
      const meta = el("div", "ad-dep__meta");
      const left = el("div");
      left.appendChild(el("p", "ad-dep__date", data.formatDate(item.travelDate, false)));
      left.appendChild(el("p", "ad-dep__name", item.packageName + " · " + item.nation));
      meta.appendChild(left);
      meta.appendChild(el("p", "ad-dep__count", item.held + " / " + item.capacity + " held"));
      row.appendChild(meta);
      const bar = el("div", "ad-bar");
      bar.setAttribute("role", "img");
      bar.setAttribute("aria-label", percent + " percent of seats held");
      const fill = el("span", "ad-bar__fill" + (percent >= 100 ? " ad-bar__fill--full" : ""));
      fill.style.width = percent + "%";
      bar.appendChild(fill);
      row.appendChild(bar);
      list.appendChild(row);
    });
    setText("ov-departures-note", departures.length
      ? "Seat availability for scheduled departures."
      : "No departures scheduled yet.");
  }

  /* Displays today's date in the admin dashboard heading. */
  function renderDate() {
    const now = new Date();
    const text = String(now.getDate()).padStart(2, "0") + " " +
      now.toLocaleDateString("en-GB", { month: "short" }) + " " + now.getFullYear();
    setText("ov-today", "Today · " + text);
  }

  /* Fetches the protected dashboard response and draws its SQL-derived sections. */
  async function loadDashboard() {
    try {
      await data.ready;
      const result = await data.request("dashboard.php");
      renderStats(result.summary);
      renderRecent(result.recentBookings);
      renderDepartures(result.upcomingDepartures);
    } catch (error) {
      toast(error.message || "The admin dashboard could not be loaded.", true);
    }
  }

  /* Starts the database-backed admin overview after shared session data is ready. */
  function initialize() {
    renderDate();
    loadDashboard();
  }

  initialize();
})();
