/* Renders the active package catalog into the public homepage carousel. */
(function () {
  "use strict";

  const track = document.querySelector(".home-page .pk-carousel__track");
  const dotsWrapper = document.querySelector(".home-page .pk-carousel__dots");
  const message = document.getElementById("public-packages-error");

  /* Escapes package values before placing them in the existing card HTML. */
  function escHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  /* Formats an amount as the existing homepage's per-person peso price. */
  function formatPrice(value) {
    return "From ₱" + Number(value).toLocaleString("en-PH") + " per person";
  }

  /* Allows only the expected local nation-page links in generated card markup. */
  function safeNationLink(value) {
    const link = String(value || "");
    return /^html\/nation-html\/[a-z]+\.html$/.test(link) ? link : "#";
  }

  /* Builds the existing package-card markup using values returned by the packages API. */
  function renderCards(packages) {
    if (!track || !dotsWrapper) {
      return;
    }

    track.textContent = "";
    dotsWrapper.textContent = "";
    if (packages.length === 0) {
      if (message) {
        message.textContent = "No active tour packages are available right now.";
        message.hidden = false;
      }
      return;
    }
    if (message) {
      message.hidden = true;
    }

    track.innerHTML = packages.map(function (pkg, index) {
      const number = String(index + 1).padStart(2, "0");
      const featuredClass = index === 0 ? " pk-card--featured" : "";
      const stops = Array.isArray(pkg.stops) ? pkg.stops : [];
      const link = safeNationLink(pkg.nation_link);
      const image = window.TTPackagesApi.resolveAsset(pkg.image);
      const duration = pkg.duration_days + " Days / " + pkg.duration_nights + " Nights";
      const price = formatPrice(pkg.base_price);
      const stopsHtml = stops.map(function (stop) {
        return "<li>" + escHtml(stop) + "</li>";
      }).join("");

      return '<div class="pk-carousel__slide' + (index === 0 ? " is-active" : "") + '"' +
        ' role="group" aria-roledescription="slide" aria-label="' + (index + 1) + ' of ' + packages.length + '"' +
        ' data-slide-index="' + index + '">' +
        '<article class="pk-card' + featuredClass + '" style="--accent: ' + escHtml(pkg.accent) + ';">' +
          '<div class="pk-card__visual">' +
            '<a class="pk-card__image-link" href="' + link + '">' +
              '<img class="pk-card__image" src="' + escHtml(image) + '" alt="' + escHtml(pkg.image_alt) + '" loading="lazy" width="1600" height="900">' +
            '</a>' +
            '<span class="pk-card__shade" aria-hidden="true"></span>' +
            '<span class="pk-card__index" aria-hidden="true">' + number + '</span>' +
            '<span class="pk-card__badge">' + escHtml(pkg.badge) + '</span>' +
            '<div class="pk-card__overlay">' +
              '<a class="pk-region" href="' + link + '">' + escHtml(pkg.nation) + '</a>' +
              '<h3 class="pk-title">' + escHtml(pkg.package_name) + '</h3>' +
              '<p class="pk-card__price">' + escHtml(price) + '</p>' +
            '</div>' +
          '</div>' +
          '<div class="pk-card__body">' +
            '<p class="pk-description">' + escHtml(pkg.description) + '</p>' +
            '<ul class="pk-stops" aria-label="Featured stops">' + stopsHtml + '</ul>' +
            '<div class="pk-meta">' +
              '<div class="pk-stat"><p class="pk-stat-label">Duration</p><p class="pk-stat-value">' + escHtml(duration) + '</p></div>' +
              '<div class="pk-stat"><p class="pk-stat-label">Starting price</p><p class="pk-stat-value">' + escHtml(price) + '</p></div>' +
            '</div>' +
            '<div class="pk-card__actions">' +
              '<a class="pk-link" href="' + link + '">View details <span aria-hidden="true">&#8594;</span></a>' +
            '</div>' +
          '</div>' +
        '</article>' +
        '</div>';
    }).join("");

    dotsWrapper.innerHTML = packages.map(function (pkg, index) {
      return '<button class="pk-carousel__dot" type="button"' +
        ' aria-label="Go to slide ' + (index + 1) + '"' +
        ' aria-current="' + (index === 0 ? "true" : "false") + '"' +
        ' data-slide-to="' + index + '"></button>';
    }).join("");

    if (typeof window.TT_initSlider === "function") {
      window.TT_initSlider();
    }
  }

  /* Loads active packages for the public home page and shows any API failure accessibly. */
  async function loadPackages() {
    try {
      const packages = await window.TTPackagesApi.list(false);
      renderCards(packages);
    } catch (error) {
      if (message) {
        message.textContent = error.message || "Tour packages could not be loaded.";
        message.hidden = false;
      }
    }
  }

  loadPackages();
})();
