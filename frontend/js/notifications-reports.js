(() => {
  "use strict";
  const $ = (id) => document.getElementById(id),
    BASE = "/DriveEase/backend/api/";
  const request = async (path, options = {}) => {
    const r = await window.DriveEaseHttp.fetch(BASE + path, {
      credentials: "same-origin",
      ...options,
    });
    const data = await r.json().catch(() => ({ message: "Invalid API response" }));
    if (!r.ok) throw Error(data.message || "Request failed");
    return data;
  };
  const show = (node, text) => {
    node.textContent = text;
  };
  let notificationToken = "";
  let busy = false;
  async function updateNotification(action, id) {
    if (busy) return;
    busy = true;
    try {
      await request("notifications.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action, notification_id: id, csrf_token: notificationToken }),
      });
      await openNotifications();
    } catch (e) {
      show($("notification-feedback"), e.message);
    } finally {
      busy = false;
    }
  }
  $("notification-read-all").addEventListener("click", () => updateNotification("read_all"));
  let promptDialog = null,
    promptItems = [],
    promptIndex = 0;
  function ensurePrompt() {
    if (promptDialog) return;
    promptDialog = document.createElement("dialog");
    promptDialog.className = "notification-dialog";
    promptDialog.setAttribute("aria-labelledby", "notification-dialog-title");
    promptDialog.innerHTML =
      '<div class="notification-dialog-card"><p class="notification-dialog-kicker">NEW NOTIFICATION</p><h2 id="notification-dialog-title"></h2><p class="notification-message"></p><time></time><p class="notification-count"></p><div class="notification-dialog-actions"><button type="button" class="notification-open" hidden>View details</button><button type="button" class="notification-later">Later</button><button type="button" class="notification-acknowledge">Acknowledge</button></div></div>';
    document.body.append(promptDialog);
    promptDialog
      .querySelector(".notification-later")
      .addEventListener("click", () => promptDialog.close());
    promptDialog
      .querySelector(".notification-acknowledge")
      .addEventListener("click", () => acknowledgePrompt(false));
    promptDialog
      .querySelector(".notification-open")
      .addEventListener("click", () => acknowledgePrompt(true));
  }
  function renderPrompt() {
    const item = promptItems[promptIndex];
    if (!item) {
      promptDialog.close();
      return;
    }
    promptDialog.querySelector("h2").textContent = item.title || "Notification";
    promptDialog.querySelector(".notification-message").textContent = item.message || "";
    promptDialog.querySelector("time").textContent = item.created_at || "";
    promptDialog.querySelector(".notification-count").textContent =
      promptItems.length > 1
        ? "Notification " + (promptIndex + 1) + " of " + promptItems.length
        : "";
    const open = promptDialog.querySelector(".notification-open");
    const hasDetails =
      item.reference_id && ["Reservation", "Document"].includes(item.notification_type);
    open.hidden = !hasDetails;
    open.textContent =
      item.notification_type === "Document" ? "Open documents" : "Open reservation";
    if (!promptDialog.open) promptDialog.showModal();
  }
  async function acknowledgePrompt(openDetails) {
    const item = promptItems[promptIndex];
    if (!item || busy) return;
    busy = true;
    for (const button of promptDialog.querySelectorAll("button")) button.disabled = true;
    try {
      await request("notifications.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "read",
          notification_id: item.notification_id,
          csrf_token: notificationToken,
        }),
      });
      if (openDetails) {
        const module = item.notification_type === "Document" ? "documents" : "reservations";
        const suffix =
          item.notification_type === "Reservation"
            ? "&reservation_id=" + encodeURIComponent(item.reference_id)
            : "";
        location.assign("/DriveEase/frontend/workspace.html?module=" + module + suffix);
        return;
      }
      promptItems.splice(promptIndex, 1);
      if (promptIndex >= promptItems.length) promptIndex = 0;
      renderPrompt();
    } catch (e) {
      promptDialog.querySelector(".notification-message").textContent = e.message;
    } finally {
      busy = false;
      for (const button of promptDialog.querySelectorAll("button")) button.disabled = false;
    }
  }
  async function promptUnread() {
    return;
  }
  const notificationDialogStyle = document.createElement("link");
  notificationDialogStyle.rel = "stylesheet";
  notificationDialogStyle.href = "/DriveEase/frontend/css/notification-dialog.css?v=1";
  document.head.append(notificationDialogStyle);
  async function openNotifications() {
    const panel = $("notifications-panel");
    panel.hidden = false;
    const data = await request("notifications.php");
    notificationToken = data.csrf_token;
    const list = $("notification-list");
    list.replaceChildren();
    if (!data.items?.length) {
      const empty = document.createElement("p");
      empty.className = "notification-empty";
      empty.textContent = "No notifications yet.";
      list.append(empty);
      return;
    }
    for (const item of data.items) {
      const article = document.createElement("article");
      article.className =
        "notification-entry" + (Number(item.is_read) === 1 ? " is-read" : " is-unread");
      const heading = document.createElement("strong");
      heading.className = "notification-title";
      heading.textContent =
        (Number(item.is_read) === 1 ? "" : "● ") + (item.title || "Notification");
      const content = document.createElement("p");
      content.className = "notification-message";
      content.textContent = item.message || "";
      const time = document.createElement("small");
      time.className = "notification-time";
      time.textContent = item.created_at || "";
      const footer = document.createElement("div");
      footer.className = "notification-entry-footer";
      footer.append(time);
      if (item.reference_id && ["Reservation", "Document"].includes(item.notification_type)) {
        const link = document.createElement("a");
        link.className = "notification-open";
        link.textContent =
          item.notification_type === "Document" ? "Open document" : "Open reservation";
        const module = item.notification_type === "Document" ? "documents" : "reservations",
          key = item.notification_type === "Document" ? "document_id" : "reservation_id";
        link.href =
          "/DriveEase/frontend/workspace.html?module=" +
          module +
          "&" +
          key +
          "=" +
          encodeURIComponent(item.reference_id);
        footer.append(link);
      }
      article.append(heading, content, footer);
      list.append(article);
    }
  }
  const fields = {
    revenue: [
      "report_date",
      "payments",
      "refunds",
      "gross_paid",
      "refunds_completed",
      "net_cash_flow",
    ],
    reservations: [
      "reservation_id",
      "pickup_date",
      "dropoff_date",
      "customer_name",
      "vehicle_name",
      "status",
      "total_amount",
    ],
    fleet: [
      "vehicle_id",
      "vehicle_name",
      "plate_number",
      "category_name",
      "status",
      "daily_rate",
      "reservations_count",
      "rental_days",
      "missing_release_history",
    ],
    maintenance: [
      "maintenance_id",
      "scheduled_date",
      "planned_end_date",
      "completed_date",
      "vehicle_name",
      "plate_number",
      "maintenance_type",
      "cost",
      "status",
    ],
    customers: [
      "customer_id",
      "customer_name",
      "email",
      "phone",
      "status",
      "reservations_count",
      "reservation_value",
    ],
  };
  let currentReport = null;
  let reportQuery = null;
  let reportSequence = 0;
  function renderReport(data) {
    const target = $("report-results");
    target.replaceChildren();
    const summary = document.createElement("div");
    summary.className = "metrics";
    for (const [name, value] of Object.entries(data.summary || {})) {
      const card = document.createElement("div");
      card.className = "metric";
      const key = document.createElement("span");
      key.textContent = name.replaceAll("_", " ");
      const total = document.createElement("strong");
      total.textContent = String(value);
      card.append(key, total);
      summary.append(card);
    }
    target.append(summary);
    const note = document.createElement("p");
    note.textContent = data.note || "";
    target.append(note);
    const pager = document.createElement("div");
    pager.className = "report-pagination";
    for (const [label, page] of [
      ["Previous", data.page - 1],
      ["Next", data.page + 1],
    ]) {
      const b = document.createElement("button");
      b.type = "button";
      b.textContent = label;
      b.disabled = page < 1 || page > data.total_pages;
      b.addEventListener("click", () => loadReport(page));
      pager.append(b);
    }
    const count = document.createElement("span");
    count.textContent =
      " Page " + data.page + " of " + data.total_pages + " · " + data.total_rows + " rows ";
    pager.append(count);
    target.append(pager);
    $("report-csv").disabled = !data.items?.length;
    if (!data.items?.length) {
      const message = document.createElement("p");
      message.textContent = "No rows for this selection.";
      target.append(message);
      return;
    }
    const keys = fields[data.report] || [];
    const table = document.createElement("table");
    const thead = document.createElement("thead");
    const heading = document.createElement("tr");
    for (const key of keys) {
      const th = document.createElement("th");
      th.textContent =
        key === "rental_days"
          ? "Recorded actual rental days"
          : key === "reservations_count" && data.report === "fleet"
            ? "Reserved bookings"
            : key.replaceAll("_", " ");
      heading.append(th);
    }
    thead.append(heading);
    table.append(thead);
    const body = document.createElement("tbody");
    for (const item of data.items) {
      const tr = document.createElement("tr");
      for (const key of keys) {
        const td = document.createElement("td");
        td.textContent = String(item[key] ?? "");
        tr.append(td);
      }
      body.append(tr);
    }
    table.append(body);
    target.append(table);
  }
  async function openReports() {
    const panel = $("reports-panel");
    panel.hidden = false;
    const form = $("report-form");
    if (!form.elements.namedItem("from").value) {
      const now = new Date(),
        start = new Date(now.getFullYear(), now.getMonth(), 1);
      const iso = (d) =>
        [
          d.getFullYear(),
          String(d.getMonth() + 1).padStart(2, "0"),
          String(d.getDate()).padStart(2, "0"),
        ].join("-");
      form.elements.namedItem("from").value = iso(start);
      form.elements.namedItem("to").value = iso(now);
    }
    await loadReport();
  }
  async function loadReport(page = 1) {
    const sequence = ++reportSequence;
    const params = new URLSearchParams(new FormData($("report-form")));
    params.set("page", String(page));
    params.set("page_size", "100");
    show($("report-feedback"), "Loading report…");
    $("report-csv").disabled = true;
    try {
      const result = await request("reports.php?" + params.toString());
      if (sequence !== reportSequence) return;
      currentReport = result;
      reportQuery = params;
      renderReport(result);
      show($("report-feedback"), "");
    } catch (e) {
      if (sequence === reportSequence) {
        currentReport = null;
        show($("report-feedback"), e.message);
      }
    }
  }
  $("report-form").addEventListener("submit", (e) => {
    e.preventDefault();
    loadReport();
  });
  $("report-form").addEventListener("change", () => {
    reportSequence++;
    $("report-csv").disabled = true;
    currentReport = null;
    show($("report-feedback"), "Generate the report to apply changed filters.");
  });
  function csvEscape(value) {
    let s = String(value ?? "");
    if (/^[\s]*[=+\-@\t\r]/.test(s)) s = "'" + s;
    return '"' + s.replaceAll('"', '""') + '"';
  }
  $("report-csv").addEventListener("click", async () => {
    if (!currentReport?.items?.length || !reportQuery) return;
    const button = $("report-csv");
    button.disabled = true;
    const selected = currentReport;
    try {
      if (selected.total_rows > 10000)
        throw Error(
          "Use a narrower date range to export at most 10,000 rows. No partial export was created.",
        );
      const rows = [];
      const query = new URLSearchParams(reportQuery);
      query.set("page_size", "500");
      for (let page = 1; rows.length < selected.total_rows; page++) {
        query.set("page", String(page));
        const batch = await request("reports.php?" + query);
        if (batch.total_rows !== selected.total_rows)
          throw Error("Report data changed. Generate it again before exporting.");
        rows.push(...batch.items);
        if (page >= batch.total_pages) break;
      }
      if (rows.length !== selected.total_rows)
        throw Error("Export row count did not match; regenerate the report.");
      const keys = fields[selected.report] || [];
      const lines = [keys.map(csvEscape).join(",")];
      for (const item of rows) lines.push(keys.map((k) => csvEscape(item[k])).join(","));
      const blob = new Blob(["\ufeff" + lines.join("\r\n")], { type: "text/csv;charset=utf-8" });
      const a = document.createElement("a"),
        url = URL.createObjectURL(blob);
      a.href = url;
      a.download =
        "driveease_" + selected.report + "_" + selected.from + "_" + selected.to + ".csv";
      a.click();
      setTimeout(() => URL.revokeObjectURL(url), 2000);
    } catch (e) {
      show($("report-feedback"), e.message);
    } finally {
      button.disabled = !currentReport?.items?.length;
    }
  });
  window.DriveEaseInsights = { openNotifications, openReports };
})();
