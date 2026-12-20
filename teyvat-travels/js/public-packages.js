/* Renders the active package catalog into the public homepage carousel. */
(function () {
  "use strict";

  const track = document.querySelector(".home-page .pk-carousel__track");
  const dotsWrapper = document.querySelector(".home-page .pk-carousel__dots");
  const carousel = document.querySelector(".home-page .pk-carousel");
  const filterBar = document.querySelector(".home-page .pk-filters");
  const filterButtons = Array.from(document.querySelectorAll(".home-page .pk-filter-chip"));
  const sortSelect = document.querySelector(".home-page .pk-sort");
  const resultsCount = document.querySelector(".home-page .pk-results-count");
  const priceMinInput = document.getElementById("pk-price-min");
  const priceMaxInput = document.getElementById("pk-price-max");
  const durationMinInput = document.getElementById("pk-duration-min");
  const durationMaxInput = document.getElementById("pk-duration-max");
  const availabilitySelect = document.getElementById("pk-availability");
  const clearFiltersButton = document.getElementById("pk-clear-filters");
  const message = document.getElementById("public-packages-error");
  let allPackages = [];
  let selectedNation = "all";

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
    if (!track || !dotsWrapper || !carousel) {
      return;
    }

    track.textContent = "";
    dotsWrapper.textContent = "";
    const previousButton = carousel.querySelector(".pk-carousel__control--previous");
    const nextButton = carousel.querySelector(".pk-carousel__control--next");
    const viewport = carousel.querySelector(".pk-carousel__viewport");
    const footer = carousel.querySelector(".pk-carousel__footer");
    const hasMultiplePackages = packages.length > 1;
    carousel.classList.toggle("pk-carousel--single", packages.length === 1);
    previousButton.hidden = !hasMultiplePackages;
    nextButton.hidden = !hasMultiplePackages;
    viewport.hidden = packages.length === 0;
    footer.hidden = !hasMultiplePackages;

    if (packages.length === 0) {
      return;
    }

    track.innerHTML = packages.map(function (pkg, index) {
      const catalogIndex = allPackages.findIndex(function (catalogPackage) {
        return catalogPackage.package_id === pkg.package_id;
      });
      const originalIndex = catalogIndex === -1 ? index : catalogIndex;
      const number = String(originalIndex + 1).padStart(2, "0");
      const featuredClass = originalIndex === 0 ? " pk-card--featured" : "";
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

  function numericFilterValue(input) {
    if (!input || input.value.trim() === "") {
      return null;
    }
    const value = Number(input.value);
    return Number.isFinite(value) ? value : null;
  }

  /* Filters the API catalog by nation, price, duration, and available departure dates. */
  function updateCatalog() {
    const minimumPrice = numericFilterValue(priceMinInput);
    const maximumPrice = numericFilterValue(priceMaxInput);
    const minimumDuration = numericFilterValue(durationMinInput);
    const maximumDuration = numericFilterValue(durationMaxInput);
    const availability = availabilitySelect ? availabilitySelect.value : "all";
    const visiblePackages = allPackages.filter(function (pkg) {
      const price = Number(pkg.base_price);
      const duration = Number(pkg.duration_days);
      const hasAvailability = Array.isArray(pkg.next_available_dates) && pkg.next_available_dates.length > 0;
      if (selectedNation !== "all" && pkg.nation !== selectedNation) return false;
      if (minimumPrice !== null && price < minimumPrice) return false;
      if (maximumPrice !== null && price > maximumPrice) return false;
      if (minimumDuration !== null && duration < minimumDuration) return false;
      if (maximumDuration !== null && duration > maximumDuration) return false;
      if (availability === "available" && !hasAvailability) return false;
      if (availability === "unavailable" && hasAvailability) return false;
      return true;
    });
    const sortOrder = sortSelect ? sortSelect.value : "default";

    if (sortOrder === "price-ascending") {
      visiblePackages.sort(function (first, second) {
        return Number(first.base_price) - Number(second.base_price);
      });
    } else if (sortOrder === "price-descending") {
      visiblePackages.sort(function (first, second) {
        return Number(second.base_price) - Number(first.base_price);
      });
    }

    if (resultsCount) {
      resultsCount.textContent = "Showing " + visiblePackages.length +
        " of " + allPackages.length + " packages";
    }
    if (message) {
      if (visiblePackages.length === 0) {
        message.textContent = allPackages.length === 0
          ? "No active tour packages are available right now."
          : "No packages match your filters. Adjust or clear the filters to see more.";
        message.hidden = false;
      } else {
        message.hidden = true;
      }
    }

    renderCards(visiblePackages);
  }

  /* Keeps one nation chip selected, then re-renders the filtered carousel. */
  function handleFilterClick(event) {
    selectedNation = event.currentTarget.dataset.nation;
    filterButtons.forEach(function (button) {
      button.setAttribute("aria-pressed", String(button === event.currentTarget));
    });
    updateCatalog();
  }

  /* Loads active packages for the public home page and shows any API failure accessibly. */
  async function loadPackages() {
    try {
      allPackages = await window.TTPackagesApi.list(false);
      if (!Array.isArray(allPackages)) {
        throw new Error("The package service returned an invalid catalog.");
      }
      if (filterBar) {
        filterBar.hidden = false;
      }
      filterButtons.forEach(function (button) {
        button.addEventListener("click", handleFilterClick);
      });
      if (sortSelect) {
        sortSelect.addEventListener("change", updateCatalog);
      }
      [priceMinInput, priceMaxInput, durationMinInput, durationMaxInput].forEach(function (input) {
        if (input) input.addEventListener("input", updateCatalog);
      });
      if (availabilitySelect) {
        availabilitySelect.addEventListener("change", updateCatalog);
      }
      if (clearFiltersButton) {
        clearFiltersButton.addEventListener("click", function () {
          [priceMinInput, priceMaxInput, durationMinInput, durationMaxInput].forEach(function (input) {
            if (input) input.value = "";
          });
          if (availabilitySelect) availabilitySelect.value = "all";
          selectedNation = "all";
          filterButtons.forEach(function (button) {
            button.setAttribute("aria-pressed", String(button.dataset.nation === "all"));
          });
          if (sortSelect) sortSelect.value = "default";
          updateCatalog();
        });
      }
      updateCatalog();
    } catch (error) {
      if (message) {
        message.textContent = error.message || "Tour packages could not be loaded.";
        message.hidden = false;
      }
    }
  }

  loadPackages();
})();
