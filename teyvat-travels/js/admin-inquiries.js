/* Admin inquiry inbox for filtering saved inquiries and updating their ERD status. */
(function () {
  "use strict";

  var inquiries = [];
  var packages = [];
  var selectedId = null;
  var toastTimer = null;

  /* Finds a page element by its stable id. */
  function byId(id) {
    return document.getElementById(id);
  }

  /* Returns the shared admin data service or reports its unavailable state. */
  function data() {
    if (!window.TTAdmin || !window.TTAdmin.data) {
      throw new Error("Inquiry data is unavailable.");
    }
    return window.TTAdmin.data;
  }

  /* Resolves a package id across the API's normalized and ERD field names. */
  function packageId(pkg) {
    return String(pkg.id !== undefined ? pkg.id : pkg.package_id);
  }

  /* Finds the package associated with an inquiry when one was selected. */
  function packageFor(inquiry) {
    return packages.find(function (pkg) {
      return packageId(pkg) === String(inquiry.package_id);
    }) || null;
  }

  /* Provides a readable package label without trusting HTML from the database. */
  function packageLabel(inquiry) {
    var pkg = packageFor(inquiry);
    return pkg ? (pkg.title || pkg.package_name) : "General inquiry";
  }

  /* Formats an inquiry submission timestamp for the inbox. */
  function formatDate(value) {
    var date = new Date(value);
    return isNaN(date.getTime()) ? "Date unavailable" : date.toLocaleString("en-GB", {
      day: "2-digit",
      month: "short",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit"
    });
  }

  /* Displays a temporary success or error message to the admin. */
  function showToast(message, isError) {
    var toast = byId("inquiries-toast");
    window.clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.toggle("ad-toast--error", Boolean(isError));
    toast.classList.add("is-visible");
    toast.setAttribute("role", isError ? "alert" : "status");
    toastTimer = window.setTimeout(function () {
      toast.classList.remove("is-visible");
    }, 3500);
  }

  /* Creates a text-only element for safe inquiry list rendering. */
  function makeText(tag, className, value) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    node.textContent = value;
    return node;
  }

  /* Chooses the existing visual status style for an inquiry. */
  function statusClass(status) {
    if (status === "New") {
      return "ad-pill ad-pill--pending";
    }
    return status === "Closed" ? "ad-pill ad-pill--off" : "ad-pill";
  }

  /* Finds the selected inquiry in the current API response. */
  function selectedInquiry() {
    return inquiries.find(function (inquiry) {
      return Number(inquiry.client_id) === selectedId;
    }) || null;
  }

  /* Filters inquiries by status and searches their ERD-backed details. */
  function filteredInquiries() {
    var query = byId("inquiries-search").value.trim().toLowerCase();
    var status = byId("inquiries-status").value;
    return inquiries.filter(function (inquiry) {
      var matchesStatus = status === "all" || inquiry.inquiry_status === status;
      var haystack = [
        inquiry.client_id,
        inquiry.full_name,
        inquiry.email,
        inquiry.contact_number,
        inquiry.message,
        packageLabel(inquiry)
      ].join(" ").toLowerCase();
      return matchesStatus && haystack.indexOf(query) !== -1;
    }).sort(function (a, b) {
      return Date.parse(b.submitted_at) - Date.parse(a.submitted_at);
    });
  }

  /* Recalculates the inbox totals from the currently loaded inquiry records. */
  function renderStats() {
    byId("inquiries-total").textContent = String(inquiries.length);
    byId("inquiries-new").textContent = String(inquiries.filter(function (item) {
      return item.inquiry_status === "New";
    }).length);
    byId("inquiries-responded").textContent = String(inquiries.filter(function (item) {
      return item.inquiry_status === "Responded";
    }).length);
    byId("inquiries-closed").textContent = String(inquiries.filter(function (item) {
      return item.inquiry_status === "Closed";
    }).length);
  }

  /* Renders the filtered inquiry buttons and the appropriate empty state. */
  function renderList(rows) {
    var list = byId("inquiries-list");
    list.textContent = "";
    byId("inquiries-count").textContent = rows.length + " of " + inquiries.length + " inquiries";
    byId("inquiries-empty").hidden = inquiries.length !== 0;
    byId("inquiries-filter-empty").hidden = inquiries.length === 0 || rows.length !== 0;

    rows.forEach(function (inquiry) {
      var id = Number(inquiry.client_id);
      var button = document.createElement("button");
      button.className = "inquiry-list-item" + (id === selectedId ? " is-selected" : "");
      button.type = "button";
      button.setAttribute("aria-current", id === selectedId ? "true" : "false");
      button.dataset.id = String(id);

      var top = document.createElement("span");
      top.className = "inquiry-list-item__top";
      top.appendChild(makeText("strong", "inquiry-list-item__client", inquiry.full_name));
      top.appendChild(makeText("span", statusClass(inquiry.inquiry_status), inquiry.inquiry_status));
      button.appendChild(top);
      button.appendChild(makeText("span", "inquiry-list-item__package", packageLabel(inquiry)));
      button.appendChild(makeText("span", "inquiry-list-item__message", inquiry.message));
      button.appendChild(makeText("span", "inquiry-list-item__date", formatDate(inquiry.submitted_at)));
      list.appendChild(button);
    });
  }

  /* Shows the selected inquiry's saved details and current status. */
  function renderDetail(inquiry) {
    byId("inquiry-detail").hidden = !inquiry;
    byId("inquiry-context").hidden = !inquiry;
    byId("inquiry-detail-empty").hidden = Boolean(inquiry);
    if (!inquiry) {
      return;
    }
    byId("inquiry-client").textContent = inquiry.full_name;
    byId("inquiry-email").textContent = inquiry.email;
    byId("inquiry-phone").textContent = inquiry.contact_number;
    byId("inquiry-created").textContent = formatDate(inquiry.submitted_at);
    byId("inquiry-package").textContent = packageLabel(inquiry);
    byId("inquiry-message").textContent = inquiry.message;
    byId("inquiry-status").textContent = inquiry.inquiry_status;
    byId("inquiry-status").className = statusClass(inquiry.inquiry_status);
    byId("inquiry-status-select").value = inquiry.inquiry_status;
  }

  /* Refreshes counts, filtered rows, selection, and the selected inquiry details. */
  function render() {
    try {
      inquiries = data().getInquiries();
      byId("inquiries-storage-error").hidden = true;
      renderStats();
      var rows = filteredInquiries();
      if (!rows.some(function (item) { return Number(item.client_id) === selectedId; })) {
        selectedId = rows.length ? Number(rows[0].client_id) : null;
      }
      renderList(rows);
      renderDetail(selectedInquiry());
    } catch (error) {
      byId("inquiries-storage-error").textContent = error.message || "Inquiries could not be loaded.";
      byId("inquiries-storage-error").hidden = false;
      byId("inquiries-list").textContent = "";
      byId("inquiries-empty").hidden = true;
      byId("inquiries-filter-empty").hidden = true;
      byId("inquiries-count").textContent = "";
      renderDetail(null);
    }
  }

  /* Persists the selected ERD status and reloads the inbox from the API. */
  async function saveStatus() {
    var inquiry = selectedInquiry();
    if (!inquiry) {
      return;
    }
    try {
      await data().updateInquiry(inquiry.client_id, {
        inquiry_status: byId("inquiry-status-select").value
      });
      render();
      showToast("Inquiry status updated.", false);
    } catch (error) {
      showToast(error.message || "The inquiry status could not be updated.", true);
    }
  }

  /* Connects inbox filters, inquiry selection, and status updates to the page. */
  function bind() {
    byId("inquiries-search").addEventListener("input", render);
    byId("inquiries-status").addEventListener("change", render);
    byId("inquiries-list").addEventListener("click", function (event) {
      var button = event.target.closest("button[data-id]");
      if (!button) {
        return;
      }
      selectedId = Number(button.dataset.id);
      render();
    });
    byId("inquiry-save-status").addEventListener("click", saveStatus);
  }

  /* Starts the inbox with the page's package labels and current API records. */
  function init(nextPackages) {
    packages = Array.isArray(nextPackages) ? nextPackages.slice() : [];
    bind();
    render();
  }

  window.TTAdminInquiries = { render: init };

  /* External initialization keeps CSP from permitting inline script execution. */
  window.addEventListener("DOMContentLoaded", function () {
    window.TTAdmin.data.ready
      .then(function () { return window.TTAdmin.data.loadPackages(); })
      .then(function (packages) { window.TTAdminInquiries.render(packages); })
      .catch(function (error) {
        window.TTAdmin.ui.toast(error.message || "Inquiries could not be loaded.", true);
      });

    var total = document.getElementById("inquiries-total");
    var fresh = document.getElementById("inquiries-new");
    var responded = document.getElementById("inquiries-responded");
    var closed = document.getElementById("inquiries-closed");
    var syncClosed = function () {
      var all = Number(total.textContent);
      var rest = all - Number(fresh.textContent) - Number(responded.textContent);
      closed.textContent = Number.isFinite(rest) && rest >= 0 ? String(rest) : "\u2014";
    };
    var watcher = new MutationObserver(syncClosed);
    [total, fresh, responded].forEach(function (node) {
      watcher.observe(node, { childList: true, characterData: true, subtree: true });
    });
    syncClosed();
  });
})();
