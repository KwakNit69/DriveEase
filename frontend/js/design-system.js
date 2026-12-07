/* Shared, local SVG icon system and presentation enhancements. */
(() => {
  "use strict";
  const ns = "http://www.w3.org/2000/svg";
  const paths = {
    grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    car: '<path d="m5 7 2-3h10l2 3 2 3v8H3v-8l2-3Zm-2 3h18M7 14h.01M17 14h.01M5 18v2m14-2v2M5 7h14"/>',
    calendar:
      '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18m-13 4h2m4 0h2m-8 3h2"/>',
    wallet:
      '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 8V5l14-3v3m4 6h-6v5h6m-3-2.5h.01"/>',
    users:
      '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3m2-16a3 3 0 0 1 0 6m1 4a5 5 0 0 1 3 5v1"/>',
    tool: '<path d="M14 6a5 5 0 0 0-6 6l-5 5a2.1 2.1 0 0 0 3 3l5-5a5 5 0 0 0 6-6l-3 3-3-3 3-3Z"/>',
    file: '<path d="M14 2H5a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9l-7-7Zm0 0v7h7M7 13h10M7 17h7"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 22v-3a8 8 0 0 1 16 0v3"/>',
    bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-9 12a3 3 0 0 0 6 0"/>',
    chart: '<path d="M3 3v18h18M7 16v-5m5 5V7m5 9v-8"/>',
    settings:
      '<path d="m9 3-1 3-3 1v4l2 1-1 3 3 3 3-1 2 2h4l1-3 3-1v-4l-2-1 1-3-3-3-3 1-2-2H9Z"/><circle cx="12" cy="11" r="3"/>',
    history: '<path d="M3 11a9 9 0 1 1 2 7M3 4v7h7m2-4v6l4 2"/>',
    refund: '<path d="M3 10h12a6 6 0 0 1 0 12M3 10l5-5m-5 5 5 5M15 3h6v6"/>',
    logout: '<path d="M9 3H4v18h5m5-14 5 5-5 5m-5-5h13"/>',
    refresh: '<path d="M20 7a9 9 0 0 0-15-2L2 8m0-6v6h6m-4 9a9 9 0 0 0 15 2l3-3m0 6v-6h-6"/>',
    arrow: '<path d="M4 12h16m-6-6 6 6-6 6"/>',
    search: '<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    check: '<path d="m5 12 4 4L19 6"/>',
    close: '<path d="m6 6 12 12M6 18 18 6"/>',
    shield: '<path d="m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6l9-4Z"/><path d="m8 12 3 3 5-6"/>',
  };
  function icon(name) {
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("fill", "none");
    svg.setAttribute("stroke", "currentColor");
    svg.setAttribute("stroke-width", "1.65");
    svg.setAttribute("stroke-linecap", "round");
    svg.setAttribute("stroke-linejoin", "round");
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    svg.classList.add("de-svg");
    // Only the fixed icon definitions above are inserted; no application data.
    svg.innerHTML = paths[name] || paths.grid;
    return svg;
  }
  window.DriveEaseIcons = { create: icon };
  const modules = {
    security: "shield",
    operations: "car",
    summary: "grid",
    vehicles: "car",
    reservations: "calendar",
    payments: "wallet",
    refunds: "refund",
    customers: "users",
    maintenance: "tool",
    documents: "file",
    accounts: "users",
    profile: "user",
    notifications: "bell",
    reports: "chart",
    settings: "settings",
    audit: "history",
  };
  const descriptions = {
    security: "Manage your password and account access.",
    operations: "Counter check-ins, active rentals, physical returns, and overdue vehicles.",
    summary: "A clear view of your rentals and recent activity.",
    vehicles: "Explore the fleet. Find the right car for your next journey.",
    reservations: "Track bookings, rental details, and upcoming journeys.",
    payments: "Review payments and keep every transaction in view.",
    refunds: "Review and manage payment refunds.",
    customers: "Customer profiles and rental information, in one place.",
    maintenance: "Keep your fleet ready for the road.",
    documents: "Upload, review, and manage rental documents.",
    accounts: "Manage your team and account access.",
    profile: "Your personal information and rental preferences.",
    notifications: "Stay up to date with your rental activity.",
    reports: "Explore rental performance and business reports.",
    settings: "Manage your business preferences.",
    audit: "Review changes and activity across your workspace.",
  };
  function decorate(node, name, append = false) {
    if (node.querySelector(":scope > .de-svg")) return;
    if (append) node.append(icon(name));
    else node.prepend(icon(name));
  }
  function update() {
    document.querySelectorAll(".main table").forEach((table) => {
      const headers = [...table.querySelectorAll("tr:first-child th")];
      const labels = {
        customer_name: "Customer",
        plate_number: "Plate",
        released_at: "Released",
        payment_status: "Payment",
        balance: "Balance",
        overdue: "Overdue",
        reservation_id: "Booking",
        vehicle_name: "Vehicle",
        pickup_date: "Pick-up",
        dropoff_date: "Return",
        total_amount: "Total",
        payment_id: "Payment",
        payment_date: "Date",
        maintenance_id: "Service",
        schedule_date: "Scheduled",
        daily_rate: "Daily rate",
        first_name: "First name",
        last_name: "Last name",
        customer_id: "Customer",
        service_type: "Service type",
      };
      headers.forEach((th) => {
        if (!th.dataset.field)
          th.dataset.field = th.textContent.trim().toLowerCase().replaceAll(" ", "_");
        if (labels[th.dataset.field] && th.textContent !== labels[th.dataset.field])
          th.textContent = labels[th.dataset.field];
      });
      table.querySelectorAll("tr").forEach((row) =>
        [...row.children].forEach((td, i) => {
          if (td.tagName !== "TD" || td.children.length || td.dataset.presented) return;
          const key = headers[i]?.dataset.field;
          const value = td.textContent.trim();
          if (!key) return;
          td.dataset.presented = "true";
          if (["status", "payment_status"].includes(key)) {
            const badge = document.createElement("span");
            badge.className = "de-status";
            badge.dataset.state = value.toLowerCase().replaceAll(" ", "-");
            badge.textContent = value;
            td.replaceChildren(badge);
          } else if (
            ["amount", "total", "total_amount", "daily_rate", "cost", "balance", "credit"].includes(
              key,
            ) &&
            /^\d+(\.\d+)?$/.test(value)
          ) {
            td.textContent = new Intl.NumberFormat("en-PH", {
              style: "currency",
              currency: "PHP",
              minimumFractionDigits: 2,
            }).format(Number(value));
          } else if (/_date$/.test(key) && /^\d{4}-\d{2}-\d{2}/.test(value)) {
            const date = new Date(value.replace(" ", "T") + (value.length === 19 ? "+08:00" : ""));
            if (!Number.isNaN(date.getTime())) {
              td.title = value;
              td.textContent = new Intl.DateTimeFormat("en-PH", {
                month: "short",
                day: "numeric",
                year: "numeric",
                timeZone: "Asia/Manila",
                ...(value.length > 10 ? { hour: "numeric", minute: "2-digit" } : {}),
              }).format(date);
            }
          }
        }),
      );
    });
    document.querySelectorAll("#nav button[data-name]").forEach((button) => {
      decorate(button, modules[button.dataset.name]);
      if (button.classList.contains("active")) {
        button.setAttribute("aria-current", "page");
        document.body.dataset.module = button.dataset.name;
        const intro = document.getElementById("intro");
        if (intro && intro.textContent !== descriptions[button.dataset.name])
          intro.textContent = descriptions[button.dataset.name];
      } else button.removeAttribute("aria-current");
    });
    document.querySelectorAll(".brand").forEach((node) => {
      if (node.querySelector(".de-brand-logo")) return;
      const image = document.createElement("img");
      image.className = "de-brand-logo";
      image.src = "/DriveEase/frontend/assets/brand/driveease-logo.svg";
      image.alt = "DriveEase";
      image.width = 232;
      image.height = 48;
      node.replaceChildren(image);
    });
    document.querySelectorAll("button, .book-link, .back-link").forEach((button) => {
      const label = button.textContent.trim();
      if (/^(Reject|Delete|Cancel reservation)/i.test(label)) button.dataset.tone = "danger";
      if (button.closest("#nav") || button.querySelector(":scope > .de-svg")) return;
      let name = button.id === "logout" ? "logout" : button.id === "sidebar-toggle" ? "menu" : null;
      if (/Refresh/.test(label)) name = "refresh";
      if (/^(Choose car|Manage car|Select vehicle|My workspace)/.test(label)) name = "arrow";
      if (/^(Close|Close details)$/.test(label)) name = "close";
      if (/^Search$/.test(label)) name = "search";
      if (!name) return;
      for (const child of button.childNodes)
        if (child.nodeType === Node.TEXT_NODE)
          child.textContent = child.textContent.replace(/[↻→☰]/g, "").trim();
      decorate(button, name, name === "arrow");
    });
    document.querySelectorAll(".da-kpi").forEach((card) => {
      if (card.querySelector(".de-svg")) return;
      const label = (card.querySelector("span")?.textContent || "").toLowerCase();
      const name =
        label.includes("vehicle") || label.includes("rental")
          ? "car"
          : label.includes("customer")
            ? "users"
            : label.includes("refund")
              ? "refund"
              : /paid|cash/.test(label)
                ? "wallet"
                : label.includes("completed")
                  ? "check"
                  : "calendar";
      card.prepend(icon(name));
    });
    const identity = document.getElementById("identity");
    if (identity && identity.textContent.trim() && !identity.querySelector(".de-avatar")) {
      const avatar = document.createElement("span");
      avatar.className = "de-avatar";
      avatar.setAttribute("aria-hidden", "true");
      avatar.textContent = identity.textContent.trim().charAt(0).toUpperCase();
      identity.prepend(avatar);
    }
  }
  let scheduled = false;
  const observer = new MutationObserver(() => {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(() => {
      scheduled = false;
      observer.disconnect();
      update();
      observe();
    });
  });
  function observe() {
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ["class"],
    });
  }
  const visual = document.querySelector(".visual");
  if (visual) {
    const symbol = document.createElement("div");
    symbol.className = "auth-symbol";
    symbol.append(icon("car"));
    visual.prepend(symbol);
    const caption = document.createElement("p");
    caption.className = "auth-caption";
    caption.textContent = "Every journey, thoughtfully managed.";
    visual.append(caption);
  }
  update();
  observe();
})();
