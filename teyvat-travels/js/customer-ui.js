/* Public header account menu and Sign out behavior for Teyvat Travels customer sessions. */
(function () {
  "use strict";

  const nav = document.querySelector(".site-nav");
  if (!nav) return;

  /* Resolves customer paths from the public or nation-page script location. */
  const scriptUrl = new URL(document.currentScript.src);
  const rootUrl = new URL("../", scriptUrl);
  const signInUrl = new URL("html/customer-signin.html", rootUrl).href;

  /* Builds and installs the account dropdown or public Sign in link. */
  async function initialize() {
    const link = nav.querySelector(".site-nav__link--auth");
    let me;
    try {
      const response = await fetch(new URL("api/auth/me.php", rootUrl).href, {
        credentials: "same-origin",
        headers: { Accept: "application/json" }
      });
      me = await response.json();
    } catch (error) {
      return;
    }
    if (!me || me.ok !== true || !me.data || !me.data.authenticated ||
        me.data.user.role !== "customer") {
      if (!link) {
        const signIn = document.createElement("a");
        signIn.className = "site-nav__link site-nav__link--auth";
        signIn.href = signInUrl;
        signIn.textContent = "Sign in";
        nav.appendChild(signIn);
      }
      return;
    }

    const existing = link || nav.querySelector(".site-nav__link--auth");
    if (existing) existing.remove();

    const menu = document.createElement("div");
    menu.className = "cust-account-menu";
    const button = document.createElement("button");
    button.className = "site-nav__link cust-account-menu__button";
    button.type = "button";
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 20c.7-3.5 3.4-5.5 7.5-5.5s6.8 2 7.5 5.5"/></svg>';
    button.setAttribute("aria-label", "My account");
    button.setAttribute("title", "My account");
    button.setAttribute("aria-expanded", "false");

    const panel = document.createElement("div");
    panel.className = "cust-account-menu__panel";
    panel.id = "customer-account-menu-panel";
    const accountLink = document.createElement("a");
    accountLink.href = new URL("html/customer-html/overview.php", rootUrl).href;
    accountLink.textContent = "My account";
    panel.appendChild(accountLink);
    const signOut = document.createElement("button");
    signOut.type = "button";
    signOut.textContent = "Sign out";
    panel.appendChild(signOut);
    menu.appendChild(button);
    menu.appendChild(panel);
    nav.appendChild(menu);
    button.setAttribute("aria-controls", panel.id);
    menu.addEventListener("mouseenter", function () {
      button.setAttribute("aria-expanded", "true");
    });
    menu.addEventListener("mouseleave", function () {
      button.setAttribute("aria-expanded", String(menu.contains(document.activeElement)));
    });
    menu.addEventListener("focusin", function () {
      button.setAttribute("aria-expanded", "true");
    });
    menu.addEventListener("focusout", function (event) {
      if (!menu.contains(event.relatedTarget)) {
        button.setAttribute("aria-expanded", String(menu.matches(":hover")));
      }
    });

    signOut.addEventListener("click", async function () {
      await fetch(new URL("api/auth/logout.php", rootUrl).href, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": me.data.csrf_token
        },
        body: "{}"
      }).catch(function () {});
      window.location.href = signInUrl;
    });
  }

  initialize();
})();
