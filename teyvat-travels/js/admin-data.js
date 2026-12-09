/* Shared admin display helpers; package data is provided only by the packages API. */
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

  window.TTAdmin = window.TTAdmin || {};
  window.TTAdmin.data = {
    NATIONS: NATIONS,
    PREFIX: PREFIX,
    IMAGES: IMAGES,
    getBookings: function () { return window.TTAdminBookingsData ? window.TTAdminBookingsData.getBookings() : []; },
    getInquiries: function () { return window.TTAdminInquiriesData ? window.TTAdminInquiriesData.getInquiries() : []; },
    getDepartures: function () { return []; },
    formatPeso: formatPeso,
    formatDate: formatDate,
    todayISO: todayISO
  };
})();
(function () {
  "use strict";

  var STORAGE_KEY = "tt_admin_bookings_v1";
  var BOOKING_STATUSES = ["Pending", "Confirmed", "Cancelled", "Completed", "Rejected"];
  var PAYMENT_STATUSES = ["Pending", "Paid"];

  function isValidDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
      return false;
    }
    var parts = value.split("-").map(Number);
    var date = new Date(parts[0], parts[1] - 1, parts[2]);
    return date.getFullYear() === parts[0] &&
      date.getMonth() === parts[1] - 1 &&
      date.getDate() === parts[2];
  }

  function validateBooking(booking) {
    if (!booking || typeof booking.reference !== "string" ||
        typeof booking.client !== "string" || !booking.client.trim() ||
        typeof booking.packageId !== "string" || !booking.packageId ||
        !isValidDate(booking.travelDate) ||
        !Number.isSafeInteger(booking.guests) || booking.guests < 1 ||
        !BOOKING_STATUSES.includes(booking.bookingStatus) ||
        !PAYMENT_STATUSES.includes(booking.paymentStatus) ||
        !Number.isFinite(booking.total) || booking.total < 0 ||
        typeof booking.createdAt !== "string" || !Number.isFinite(Date.parse(booking.createdAt)) ||
        (booking.paymentRecordedAt !== undefined &&
          (typeof booking.paymentRecordedAt !== "string" || !Number.isFinite(Date.parse(booking.paymentRecordedAt))))) {
      throw new Error("Saved booking data contains an invalid booking.");
    }
  }

  function readBookings() {
    var raw;
    try {
      raw = localStorage.getItem(STORAGE_KEY);
    } catch (error) {
      throw new Error("Browser storage is unavailable. Bookings could not be loaded.");
    }
    if (raw === null) {
      return [];
    }

    var bookings;
    try {
      bookings = JSON.parse(raw);
    } catch (error) {
      throw new Error("Saved booking data is invalid and could not be read.");
    }
    if (!Array.isArray(bookings)) {
      throw new Error("Saved booking data is invalid and could not be read.");
    }
    bookings.forEach(validateBooking);
    return bookings;
  }

  function writeBookings(bookings) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(bookings));
    } catch (error) {
      throw new Error("Bookings could not be saved in browser storage.");
    }
  }

  function makeReference(bookings, year) {
    var prefix = "BK-" + year + "-";
    var highest = bookings.reduce(function (max, booking) {
      if (booking.reference.indexOf(prefix) !== 0) {
        return max;
      }
      var sequence = Number(booking.reference.slice(prefix.length));
      return Number.isSafeInteger(sequence) ? Math.max(max, sequence) : max;
    }, 0);
    var reference;
    do {
      highest += 1;
      reference = prefix + String(highest).padStart(4, "0");
    } while (bookings.some(function (booking) { return booking.reference === reference; }));
    return reference;
  }

  function getForDate(packageId, date) {
    return readBookings().filter(function (booking) {
      return booking.packageId === String(packageId) && booking.travelDate === date;
    });
  }

  function getConfirmedGuests(packageId, date, exceptReference) {
    return getForDate(packageId, date).reduce(function (total, booking) {
      if (booking.bookingStatus !== "Confirmed" || booking.reference === exceptReference) {
        return total;
      }
      return total + booking.guests;
    }, 0);
  }

  function createBooking(input) {
    var bookings = readBookings();
    var now = new Date();
    var booking = {
      reference: makeReference(bookings, now.getFullYear()),
      client: input.client.trim(),
      packageId: String(input.packageId),
      travelDate: input.travelDate,
      guests: input.guests,
      total: input.total,
      bookingStatus: "Pending",
      paymentStatus: "Pending",
      createdAt: now.toISOString()
    };
    validateBooking(booking);
    bookings.push(booking);
    writeBookings(bookings);
    return booking;
  }

  function updateBooking(reference, changes) {
    var bookings = readBookings();
    var index = bookings.findIndex(function (booking) {
      return booking.reference === reference;
    });
    if (index < 0) {
      throw new Error("This booking could not be found.");
    }
    var updated = Object.assign({}, bookings[index], changes);
    if (changes.paymentStatus === "Paid" && !updated.paymentRecordedAt) {
      updated.paymentRecordedAt = new Date().toISOString();
    } else if (changes.paymentStatus === "Pending") {
      delete updated.paymentRecordedAt;
    }
    validateBooking(updated);
    bookings[index] = updated;
    writeBookings(bookings);
    return updated;
  }

  function deleteBooking(reference) {
    var bookings = readBookings();
    var index = bookings.findIndex(function (booking) {
      return booking.reference === reference;
    });
    if (index < 0) {
      throw new Error("This booking could not be found.");
    }
    bookings.splice(index, 1);
    writeBookings(bookings);
  }

  window.TTAdminBookingsData = {
    getBookings: readBookings,
    getForDate: getForDate,
    getConfirmedGuests: getConfirmedGuests,
    createBooking: createBooking,
    updateBooking: updateBooking,
    deleteBooking: deleteBooking
  };
})();

(function () {
  "use strict";

  var STORAGE_KEY = "tt_admin_inquiries_v1";
  var STATUSES = ["New", "Responded", "Closed"];

  function validateInquiry(inquiry) {
    if (!inquiry || typeof inquiry.reference !== "string" || !inquiry.reference.trim() ||
        typeof inquiry.client !== "string" || !inquiry.client.trim() ||
        typeof inquiry.message !== "string" || !inquiry.message.trim() ||
        !STATUSES.includes(inquiry.status) ||
        typeof inquiry.createdAt !== "string" || !Number.isFinite(Date.parse(inquiry.createdAt)) ||
        (inquiry.email !== undefined && typeof inquiry.email !== "string") ||
        (inquiry.phone !== undefined && typeof inquiry.phone !== "string") ||
        (inquiry.replyDraft !== undefined && typeof inquiry.replyDraft !== "string")) {
      throw new Error("Saved inquiry data contains an invalid inquiry.");
    }
  }

  function getInquiries() {
    var raw;
    try {
      raw = localStorage.getItem(STORAGE_KEY);
    } catch (error) {
      throw new Error("Browser storage is unavailable. Inquiries could not be loaded.");
    }
    if (raw === null) {
      return [];
    }

    var inquiries;
    try {
      inquiries = JSON.parse(raw);
    } catch (error) {
      throw new Error("Saved inquiry data is invalid and could not be read.");
    }
    if (!Array.isArray(inquiries)) {
      throw new Error("Saved inquiry data is invalid and could not be read.");
    }
    inquiries.forEach(validateInquiry);
    return inquiries;
  }

  function updateInquiry(reference, changes) {
    var inquiries = getInquiries();
    var index = inquiries.findIndex(function (inquiry) {
      return inquiry.reference === reference;
    });
    if (index < 0) {
      throw new Error("This inquiry could not be found.");
    }
    if (changes.status !== undefined && !STATUSES.includes(changes.status)) {
      throw new Error("The requested inquiry status is invalid.");
    }
    if (changes.replyDraft !== undefined && typeof changes.replyDraft !== "string") {
      throw new Error("The reply draft must be text.");
    }

    var updated = Object.assign({}, inquiries[index], changes, {
      updatedAt: new Date().toISOString()
    });
    validateInquiry(updated);
    inquiries[index] = updated;
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(inquiries));
    } catch (error) {
      throw new Error("The inquiry could not be saved in browser storage.");
    }
    return updated;
  }

  window.TTAdminInquiriesData = {
    getInquiries: getInquiries,
    updateInquiry: updateInquiry
  };
})();
