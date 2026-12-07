(() => {
  "use strict";
  const panel = document.getElementById("audit-panel");
  if (!panel) return;
  const table = document.getElementById("audit-table");
  const message = document.getElementById("audit-feedback");
  const filter = document.getElementById("audit-entity");
  const endpoint = "/DriveEase/backend/api/audit-events.php";
  let requestId = 0;
  const setText = (el, text) => {
    el.textContent = text;
  };
  async function refresh() {
    const id = ++requestId;
    setText(message, "Loading recent activity…");
    table.replaceChildren();
    try {
      const r = await window.DriveEaseHttp.fetch(
        endpoint + "?limit=100&entity_type=" + encodeURIComponent(filter.value),
        { credentials: "same-origin", cache: "no-store" },
      );
      const data = await r.json();
      if (!r.ok) throw Error(data.message || "Could not load activity");
      if (id !== requestId) return;
      const items = Array.isArray(data.items) ? data.items : [];
      setText(message, items.length ? `${items.length} recent events` : "No events recorded yet.");
      for (const item of items) {
        const tr = document.createElement("tr");
        for (const value of [
          item.created_at,
          item.actor_name || `User #${item.actor_user_id}`,
          item.action,
          `${item.entity_type} #${item.entity_id}`,
          item.description,
        ]) {
          const td = document.createElement("td");
          td.textContent = value ?? "—";
          tr.append(td);
        }
        table.append(tr);
      }
    } catch (err) {
      if (id === requestId) setText(message, err.message || "Unable to load activity");
    }
  }
  filter.addEventListener("change", refresh);
  document.getElementById("audit-refresh")?.addEventListener("click", refresh);
  window.DriveEaseAudit = { open: refresh };
})();
