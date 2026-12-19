/* Customer sign-in/sign-up view, including real auth API requests and booking tracking. */
(function () {
  "use strict";

  const root = new URL("../", document.currentScript.src);
  const tabs = document.getElementById("cust-auth-tabs");
  const signinForm = document.getElementById("cust-signin");
  const signupForm = document.getElementById("cust-signup");
  const subtitle = document.getElementById("cust-sub");
  const done = document.getElementById("cust-done");
  const tabCopy = {
    in: "Welcome back. Your next journey is waiting.",
    up: "Create an account to plan and book your journeys."
  };
  let csrfToken = "";

  /* Returns parsed API data or throws the server's inline error message. */
  async function request(url, options, retryCsrf) {
    const response = await fetch(url, Object.assign({ credentials: "same-origin" }, options));
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error("The server returned an invalid response.");
    }
    if (!response.ok || result.ok !== true) {
      if (retryCsrf !== false && response.status === 403 &&
          result.error === "The security token is missing or invalid. Refresh the page and try again." &&
          options && options.headers && options.headers["X-CSRF-Token"]) {
        csrfToken = "";
        const token = await ensureCsrfToken();
        const retryOptions = Object.assign({}, options, {
          headers: Object.assign({}, options.headers, { "X-CSRF-Token": token })
        });
        return request(url, retryOptions, false);
      }
      throw new Error(result.error || "The request could not be completed.");
    }
    return result.data;
  }

  /* Loads the anonymous session CSRF token for POST and register requests. */
  async function ensureCsrfToken() {
    if (csrfToken) {
      return csrfToken;
    }
    const data = await request(new URL("api/auth/me.php", root).href, {
      headers: { Accept: "application/json" }
    });
    if (!data || typeof data.csrf_token !== "string") {
      throw new Error("Sign-in could not be initialized.");
    }
    csrfToken = data.csrf_token;
    return csrfToken;
  }

  /* Switches the tab indicator and shows only the selected form. */
  function go(tab) {
    tabs.dataset.custTab = tab;
    signinForm.hidden = tab !== "in";
    signupForm.hidden = tab !== "up";
    document.getElementById("cust-tab-in").setAttribute("aria-selected", String(tab === "in"));
    document.getElementById("cust-tab-up").setAttribute("aria-selected", String(tab === "up"));
    subtitle.textContent = tabCopy[tab];
    done.textContent = "";
  }

  document.getElementById("cust-tab-in").addEventListener("click", function () { go("in"); });
  document.getElementById("cust-tab-up").addEventListener("click", function () { go("up"); });
  document.querySelectorAll("[data-cust-go]").forEach(function (button) {
    button.addEventListener("click", function () { go(button.dataset.custGo); });
  });

  /* Shows or hides one password field while preserving the existing layout. */
  document.querySelectorAll("[data-cust-reveal]").forEach(function (button) {
    button.addEventListener("click", function () {
      const input = document.getElementById(button.dataset.custReveal);
      const show = input.type === "password";
      input.type = show ? "text" : "password";
      button.textContent = show ? "Hide" : "Show";
    });
  });

  /* Toggles inline bad-field styling. */
  function setBad(inputId, bad) {
    document.getElementById(inputId).parentNode.classList.toggle("cust-f--bad", bad);
  }

  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  /* Signs in with the real auth endpoint and redirects to the account role view. */
  signinForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    const email = signinForm.elements.email.value.trim();
    const password = signinForm.elements.password.value;
    const remember = signinForm.elements.remember.checked;
    const emailValid = emailPattern.test(email);
    const passwordValid = password.length >= 8;
    setBad("cust-login-email", !emailValid);
    setBad("cust-login-password", !passwordValid);

    const message = document.getElementById("cust-login-message");
    message.textContent = !emailValid
      ? "Enter a valid email address."
      : (!passwordValid ? "Enter your password." : "");
    if (!emailValid || !passwordValid) {
      (emailValid ? signinForm.elements.password : signinForm.elements.email).focus();
      return;
    }

    try {
      const token = await ensureCsrfToken();
      const data = await request(new URL("api/auth/login.php", root).href, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": token
        },
        body: JSON.stringify({ email: email, password: password, remember: remember })
      });
      done.textContent = "Signed in. Opening your journeys\u2026";
      const redirect = data.redirect.indexOf("customer-html/") === 0 ||
        data.redirect.indexOf("admin-html/") === 0
        ? "html/" + data.redirect
        : data.redirect;
      window.setTimeout(function () {
        window.location.assign(new URL(redirect, root).href);
      }, 400);
    } catch (error) {
      setBad("cust-login-password", true);
      message.textContent = error.message;
    }
  });

  /* Registers a customer and links earlier guest bookings with the same email. */
  signupForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    const fullName = signupForm.elements.full_name.value.trim();
    const email = signupForm.elements.email.value.trim();
    const phone = signupForm.elements.phone.value.trim();
    const password = signupForm.elements.password.value;
    const confirm = signupForm.elements.password_confirm.value;

    const nameValid = fullName !== "";
    const emailValid = emailPattern.test(email);
    const passwordValid = password.length >= 8 &&
      /[A-Za-z]/.test(password) && /[0-9]/.test(password);
    const confirmValid = confirm !== "" && password === confirm;

    setBad("cust-register-name", !nameValid);
    setBad("cust-register-email", !emailValid);
    setBad("cust-register-password", !passwordValid);
    setBad("cust-register-confirm", !confirmValid);

    const message = document.getElementById("cust-register-message");
    message.textContent = !nameValid
      ? "Enter your full name."
      : (!emailValid
        ? "Enter a valid email address."
        : (!passwordValid
          ? "Use at least 8 characters with a letter and a number."
          : (!confirmValid ? "Passwords don\u2019t match." : "")));
    if (!nameValid || !emailValid || !passwordValid || !confirmValid) {
      return;
    }

    try {
      const token = await ensureCsrfToken();
      const data = await request(new URL("api/auth/register.php", root).href, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": token
        },
        body: JSON.stringify({
          full_name: fullName,
          email: email,
          phone: phone,
          password: password,
          password_confirm: confirm
        })
      });
      done.textContent = "Account created. Welcome aboard, traveller.";
      window.setTimeout(function () {
        window.location.assign(new URL("html/" + data.redirect, root).href);
      }, 400);
    } catch (error) {
      message.textContent = error.message;
    }
  });

  const trackDialog = document.getElementById("cust-track-dialog");
  document.querySelectorAll("[data-cust-track-open]").forEach(function (button) {
    button.addEventListener("click", function () {
      trackDialog.showModal();
    });
  });
  document.getElementById("cust-track-close").addEventListener("click", function () {
    trackDialog.close();
  });

  /* Tracks an existing booking without exposing its details to an unsigned-in session. */
  document.getElementById("cust-track-form").addEventListener("submit", async function (event) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const reference = String(form.get("reference") || "").trim();
    const email = String(form.get("email") || "").trim();
    const message = document.getElementById("cust-track-message");
    const result = document.getElementById("cust-track-result");
    message.textContent = "";
    result.textContent = "";
    if (!reference || !emailPattern.test(email)) {
      message.textContent = "Enter a valid reference and email address.";
      return;
    }
    try {
      const token = await ensureCsrfToken();
      const data = await request(new URL("api/track.php", root).href, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": token
        },
        body: JSON.stringify({ reference: reference, email: email })
      });
      result.innerHTML =
        '<div class="cust-track-result"><strong>' + escHtml(data.package_name) + '</strong><br>' +
        'Reference: ' + escHtml(data.reference) + '<br>Status: ' + escHtml(data.booking_status) +
        '<br>Departure: ' + escHtml(data.travel_date) + '</div>';
    } catch (error) {
      message.textContent = error.message;
    }
  });

  /* Escapes server values before inserting booking tracking details. */
  function escHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }
})();
