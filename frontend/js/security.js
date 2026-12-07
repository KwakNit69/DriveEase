(() => {
  "use strict";
  window.DriveEaseSecurity = {
    async open() {
      const target = document.getElementById("results");
      target.replaceChildren();
      const section = document.createElement("section");
      section.className = "settings-panel";
      section.innerHTML =
        '<h3>Account security</h3><p>Change your password. Other signed-in sessions will be revoked.</p><form class="settings-form"><label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label><label>New password<input name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label><label>Confirm new password<input name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label><button type="submit">Change password</button></form><p role="status"></p>';
      target.append(section);
      const feedback = section.querySelector("[role=status]");
      let token = "";
      try {
        const response = await window.DriveEaseHttp.fetch("/DriveEase/backend/api/security.php", {
          credentials: "same-origin",
        });
        const data = await response.json();
        if (!response.ok) throw Error(data.message);
        token = data.csrf_token;
      } catch (e) {
        feedback.textContent = e.message;
      }
      section.querySelector("form").addEventListener("submit", async (event) => {
        event.preventDefault();
        const form = event.currentTarget,
          button = form.querySelector("button");
        if (button.disabled) return;
        button.disabled = true;
        try {
          const payload = Object.fromEntries(new FormData(form));
          payload.csrf_token = token;
          const response = await window.DriveEaseHttp.fetch("/DriveEase/backend/api/security.php", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload),
          });
          const data = await response.json();
          if (!response.ok) throw Error(data.message);
          form.reset();
          feedback.textContent = data.message;
        } catch (e) {
          feedback.textContent = e.message;
        } finally {
          button.disabled = false;
        }
      });
    },
  };
})();
