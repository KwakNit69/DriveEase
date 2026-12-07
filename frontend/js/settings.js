(() => {
  "use strict";
  const url = "/DriveEase/backend/api/settings.php";
  const panel = document.getElementById("settings-panel");
  const form = document.getElementById("settings-form");
  const feedback = document.getElementById("settings-feedback");
  let token = "";
  let saving = false;
  const show = (text, error = false) => {
    feedback.textContent = text;
    feedback.classList.toggle("is-error", error);
  };
  const request = async (options = {}) => {
    const response = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      ...options,
    });
    let data;
    try {
      data = await response.json();
    } catch (_) {
      throw new Error("Invalid response from settings API");
    }
    if (response.status === 401) {
      window.location.assign("/DriveEase/frontend/login.html");
      throw new Error("Session expired");
    }
    if (!response.ok) throw new Error(data.message || "Settings request failed");
    return data;
  };
  window.DriveEaseSettings = {
    async open() {
      panel.hidden = false;
      show("Loading settings…");
      try {
        const data = await request();
        token = data.csrf_token;
        for (const [key, value] of Object.entries(data.settings || {})) {
          const input = form.elements.namedItem(key);
          if (input) input.value = value;
        }
        show("Changes take effect for the features that read these settings.");
      } catch (err) {
        show(err.message, true);
      }
    },
  };
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (saving) return;
    const button = form.querySelector('button[type="submit"]');
    saving = true;
    button.disabled = true;
    show("Saving settings…");
    try {
      const settings = Object.fromEntries(new FormData(form));
      const data = await request({
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ csrf_token: token, settings }),
      });
      show(data.message || "Saved");
    } catch (err) {
      show(err.message, true);
    } finally {
      saving = false;
      button.disabled = false;
    }
  });
})();
