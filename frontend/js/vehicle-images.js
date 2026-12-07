(() => {
  "use strict";

  const panel = document.getElementById("vehicle-images-panel");

  const selector = document.getElementById("vehicle-image-select");

  const form = document.getElementById("vehicle-image-form");

  const feedback = document.getElementById("vehicle-image-feedback");

  const gallery = document.getElementById("vehicle-image-gallery");

  if (!panel || !selector || !form || !feedback || !gallery) return;

  const endpoint = "/DriveEase/backend/api/vehicle-images.php";

  let token = "";

  let pending = false;

  const getJSON = async (url, options = {}) => {
    const response = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      ...options,
    });

    const payload = await response.json();

    if (!response.ok) throw new Error(payload.message || "Image operation failed");

    return payload;
  };

  async function refresh() {
    gallery.replaceChildren();

    const id = selector.value;

    if (!id) {
      feedback.textContent = "Save a vehicle before uploading a photo.";
      return;
    }

    const payload = await getJSON(endpoint + "?vehicle_id=" + encodeURIComponent(id));

    token = payload.csrf_token;

    const seenViews = new Set();
    for (const picture of payload.images || []) {
      const item = document.createElement("figure");

      const img = document.createElement("img");

      const value = String(picture.image_path || "");

      if (!/^uploads\/vehicles\/[a-zA-Z0-9_.-]+$/.test(value)) continue;

      img.src = "/DriveEase/frontend/" + value;

      img.alt = "Vehicle photo";

      img.loading = "lazy";

      img.style.cssText = "width:110px;height:82px;object-fit:cover;border-radius:8px";

      const caption = document.createElement("figcaption");

      caption.textContent =
        (picture.photo_view === "Other" ? "Photo" : picture.photo_view) +
        (Number(picture.is_primary) === 1
          ? " · Cover"
          : seenViews.has(picture.photo_view)
            ? " · Previous"
            : "");
      seenViews.add(picture.photo_view);

      item.append(img, caption);

      gallery.append(item);
    }

    if (!gallery.children.length) gallery.textContent = "No images uploaded yet.";
  }

  async function open(vehicles) {
    panel.hidden = false;

    selector.replaceChildren();

    for (const vehicle of vehicles || []) {
      const option = document.createElement("option");

      option.value = vehicle.vehicle_id;

      option.textContent = "#" + vehicle.vehicle_id + " · " + vehicle.vehicle_name;

      selector.append(option);
    }

    feedback.textContent = "";

    try {
      await refresh();
    } catch (e) {
      feedback.textContent = e.message;
    }
  }

  selector.addEventListener("change", () =>
    refresh().catch((e) => {
      feedback.textContent = e.message;
    }),
  );

  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    if (pending) return;

    try {
      if (!selector.value) throw Error("Select a saved vehicle first.");
      if (!validateForm(form)) throw Error("Choose at least one photo.");
    } catch (e) {
      feedback.textContent = e.message;
      return;
    }

    pending = true;

    const button = form.querySelector('button[type="submit"]');

    button.disabled = true;

    try {
      const data = new FormData(form);

      data.set("vehicle_id", selector.value);

      data.set("csrf_token", token);

      const result = await getJSON(endpoint, { method: "POST", body: data });

      form.reset();

      await refresh();

      feedback.textContent = result.message;
    } catch (e) {
      feedback.textContent = e.message;
    } finally {
      pending = false;
      button.disabled = false;
    }
  });

  function validateForm(target) {
    let count = 0;

    for (const input of target.querySelectorAll('input[type="file"]'))
      for (const file of input.files) {
        if (file.size > 2 * 1024 * 1024) throw Error("Each vehicle photo must be 2 MB or less.");

        if (!["image/jpeg", "image/png", "image/webp"].includes(file.type))
          throw Error("Choose JPG, PNG or WEBP photos.");

        count++;
      }

    return count;
  }

  for (const input of document.querySelectorAll('.vehicle-photo-slots input[type="file"]')) {
    const preview = input.parentElement.querySelector(".vehicle-photo-preview");

    input.addEventListener("change", () => {
      preview.replaceChildren();
      const file = input.files[0];
      if (!file) return;

      if (
        !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
        file.size > 2 * 1024 * 1024
      ) {
        preview.textContent = "Choose a JPG, PNG or WEBP up to 2 MB.";
        return;
      }

      const img = document.createElement("img"),
        url = URL.createObjectURL(file);
      img.alt = "Selected " + input.name.replace("photo_", "") + " photo";
      img.onload = img.onerror = () => URL.revokeObjectURL(url);
      img.src = url;
      preview.append(img);
    });

    input.form.addEventListener("reset", () => preview.replaceChildren());
  }

  window.DriveEaseVehicleImages = {
    open,
    validateForm,
    close: () => {
      panel.hidden = true;
    },
  };
})();
