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
    button.textContent = me.data.user.full_name.split(/\s+/)[0];
    button.setAttribute("aria-expanded", "false");

    const panel = document.createElement("div");
    panel.className = "cust-account-menu__panel";
    panel.hidden = true;
    [
      ["Overview", "html/customer-html/overview.php"],
      ["My bookings", "html/customer-html/bookings.php"],
      ["My profile", "html/customer-html/profile.php"],
      ["My inquiries", "html/customer-html/inquiries.php"]
    ].forEach(function (item) {
      const accountLink = document.createElement("a");
      accountLink.href = new URL(item[1], rootUrl).href;
      accountLink.textContent = item[0];
      panel.appendChild(accountLink);
    });
    const signOut = document.createElement("button");
    signOut.type = "button";
    signOut.textContent = "Sign out";
    panel.appendChild(signOut);
    menu.appendChild(button);
    menu.appendChild(panel);
    nav.appendChild(menu);

    button.addEventListener("click", function () {
      panel.hidden = !panel.hidden;
      button.setAttribute("aria-expanded", String(!panel.hidden));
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
