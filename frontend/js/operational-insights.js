(() => {
  "use strict";
  const $ = (id) => document.getElementById(id),
    root = $("operational-panel"),
    title = $("operational-title"),
    content = $("operational-content"),
    feedback = $("operational-feedback");
  let currentCustomerId = 0;
  let customerRequest = 0;
  const labels = {
    reservation_id: "Reservation",
    vehicle_name: "Vehicle",
    status: "Status",
    pickup_date: "Pickup",
    dropoff_date: "Return",
    total_amount: "Total",
    document_type: "Document",
    created_at: "Uploaded",
  };
  function show(name) {
    root.hidden = false;
    title.textContent = name;
    feedback.textContent = "";
    content.replaceChildren();
  }
  function element(tag, txt, cls) {
    const el = document.createElement(tag);
    if (txt !== undefined) el.textContent = txt;
    if (cls) el.className = cls;
    return el;
  }
  function table(items, keys) {
    if (!items.length) return element("p", "No records found.", "oi-muted");
    const wrap = element("div", undefined, "oi-table-wrap"),
      t = element("table"),
      thead = element("thead"),
      tr = element("tr");
    keys.forEach((k) => tr.append(element("th", labels[k] || k.replaceAll("_", " "))));
    thead.append(tr);
    t.append(thead);
    const body = element("tbody");
    items.forEach((item) => {
      const row = element("tr");
      keys.forEach((k) => row.append(element("td", item[k] ?? "—")));
      body.append(row);
    });
    t.append(body);
    wrap.append(t);
    return wrap;
  }
  async function request(url) {
    const res = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    });
    let data;
    try {
      data = await res.json();
    } catch {
      throw Error("Unexpected response from the server");
    }
    if (!res.ok) throw Error(data.message || "Request failed");
    return data;
  }
  async function openCustomer(id) {
    currentCustomerId = Number(id);
    const requestId = ++customerRequest;
    show("Customer details");
    content.append(element("p", "Loading customer information…"));
    try {
      const data = await request(
        "/DriveEase/backend/api/operational-insights.php?type=customer&customer_id=" +
          encodeURIComponent(id),
      );
      if (requestId !== customerRequest) return;
      content.replaceChildren();
      const c = data.customer,
        card = element("div", undefined, "oi-card");
      card.append(element("h4", [c.first_name, c.last_name].filter(Boolean).join(" ")));
      card.append(
        element(
          "p",
          `Customer #${c.customer_id} · ${c.status || "—"} · Account: ${c.account_status || "—"}`,
        ),
      );
      card.append(element("p", [c.email, c.phone].filter(Boolean).join(" · ")));
      card.append(element("p", `Non-cancelled reservations: ${data.reservation_count}`));
      content.append(
        card,
        element("h4", "Recent reservations"),
        table(data.reservations, [
          "reservation_id",
          "vehicle_name",
          "status",
          "pickup_date",
          "dropoff_date",
          "total_amount",
        ]),
        element("h4", "Identification documents"),
        table(data.documents, ["document_type", "status", "created_at"]),
      );
      feedback.textContent = "For image review and document approval, use the Documents module.";
      await customerEditor(id, requestId);
    } catch (e) {
      if (requestId === customerRequest) {
        content.replaceChildren();
        feedback.textContent = e.message;
      }
    }
  }
  async function openFleet() {
    show("Vehicle availability overview");
    content.append(element("p", "Loading availability…"));
    try {
      const d = await request("/DriveEase/backend/api/operational-insights.php?type=fleet");
      content.replaceChildren();
      const availability = d.items.map((v) => ({ ...v, availability_note: v.availability_note }));
      content.append(
        element("p", d.note, "oi-muted"),
        table(availability, [
          "vehicle_name",
          "plate_number",
          "status",
          "open_maintenance",
          "current_reservations",
          "availability_note",
          "daily_rate",
        ]),
      );
    } catch (e) {
      content.replaceChildren();
      feedback.textContent = e.message;
    }
  }
  function close() {
    customerRequest++;
    currentCustomerId = 0;
    root.hidden = true;
    content.replaceChildren();
    feedback.textContent = "";
  }
  $("operational-close")?.addEventListener("click", close);
  async function customerEditor(id, requestId) {
    try {
      const d = await request(
        "/DriveEase/backend/api/customer-management.php?customer_id=" + encodeURIComponent(id),
      );
      if (requestId !== customerRequest) return;
      const c = d.customer;
      const block = element("section", undefined, "oi-editor");
      block.append(element("h4", "Customer account and verification details"));
      const keys = [
        ["first_name", "First name"],
        ["last_name", "Last name"],
        ["email", "Email"],
        ["phone", "Phone"],
        ["address", "Address"],
        ["date_of_birth", "Date of birth"],
        ["driver_license_no", "License number"],
        ["license_expiry", "License expiry"],
        ["emergency_contact", "Emergency contact"],
        ["customer_status", "Customer status"],
        ["user_status", "Account status"],
      ];
      const form = element("form", undefined, "oi-edit-form");
      form.id = "oi-customer-edit-form";
      for (const [key, label] of keys) {
        const wrap = element("label"),
          caption = element("span", label);
        let input;
        if (key.endsWith("_status")) {
          input = element("select");
          for (const value of ["Active", "Inactive"]) {
            const o = element("option", value);
            o.value = value;
            input.append(o);
          }
        } else {
          input = element("input");
          input.type =
            key === "email"
              ? "email"
              : key === "date_of_birth" || key === "license_expiry"
                ? "date"
                : "text";
          input.maxLength = key === "address" ? 500 : 255;
        }
        input.name = key;
        input.value = c[key] || "";
        input.disabled = !d.can_edit;
        wrap.append(caption, input);
        form.append(wrap);
      }
      if (d.can_edit) {
        const action = element("button", "Save customer changes");
        action.type = "submit";
        form.append(action);
      } else
        form.append(
          element(
            "p",
            "Staff access is read-only. Administrators can edit these fields.",
            "oi-muted",
          ),
        );
      const message = element("p", "", "oi-muted");
      message.setAttribute("role", "status");
      block.append(form, message);
      content.prepend(block);
      form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!d.can_edit) return;
        const action = form.querySelector("button");
        action.disabled = true;
        message.textContent = "Saving customer details…";
        try {
          const payload = Object.fromEntries(new FormData(form));
          payload.customer_id = id;
          payload.csrf_token = d.csrf_token;
          const res = await window.DriveEaseHttp.fetch(
            "/DriveEase/backend/api/customer-management.php",
            {
              method: "POST",
              credentials: "same-origin",
              headers: { "Content-Type": "application/json", Accept: "application/json" },
              body: JSON.stringify(payload),
            },
          );
          const result = await res.json();
          if (!res.ok) throw Error(result.message || "Save failed");
          message.textContent = result.message;
          const updated = await request(
            "/DriveEase/backend/api/customer-management.php?customer_id=" + encodeURIComponent(id),
          );
          if (requestId === customerRequest) {
            for (const field of form.elements) {
              if (field.name && updated.customer[field.name] !== undefined)
                field.value = updated.customer[field.name] || "";
            }
          }
        } catch (error) {
          message.textContent = error.message;
        } finally {
          action.disabled = false;
        }
      });
    } catch (e) {
      if (requestId === customerRequest)
        feedback.textContent = "Customer profile details: " + e.message;
    }
  }
  window.DriveEaseOperational = { openCustomer, openFleet, close };
})();
