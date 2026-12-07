(() => {
  "use strict";
  const results = document.getElementById("results");
  if (!results) return;
  let version = 0;
  const queue = document.createElement("section");
  queue.id = "owner-queue";
  queue.className = "settings-panel";
  queue.hidden = true;
  document.getElementById("dashboard-analytics").before(queue);
  async function load() {
    const selected = document.querySelector("#nav button.active");
    queue.hidden = selected?.dataset.name !== "summary";
    if (queue.hidden) return;
    if (!document.querySelector('#nav button[data-name="operations"]')) {
      queue.hidden = true;
      return;
    }
    const current = ++version;
    try {
      const response = await window.DriveEaseHttp.fetch("/DriveEase/backend/api/owner-queue.php");
      const d = await response.json();
      if (!response.ok) throw Error(d.message);
      if (
        current !== version ||
        document.querySelector("#nav button.active")?.dataset.name !== "summary"
      )
        return;
      const host = queue;
      host.replaceChildren();
      const h = document.createElement("h3");
      h.textContent = "Today and awaiting action";
      host.append(h);
      const labels = {
        financial_reviews: ["Cancellation / no-show reviews", "reservations"],
        pickups_today: ["Pickups today", "operations"],
        returns_today: ["Returns today", "operations"],
        overdue: ["Overdue rentals", "operations"],
        unpaid_rentals: ["Rentals with unpaid balances", "payments"],
        booking_decisions: ["Booking approvals", "reservations"],
        document_decisions: ["Documents to review", "documents"],
        extension_decisions: ["Extension decisions", "reservations"],
        assessment_decisions: ["Return assessments", "reservations"],
        maintenance_due: ["Maintenance due", "maintenance"],
      };
      for (const [key, [label, module]] of Object.entries(labels)) {
        const b = document.createElement("button");
        b.type = "button";
        const caption = document.createElement("span");
        caption.textContent = label;
        const value = document.createElement("strong");
        value.textContent = Number(d.counts[key] || 0);
        b.append(caption, value);
        b.addEventListener("click", () =>
          document.querySelector('#nav button[data-name="' + module + '"]')?.click(),
        );
        host.append(b);
      }
      const backup = document.createElement("p");
      backup.className = "queue-backup";
      backup.textContent = d.backup
        ? "Latest local backup: " +
          new Date(d.backup.created_at).toLocaleString("en-PH") +
          " · " +
          (d.backup.restore_verified ? "Restore check passed" : "Restore check pending")
        : "No automated backup recorded yet.";
      if (d.backup?.bundle_verified)
        backup.textContent +=
          " · Encrypted SQL + uploaded files verified" +
          (d.backup.external_copy_at
            ? " · Destination copy verified"
            : " · Destination copy not configured");
      if (d.backup_failed)
        backup.textContent += " · A recent backup/check failed. Review Windows Task Scheduler.";
      host.append(backup);
    } catch (e) {
      const message = document.getElementById("message");
      if (message && document.querySelector("#nav button.active")?.dataset.name === "summary") {
        message.hidden = false;
        message.textContent =
          "Daily action counts could not load. Use Daily operations to check rentals.";
      }
    }
  }
  document.getElementById("nav")?.addEventListener("click", () => {
    version++;
    setTimeout(load, 100);
  });
  document.getElementById("refresh")?.addEventListener("click", () => setTimeout(load, 100));
  new MutationObserver(() => {
    if (document.querySelector("#nav button.active")) load();
  }).observe(document.getElementById("nav"), { childList: true });
  load();
})();
