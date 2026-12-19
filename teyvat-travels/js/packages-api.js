/* Shared package API client for the homepage, booking dialog and admin catalog. */
(function () {
  "use strict";

  const currentScript = document.currentScript;
  if (!currentScript || !currentScript.src) {
    throw new Error("The package API client must be loaded from a script file.");
  }
  const scriptUrl = new URL(currentScript.src);
  const apiUrl = new URL("../api/packages.php", scriptUrl);
  const nationMapUrl = new URL("../api/nations.php", scriptUrl);
  const siteRoot = new URL("../", scriptUrl);
  let csrfToken = "";

  /* Fetches the server-issued CSRF token when an admin package mutation is requested. */
  async function ensureCsrfToken() {
    if (csrfToken) {
      return csrfToken;
    }
    const response = await fetch(new URL("../api/auth/me.php", scriptUrl).href, {
      method: "GET",
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    });
    const result = await response.json();
    if (!response.ok || !result || result.ok !== true ||
        !result.data || typeof result.data.csrf_token !== "string") {
      throw new Error("The security token could not be initialized.");
    }
    csrfToken = result.data.csrf_token;
    return csrfToken;
  }

  /* Sends a JSON request to the package API and surfaces HTTP or API errors. */
  async function request(method, options) {
    const url = new URL(apiUrl.href);
    if (options && options.admin) {
      url.searchParams.set("admin", "1");
    }
    if (options && options.action) {
      url.searchParams.set("action", options.action);
    }
    if (options && options.id !== undefined) {
      url.searchParams.set("id", String(options.id));
    }

    const headers = { Accept: "application/json" };
    const fetchOptions = {
      method: method,
      credentials: "same-origin",
      headers: headers
    };
    if (["POST", "PUT", "PATCH", "DELETE"].indexOf(method) !== -1) {
      headers["X-CSRF-Token"] = await ensureCsrfToken();
    }
    if (options && options.body !== undefined) {
      headers["Content-Type"] = "application/json";
      fetchOptions.body = JSON.stringify(options.body);
    }

    const response = await fetch(url.href, fetchOptions);
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error("The package service returned an invalid response.");
    }
    if (!response.ok || !result || result.ok !== true) {
      throw new Error(result && result.error
        ? result.error
        : "The package request could not be completed.");
    }
    return result.data;
  }

  /* Returns active packages for public content or all packages for an admin session. */
  function list(admin) {
    return request("GET", { admin: Boolean(admin) });
  }

  /* Fetches the single server-maintained presentation map for supported nations. */
  async function nations() {
    const response = await fetch(nationMapUrl.href, {
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    });
    const result = await response.json();
    if (!response.ok || !result || result.ok !== true || !result.data) {
      throw new Error(result && result.error ? result.error : "Nation details could not be loaded.");
    }
    return result.data;
  }

  /* Creates a package through the role-protected admin API. */
  function create(packageData) {
    return request("POST", { admin: true, body: packageData });
  }

  /* Updates a package by its database id through the role-protected admin API. */
  function update(id, packageData) {
    return request("PUT", { admin: true, id: id, body: packageData });
  }

  /* Changes a package publication status through the role-protected admin API. */
  function setStatus(id, status) {
    return request("POST", {
      admin: true,
      action: "status",
      body: { id: id, status: status }
    });
  }

  /* Deletes a package through the role-protected admin API. */
  function remove(id) {
    return request("DELETE", { admin: true, id: id });
  }

  /* Resolves a database asset path against the project root for every page depth. */
  function resolveAsset(path) {
    if (typeof path !== "string" || !/^assets\/[A-Za-z0-9_./ -]+$/.test(path) || path.indexOf("..") !== -1) {
      throw new Error("The package contains an invalid image path.");
    }
    return new URL(path, siteRoot).href;
  }

  window.TTPackagesApi = {
    list: list,
    nations: nations,
    create: create,
    update: update,
    setStatus: setStatus,
    remove: remove,
    resolveAsset: resolveAsset
  };
})();
