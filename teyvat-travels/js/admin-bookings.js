/* Bookings page (#/admin-bookings): summary strip, filters, table, detail dialog, and booking creation.
   Rendered inside view-admin-bookings in index.html.
   Depends on: window.TTAdmin.data (admin-data.js),
               window.TTAdminAvailability (admin-availability.js). */
(function () {
  "use strict";

  /* Module-level state. */
  var packages = [];           // current packages array supplied by the admin view
  var filteredBookings = [];   // the last filtered + sorted list, used by CSV export
  var selectedReference = "";  // reference of the booking open in the detail dialog
  var sortKey = "createdAt";   // current sort column
  var sortAsc = false;         // true = ascending
  var toastTimer = null;
  var detailCountdownTimer = null;
  var currentDetail = null;
  var isBound = false;

  /* =========================================================
     Helpers
     ========================================================= */

  /* Returns document.getElementById(id). Used throughout this file. */
  function byId(id) {
    return document.getElementById(id);
  }

  /* Returns the shared database API, throwing if unavailable. */
  function data() {
    if (!window.TTAdmin || !window.TTAdmin.data) {
      throw new Error("Booking data is unavailable.");
    }
    return window.TTAdmin.data;
  }

  /* Escapes a value for safe insertion into HTML. Used wherever innerHTML is built. */
  function escHtml(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  /* =========================================================
     Package helpers
     ========================================================= */

  /* Normalizes package IDs from the current API and legacy admin data shapes. */
  function packageId(pkg) {
    return String(pkg.id !== undefined ? pkg.id : pkg.package_id);
  }

  /* Finds a package object by its id string, or returns null. Called when rendering rows and the detail dialog. */
  function packageFor(id) {
    return packages.find(function (pkg) {
      return packageId(pkg) === String(id);
    }) || null;
  }

  /* Returns a readable title for a package, falling back gracefully. */
  function packageName(pkg) {
    return pkg ? (pkg.title || pkg.package_name || "Package unavailable") : "Package unavailable";
  }

  /* Returns the nation name for a package. */
  function packageNation(pkg) {
    return pkg ? (pkg.nation || "") : "";
  }

  /* Returns the package code, falling back to the id if no code is stored. */
  function packageCode(pkg, fallback) {
    return pkg ? (pkg.packageCode || pkg.package_code || packageId(pkg)) : fallback;
  }

  /* =========================================================
     Booking helpers
     ========================================================= */

  /* Calculates the total for a booking, using the live package price when available. */
  function totalFor(booking, pkg) {
    var total = Number(booking.total);
    return Number.isFinite(total) && total >= 0 ? total : 0;
  }

  /* Formats a number as Philippine peso, e.g. ₱25,000. */
  function formatPeso(amount) {
    return "₱" + Number(amount).toLocaleString("en-PH", {
      minimumFractionDigits: 0,
      maximumFractionDigits: 2
    });
  }

  /* Formats a YYYY-MM-DD string as a readable date without time zone shifting.
     longMonth=true gives "December", false gives "Dec". */
  function formatDate(value, longMonth) {
    if (!value) { return "—"; }
    var parts = value.split("-").map(Number);
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString("en-GB", {
      day: "2-digit",
      month: longMonth ? "long" : "short",
      year: "numeric"
    });
  }

  /* Formats an ISO-8601 timestamp (createdAt) as a short readable date. */
  function formatCreatedAt(iso) {
    if (!iso) { return "—"; }
    var d = new Date(iso);
    return isNaN(d.getTime()) ? "—" : d.toLocaleDateString("en-GB", {
      day: "2-digit", month: "short", year: "numeric"
    });
  }

  /* =========================================================
     Summary strip (above filters)
     Renders total, pending, confirmed counts and confirmed revenue.
     Visible at the top of the Bookings view (#/admin-bookings).
     ========================================================= */

  /* Updates the four stat cells in the summary strip from the full (unfiltered) bookings list. */
  function renderStrip(bookings) {
    var pending = 0;
    var confirmed = 0;
    var revenue = 0;
    bookings.forEach(function (booking) {
      var status = booking.bookingStatus;
      if (status === "Pending") { pending += 1; }
      if (status === "Confirmed") {
        confirmed += 1;
        var pkg = packageFor(booking.packageId);
        revenue += totalFor(booking, pkg);
      }
    });
    var totalEl = byId("strip-total");
    var pendingEl = byId("strip-pending");
    var confirmedEl = byId("strip-confirmed");
    var revenueEl = byId("strip-revenue");
    if (totalEl) { totalEl.textContent = String(bookings.length); }
    if (pendingEl) { pendingEl.textContent = String(pending); }
    if (confirmedEl) { confirmedEl.textContent = String(confirmed); }
    if (revenueEl) { revenueEl.textContent = formatPeso(revenue); }
  }

  /* =========================================================
     Sorting
     ========================================================= */

  /* Comparator for a single column value; falls back to string comparison. */
  function compareValues(a, b) {
    if (typeof a === "number" && typeof b === "number") { return a - b; }
    return String(a).localeCompare(String(b));
  }

  /* Sorts the bookings array by the current sortKey / sortAsc combination.
     Default: newest first (sortKey="createdAt", sortAsc=false). */
  function sortedBookings(bookings) {
    return bookings.slice().sort(function (a, b) {
      var aVal, bVal;
      if (sortKey === "createdAt") {
        aVal = Date.parse(a.createdAt);
        bVal = Date.parse(b.createdAt);
      } else if (sortKey === "total") {
        var aPkg = packageFor(a.packageId);
        var bPkg = packageFor(b.packageId);
        aVal = totalFor(a, aPkg);
        bVal = totalFor(b, bPkg);
      } else if (sortKey === "guests") {
        aVal = a.guests;
        bVal = b.guests;
      } else if (sortKey === "travelDate") {
        aVal = a.travelDate;
        bVal = b.travelDate;
      } else if (sortKey === "client") {
        aVal = a.client;
        bVal = b.client;
      } else {
        aVal = a[sortKey] || "";
        bVal = b[sortKey] || "";
      }
      var cmp = compareValues(aVal, bVal);
      return sortAsc ? cmp : -cmp;
    });
  }

  /* =========================================================
     Filters
     ========================================================= */

  /* Reads all current filter control values and returns a plain object. */
  function currentFilters() {
    return {
      search:    byId("bookings-search") ? byId("bookings-search").value.trim().toLowerCase() : "",
      status:    byId("bookings-status") ? byId("bookings-status").value : "all",
      packageId: byId("bookings-package") ? byId("bookings-package").value : "all",
      date:      byId("bookings-date")    ? byId("bookings-date").value : "all",
      dateFrom:  byId("bookings-date-from") ? byId("bookings-date-from").value : "",
      dateTo:    byId("bookings-date-to")   ? byId("bookings-date-to").value : ""
    };
  }

  /* Applies all active filters to the full bookings list and returns the matching subset. */
  function filteredRows(bookings) {
    var f = currentFilters();
    return sortedBookings(bookings).filter(function (booking) {
      if (f.status !== "all" && booking.bookingStatus !== f.status) { return false; }
      if (f.packageId !== "all" && booking.packageId !== f.packageId) { return false; }
      if (f.date !== "all" && booking.travelDate !== f.date) { return false; }
      if (f.dateFrom && booking.travelDate < f.dateFrom) { return false; }
      if (f.dateTo   && booking.travelDate > f.dateTo)   { return false; }
      if (f.search) {
        var target = (booking.client + " " + (booking.email || "") + " " + booking.reference).toLowerCase();
        if (target.indexOf(f.search) < 0) { return false; }
      }
      return true;
    });
  }

  /* Rebuilds the travel-date <select> grouped by month, preserving the current selection if still valid. */
  function renderDateOptions(bookings) {
    var select = byId("bookings-date");
    if (!select) { return; }
    var previous = select.value;
    var dates = Array.from(new Set(bookings.map(function (b) { return b.travelDate; }))).sort();
    var groups = [];
    dates.forEach(function (date) {
      var parts = date.split("-").map(Number);
      var monthDate = new Date(parts[0], parts[1] - 1, 1);
      var key = date.slice(0, 7);
      var group = groups.find(function (g) { return g.key === key; });
      if (!group) {
        group = {
          key: key,
          label: monthDate.toLocaleDateString("en-US", { month: "long", year: "numeric" }),
          dates: []
        };
        groups.push(group);
      }
      group.dates.push(date);
    });
    select.innerHTML = '<option value="all">All travel dates</option>' +
      groups.map(function (group) {
        return '<optgroup label="' + escHtml(group.label) + '">' +
          group.dates.map(function (date) {
            return '<option value="' + escHtml(date) + '">' + formatDate(date, false) + '</option>';
          }).join("") + '</optgroup>';
      }).join("");
    if (dates.indexOf(previous) >= 0) { select.value = previous; }
  }

  /* Rebuilds the package <select> from the current packages array.
     Visible in the filter bar on the Bookings view (#/admin-bookings). */
  function renderPackageOptions() {
    var select = byId("bookings-package");
    if (!select) { return; }
    var previous = select.value;
    select.innerHTML = '<option value="all">All packages</option>' +
      packages.map(function (pkg) {
        return '<option value="' + escHtml(packageId(pkg)) + '">' +
          escHtml(packageNation(pkg) || packageName(pkg)) + '</option>';
      }).join("");
    var ids = packages.map(packageId);
    if (ids.indexOf(previous) >= 0) { select.value = previous; }
  }

  /* =========================================================
     Table row rendering
     ========================================================= */

  /* Creates a <td> with text content and an optional CSS class. */
  function createTextCell(text, className) {
    var cell = document.createElement("td");
    if (className) { cell.className = className; }
    cell.textContent = text;
    return cell;
  }

  /* Returns the CSS class string for a booking status pill. */
  function statusClass(status) {
    if (status === "Pending")   { return "ad-pill ad-pill--pending"; }
    if (status === "Rejected")  { return "ad-pill ad-pill--bad"; }
    if (status === "Cancelled") { return "ad-pill ad-pill--off"; }
    return "ad-pill";
  }

  /* Builds and returns a <tr> element for one booking.
     Columns: client/reference, package, travel date, guests, total, booking status, payment, action.
     Visible in the bookings table on the Bookings view (#/admin-bookings). */
  function renderRow(booking) {
    var pkg = packageFor(booking.packageId);
    var row = document.createElement("tr");

    var clientCell = document.createElement("td");
    clientCell.setAttribute("data-label", "Client");
    var client = document.createElement("p");
    client.className = "ad-cell-strong";
    client.textContent = booking.client;
    var reference = document.createElement("p");
    reference.className = "ad-cell-sub";
    reference.textContent = booking.reference;
    clientCell.appendChild(client);
    clientCell.appendChild(reference);
    var customerType = document.createElement("p");
    customerType.className = "ad-cell-sub";
    customerType.textContent = booking.customerType || "Guest";
    clientCell.appendChild(customerType);
    row.appendChild(clientCell);

    var packageCell = document.createElement("td");
    packageCell.setAttribute("data-label", "Package");
    var nation = document.createElement("p");
    nation.className = "ad-cell-strong bookings-package-nation";
    nation.textContent = packageNation(pkg) || packageName(pkg);
    var code = document.createElement("p");
    code.className = "ad-cell-sub";
    code.textContent = packageCode(pkg, booking.packageId);
    packageCell.appendChild(nation);
    packageCell.appendChild(code);
    row.appendChild(packageCell);

    var dateCell = createTextCell(formatDate(booking.travelDate, false), "ad-cell-small");
    dateCell.setAttribute("data-label", "Travel date");
    row.appendChild(dateCell);

    var guestsCell = createTextCell(String(booking.guests));
    guestsCell.setAttribute("data-label", "Guests");
    row.appendChild(guestsCell);

    var totalCell = createTextCell(formatPeso(totalFor(booking, pkg)), "bookings-total");
    totalCell.setAttribute("data-label", "Total");
    row.appendChild(totalCell);

    var bookingStatusCell = document.createElement("td");
    bookingStatusCell.setAttribute("data-label", "Booking");
    var pill = document.createElement("span");
    pill.className = statusClass(booking.bookingStatus);
    pill.textContent = booking.bookingStatus;
    bookingStatusCell.appendChild(pill);
    row.appendChild(bookingStatusCell);

    var paymentCell = document.createElement("td");
    paymentCell.setAttribute("data-label", "Payment");
    var isTerminal = booking.bookingStatus === "Rejected" ||
                     booking.bookingStatus === "Cancelled";
    if (isTerminal) {
      paymentCell.textContent = "—";
      paymentCell.className = "ad-cell-small";
    } else {
      paymentCell.textContent = booking.paymentStatus;
      paymentCell.className = booking.paymentStatus === "Paid"
        ? "bookings-payment bookings-payment--paid"
        : booking.paymentStatus === "Overdue"
          ? "bookings-payment bookings-payment--overdue"
          : "bookings-payment bookings-payment--pending";
    }
    row.appendChild(paymentCell);

    var actionCell = document.createElement("td");
    actionCell.setAttribute("data-label", "Action");
    var viewButton = document.createElement("button");
    viewButton.className = "ad-link bookings-view-button";
    viewButton.type = "button";
    viewButton.dataset.reference = booking.reference;
    viewButton.textContent = "View →";
    actionCell.appendChild(viewButton);
    row.appendChild(actionCell);
    return row;
  }

  /* =========================================================
     Sort headers
     ========================================================= */

  /* Updates aria-sort on all sortable <th> elements to reflect the current sort state.
     Called from render() after the sort key or direction changes. */
  function updateSortHeaders() {
    var headers = document.querySelectorAll("#view-admin-bookings .bookings-table th[data-sort]");
    for (var i = 0; i < headers.length; i++) {
      var th = headers[i];
      var key = th.getAttribute("data-sort");
      if (key === sortKey) {
        th.setAttribute("aria-sort", sortAsc ? "ascending" : "descending");
      } else {
        th.setAttribute("aria-sort", "none");
      }
    }
  }

  /* =========================================================
     Main render
     ========================================================= */

  /* Reads all bookings from storage, applies filters, and re-renders the full bookings view.
     Visible on the Bookings view (#/admin-bookings). */
  function render() {
    var bookings;
    try {
      bookings = data().getBookings();
    } catch (error) {
      byId("bookings-table-wrap").hidden = true;
      byId("bookings-empty").hidden = true;
      byId("bookings-filter-empty").hidden = true;
      var errEl = byId("bookings-storage-error");
      if (errEl) { errEl.textContent = error.message; errEl.hidden = false; }
      byId("bookings-search").disabled = true;
      byId("bookings-status").disabled = true;
      byId("bookings-date").disabled = true;
      byId("bookings-export").disabled = true;
      return;
    }

    var errEl2 = byId("bookings-storage-error");
    if (errEl2) { errEl2.hidden = true; }

    renderStrip(bookings);
    renderDateOptions(bookings);
    renderPackageOptions();
    updateSortHeaders();

    var current = filteredRows(bookings);
    filteredBookings = current;
    var noBookings = bookings.length === 0;
    var noMatches = !noBookings && current.length === 0;

    var rows = byId("bookings-rows");
    rows.textContent = "";
    current.forEach(function (booking) {
      rows.appendChild(renderRow(booking));
    });

    var hasFilters = byId("bookings-search").value.trim() ||
                     byId("bookings-status").value !== "all" ||
                     (byId("bookings-package") && byId("bookings-package").value !== "all") ||
                     byId("bookings-date").value !== "all" ||
                     (byId("bookings-date-from") && byId("bookings-date-from").value) ||
                     (byId("bookings-date-to") && byId("bookings-date-to").value);

    byId("bookings-search").disabled = noBookings;
    byId("bookings-status").disabled = noBookings;
    byId("bookings-date").disabled   = noBookings;
    if (byId("bookings-package")) { byId("bookings-package").disabled = noBookings; }
    if (byId("bookings-date-from")) { byId("bookings-date-from").disabled = noBookings; }
    if (byId("bookings-date-to"))   { byId("bookings-date-to").disabled   = noBookings; }
    byId("bookings-export").disabled = current.length === 0;
    byId("bookings-table-wrap").hidden = noBookings || noMatches;

    var emptyEl = byId("bookings-empty");
    if (emptyEl) {
      emptyEl.hidden = !noBookings;
      if (noBookings) {
        emptyEl.innerHTML = 'No bookings yet. <a class="ad-link" href="../index.html#packages">View packages ↗</a>';
      }
    }
    byId("bookings-filter-empty").hidden = !noMatches;

    var countEl = byId("bookings-count");
    if (countEl) {
      countEl.textContent = current.length === bookings.length
        ? "Showing " + current.length + " booking" + (current.length !== 1 ? "s" : "")
        : "Showing " + current.length + " of " + bookings.length + " bookings";
    }

    var summaryEl = byId("bookings-summary");
    if (summaryEl) {
      var pending = bookings.filter(function (b) { return b.bookingStatus === "Pending"; }).length;
      var confirmed = bookings.filter(function (b) { return b.bookingStatus === "Confirmed"; }).length;
      summaryEl.textContent = hasFilters
        ? current.length + " of " + bookings.length + " shown"
        : bookings.length + " total · " + pending + " pending · " + confirmed + " confirmed";
    }
  }

  /* =========================================================
     Toast
     ========================================================= */

  /* Shows a temporary notification at the bottom right of the screen.
     isError=true applies error styling. Visible on the Bookings view (#/admin-bookings). */
  function showToast(message, isError) {
    var toast = byId("bookings-toast");
    if (!toast) { return; }
    window.clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.toggle("ad-toast--error", Boolean(isError));
    toast.classList.add("is-visible");
    toast.setAttribute("role", isError ? "alert" : "status");
    toastTimer = window.setTimeout(function () {
      toast.classList.remove("is-visible");
    }, 3500);
  }

  /* =========================================================
     CSV export
     ========================================================= */

  /* Wraps a CSV cell value in quotes and escapes internal quotes. */
  function csvField(value) {
    return '"' + String(value).replace(/"/g, '""') + '"';
  }

  /* Exports the currently filtered bookings list as a UTF-8 CSV file.
     Visible via the "Export list" button on the Bookings view (#/admin-bookings). */
  function exportRows() {
    if (!filteredBookings.length) { return; }
    var headers = [
      "Reference", "Client", "Package", "Package code",
      "Travel date", "Guests", "Total", "Booking status", "Payment status", "Created"
    ];
    var lines = [headers.map(csvField).join(",")];
    filteredBookings.forEach(function (booking) {
      var pkg = packageFor(booking.packageId);
      lines.push([
        booking.reference,
        booking.client,
        packageNation(pkg) || packageName(pkg),
        packageCode(pkg, booking.packageId),
        formatDate(booking.travelDate, false),
        booking.guests,
        totalFor(booking, pkg),
        booking.bookingStatus,
        (booking.bookingStatus === "Rejected" || booking.bookingStatus === "Cancelled") ? "—" : booking.paymentStatus,
        formatCreatedAt(booking.createdAt)
      ].map(csvField).join(","));
    });
    var blob = new Blob(["\uFEFF" + lines.join("\r\n")], { type: "text/csv;charset=utf-8" });
    var url = URL.createObjectURL(blob);
    var link = document.createElement("a");
    link.href = url;
    link.download = "teyvat-travels-bookings.csv";
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(function () { URL.revokeObjectURL(url); }, 0);
  }

  /* =========================================================
     Detail dialog
     ========================================================= */

  /* Clears the inline error message in the detail dialog. */
  function clearDetailMessage() {
    var box = byId("booking-detail-message");
    if (box) { box.hidden = true; box.textContent = ""; }
  }

  function renderDetailCountdown(booking) {
    var countdown = byId("detail-countdown");
    var total = Number(booking.total_amount !== undefined ? booking.total_amount : booking.total);
    var paid = Number(booking.amount_paid) || 0;
    var status = booking.payment_status || booking.paymentStatus;
    countdown.classList.remove("bookings-detail-countdown--overdue");
    if (status === "Paid" || paid >= total) {
      countdown.textContent = "Paid in full";
      return;
    }
    var parts = String(booking.due_date || "").split("-").map(Number);
    if (parts.length !== 3 || parts.some(isNaN)) {
      countdown.textContent = "Unavailable";
      return;
    }
    var deadline = new Date(parts[0], parts[1] - 1, parts[2] + 1).getTime();
    var remaining = deadline - Date.now();
    if (status === "Overdue" || remaining <= 0) {
      countdown.textContent = "Overdue";
      countdown.classList.add("bookings-detail-countdown--overdue");
      return;
    }
    var seconds = Math.floor(remaining / 1000);
    var days = Math.floor(seconds / 86400);
    var hours = Math.floor((seconds % 86400) / 3600);
    var minutes = Math.floor((seconds % 3600) / 60);
    countdown.textContent = days + "d " + String(hours).padStart(2, "0") + "h " +
      String(minutes).padStart(2, "0") + "m " +
      String(seconds % 60).padStart(2, "0") + "s";
  }

  function startDetailCountdown(booking) {
    window.clearInterval(detailCountdownTimer);
    renderDetailCountdown(booking);
    var paid = Number(booking.amount_paid) || 0;
    var total = Number(booking.total_amount !== undefined ? booking.total_amount : booking.total);
    var status = booking.payment_status || booking.paymentStatus;
    if (status !== "Paid" && status !== "Overdue" && paid < total) {
      detailCountdownTimer = window.setInterval(function () {
        renderDetailCountdown(booking);
        if (byId("detail-countdown").classList.contains("bookings-detail-countdown--overdue")) {
          window.clearInterval(detailCountdownTimer);
          detailCountdownTimer = null;
        }
      }, 1000);
    }
  }

  /* Shows an inline error inside the detail dialog. */
  function showDetailMessage(message) {
    var box = byId("booking-detail-message");
    if (box) { box.textContent = message; box.hidden = false; }
  }

  function renderInvoiceItems(items) {
    var body = byId("detail-invoice-items");
    body.textContent = "";
    if (!items.length) {
      body.innerHTML = '<tr><td colspan="4">No invoice line items are available.</td></tr>';
      return;
    }
    items.forEach(function (item) {
      var row = document.createElement("tr");
      [
        ["Description", item.description],
        ["Quantity", String(item.quantity)],
        ["Unit price", formatPeso(item.unit_price)],
        ["Line total", formatPeso(item.line_total)]
      ].forEach(function (cellData) {
        var cell = createTextCell(cellData[1], "");
        cell.dataset.label = cellData[0];
        row.appendChild(cell);
      });
      body.appendChild(row);
    });
  }

  function editableBooking(booking) {
    var departureDate = String(booking.departure_date || booking.travelDate || "");
    return departureDate !== "" &&
      ["Pending", "Confirmed"].includes(booking.booking_status || booking.bookingStatus) &&
      departureDate >= data().todayISO();
  }

  function renderPassengerRows(passengers, booking) {
    var body = byId("detail-passenger-rows");
    body.textContent = "";
    if (!passengers.length) {
      body.innerHTML = '<tr><td colspan="5">No passengers are recorded for this booking.</td></tr>';
      return;
    }
    var canManage = editableBooking(booking);
    var canDelete = canManage && Number(booking.amount_paid) === 0 && passengers.length > 1;
    passengers.forEach(function (passenger) {
      var row = document.createElement("tr");
      [
        ["Name", passenger.full_name],
        ["Age", String(passenger.age)],
        ["Contact", passenger.contact_number],
        ["Notes", passenger.notes || "—"]
      ].forEach(function (cellData) {
        var cell = createTextCell(cellData[1], "");
        cell.dataset.label = cellData[0];
        row.appendChild(cell);
      });
      var actions = document.createElement("td");
      actions.dataset.label = "Actions";
      if (canManage) {
        var edit = document.createElement("button");
        edit.className = "ad-btn bookings-passenger-action";
        edit.type = "button";
        edit.textContent = "Edit";
        edit.dataset.passengerAction = "edit";
        edit.dataset.passengerId = String(passenger.passenger_id);
        actions.appendChild(edit);
        var remove = document.createElement("button");
        remove.className = "ad-btn ad-btn--danger bookings-passenger-action";
        remove.type = "button";
        remove.textContent = "Delete";
        remove.dataset.passengerAction = "delete";
        remove.dataset.passengerId = String(passenger.passenger_id);
        remove.disabled = !canDelete;
        if (!canDelete) {
          remove.title = Number(booking.amount_paid) > 0
            ? "Passenger removal is unavailable after a payment."
            : passengers.length <= 1
              ? "A booking must keep at least one passenger."
              : "Passenger removal is unavailable.";
        }
        actions.appendChild(remove);
      } else {
        actions.textContent = "—";
      }
      row.appendChild(actions);
      body.appendChild(row);
    });
  }

  async function loadBookingDetails(reference) {
    var booking = data().getBookings().find(function (item) {
      return item.reference === reference;
    });
    if (!booking) return;
    var bookingId = booking.booking_id || booking.id;
    try {
      var details = await data().request(
        "bookings.php?action=details&booking_id=" + encodeURIComponent(bookingId)
      );
      if (selectedReference !== reference) return;
      clearDetailMessage();
      currentDetail = details;
      byId("detail-invoice-number").textContent = details.booking.invoice_no;
      byId("detail-due-date").textContent = formatDate(details.booking.due_date, true);
      startDetailCountdown(details.booking);
      renderInvoiceItems(details.items || []);
      renderPassengerRows(details.passengers || [], details.booking);
    } catch (error) {
      if (selectedReference !== reference) return;
      showDetailMessage(error.message || "Booking details could not be loaded.");
      renderInvoiceItems([]);
      renderPassengerRows([], booking);
    }
  }

  function editPassengerRow(passengerId) {
    if (!currentDetail) return;
    var passenger = currentDetail.passengers.find(function (item) {
      return String(item.passenger_id) === String(passengerId);
    });
    if (!passenger) return;
    var row = Array.from(byId("detail-passenger-rows").children).find(function (item) {
      return item.querySelector('[data-passenger-id="' + passengerId + '"]');
    });
    if (!row) return;
    row.textContent = "";
    [
      ["full_name", "text", 60],
      ["age", "number", 3],
      ["contact_number", "tel", 15],
      ["notes", "text", 255]
    ].forEach(function (field) {
      var cell = document.createElement("td");
      cell.dataset.label = field[0].replace("_", " ");
      var input = document.createElement("input");
      input.className = "ad-input";
      input.type = field[1];
      input.maxLength = field[2];
      input.value = String(passenger[field[0]] == null ? "" : passenger[field[0]]);
      input.dataset.field = field[0];
      input.setAttribute("aria-label", "Passenger " + field[0].replace("_", " "));
      if (field[0] !== "notes") input.required = true;
      if (field[0] === "age") {
        input.min = "0";
        input.max = "120";
        input.step = "1";
      }
      cell.appendChild(input);
      row.appendChild(cell);
    });
    var actions = document.createElement("td");
    actions.dataset.label = "Actions";
    var save = document.createElement("button");
    save.className = "ad-btn ad-btn--primary bookings-passenger-action";
    save.type = "button";
    save.textContent = "Save";
    save.dataset.passengerAction = "save";
    save.dataset.passengerId = String(passengerId);
    var cancel = document.createElement("button");
    cancel.className = "ad-btn bookings-passenger-action";
    cancel.type = "button";
    cancel.textContent = "Cancel";
    cancel.dataset.passengerAction = "cancel";
    cancel.dataset.passengerId = String(passengerId);
    actions.appendChild(save);
    actions.appendChild(cancel);
    row.appendChild(actions);
  }

  async function savePassengerRow(passengerId, row, button) {
    var passenger = { passenger_id: Number(passengerId) };
    var fields = Array.from(row.querySelectorAll("[data-field]"));
    var firstInvalid = fields.find(function (field) {
      return !field.reportValidity();
    });
    if (firstInvalid) {
      firstInvalid.focus();
      return;
    }
    fields.forEach(function (field) {
      passenger[field.dataset.field] = field.dataset.field === "age"
        ? Number(field.value) : field.value.trim();
    });
    button.disabled = true;
    try {
      await data().mutate("bookings.php?action=passenger", "PUT", passenger);
      await loadBookingDetails(selectedReference);
      showToast("Passenger details updated.");
    } catch (error) {
      showDetailMessage(error.message || "Passenger could not be updated.");
      button.disabled = false;
    }
  }

  async function deletePassenger(passengerId) {
    if (!window.confirm("Remove this passenger? The guest count and invoice will be reduced and one seat released. This is unavailable after any payment or for the last passenger.")) {
      return;
    }
    try {
      await data().mutate("bookings.php?action=passenger", "DELETE", {
        passenger_id: Number(passengerId)
      });
      await Promise.all([data().loadBookings(), data().loadDepartures()]);
      render();
      openDetail(selectedReference);
      showToast("Passenger removed; booking, invoice and seat availability were updated.");
    } catch (error) {
      showDetailMessage(error.message || "Passenger could not be removed.");
    }
  }

  /* Opens the booking detail dialog and populates every field for the given reference.
     Enables/disables action buttons to reflect the current status.
     Visible in the Booking Detail dialog on the Bookings view (#/admin-bookings). */
  function openDetail(reference) {
    var booking;
    try {
      booking = data().getBookings().find(function (item) {
        return item.reference === reference;
      });
    } catch (error) {
      showToast("Bookings could not be loaded.", true);
      return;
    }
    if (!booking) {
      showToast("This booking could not be found.", true);
      return;
    }
    selectedReference = reference;
    clearDetailMessage();

    var pkg = packageFor(booking.packageId);
    byId("detail-client").textContent = booking.client;
    byId("detail-reference").textContent = booking.reference + " · " +
      (booking.customerType || "Guest");
    byId("detail-package").textContent =
      packageName(pkg) + " · " + (packageNation(pkg) || "—") + " · " + packageCode(pkg, booking.packageId);
    byId("detail-customer-type").textContent = booking.customerType || "Guest";
    byId("detail-email").textContent = booking.email || "—";
    byId("detail-phone").textContent = booking.phone || "—";
    byId("detail-date").textContent = formatDate(booking.travelDate, true);
    byId("detail-guests").textContent = String(booking.guests);
    byId("detail-total").textContent = formatPeso(totalFor(booking, pkg));
    byId("detail-booking-status").textContent = booking.bookingStatus;
    byId("detail-payment-status").textContent =
      (booking.bookingStatus === "Rejected" || booking.bookingStatus === "Cancelled") ? "—" : booking.paymentStatus;
    byId("detail-invoice-number").textContent = booking.invoice_no || "Loading...";
    byId("detail-due-date").textContent = formatDate(booking.due_date, true);
    startDetailCountdown(booking);
    byId("detail-invoice-items").innerHTML = '<tr><td colspan="4">Loading invoice items...</td></tr>';
    byId("detail-passenger-rows").innerHTML = '<tr><td colspan="5">Loading passengers...</td></tr>';
    var createdEl = byId("detail-created");
    if (createdEl) { createdEl.textContent = formatCreatedAt(booking.createdAt); }

    var isTerminal = booking.bookingStatus === "Rejected" ||
                     booking.bookingStatus === "Cancelled" ||
                     booking.bookingStatus === "Completed";
    byId("detail-reject").disabled    = booking.bookingStatus !== "Pending";
    byId("detail-confirm").disabled   = booking.bookingStatus === "Confirmed" || isTerminal;
    byId("detail-paid").disabled      = !["Confirmed", "Completed"].includes(booking.bookingStatus) ||
      booking.paymentStatus === "Paid";
    var cancelBtn = byId("detail-cancel-booking");
    var completeBtn = byId("detail-complete");
    if (cancelBtn)  { cancelBtn.disabled  = isTerminal; }
    if (completeBtn) {
      completeBtn.disabled = booking.bookingStatus !== "Confirmed" ||
        booking.travelDate > new Date().toISOString().slice(0, 10);
    }

    if (!byId("booking-detail-dialog").open) {
      byId("booking-detail-dialog").showModal();
    }
    loadBookingDetails(reference);
  }

  /* Saves a partial update to the currently open booking and refreshes the view.
     changes is a plain object merged into the stored booking record. */
  async function updateSelected(changes) {
    try {
      await data().updateBooking(selectedReference, changes);
      render();
      openDetail(selectedReference);
      showToast("Booking updated.");
    } catch (error) {
      showDetailMessage(error.message || "Booking could not be updated.");
    }
  }

  /* Confirms the selected booking after checking availability capacity.
     If TTAdminAvailability is not loaded, the confirmation falls back to a plain status update.
     Visible via the "Confirm" button in the booking detail dialog. */
  function confirmSelected() {
    var booking;
    try {
      booking = data().getBookings().find(function (item) { return item.reference === selectedReference; });
    } catch (error) {
      showDetailMessage("Booking could not be loaded.");
      return;
    }
    if (!booking) {
      showDetailMessage("This booking could not be found.");
      return;
    }
    if (window.TTAdminAvailability) {
      var capacity;
      try {
        capacity = window.TTAdminAvailability.checkCapacity(
          booking.packageId, booking.travelDate, booking.guests, booking.reference
        );
      } catch (error) {
        showDetailMessage(error.message || "Capacity could not be checked.");
        return;
      }
      if (!capacity.ok) {
        showDetailMessage(capacity.message);
        return;
      }
    }
    updateSelected({ bookingStatus: "Confirmed" });
  }

  /* Asks for confirmation before applying a potentially irreversible booking status change. */
  function confirmAction(message, onConfirm) {
    if (!window.confirm(message)) { return; }
    onConfirm();
  }

  /* =========================================================
     Event binding
     ========================================================= */

  /* Wires up all interactive controls in the Bookings view.
     Uses isBound to prevent duplicate listeners if init() is called more than once.
     Visible on the Bookings view (#/admin-bookings). */
  function bind() {
    if (isBound) { return; }
    isBound = true;

    /* Filter inputs — re-render on every change. */
    byId("bookings-search").addEventListener("input", render);
    byId("bookings-status").addEventListener("change", render);
    byId("bookings-date").addEventListener("change", render);
    if (byId("bookings-package")) { byId("bookings-package").addEventListener("change", render); }
    if (byId("bookings-date-from")) { byId("bookings-date-from").addEventListener("change", render); }
    if (byId("bookings-date-to"))   { byId("bookings-date-to").addEventListener("change", render); }

    /* Clear filters button. */
    byId("bookings-clear-filters").addEventListener("click", function () {
      byId("bookings-search").value = "";
      byId("bookings-status").value = "all";
      byId("bookings-date").value   = "all";
      if (byId("bookings-package")) { byId("bookings-package").value = "all"; }
      if (byId("bookings-date-from")) { byId("bookings-date-from").value = ""; }
      if (byId("bookings-date-to"))   { byId("bookings-date-to").value   = ""; }
      render();
    });

    /* Column header sort clicks. */
    var sortHeaders = document.querySelectorAll("#view-admin-bookings .bookings-table th[data-sort]");
    for (var i = 0; i < sortHeaders.length; i++) {
      (function (th) {
        th.style.cursor = "pointer";
        th.addEventListener("click", function () {
          var key = th.getAttribute("data-sort");
          if (sortKey === key) {
            sortAsc = !sortAsc;
          } else {
            sortKey = key;
            sortAsc = true;
          }
          render();
        });
      })(sortHeaders[i]);
    }

    /* Export CSV. */
    byId("bookings-export").addEventListener("click", exportRows);

    /* Open detail dialog when a View button is clicked in the table. */
    byId("bookings-rows").addEventListener("click", function (event) {
      var viewButton = event.target.closest("button[data-reference]");
      if (viewButton) { openDetail(viewButton.dataset.reference); }
    });

    byId("detail-passenger-rows").addEventListener("click", function (event) {
      var button = event.target.closest("button[data-passenger-action]");
      if (!button) return;
      var passengerId = button.dataset.passengerId;
      if (button.dataset.passengerAction === "edit") {
        editPassengerRow(passengerId);
      } else if (button.dataset.passengerAction === "delete") {
        deletePassenger(passengerId);
      } else if (button.dataset.passengerAction === "cancel") {
        loadBookingDetails(selectedReference);
      } else if (button.dataset.passengerAction === "save") {
        savePassengerRow(passengerId, button.closest("tr"), button);
      }
    });

    /* Detail dialog action buttons. */
    byId("booking-detail-close").addEventListener("click", function () {
      byId("booking-detail-dialog").close();
      window.clearInterval(detailCountdownTimer);
      detailCountdownTimer = null;
    });
    byId("booking-detail-dialog").addEventListener("close", function () {
      window.clearInterval(detailCountdownTimer);
      detailCountdownTimer = null;
    });
    byId("detail-confirm").addEventListener("click", confirmSelected);
    byId("detail-reject").addEventListener("click", function () {
      confirmAction("Reject this booking?", function () {
        updateSelected({ bookingStatus: "Rejected" });
      });
    });
    var cancelBtn = byId("detail-cancel-booking");
    if (cancelBtn) {
      cancelBtn.addEventListener("click", function () {
        confirmAction("Cancel this booking?", function () {
          updateSelected({ bookingStatus: "Cancelled" });
        });
      });
    }
    var completeBtn = byId("detail-complete");
    if (completeBtn) {
      completeBtn.addEventListener("click", function () {
        updateSelected({ bookingStatus: "Completed" });
      });
    }
    byId("detail-paid").addEventListener("click", function () {
      updateSelected({ paymentStatus: "Paid" });
    });
  }

  /* =========================================================
     Public API
     ========================================================= */

  /* Initializes the booking view with package records supplied by its admin page. */
  function init(nextPackages) {
    packages = Array.isArray(nextPackages) ? nextPackages.slice() : [];
    bind();
    render();
  }

  /* Exposes the booking view to other admin scripts that still use this legacy module. */
  window.TTAdminBookings = { render: init };

  /* External initialization keeps CSP from permitting inline script execution. */
  window.addEventListener("DOMContentLoaded", function () {
    window.TTAdmin.data.ready
      .then(function () { return window.TTAdmin.data.loadPackages(); })
      .then(function (packages) { window.TTAdminBookings.render(packages); })
      .catch(function (error) {
        window.TTAdmin.ui.toast(error.message || "Booking data could not be loaded.", true);
      });

    document.querySelectorAll(".bookings-table th[data-sort]").forEach(function (th) {
      th.addEventListener("keydown", function (event) {
        if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          th.click();
        }
      });
    });
  });
})();
