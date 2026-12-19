/* Shared admin display helpers and database-backed data access for admin pages. */
(function () {
  "use strict";

  const NATIONS = ["Mondstadt", "Liyue", "Inazuma", "Sumeru", "Fontaine", "Natlan", "Snezhnaya"];
  const PREFIX = {
    Mondstadt: "MOND", Liyue: "LIYU", Inazuma: "INAZ", Sumeru: "SUME",
    Fontaine: "FONT", Natlan: "NATL", Snezhnaya: "SNEZ"
  };
  const IMAGES = {
    Mondstadt: "assets/img/mondstadt.webp", Liyue: "assets/img/liyue.jpeg",
    Inazuma: "assets/img/inazuma.webp", Sumeru: "assets/img/sumeru.webp",
    Fontaine: "assets/img/fontaine.webp", Natlan: "assets/img/natlan.webp",
    Snezhnaya: "assets/img/snezhnaya.webp"
  };
  const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
  const API_ROOT = "../../api/";
  let csrfToken = "";
  let bookings = [];
  let inquiries = [];
  let departures = [];
  let packages = [];

  /* Formats amounts as Philippine peso values in admin tables and summaries. */
  function formatPeso(amount) {
    const value = Number(amount);
    const decimals = Math.round(value * 100) % 100 !== 0;
    return "₱" + value.toLocaleString("en-PH", { minimumFractionDigits: decimals ? 2 : 0, maximumFractionDigits: 2 });
  }

  /* Formats YYYY-MM-DD values without applying a time-zone shift. */
  function formatDate(iso, withYear) {
    const parts = String(iso).split("-").map(Number);
    if (parts.length !== 3 || parts.some(isNaN) || parts[1] < 1 || parts[1] > 12) {
      return "";
    }
    const text = String(parts[2]).padStart(2, "0") + " " + MONTHS[parts[1] - 1];
    return withYear === false ? text : text + " " + parts[0];
  }

  /* Returns today's local date in YYYY-MM-DD format for admin date filters. */
  function todayISO() {
    const now = new Date();
    return now.getFullYear() + "-" + String(now.getMonth() + 1).padStart(2, "0") + "-" + String(now.getDate()).padStart(2, "0");
  }

  /* Sends a same-origin API request and converts standard JSON errors to useful UI messages. */
  async function request(path, options) {
    const response = await fetch(API_ROOT + path, Object.assign({
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    }, options || {}));
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error("The server returned an invalid response.");
    }
    if (!response.ok || !result || result.ok !== true) {
      throw new Error(result && result.error ? result.error : "The request could not be completed.");
    }
    return result.data;
  }

  /* Retrieves bookings across the API's bounded pages and updates the admin booking cache. */
  async function loadBookings() {
    const first = await request("bookings.php?page=1&per_page=100");
    const all = first.items || [];
    for (let page = 2; page <= first.pagination.total_pages; page += 1) {
      const next = await request("bookings.php?page=" + page + "&per_page=100");
      all.push.apply(all, next.items || []);
    }
    bookings = all;
    return bookings;
  }

  /* Loads the admin inbox and caches the current inquiry rows. */
  async function loadInquiries() {
    const result = await request("inquiries.php");
    inquiries = result.items || [];
    return inquiries;
  }

  /* Loads all scheduled departures and their database-calculated held-seat counts. */
  async function loadDepartures() {
    departures = await request("departures.php");
    return departures;
  }

  /* Loads active packages for selectors and keeps the package API as their source of truth. */
  async function loadPackages() {
    packages = await window.TTPackagesApi.list(true);
    return packages;
  }

  /* Fetches a current CSRF token and primes the admin's database-backed page data. */
  async function initializeData() {
    const session = await request("auth/me.php");
    csrfToken = session.csrf_token || "";
    const results = await Promise.all([loadBookings(), loadInquiries(), loadDepartures()]);
    return results;
  }

  /* Sends a JSON mutation with the current session's CSRF token. */
  async function mutate(path, method, body) {
    if (!csrfToken) {
      const session = await request("auth/me.php");
      csrfToken = session.csrf_token || "";
    }
    return request(path, {
      method: method,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-Token": csrfToken
      },
      body: JSON.stringify(body || {})
    });
  }

  /* Finds a cached departure by package and date for the admin calendar and booking dialogs. */
  function departureFor(packageId, date) {
    return departures.find(function (item) {
      return String(item.packageId) === String(packageId) && item.date === date;
    }) || null;
  }

  /* Creates an admin-entered booking, then refreshes the database-backed booking cache. */
  async function createBooking(input) {
    const departure = departureFor(input.packageId, input.travelDate);
    if (!departure) {
      throw new Error("Set up this departure in Availability before adding a booking.");
    }
    const result = await mutate("bookings.php?action=admin-create", "POST", {
      package_id: Number(input.packageId),
      departure_id: departure.id,
      guests: input.guests,
      guest_name: input.client,
      email: input.email,
      phone: input.phone,
      notes: input.notes || ""
    });
    await loadBookings();
    await loadDepartures();
    return result;
  }

  /* Updates a booking status or payment state through the protected admin endpoint. */
  async function updateBooking(reference, changes) {
    if (changes.bookingStatus) {
      await mutate("bookings.php?action=status", "POST", {
        reference: reference,
        status: changes.bookingStatus
      });
    }
    if (changes.paymentStatus === "Paid") {
      await mutate("bookings.php?action=payment", "POST", { reference: reference });
    }
    await Promise.all([loadBookings(), loadDepartures()]);
  }

  /* Deletes a booking through the admin endpoint and reloads the booking cache. */
  async function deleteBooking(reference) {
    await mutate("bookings.php?reference=" + encodeURIComponent(reference), "DELETE");
    await loadBookings();
  }

  /* Loads reservations for a selected departure date in the admin availability panel. */
  async function loadReservations(packageId, date) {
    return request("departures.php?action=reservations&package_id=" +
      encodeURIComponent(packageId) + "&date=" + encodeURIComponent(date));
  }

  /* Saves a reply draft or status change to the admin inquiry endpoint. */
  async function updateInquiry(reference, changes) {
    const body = { reference: reference };
    if (Object.prototype.hasOwnProperty.call(changes, "status")) {
      body.status = changes.status;
    }
    if (Object.prototype.hasOwnProperty.call(changes, "replyDraft")) {
      body.admin_reply = changes.replyDraft;
    }
    await mutate("inquiries.php?action=update", "POST", body);
    await loadInquiries();
  }

  /* Provides shared UI helpers and asynchronous database-backed admin operations. */
  window.TTAdmin = window.TTAdmin || {};
  window.TTAdmin.data = {
    NATIONS: NATIONS,
    PREFIX: PREFIX,
    IMAGES: IMAGES,
    ready: Promise.resolve().then(initializeData),
    getBookings: function () { return bookings.slice(); },
    getInquiries: function () { return inquiries.slice(); },
    getDepartures: function () { return departures.slice(); },
    getPackages: function () { return packages.slice(); },
    loadBookings: loadBookings,
    loadInquiries: loadInquiries,
    loadDepartures: loadDepartures,
    loadPackages: loadPackages,
    departureFor: departureFor,
    loadReservations: loadReservations,
    createBooking: createBooking,
    updateBooking: updateBooking,
    deleteBooking: deleteBooking,
    updateInquiry: updateInquiry,
    mutate: mutate,
    request: request,
    formatPeso: formatPeso,
    formatDate: formatDate,
    todayISO: todayISO
  };
})();
