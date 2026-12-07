(() => {
  "use strict";
  const form = document.querySelector("form");
  if (!form) return;
  const notice = document.getElementById("notice");
  function show(msg, ok = false) {
    notice.textContent = msg;
    notice.classList.toggle("ok", ok);
    notice.hidden = false;
  }
  const mode = form.id === "register-form" ? "register" : "login";
  if (new URLSearchParams(location.search).get("error") === "invalid-role")
    show("Invalid account role. Contact the administrator.");
  if (new URLSearchParams(location.search).get("error") === "session-expired")
    show("Your session has expired. Please sign in again.");
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const btn = form.querySelector("button[type=submit]");
    btn.disabled = true;
    notice.hidden = true;
    const payload = Object.fromEntries(new FormData(form));
    try {
      const response = await window.DriveEaseHttp.fetch(
        "/DriveEase/backend/api/auth/" + mode + ".php",
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          credentials: "same-origin",
          body: JSON.stringify(payload),
        },
      );
      const data = await response.json();
      if (!response.ok)
        throw new Error(
          mode === "login" && response.status === 401
            ? "Email or password is incorrect, or your account is inactive."
            : data.message || "Request failed",
        );
      if (data.redirect) {
        location.assign(data.redirect);
        return;
      }
      show(data.message || "Account created. You may now log in.", true);
      if (mode === "register") form.reset();
    } catch (err) {
      show(err.message || "Network error. Try again.");
    } finally {
      btn.disabled = false;
    }
  });
})();
