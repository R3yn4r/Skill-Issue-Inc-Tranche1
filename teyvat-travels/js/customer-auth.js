/* Customer sign-in/sign-up view, including real authentication and account creation. */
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
    const url = new URL(window.location.href);
    url.searchParams.set("tab", tab === "up" ? "signup" : "signin");
    window.history.replaceState({}, "", url);
  }
  const initialTab = new URL(window.location.href).searchParams.get("tab");
  go(initialTab === "signup" ? "up" : "in");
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
      button.setAttribute("aria-pressed", String(show));
      button.setAttribute("aria-label", show ? "Hide password" : "Show password");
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
      const submit = signinForm.querySelector(".cust-cta");
      submit.disabled = true;
      submit.setAttribute("aria-busy", "true");
      submit.textContent = "Signing in...";
      const token = await ensureCsrfToken();
      const data = await request(new URL("api/auth/login.php", root).href, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": token
        },
        body: JSON.stringify({ email: email, password: password })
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
      const submit = signinForm.querySelector(".cust-cta");
      submit.disabled = false;
      submit.removeAttribute("aria-busy");
      submit.textContent = "Sign in";
      message.textContent = /fetch|network|failed/i.test(error.message)
        ? "We could not reach the server. Check your connection and try again."
        : error.message;
    }
  });

  /* Registers a customer account from the customer sign-up form. */
  signupForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    const fullName = signupForm.elements.full_name.value.trim();
    const email = signupForm.elements.email.value.trim();
    const contactNumber = signupForm.elements.contact_number.value.trim();
    const password = signupForm.elements.password.value;
    const confirm = signupForm.elements.password_confirm.value;

    const nameValid = fullName !== "";
    const emailValid = emailPattern.test(email);
    const contactValid = /^[+()\d\s.-]+$/.test(contactNumber) &&
      contactNumber.replace(/\D/g, "").length >= 7 &&
      contactNumber.replace(/\D/g, "").length <= 15;
    const passwordValid = password.length >= 8 &&
      /[A-Za-z]/.test(password) && /[0-9]/.test(password);
    const confirmValid = confirm !== "" && password === confirm;

    setBad("cust-register-name", !nameValid);
    setBad("cust-register-email", !emailValid);
    setBad("cust-register-phone", !contactValid);
    setBad("cust-register-password", !passwordValid);
    setBad("cust-register-confirm", !confirmValid);

    const message = document.getElementById("cust-register-message");
    message.textContent = !nameValid
      ? "Enter your full name."
      : (!emailValid
        ? "Enter a valid email address."
        : (!contactValid
          ? "Enter a contact number with 7 to 15 digits."
          : (!passwordValid
          ? "Use at least 8 characters with a letter and a number."
          : (!confirmValid ? "Passwords don\u2019t match." : ""))));
    if (!nameValid || !emailValid || !contactValid || !passwordValid || !confirmValid) {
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
          contact_number: contactNumber,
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

  ensureCsrfToken().then(function () {
    return request(new URL("api/auth/me.php", root).href, {
      headers: { Accept: "application/json" }
    });
  }).then(function (data) {
    if (!data || !data.authenticated) return;
    if (data.actor === "customer") {
      window.location.replace(new URL("html/customer-html/overview.php", root).href);
    } else if (data.actor === "admin") {
      window.location.replace(new URL("html/admin-html/admin-dashboard.php", root).href);
    }
  }).catch(function () {});
})();
