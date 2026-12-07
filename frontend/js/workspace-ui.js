/* Progressive enhancement for the existing role-based workspace. */
(() => {
  "use strict";
  const nav = document.getElementById("nav");
  const filter = document.getElementById("module-search");
  const tableFilter = document.getElementById("record-search");
  const results = document.getElementById("results");
  const status = document.getElementById("table-search-status");
  const toggle = document.getElementById("sidebar-toggle");
  const sidebar = document.querySelector(".sidebar");
  if (!nav || !results) return;
  // The hosted free plan is intentionally labelled as a demo. A localhost
  // installation has its own database and must not imply that it resets data.
  if (["localhost", "127.0.0.1"].includes(location.hostname)) {
    const demoNotice = document.querySelector('aside[role="note"]');
    if (demoNotice?.textContent.includes("DEMO ONLY")) demoNotice.remove();
  }
  function applyNavFilter() {
    const q = (filter?.value || "").trim().toLocaleLowerCase();
    nav
      .querySelectorAll("button")
      .forEach((b) => (b.hidden = Boolean(q) && !b.textContent.toLocaleLowerCase().includes(q)));
  }
  filter?.addEventListener("input", applyNavFilter);
  // Keep the selected workspace module in the address bar. The main workspace
  // already restores `?module=` during startup; previously navigation never
  // wrote that value, so a browser refresh always fell back to Overview.
  nav.addEventListener(
    "click",
    (event) => {
      const button = event.target.closest("button[data-name]");
      if (!button || !nav.contains(button)) return;
      const url = new URL(location.href);
      const next = button.dataset.name;
      if (url.searchParams.get("module") === next) return;
      url.searchParams.set("module", next);
      ["vehicle_id", "reservation_id", "document_id"].forEach((key) =>
        url.searchParams.delete(key),
      );
      history.replaceState(null, "", url.pathname + (url.search || "") + url.hash);
    },
    true,
  );
  nav.addEventListener("click", () => {
    if (matchMedia("(max-width:760px)").matches) {
      sidebar?.classList.remove("mobile-open");
      toggle?.setAttribute("aria-expanded", "false");
    }
  });
  toggle?.addEventListener("click", () => {
    const open = sidebar.classList.toggle("mobile-open");
    toggle.setAttribute("aria-expanded", String(open));
  });
  function applyTableFilter() {
    const table = results.querySelector("table");
    const cards = [...results.querySelectorAll(".vehicle-product")];
    if (!table && !cards.length) {
      tableFilter.hidden = true;
      tableFilter.value = "";
      status.hidden = true;
      return;
    }
    tableFilter.hidden = false;
    tableFilter.placeholder = cards.length ? "Search cars…" : "Search records…";
    const rows = cards.length ? cards : [...table.querySelectorAll("tbody tr")];
    const q = tableFilter.value.trim().toLocaleLowerCase();
    let count = 0;
    rows.forEach((r) => {
      const visible = !q || r.textContent.toLocaleLowerCase().includes(q);
      r.hidden = !visible;
      if (visible) count++;
    });
    status.hidden = !q;
    status.textContent = q ? `${count} of ${rows.length} records shown` : "";
  }
  const observer = new MutationObserver(() => {
    if (!results.querySelector("table, .vehicle-product")) {
      tableFilter.value = "";
    }
    applyTableFilter();
  });
  observer.observe(results, { childList: true, subtree: true });
  tableFilter?.addEventListener("input", applyTableFilter);
  applyNavFilter();
  applyTableFilter();
})();
