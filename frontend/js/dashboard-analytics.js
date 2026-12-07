(() => {
  "use strict";
  const host = document.getElementById("dashboard-analytics");
  if (!host) return;
  const php = "/DriveEase/backend/api/dashboard-analytics.php";
  const money = (n) =>
    new Intl.NumberFormat("en-PH", {
      style: "currency",
      currency: "PHP",
      maximumFractionDigits: 0,
    }).format(n || 0);
  const num = (n) => new Intl.NumberFormat("en-PH").format(n || 0);
  const months = [
    "Jan",
    "Feb",
    "Mar",
    "Apr",
    "May",
    "Jun",
    "Jul",
    "Aug",
    "Sep",
    "Oct",
    "Nov",
    "Dec",
  ];
  let currentYear = new Date().getFullYear();
  let serial = 0;
  let active = false;
  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = String(text);
    return n;
  }
  function chart(title, values, { currency = false, color = "teal", labels = months } = {}) {
    const panel = el("section", "da-panel");
    panel.append(el("h3", "da-title", title));
    const area = el("div", "da-bars");
    const max = Math.max(1, ...values.map(Number));
    values.forEach((v, i) => {
      const col = el("div", "da-column");
      const bar = el("div", "da-bar " + color);
      bar.style.height = Math.max(v > 0 ? 4 : 2, Math.round((Number(v) / max) * 132)) + "px";
      bar.title = labels[i] + ": " + (currency ? money(v) : num(v));
      bar.setAttribute("role", "img");
      bar.setAttribute("aria-label", bar.title);
      col.append(bar, el("span", "da-axis-label", labels[i]));
      area.append(col);
    });
    panel.append(area);
    return panel;
  }
  function ring(title, items) {
    const panel = el("section", "da-panel");
    panel.append(el("h3", "da-title", title));
    const wrap = el("div", "da-status-list");
    const total = items.reduce((s, r) => s + Number(r.value), 0);
    items.forEach((r, i) => {
      const line = el("div", "da-status-line");
      const header = el("div", "da-status-header");
      header.append(el("span", "", r.label), el("strong", "", num(r.value)));
      const track = el("div", "da-track");
      const fill = el("div", "da-track-fill shade-" + (i % 6));
      fill.style.width = (total ? (Number(r.value) / total) * 100 : 0) + "%";
      track.append(fill);
      line.append(header, track);
      wrap.append(line);
    });
    panel.append(wrap);
    return panel;
  }
  function render(data) {
    host.replaceChildren();
    const heading = el("div", "da-top");
    const title = el("div");
    title.append(
      el("span", "da-eyebrow", "YOUR WORKSPACE AT A GLANCE"),
      el("h2", "", "Rental overview"),
    );
    const actions = el("div", "da-actions");
    const select = el("select", "da-year");
    select.setAttribute("aria-label", "Dashboard reporting year");
    for (let year = new Date().getFullYear(); year >= 2020; year--) {
      const op = el("option", "", year);
      op.value = year;
      op.selected = year === data.year;
      select.append(op);
    }
    select.addEventListener("change", () => {
      currentYear = Number(select.value);
      load();
    });
    const refresh = el("button", "da-refresh", "↻ Refresh");
    refresh.type = "button";
    refresh.addEventListener("click", load);
    actions.append(select, refresh);
    heading.append(title, actions);
    host.append(heading);
    const cards = el("div", "da-cards");
    const t = data.totals;
    let items =
      data.role === "customer"
        ? [
          ["My reservations", t.reservations],
          ["Upcoming", t.upcoming],
          ["Completed", t.completed],
        ]
        : [
          ["Total vehicles", t.vehicles],
          ["Reservations", t.reservations],
          ["Customers", t.customers],
          ["Active rentals", t.active],
        ];
    if (data.role === "administrator")
      items.push(
        ["Gross paid (" + data.year + ")", money(t.gross_paid)],
        ["Completed refunds", money(t.refunded)],
        ["Net cash movement", money(t.net_cash)],
      );
    items.forEach(([label, value]) => {
      const card = el("article", "da-kpi");
      card.append(el("span", "", label), el("strong", "", value));
      cards.append(card);
    });
    host.append(cards);
    const visual = el("div", "da-grid da-three-charts");
    visual.append(
      ring(
        "Reservation activity",
        Object.entries(data.statuses).map(([label, value]) => ({ label, value })),
      ),
    );
    const popular = el("section", "da-panel");
    popular.append(el("h3", "da-title", "Most booked vehicles"));
    const popularList = el("div", "da-popular-list");
    if (!data.most_rented?.length) {
      popularList.append(
        el(
          "p",
          "da-note",
          "No bookings excluding cancellations, rejections and no-shows recorded for " +
          data.year +
          ".",
        ),
      );
    } else {
      const top = Math.max(1, ...data.most_rented.map((x) => Number(x.rental_count)));
      data.most_rented.forEach((car, index) => {
        const line = el("div", "da-popular-item");
        const head = el("div", "da-status-header");
        head.append(
          el("span", "", `${index + 1}. ${car.vehicle_name}`),
          el(
            "strong",
            "",
            `${num(car.rental_count)} booking${Number(car.rental_count) === 1 ? "" : "s"}`,
          ),
        );
        const track = el("div", "da-track");
        const fill = el("div", "da-track-fill");
        fill.style.width = (Number(car.rental_count) / top) * 100 + "%";
        track.append(fill);
        line.append(head, track);
        popularList.append(line);
      });
    }
    popular.append(
      popularList,
      el(
        "p",
        "da-small-note",
        "Based on bookings excluding cancellations, rejections and no-shows created in " +
        data.year +
        ".",
      ),
    );
    visual.append(popular);
    const financial = el("section", "da-panel da-financial");
    financial.append(el("h3", "da-title", "Financial overview"));
    if (data.role === "administrator" && data.payments) {
      const summary = el("div", "da-financial-summary");
      [
        ["Gross received", data.totals.gross_paid],
        ["Completed refunds", data.totals.refunded],
        ["Net cash movement", data.totals.net_cash],
      ].forEach(([label, value]) => {
        const item = el("div", "da-financial-tile");
        item.append(el("span", "", label), el("strong", "", money(value)));
        summary.append(item);
      });
      financial.append(summary);
      const pairs = el("div", "da-financial-months");
      const max = Math.max(1, ...data.payments.map(Number), ...data.refunds.map(Number));
      months.forEach((m, i) => {
        const entry = el("div", "da-fin-month");
        const bars = el("div", "da-fin-bars");
        [
          ["Paid", data.payments[i], "income"],
          ["Refunded", data.refunds[i], "refund"],
        ].forEach(([label, value, kind]) => {
          const bar = el("div", "da-fin-bar " + kind);
          bar.style.height =
            Math.max(Number(value) > 0 ? 3 : 1, Math.round((Number(value) / max) * 125)) + "px";
          bar.title = `${m} ${label}: ${money(value)}`;
          bar.setAttribute("aria-label", bar.title);
          bars.append(bar);
        });
        entry.append(bars, el("span", "da-axis-label", m));
        pairs.append(entry);
      });
      financial.append(pairs);
      const legend = el(
        "p",
        "da-small-note",
        "■ Paid payments    ■ Completed refunds · Transaction dates in " +
        data.year +
        ". Rental payments only; security deposits excluded. Net cash movement is not profit.",
      );
      financial.append(legend);
    } else {
      financial.append(
        el("p", "da-note", "Financial analytics are restricted to administrator accounts."),
      );
    }
    if (data.role === "administrator") visual.append(financial);
    host.append(visual);
    const recent = el("section", "da-panel da-recent");
    recent.append(
      el(
        "h3",
        "da-title",
        data.role === "customer" ? "My recent reservations" : "Recent reservations",
      ),
    );
    const list = el("div", "da-recent-list");
    if (!data.recent?.length) list.append(el("p", "", "No reservations recorded yet."));
    else
      data.recent.forEach((r) => {
        const row = el("div", "da-recent-row");
        const left = el("div");
        left.append(
          el("strong", "", r.vehicle_name),
          el("span", "", `#${r.reservation_id} · ${String(r.pickup_date).slice(0, 16)}`),
        );
        row.append(left, el("span", "da-status", r.status));
        list.append(row);
      });
    recent.append(list);
    host.append(recent);
  }
  async function load() {
    if (!active) return;
    const id = ++serial;
    host.replaceChildren(el("p", "da-note", "Loading dashboard data…"));
    try {
      const res = await window.DriveEaseHttp.fetch(
        php + "?year=" + encodeURIComponent(currentYear),
        { credentials: "same-origin", cache: "no-store" },
      );
      const data = await res.json();
      if (!res.ok) throw Error(data.message || "Unable to load dashboard");
      if (id === serial && active) render(data);
    } catch (e) {
      if (id === serial && active)
        host.replaceChildren(el("p", "da-error", e.message || "Dashboard unavailable"));
    }
  }
  window.DriveEaseDashboard = {
    open() {
      active = true;
      host.hidden = false;
      load();
    },
    close() {
      active = false;
      serial++;
      host.hidden = true;
    },
    refresh() {
      if (active) load();
    },
  };
})();
