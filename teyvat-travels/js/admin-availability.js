/* Database-backed availability calendar and reservation view for admin pages. */
(function () {
  "use strict";

  var WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
  var packages = [];
  var selectedNation = "";
  var selectedPackageId = "";
  var selectedDate = "";
  var selectedReservations = [];
  var visibleMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
  var toastTimer = null;
  var isBound = false;

  /* Finds an admin calendar element by its id. */
  function byId(id) {
    return document.getElementById(id);
  }

  /* Escapes dynamic values before inserting calendar markup. */
  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  /* Returns a package id across the API's package shape. */
  function packageId(pkg) {
    return String(pkg.id !== undefined ? pkg.id : pkg.package_id);
  }

  /* Returns the display name for a package in the Availability view. */
  function packageName(pkg) {
    return pkg.title || pkg.package_name || "Tour package";
  }

  /* Returns the package code for calendar labels. */
  function packageCode(pkg) {
    return pkg.packageCode || pkg.package_code || packageId(pkg);
  }

  /* Finds the currently selected package from the Availability filters. */
  function selectedPackage() {
    return packages.find(function (pkg) {
      return packageId(pkg) === selectedPackageId;
    }) || null;
  }

  /* Formats a local Date as YYYY-MM-DD for API requests and calendar cells. */
  function dateToISO(date) {
    return date.getFullYear() + "-" +
      String(date.getMonth() + 1).padStart(2, "0") + "-" +
      String(date.getDate()).padStart(2, "0");
  }

  /* Formats a YYYY-MM-DD value for the calendar details panel. */
  function formatDate(value) {
    var parts = value.split("-").map(Number);
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString("en-GB", {
      day: "2-digit",
      month: "long",
      year: "numeric"
    });
  }

  /* Returns the database-cached departure for a package/date pair. */
  function getDeparture(records, packageKey, date) {
    return records.find(function (record) {
      return String(record.packageId) === String(packageKey) && record.date === date;
    }) || null;
  }

  /* Returns the current database-backed departure list. */
  function readDepartures() {
    return window.TTAdmin.data.getDepartures();
  }

  /* Counts held guests by booking state for the selected date. */
  function countsFor(bookings) {
    return bookings.reduce(function (counts, booking) {
      if (booking.bookingStatus === "Confirmed") {
        counts.confirmed += Number(booking.guests) || 0;
      } else if (booking.bookingStatus === "Pending") {
        counts.pending += Number(booking.guests) || 0;
      }
      return counts;
    }, { confirmed: 0, pending: 0 });
  }

  /* Displays a short success or failure notice on the Availability page. */
  function showToast(message, isError) {
    var toast = byId("av-toast");
    if (!toast) {
      return;
    }
    window.clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.toggle("ad-toast--error", Boolean(isError));
    toast.classList.add("is-visible");
    toast.setAttribute("role", isError ? "alert" : "status");
    toastTimer = window.setTimeout(function () {
      toast.classList.remove("is-visible");
    }, 3500);
  }

  /* Rebuilds the package selector for the currently selected nation. */
  function populatePackageFilter() {
    var packageSelect = byId("av-package");
    var nationPackages = packages.filter(function (pkg) {
      return pkg.nation === selectedNation;
    });
    if (!nationPackages.some(function (pkg) { return packageId(pkg) === selectedPackageId; })) {
      selectedPackageId = nationPackages.length ? packageId(nationPackages[0]) : "";
    }
    packageSelect.innerHTML = nationPackages.map(function (pkg) {
      return '<option value="' + escapeHtml(packageId(pkg)) + '">' +
        escapeHtml(packageName(pkg)) + '</option>';
    }).join("");
    packageSelect.value = selectedPackageId;
  }

  /* Rebuilds the nation and package selectors from active API packages. */
  function populateFilters() {
    var nations = Array.from(new Set(packages.map(function (pkg) { return pkg.nation; })));
    if (!nations.includes(selectedNation)) {
      selectedNation = nations[0] || "";
    }
    byId("av-nation").innerHTML = nations.map(function (nation) {
      return '<option value="' + escapeHtml(nation) + '">' + escapeHtml(nation) + '</option>';
    }).join("");
    byId("av-nation").value = selectedNation;
    populatePackageFilter();
  }

  /* Renders each day using the server-calculated pending and confirmed seat totals. */
  function renderCalendar(records, pkg) {
    var year = visibleMonth.getFullYear();
    var month = visibleMonth.getMonth();
    byId("av-month-title").textContent = visibleMonth.toLocaleDateString("en-US", {
      month: "long",
      year: "numeric"
    });
    var firstDay = new Date(year, month, 1);
    var gridStart = new Date(year, month, 1 - firstDay.getDay());
    var html = WEEKDAYS.map(function (weekday) {
      return '<div class="av-weekday" role="columnheader">' + weekday + '</div>';
    }).join("");

    for (var index = 0; index < 42; index += 1) {
      var date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + index);
      var iso = dateToISO(date);
      if (date.getMonth() !== month) {
        html += '<div class="av-day av-day--outside" role="gridcell" aria-disabled="true">' +
          '<span class="av-day__number">' + date.getDate() + '</span></div>';
        continue;
      }
      var departure = getDeparture(records, packageId(pkg), iso);
      var confirmed = departure ? departure.confirmed : 0;
      var pending = departure ? departure.pending : 0;
      var held = departure ? departure.held : 0;
      var slots = departure ? Math.max(0, departure.maxCapacity - held) : 0;
      var stateClass = !departure ? "av-day--unscheduled" :
        (departure.status !== "Open" ? "av-day--unavailable" : "av-day--available");
      var status = !departure ? "Not scheduled" :
        (departure.status !== "Open" ? departure.status : slots + " slots left");
      var detail = !departure ? "—" :
        (confirmed + " confirmed · " + pending + " pending");
      var label = formatDate(iso) + ": " + status + (departure ? ", " + detail : ".");
      var selectedClass = iso === selectedDate ? " av-day--selected" : "";
      html += '<button class="av-day ' + stateClass + selectedClass + '" type="button" role="gridcell"' +
        ' data-date="' + iso + '" aria-label="' + escapeHtml(label) + '"' +
        ' aria-pressed="' + String(iso === selectedDate) + '">' +
        '<span class="av-day__number">' + date.getDate() + '</span>' +
        '<span class="av-day__status">' + escapeHtml(status) + '</span>' +
        '<span class="av-day__detail">' + escapeHtml(detail) + '</span>' +
        '<span class="av-day__dot" aria-hidden="true"></span>' +
        '</button>';
    }
    byId("av-calendar").innerHTML = html;
  }

  /* Renders pending and confirmed reservations returned for the selected date. */
  function renderReservations(bookings, maximum, confirmed) {
    var list = byId("av-reservations");
    var empty = byId("av-no-reservations");
    var impact = byId("av-impact");
    list.textContent = "";
    empty.hidden = bookings.length > 0;
    list.hidden = bookings.length === 0;
    impact.hidden = true;
    bookings.forEach(function (booking) {
      var status = booking.bookingStatus || "Pending";
      var row = document.createElement("li");
      row.className = "av-reservation";
      var guest = document.createElement("div");
      var name = document.createElement("p");
      name.className = "av-reservation__guest";
      name.textContent = booking.client || "Guest";
      var reference = document.createElement("p");
      reference.className = "av-reservation__reference";
      reference.textContent = booking.reference || "";
      guest.appendChild(name);
      guest.appendChild(reference);
      var statusLabel = document.createElement("span");
      statusLabel.className = "av-reservation__status av-reservation__status--" +
        (status === "Confirmed" ? "confirmed" : "pending");
      statusLabel.textContent = booking.guests + " " + status.toLowerCase();
      row.appendChild(guest);
      row.appendChild(statusLabel);
      list.appendChild(row);
    });
    var pending = bookings.filter(function (booking) {
      return booking.bookingStatus === "Pending";
    });
    if (pending.length) {
      var remaining = Math.max(0, maximum - confirmed);
      impact.textContent = pending.map(function (booking) {
        return "Approving " + booking.client + "'s request would leave " +
          Math.max(0, remaining - booking.guests) + " of " + maximum + " places available.";
      }).join(" ") + " Pending bookings hold seats until their status changes.";
      impact.hidden = false;
    }
  }

  /* Loads reservations and fills the selected-departure details panel. */
  async function updateSelectedPanel(records, pkg) {
    var departure = getDeparture(records, packageId(pkg), selectedDate);
    byId("av-selected-label").textContent = "Selected departure / " + packageCode(pkg);
    byId("av-selected-date").textContent = formatDate(selectedDate);
    byId("av-selected-package").textContent = packageName(pkg);
    byId("av-maximum").textContent = String(departure ? departure.maxCapacity : 0);
    byId("av-confirmed").textContent = String(departure ? departure.confirmed : 0);
    byId("av-slots-left").textContent = String(departure
      ? Math.max(0, departure.maxCapacity - departure.held) : 0);
    byId("av-capacity").value = departure ? String(departure.maxCapacity) : "";
    byId("av-status").value = departure ? departure.status : "Open";
    byId("av-confirmed-warning").hidden = !departure ||
      byId("av-status").value === "Open" || departure.held === 0;
    byId("av-capacity-error").hidden = true;
    byId("av-capacity").removeAttribute("aria-invalid");
    selectedReservations = await window.TTAdmin.data.loadReservations(packageId(pkg), selectedDate);
    renderReservations(selectedReservations, departure ? departure.maxCapacity : 0,
      departure ? departure.confirmed : 0);
  }

  /* Updates the capacity preview as an admin edits the selected date's limit. */
  function updateDraftCapacityStats() {
    var pkg = selectedPackage();
    if (!pkg) {
      return;
    }
    var departure = getDeparture(readDepartures(), packageId(pkg), selectedDate);
    var baseline = departure ? departure.maxCapacity : 0;
    var inputValue = byId("av-capacity").value.trim();
    var draft = Number(inputValue);
    var maximum = inputValue && Number.isSafeInteger(draft) && draft >= 0 ? draft : baseline;
    byId("av-maximum").textContent = String(maximum);
    byId("av-slots-left").textContent = String(Math.max(0, maximum - (departure ? departure.held : 0)));
  }

  /* Renders the availability calendar, filters and selected-date panel. */
  function render() {
    var empty = packages.length === 0;
    byId("av-filters").hidden = empty;
    byId("av-no-packages").hidden = !empty;
    byId("av-content").hidden = empty;
    byId("av-storage-error").hidden = true;
    if (empty) {
      return;
    }
    populateFilters();
    if (!selectedDate) {
      selectedDate = dateToISO(new Date());
    }
    var parts = selectedDate.split("-").map(Number);
    if (parts[0] !== visibleMonth.getFullYear() || parts[1] - 1 !== visibleMonth.getMonth()) {
      selectedDate = dateToISO(new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1));
    }
    var pkg = selectedPackage();
    if (!pkg) {
      return;
    }
    var records = readDepartures();
    byId("av-content").hidden = false;
    renderCalendar(records, pkg);
    updateSelectedPanel(records, pkg).catch(function (error) {
      byId("av-storage-error").textContent = error.message || "Reservations could not be loaded.";
      byId("av-storage-error").hidden = false;
    });
  }

  /* Shows an inline capacity validation error and focuses the invalid field. */
  function showCapacityError(message) {
    var error = byId("av-capacity-error");
    error.textContent = message;
    error.hidden = false;
    byId("av-capacity").setAttribute("aria-invalid", "true");
    byId("av-capacity").focus();
  }

  /* Saves the selected departure through the role-protected API and refreshes the calendar. */
  async function saveAvailability(event) {
    event.preventDefault();
    var pkg = selectedPackage();
    if (!pkg) {
      return;
    }
    var capacityInput = byId("av-capacity");
    var rawCapacity = capacityInput.value.trim();
    var capacity = Number(rawCapacity);
    byId("av-capacity-error").hidden = true;
    capacityInput.removeAttribute("aria-invalid");
    if (!rawCapacity || !Number.isSafeInteger(capacity) || capacity < 1) {
      showCapacityError("Enter a whole number of at least 1.");
      return;
    }
    var current = getDeparture(readDepartures(), packageId(pkg), selectedDate);
    if (byId("av-status").value !== "Open" && current && current.held > 0 &&
        !window.confirm("Pending or Confirmed bookings already hold seats for this date. Changing status will not remove them. Continue?")) {
      return;
    }
    var saveButton = byId("av-save");
    saveButton.disabled = true;
    try {
      await window.TTAdmin.data.mutate("departures.php", "POST", {
        package_id: Number(packageId(pkg)),
        departure_date: selectedDate,
        total_slots: capacity,
        status: byId("av-status").value
      });
      await window.TTAdmin.data.loadDepartures();
      render();
      showToast("Availability saved.");
    } catch (error) {
      showToast(error.message || "Availability could not be saved.", true);
    } finally {
      saveButton.disabled = false;
    }
  }

  /* Changes the visible month and keeps the selected day within that month. */
  function changeMonth(offset) {
    var day = Number(selectedDate.split("-")[2]) || 1;
    visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + offset, 1);
    var maxDay = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 0).getDate();
    selectedDate = dateToISO(new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), Math.min(day, maxDay)));
    render();
  }

  /* Binds the Availability page's filters, calendar controls and save form. */
  function bind() {
    if (isBound) {
      return;
    }
    isBound = true;
    byId("av-nation").addEventListener("change", function () {
      selectedNation = this.value;
      populatePackageFilter();
      render();
    });
    byId("av-package").addEventListener("change", function () {
      selectedPackageId = this.value;
      render();
    });
    byId("av-prev-month").addEventListener("click", function () { changeMonth(-1); });
    byId("av-next-month").addEventListener("click", function () { changeMonth(1); });
    byId("av-calendar").addEventListener("click", function (event) {
      var dayButton = event.target.closest("button[data-date]");
      if (!dayButton) {
        return;
      }
      selectedDate = dayButton.getAttribute("data-date");
      render();
    });
    byId("av-status").addEventListener("change", function () {
      var departure = getDeparture(readDepartures(), selectedPackageId, selectedDate);
      byId("av-confirmed-warning").hidden = this.value === "Open" || !departure || departure.held === 0;
    });
    byId("av-capacity").addEventListener("input", updateDraftCapacityStats);
    byId("av-form").addEventListener("submit", saveAvailability);
  }

  /* Initializes the admin calendar with the packages returned from the packages API. */
  function init(nextPackages) {
    packages = Array.isArray(nextPackages)
      ? nextPackages.filter(function (pkg) { return (pkg.status || "Active") === "Active"; })
      : [];
    bind();
    render();
  }

  /* Checks cached capacity before the admin confirms a booking; the server repeats this check. */
  function checkCapacity(packageKey, date, guests) {
    var departure = getDeparture(readDepartures(), String(packageKey), date);
    if (!departure) {
      return { ok: false, message: "Set capacity for this date in Availability first." };
    }
    if (departure.status !== "Open") {
      return { ok: false, message: "This departure is marked unavailable in Availability." };
    }
    if (departure.held > departure.maxCapacity) {
      return {
        ok: false,
        message: "This departure's held bookings exceed its capacity. Review availability before confirming."
      };
    }
    return { ok: true, maximum: departure.maxCapacity };
  }

  /* Exposes the calendar initializer and local display-only capacity check to admin bookings. */
  window.TTAdminAvailability = {
    render: init,
    checkCapacity: checkCapacity
  };

  /* External initialization keeps CSP from permitting inline script execution. */
  window.addEventListener("DOMContentLoaded", function () {
    window.TTAdmin.data.ready
      .then(function () { return window.TTAdmin.data.loadPackages(); })
      .then(function (packages) { window.TTAdminAvailability.render(packages); })
      .catch(function (error) {
        window.TTAdmin.ui.toast(error.message || "Availability could not be loaded.", true);
      });
  });
})();
