document.addEventListener("DOMContentLoaded", () => {
  const flash = document.getElementById("adminFlash");
  if (flash) {
    setTimeout(() => flash.remove(), 5000);
  }

  document.querySelectorAll("[data-confirm]").forEach((element) => {
    element.addEventListener("click", (event) => {
      const message = element.getAttribute("data-confirm") || "Are you sure?";
      if (!window.confirm(message)) event.preventDefault();
    });
  });

  document.querySelectorAll("[data-auto-submit]").forEach((select) => {
    select.addEventListener("change", () => select.form?.submit());
  });

  document.querySelectorAll("[data-toggle-password]").forEach((button) => {
    button.addEventListener("click", () => {
      const target = document.getElementById(button.dataset.togglePassword);
      if (!target) return;
      target.type = target.type === "password" ? "text" : "password";
      button.textContent = target.type === "password" ? "Show" : "Hide";
    });
  });
});

// Shared administrator navigation.
(() => {
  const sidebar = document.getElementById("adminSidebar");
  const toggle = document.querySelector(".sidebar-toggle");
  const overlay = document.querySelector("[data-sidebar-overlay]");
  if (!sidebar || !toggle) return;

  const setOpen = (open) => {
    sidebar.classList.toggle("is-open", open);
    overlay?.classList.toggle("is-visible", open);
    toggle.classList.toggle("is-open", open);
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    document.body.classList.toggle("sidebar-open", open);
  };

  toggle.addEventListener("click", () => setOpen(!sidebar.classList.contains("is-open")));
  overlay?.addEventListener("click", () => setOpen(false));
  sidebar.querySelectorAll("a").forEach((a) =>
    a.addEventListener("click", () => {
      if (window.innerWidth <= 760) setOpen(false);
    }),
  );
  window.addEventListener("resize", () => {
    if (window.innerWidth > 760) setOpen(false);
  });
})();

const loginPasswordToggle = document.querySelector("[data-login-password-toggle]");
if (loginPasswordToggle) {
  loginPasswordToggle.addEventListener("click", () => {
    const input = document.getElementById("password");
    if (!input) return;
    const visible = input.type === "text";
    input.type = visible ? "password" : "text";
    loginPasswordToggle.textContent = visible ? "Show" : "Hide";
    loginPasswordToggle.setAttribute("aria-label", visible ? "Show password" : "Hide password");
  });
}
