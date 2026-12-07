(() => {
  "use strict";
  const $ = (id) => document.getElementById(id),
    nav = $("nav"),
    message = $("message"),
    results = $("results"),
    metrics = $("metrics");
  let bookingToken = "",
    bookingRequestKey = "";
  let module = "summary";
  let role = "";
  let maintenanceRecords = [];
  let maintenanceToken = "";
  let reservationToken = "";
  let vehicleToken = "";
  let managedVehicles = [];
  let completedRepairs = [];
  let vehicleSaving = false;
  const fields = {
    operations: [
      "reservation_id",
      "customer_name",
      "vehicle_name",
      "plate_number",
      "status",
      "released_at",
      "dropoff_date",
      "payment_status",
      "balance",
      "overdue",
    ],
    reservations: [
      "reservation_id",
      "vehicle_name",
      "phone",
      "status",
      "pickup_date",
      "dropoff_date",
      "total_amount",
    ],
    vehicles: [
      "vehicle_id",
      "vehicle_name",
      "brand",
      "model",
      "year",
      "seats",
      "transmission",
      "daily_rate",
      "status",
    ],
    customers: ["customer_id", "first_name", "last_name", "email", "status"],
    payments: [
      "reservation_id",
      "customer_name",
      "vehicle_name",
      "status",
      "total_due",
      "gross_paid",
      "balance",
      "payment_status",
    ],
    maintenance: [
      "maintenance_id",
      "vehicle_name",
      "service_type",
      "schedule_date",
      "planned_end_date",
      "status",
      "cost",
    ],
  };
  const labels = {
    security: "Account security",
    operations: "Daily operations",
    summary: "Overview",
    vehicles: "Vehicles",
    reservations: "Reservations",
    payments: "Payments",
    refunds: "Refunds",
    customers: "Customers",
    maintenance: "Maintenance",
    documents: "Documents",
    accounts: "Accounts",
    profile: "My Profile",
    notifications: "Notifications",
    reports: "Reports",
    settings: "Settings",
    audit: "Activity Log",
  };
  const tabs = [
    "summary",
    "operations",
    "vehicles",
    "reservations",
    "payments",
    "refunds",
    "customers",
    "maintenance",
    "documents",
    "accounts",
    "profile",
    "security",
    "notifications",
    "reports",
    "settings",
    "audit",
  ];
  function notice(text) {
    message.textContent = text;
    message.hidden = !text;
  }
  async function get(url, options = {}) {
    const r = await window.DriveEaseHttp.fetch(url, { credentials: "same-origin", ...options });
    let data;
    try {
      data = await r.json();
    } catch {
      throw Error("The server returned a non-JSON response");
    }
    if (r.status === 401) {
      location.assign("/DriveEase/frontend/login.html?error=session-expired");
      throw Error("Your session has expired. Please sign in again.");
    }
    if (!r.ok) throw Error(data.message || "Request failed");
    return data;
  }
  function cell(tr, value, tag = "td") {
    const td = document.createElement(tag);
    if (["total_due", "gross_paid", "balance"].includes(arguments[2])) {
      const amount = Number(value || 0);
      td.textContent =
        "₱" +
        amount.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    } else td.textContent = value === null || value === undefined ? "—" : String(value);
    tr.appendChild(td);
  }
  async function changeReservation(item, status, button, note = "") {
    let agreement = "";
    if (status === "For Release") {
      agreement =
        window.prompt("Enter the signed rental agreement reference (at least 5 characters):") || "";
      if (agreement.trim().length < 5) {
        notice("Enter a valid signed agreement reference (at least 5 characters).");
        return;
      }
      if (
        !window.confirm(
          "Confirm the customer is physically present and has signed the rental agreement?",
        )
      )
        return;
    }
    if (!reservationToken) {
      const token = await get("/DriveEase/backend/api/reservation-status.php");
      reservationToken = token.csrf_token;
    }
    button.disabled = true;
    try {
      const payload =
        status === "For Release"
          ? {
              reservation_id: Number(item.reservation_id),
              action: "checkin",
              customer_present: true,
              agreement_reference: agreement.trim(),
              csrf_token: reservationToken,
            }
          : {
              reservation_id: Number(item.reservation_id),
              status,
              note,
              csrf_token: reservationToken,
            };
      const response = await get("/DriveEase/backend/api/reservation-status.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      notice(response.message || "Reservation status updated");
      await load("reservations");
    } catch (e) {
      notice(e.message);
      button.disabled = false;
    }
  }
  function paymentAction(item, cell) {
    const paid = Number(item.balance) <= 0.009;
    const state = document.createElement("span");
    state.className = "payment-state " + (paid ? "is-paid" : "is-due");
    state.textContent = paid ? "Paid" : "Balance due";
    cell.append(state);
    if (!paid && role !== "customer") {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "payment-row-action";
      b.textContent = "Record payment";
      b.addEventListener("click", async () => {
        try {
          await window.DriveEasePayments.open(Number(item.reservation_id));
        } catch (e) {
          notice(e.message);
        }
      });
      cell.append(b);
    }
  }
  function renderTable(data, kind) {
    if (kind === "vehicles") {
      window.DriveEaseVehicleCatalog.render(results, data, role);
      return;
    }
    results.replaceChildren();
    if (!data.length) {
      results.textContent = "No records found.";
      return;
    }
    const table = document.createElement("table");
    const head = document.createElement("thead");
    const tr = document.createElement("tr");
    fields[kind].forEach((key) => cell(tr, key.replaceAll("_", " "), "th"));
    if (kind === "operations" || kind === "reservations" || kind === "customers")
      cell(tr, "Details", "th");
    if ((kind === "reservations" && role !== "customer") || kind === "payments")
      cell(tr, "Actions", "th");
    head.append(tr);
    table.append(head);
    const body = document.createElement("tbody");
    for (const item of data) {
      const row = document.createElement("tr");
      fields[kind].forEach((key) => cell(row, item[key], "td", key));
      if (kind === "operations" || kind === "reservations" || kind === "customers") {
        const td = document.createElement("td");
        const b = document.createElement("button");
        b.type = "button";
        b.textContent = "Details";
        b.className = kind === "customers" ? "oi-customer-button" : "rd-detail-button";
        b.addEventListener("click", () =>
          kind === "customers"
            ? window.DriveEaseOperational?.openCustomer(item.customer_id)
            : window.DriveEaseReservationDetails?.open(item.reservation_id),
        );
        td.append(b);
        row.append(td);
      }
      if (kind === "payments") {
        const actions = document.createElement("td");
        paymentAction(item, actions);
        row.append(actions);
      }
      if (kind === "reservations" && role !== "customer") {
        const actions = document.createElement("td");
        const addAction = (label, status) => {
          const b = document.createElement("button");
          b.type = "button";
          b.textContent = label;
          b.className =
            status === "Cancelled" ? "reservation-cancel-button" : "reservation-confirm-button";
          b.addEventListener("click", () => changeReservation(item, status, b));
          actions.append(b);
        };
        if (item.status === "Pending") {
          addAction("Confirm", "Confirmed");
          const cancel = document.createElement("button");
          cancel.type = "button";
          cancel.textContent = "Cancel";
          cancel.className = "reservation-cancel-button";
          cancel.title = "Cancellation reason required";
          cancel.setAttribute("aria-label", "Cancel reservation · reason required");
          cancel.addEventListener("click", () => {
            const reason = window.prompt("Reason for cancellation (at least 5 characters):");
            if (reason && reason.trim().length >= 5)
              changeReservation(item, "Cancelled", cancel, reason.trim());
            else if (reason !== null)
              notice("Enter a cancellation reason of at least 5 characters.");
          });
          actions.append(cancel);
        } else if (item.status === "Confirmed") {
          addAction("Picked", "For Release");
          const cancel = document.createElement("button");
          cancel.type = "button";
          cancel.textContent = "Cancel";
          cancel.className = "reservation-cancel-button";
          cancel.title = "Cancellation reason required";
          cancel.setAttribute("aria-label", "Cancel reservation · reason required");
          cancel.addEventListener("click", () => {
            const reason = window.prompt("Reason for cancellation (at least 5 characters):");
            if (reason && reason.trim().length >= 5)
              changeReservation(item, "Cancelled", cancel, reason.trim());
            else if (reason !== null)
              notice("Enter a cancellation reason of at least 5 characters.");
          });
          actions.append(cancel);
        } else actions.textContent = "—";
        row.append(actions);
      }
      body.append(row);
    }
    table.append(body);
    results.append(table);
  }
  async function load(which) {
    window.DriveEaseDocs?.cancelOCR();
    window.DriveEaseReservationDetails?.close();
    window.DriveEaseOperational?.close();
    $("reservation-actions").hidden = true;
    $("booking-panel").hidden = true;
    $("maintenance-panel").hidden = true;
    $("vehicle-manage-panel").hidden = true;
    $("vehicle-images-panel").hidden = true;
    $("documents-panel").hidden = true;
    $("payment-manage-panel").hidden = true;
    $("refunds-panel").hidden = true;
    $("accounts-panel").hidden = true;
    $("profile-panel").hidden = true;
    $("notifications-panel").hidden = true;
    $("reports-panel").hidden = true;
    $("settings-panel").hidden = true;
    $("audit-panel").hidden = true;
    module = which;
    if (which !== "summary") window.DriveEaseDashboard?.close();
    notice("");
    $("heading").textContent = labels[which];
    $("module-heading").textContent = labels[which];
    for (const button of nav.querySelectorAll("button"))
      button.classList.toggle("active", button.dataset.name === which);
    results.textContent = "Loading…";
    metrics.replaceChildren();
    try {
      if (which === "security") {
        await window.DriveEaseSecurity.open();
        return;
      }
      if (which === "audit") {
        results.replaceChildren();
        $("audit-panel").hidden = false;
        await window.DriveEaseAudit.open();
        return;
      }
      if (which === "settings") {
        results.replaceChildren();
        await window.DriveEaseSettings.open();
        return;
      }
      if (which === "refunds") {
        results.replaceChildren();
        await window.DriveEaseRefunds.open();
        return;
      }
      if (which === "notifications") {
        results.replaceChildren();
        await window.DriveEaseInsights.openNotifications();
        return;
      }
      if (which === "reports") {
        results.replaceChildren();
        await window.DriveEaseInsights.openReports();
        return;
      }
      if (which === "accounts") {
        results.replaceChildren();
        await window.DriveEaseAccountProfile.openAccounts();
        return;
      }
      if (which === "profile") {
        results.replaceChildren();
        await window.DriveEaseAccountProfile.openProfile();
        return;
      }
      if (which === "documents") {
        results.replaceChildren();
        $("documents-panel").hidden = false;
        await window.DriveEaseDocs.load(role);
        return;
      }
      const data = await get(
        which === "maintenance"
          ? "/DriveEase/backend/api/maintenance.php"
          : "/DriveEase/backend/api/workspace.php?type=" + encodeURIComponent(which),
      );
      if (module !== which) return;
      if (which === "summary") {
        results.textContent = "";
        window.DriveEaseDashboard?.open();
      } else {
        renderTable(data.items || [], which);
        if (which === "reservations" && role !== "customer") {
          const selector = $("reservation-action-id");
          selector.replaceChildren();
          for (const r of data.items || []) {
            if (!["Pending", "Confirmed", "For Release", "Active", "Returned"].includes(r.status))
              continue;
            const option = document.createElement("option");
            option.value = r.reservation_id;
            option.textContent = "#" + r.reservation_id + " · " + r.vehicle_name + " · " + r.status;
            selector.append(option);
          }
          $("reservation-actions").hidden = !selector.options.length;
        }
        if (which === "maintenance") {
          const select = $("maintenance-vehicle");
          select.replaceChildren();
          for (const v of data.vehicles || []) {
            const option = document.createElement("option");
            option.value = v.vehicle_id;
            option.textContent = v.vehicle_name + " (" + v.status + ")";
            select.append(option);
          }
          maintenanceRecords = data.items || [];
          const edit = $("maintenance-edit");
          edit.replaceChildren();
          for (const [id, name] of [
            ["", "New service record"],
            ...maintenanceRecords.map((x) => [
              String(x.maintenance_id),
              "#" + x.maintenance_id + " · " + x.vehicle_name,
            ]),
          ]) {
            const option = document.createElement("option");
            option.value = id;
            option.textContent = name;
            edit.append(option);
          }
          $("maintenance-panel").hidden = false;
        }
        if (which === "vehicles" && role !== "customer") {
          await loadVehicleManagement();
          const tools = document.createElement("div");
          tools.className = "oi-fleet-toolbar";
          const b = document.createElement("button");
          b.type = "button";
          b.className = "oi-fleet-button";
          b.textContent = "View fleet availability";
          b.addEventListener("click", () => window.DriveEaseOperational?.openFleet());
          tools.append(b);
          results.prepend(tools);
        }
        if (which === "vehicles" && role === "customer") {
          const select = $("booking-vehicle");
          select.replaceChildren();
          for (const v of data.items || []) {
            const opt = document.createElement("option");
            opt.value = v.vehicle_id;
            opt.textContent = v.vehicle_name + " — ₱" + v.daily_rate + "/day";
            select.append(opt);
          }
          if (select.options.length) {
            $("booking-panel").hidden = false;
          }
        }
      }
    } catch (e) {
      results.replaceChildren();
      notice(e.message);
    }
  }
  async function init() {
    try {
      const s = await get("/DriveEase/backend/api/session.php");
      bookingToken = s.csrf_token;
      role = String(s.user.role || "").toLowerCase();
      $("identity").textContent = (s.user.first_name || "User") + " · " + s.user.role;
      for (const tab of tabs.filter((x) =>
        role === "administrator"
          ? x !== "profile"
          : role === "customer"
            ? ![
                "operations",
                "customers",
                "maintenance",
                "accounts",
                "reports",
                "refunds",
                "settings",
                "audit",
              ].includes(x)
            : !["accounts", "profile", "reports", "settings", "audit"].includes(x),
      )) {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.dataset.name = tab;
        btn.textContent = labels[tab];
        btn.addEventListener("click", () => load(tab));
        nav.append(btn);
      }
      const params = new URLSearchParams(location.search);
      const requested = params.get("module");
      const safeTab =
        tabs.includes(requested) &&
        Array.from(nav.querySelectorAll("button")).some((b) => b.dataset.name === requested);
      await load(safeTab ? requested : "summary");
      if (requested === "reservations" && /^[0-9]+$/.test(params.get("reservation_id") || ""))
        window.DriveEaseReservationDetails?.open(Number(params.get("reservation_id")));
      if (role === "customer" && requested === "vehicles") {
        const vehicle = params.get("vehicle_id");
        const choice = $("booking-vehicle");
        if (vehicle && Array.from(choice.options).some((o) => o.value === vehicle)) {
          choice.value = vehicle;
          choice.dispatchEvent(new Event("change", { bubbles: true }));
          $("booking-panel").scrollIntoView({ block: "start", behavior: "smooth" });
        }
      }
    } catch (e) {
      notice(e.message);
    }
  }
  $("booking-form").addEventListener("input", () => {
    bookingRequestKey = "";
  });
  $("booking-form").addEventListener("change", () => {
    bookingRequestKey = "";
  });
  $("booking-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const payload = Object.fromEntries(new FormData(form));
    payload.csrf_token = bookingToken;
    bookingRequestKey ||= crypto.randomUUID();
    payload.request_key = bookingRequestKey;
    let release = () => {};
    try {
      release = window.DriveEaseBooking.requireQuote(payload);
      const response = await get("/DriveEase/backend/api/reservations.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      notice(response.message || "Reservation submitted");
      bookingRequestKey = "";
      form.reset();
      await load("reservations");
      notice(response.message || "Reservation submitted");
      window.DriveEaseBooking.reset();
    } catch (err) {
      notice(err.message);
    } finally {
      release();
    }
  });
  $("reservation-status-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    try {
      if (!reservationToken) {
        const token = await get("/DriveEase/backend/api/reservation-status.php");
        reservationToken = token.csrf_token;
      }
      const body = Object.fromEntries(new FormData(form));
      body.reservation_id = Number(body.reservation_id);
      body.csrf_token = reservationToken;
      const result = await get("/DriveEase/backend/api/reservation-status.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      notice(result.message || "Reservation status updated");
      await load("reservations");
    } catch (error) {
      notice(error.message);
    }
  });
  const maintenanceForm = $("maintenance-form");
  const maintenanceStatus = maintenanceForm.elements.namedItem("status");
  const maintenanceCompleted = maintenanceForm.elements.namedItem("completed_date");
  function syncMaintenanceCompleted() {
    const completed = maintenanceStatus.value === "Completed";
    maintenanceCompleted.required = completed;
    maintenanceCompleted.disabled = !completed;
    if (!completed) maintenanceCompleted.value = "";
  }
  $("maintenance-edit").addEventListener("change", () => {
    const record = maintenanceRecords.find(
      (x) => String(x.maintenance_id) === $("maintenance-edit").value,
    );
    maintenanceForm.reset();
    maintenanceForm.elements.namedItem("maintenance_id").value = record
      ? String(record.maintenance_id)
      : "";
    if (record) {
      for (const key of [
        "vehicle_id",
        "service_type",
        "description",
        "status",
        "cost",
        "schedule_date",
        "planned_end_date",
        "completed_date",
      ]) {
        const control = maintenanceForm.elements.namedItem(key);
        if (control) control.value = record[key] ?? "";
      }
    }
    syncMaintenanceCompleted();
  });
  maintenanceStatus.addEventListener("change", syncMaintenanceCompleted);
  syncMaintenanceCompleted();
  let maintenanceSaving = false;
  maintenanceForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    // Capture the form synchronously: event.currentTarget is null after await.
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement) || maintenanceSaving) return;
    syncMaintenanceCompleted();
    if (!form.reportValidity()) return;
    const saveButton = form.querySelector("button[type=submit]");
    maintenanceSaving = true;
    if (saveButton) {
      saveButton.disabled = true;
      saveButton.textContent = "Saving…";
    }
    try {
      if (!maintenanceToken) {
        const token = await get("/DriveEase/backend/api/maintenance.php?action=csrf");
        maintenanceToken = token.csrf_token;
      }
      const body = Object.fromEntries(new FormData(form));
      body.csrf_token = maintenanceToken;
      const saved = await get("/DriveEase/backend/api/maintenance.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      form.reset();
      form.elements.namedItem("maintenance_id").value = "";
      $("maintenance-edit").value = "";
      syncMaintenanceCompleted();
      await load("maintenance");
      notice(saved.message || "Maintenance record saved");
    } catch (error) {
      notice(error.message || "Unable to save maintenance record");
    } finally {
      maintenanceSaving = false;
      if (saveButton) {
        saveButton.disabled = false;
        saveButton.textContent = "Save maintenance";
      }
    }
  });
  const vehicleDialogPanel = $("vehicle-manage-panel"),
    vehiclePhotoPanel = $("vehicle-images-panel"),
    vehicleEditSelect = $("vehicle-edit");
  // The form above supports front, side and interior uploads. Keep the older
  // single-photo panel hidden and out of the dialog so existing workspace
  // cleanup code remains safe without showing two upload workflows.
  vehiclePhotoPanel.hidden = true;
  const vehicleDialog = document.createElement("dialog");
  vehicleDialog.className = "vehicle-dialog";
  vehicleDialog.setAttribute("aria-labelledby", "vehicle-dialog-title");
  vehicleDialog.innerHTML =
    [
      "<div class=\"vehicle-dialog-header\">",
      "<div>",
      "<p class=\"vehicle-dialog-kicker\">FLEET MANAGEMENT</p>",
      "<h2 id=\"vehicle-dialog-title\">Vehicle details</h2>",
      "</div>",
      "<div class=\"vehicle-dialog-actions\">",
      "<button type=\"button\" class=\"vehicle-dialog-retire\" aria-label=\"Delete this ",
      "vehicle\">",
      "<svg viewBox=\"0 0 24 24\" aria-hidden=\"true\">",
      "<path d=\"M4 7h16M10 11v6m4-6v6M9 7l1-2h4l1 2m-9 0 1 13h10l1-13\"/>",
      "</svg>",
      "<span>Delete vehicle</span>",
      "</button>",
      "<button type=\"button\" class=\"vehicle-dialog-close\" aria-label=\"Close vehicle",
      " details\">×</button>",
      "</div>",
      "</div>",
      "<div class=\"vehicle-dialog-body\">",
      "</div>",
    ].join("");
  vehicleDialog.querySelector(".vehicle-dialog-body").append(vehicleDialogPanel);
  document.body.append(vehicleDialog);
  const vehicleDialogStyle = document.createElement("link");
  vehicleDialogStyle.rel = "stylesheet";
  vehicleDialogStyle.href = "/DriveEase/frontend/css/vehicle-dialogs.css?v=1";
  document.head.append(vehicleDialogStyle);
  const closeVehicleDialog = () => {
    if (vehicleDialog.open) vehicleDialog.close();
  };
  const openVehicleDialog = (vehicleId = "") => {
    vehicleEditSelect.value = String(vehicleId || "");
    vehicleEditSelect.dispatchEvent(new Event("change", { bubbles: true }));
    vehicleDialogPanel.hidden = false;
    const option = vehicleEditSelect.options[vehicleEditSelect.selectedIndex];
    vehicleDialog.querySelector("#vehicle-dialog-title").textContent =
      vehicleEditSelect.value && option
        ? "Manage " + option.textContent.replace(/^#\d+ · /, "")
        : "Add a vehicle";
    const retireBtn = vehicleDialog.querySelector(".vehicle-dialog-retire");
    if (retireBtn) {
      retireBtn.style.display = vehicleEditSelect.value ? "inline-flex" : "none";
    }
    if (!vehicleDialog.open) vehicleDialog.showModal();
    vehicleDialog.querySelector("input,select,textarea,button")?.focus({ preventScroll: true });
  };
  vehicleDialog.querySelector(".vehicle-dialog-retire").addEventListener("click", async () => {
    const id = vehicleEditSelect.value;
    const vehicleName =
      vehicleEditSelect.options[vehicleEditSelect.selectedIndex]?.textContent?.replace(
        /^#\d+ · /,
        "",
      ) || "this vehicle";
    if (
      !id ||
      !confirm(
        "Delete " +
          vehicleName +
          " permanently? This cannot be undone. Cars with reservation history cannot be deleted.",
      )
    )
      return;
    try {
      const response = await get("/DriveEase/backend/api/vehicle-manage.php", {
        method: "DELETE",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ vehicle_id: Number(id), csrf_token: vehicleToken }),
      });
      closeVehicleDialog();
      await load("vehicles");
      notice(response.message || "Vehicle deleted successfully");
    } catch (err) {
      notice(err.message || "Failed to delete vehicle");
    }
  });
  vehicleDialog
    .querySelector(".vehicle-dialog-close")
    .addEventListener("click", closeVehicleDialog);
  vehicleDialog.addEventListener("click", (event) => {
    if (event.target === vehicleDialog) closeVehicleDialog();
  });
  vehicleDialog.addEventListener("close", () => {
    vehicleDialogPanel.hidden = true;
  });
  window.DriveEaseVehicleDialogs = {
    open: openVehicleDialog,
    openNew: () => openVehicleDialog(""),
    close: closeVehicleDialog,
  };
  async function loadVehicleManagement() {
    const data = await get("/DriveEase/backend/api/vehicle-manage.php");
    vehicleToken = data.csrf_token;
    completedRepairs = data.completed_maintenance || [];
    managedVehicles = data.items || [];
    const edit = $("vehicle-edit"),
      category = $("vehicle-category");
    edit.replaceChildren();
    category.replaceChildren();
    const fresh = document.createElement("option");
    fresh.value = "";
    fresh.textContent = "New vehicle";
    edit.append(fresh);
    for (const v of managedVehicles) {
      const opt = document.createElement("option");
      opt.value = v.vehicle_id;
      opt.textContent = "#" + v.vehicle_id + " · " + v.vehicle_name;
      edit.append(opt);
    }
    for (const c of data.categories || []) {
      const opt = document.createElement("option");
      opt.value = c.category_id;
      opt.textContent = c.category_name;
      category.append(opt);
    }
    vehicleForm.reset();
    vehicleForm.elements.namedItem("vehicle_id").value = "";
    syncVehicleClearance();
    queueMicrotask(() => {
      const fleetTools = results.querySelector(".oi-fleet-toolbar");
      if (fleetTools && !fleetTools.querySelector("[data-add-vehicle]")) {
        const add = document.createElement("button");
        add.type = "button";
        add.dataset.addVehicle = "";
        add.className = "oi-fleet-button";
        add.textContent = "Add vehicle";
        add.addEventListener("click", () => window.DriveEaseVehicleDialogs?.openNew());
        fleetTools.prepend(add);
      }
    });
  }
  const vehicleForm = $("vehicle-manage-form");
  function syncVehicleClearance() {
    const box = $("vehicle-clearance");
    const record = managedVehicles.find((v) => String(v.vehicle_id) === $("vehicle-edit").value);
    const clearing =
      role === "administrator" &&
      record?.status === "Unavailable" &&
      vehicleForm.elements.namedItem("status").value === "Available";
    box.hidden = !clearing;
    for (const control of box.querySelectorAll("input,select,textarea")) {
      control.disabled = !clearing;
      control.required = clearing;
    }
    const select = vehicleForm.elements.namedItem("clearance_maintenance_id");
    select.replaceChildren(new Option("Choose completed maintenance", ""));
    if (record)
      for (const repair of completedRepairs.filter(
        (r) => String(r.vehicle_id) === String(record.vehicle_id),
      ))
        select.add(
          new Option(
            "#" +
              repair.maintenance_id +
              " · " +
              repair.service_type +
              " · " +
              repair.completed_date,
            repair.maintenance_id,
          ),
        );
  }
  vehicleForm.elements.namedItem("status").addEventListener("change", syncVehicleClearance);

  $("vehicle-edit").addEventListener("change", () => {
    const record = managedVehicles.find((v) => String(v.vehicle_id) === $("vehicle-edit").value);
    vehicleForm.reset();
    for (const key of [
      "vehicle_id",
      "category_id",
      "plate_number",
      "vehicle_name",
      "brand",
      "model",
      "year",
      "seats",
      "daily_rate",
      "transmission",
      "fuel_type",
      "status",
      "description",
    ]) {
      const control = vehicleForm.elements.namedItem(key);
      if (control) control.value = record ? (record[key] ?? "") : "";
    }
    if (!record) {
      vehicleForm.elements.namedItem("transmission").value = "Automatic";
      vehicleForm.elements.namedItem("fuel_type").value = "Gasoline";
      vehicleForm.elements.namedItem("status").value = "Available";
    }
    syncVehicleClearance();
  });
  vehicleForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement) || vehicleSaving || !form.reportValidity()) return;
    const button = form.querySelector("button[type=submit]");
    vehicleSaving = true;
    if (button) button.disabled = true;
    try {
      window.DriveEaseVehicleImages.validateForm(form);
      const body = new FormData(form);
      body.set("csrf_token", vehicleToken);
      const response = await get("/DriveEase/backend/api/vehicle-manage.php", {
        method: "POST",
        body,
      });
      window.DriveEaseVehicleDialogs?.close();
      await load("vehicles");
      notice(response.message || "Vehicle saved");
    } catch (error) {
      notice(error.message || "Vehicle save failed");
    } finally {
      vehicleSaving = false;
      if (button) button.disabled = false;
    }
  });
  async function refreshSavedList() {
    const kind = module;
    if (!["payments", "reservations", "operations"].includes(kind)) return;
    try {
      const data = await get(
        "/DriveEase/backend/api/workspace.php?type=" + encodeURIComponent(kind),
      );
      if (module === kind) renderTable(data.items || [], kind);
    } catch (error) {
      notice("The change was saved, but the list could not refresh. Use Refresh to reload it.");
    }
  }
  document.addEventListener("driveease:payment-saved", refreshSavedList);
  document.addEventListener("driveease:rental-updated", refreshSavedList);
  $("refresh").addEventListener("click", () => load(module));
  $("logout").addEventListener("click", async () => {
    try {
      await get("/DriveEase/backend/api/logout.php", { method: "POST" });
      location.assign("/DriveEase/frontend/login.html");
    } catch (e) {
      notice(e.message);
    }
  });
  init();
})();
