(() => {
  "use strict";

  const list = document.querySelector("#vehicles");
  if (!list) return;

  const message = document.querySelector("#message");

  const name = document.querySelector("#account");

  const form = document.querySelector("#search-form");

  const apiRoot = "/DriveEase/backend/api/";

  const workspace = "/DriveEase/frontend/workspace.html";

  let loadId = 0;

  function notify(text, error = false) {
    message.textContent = text;
    message.classList.toggle("error", error);
  }

  async function request(path, options = {}) {
    const response = await window.DriveEaseHttp.fetch(apiRoot + path, {
      credentials: "same-origin",
      ...options,
    });

    let data;
    try {
      data = await response.json();
    } catch {
      throw new Error("The server returned an unexpected response.");
    }

    if (response.status === 401) {
      location.assign("/DriveEase/frontend/login.html?error=session-expired");
      throw new Error("Your session has expired.");
    }

    if (!response.ok) throw new Error(data.message || "Request failed.");

    return data;
  }

  function create(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text != null) el.textContent = String(text);
    return el;
  }

  function imageUrl(raw) {
    // File paths are provided by the authenticated vehicle API, and are restricted to public vehicle uploads.

    if (
      typeof raw !== "string" ||
      !/^\/?(?:assets\/)?uploads\/vehicles\/[A-Za-z0-9_.-]+$/.test(raw)
    )
      return null;

    return "/DriveEase/frontend/" + raw.replace(/^\//, "");
  }

  function vehicleCard(v) {
    const card = create("article", "vehicle-card");

    const src = imageUrl(v.image_path);

    if (src) {
      const img = create("img");
      img.src = src;
      img.loading = "lazy";
      img.alt = String(v.vehicle_name || "Rental vehicle");
      img.onerror = () => {
        img.replaceWith(create("div", "vehicle-img-fallback", "Photo coming soon"));
      };
      card.append(img);
    } else card.append(create("div", "vehicle-img-fallback", "Photo coming soon"));

    const views = create("div", "vehicle-views");

    for (const p of v.photos || []) {
      const url = imageUrl(p.image_path);
      if (!url) continue;
      const b = create("button", null, p.photo_view === "Other" ? "Photo" : p.photo_view);
      b.type = "button";
      b.setAttribute("aria-label", "Show " + p.photo_view + " photo of " + v.vehicle_name);
      b.addEventListener("click", () => {
        let img = card.querySelector("img");
        if (!img) {
          img = create("img");
          card.prepend(img);
        }
        img.src = url;
        img.alt = v.vehicle_name + " — " + p.photo_view;
        for (const button of views.children)
          button.setAttribute("aria-pressed", String(button === b));
      });
      views.append(b);
    }

    if (views.children.length > 1) card.append(views);

    const body = create("div", "details");

    body.append(
      create("h2", null, v.vehicle_name || "Vehicle"),
      create("p", null, [v.brand, v.model, v.year, v.category_name].filter(Boolean).join(" · ")),
    );

    body.append(
      create(
        "p",
        "price",
        "₱" +
          Number(v.daily_rate || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
          }) +
          " / day",
      ),
    );

    const booking = create("a", "book-link", "Select vehicle");

    booking.href =
      workspace + "?module=vehicles&vehicle_id=" + encodeURIComponent(String(v.vehicle_id));

    booking.setAttribute("aria-label", "Book " + String(v.vehicle_name || "vehicle"));

    body.append(booking);
    card.append(body);
    return card;
  }

  async function load(q = "") {
    const seq = ++loadId;
    notify("Finding available vehicles…");
    list.replaceChildren();

    try {
      const data = await request("vehicles.php?q=" + encodeURIComponent(q));
      if (seq !== loadId) return;

      const vehicles = Array.isArray(data.vehicles) ? data.vehicles : [];

      notify(
        vehicles.length
          ? `${vehicles.length} available vehicle${vehicles.length === 1 ? "" : "s"}`
          : "",
      );

      if (!vehicles.length)
        list.append(create("div", "empty-state", "No matching vehicles. Try another search."));
      else list.append(...vehicles.map(vehicleCard));
    } catch (err) {
      if (seq !== loadId) return;
      notify(err.message || "Unable to load vehicles.", true);
    }
  }

  form?.addEventListener("submit", (event) => {
    event.preventDefault();
    load(form.elements.namedItem("q").value.trim());
  });

  document.querySelector("#logout")?.addEventListener("click", async () => {
    try {
      await request("logout.php", { method: "POST" });
      location.assign("/DriveEase/frontend/login.html");
    } catch (err) {
      notify(err.message, true);
    }
  });

  (async () => {
    try {
      const session = await request("session.php");
      name.textContent = "Hello, " + (session.user?.first_name || "there");
      await load();
    } catch (err) {
      notify(err.message, true);
    }
  })();
})();
