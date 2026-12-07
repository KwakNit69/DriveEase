(() => {
  "use strict";
  const panel = document.getElementById("reservation-detail-panel");
  if (!panel) return;
  const $ = (id) => document.getElementById(id),
    api = "/DriveEase/backend/api/reservation-details.php";
  let current = null,
    openSequence = 0;
  const money = (x) =>
    "₱" +
    Number(x || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const field = (name, value) => {
    const d = document.createElement("div");
    d.className = "rd-field";
    const k = document.createElement("small");
    k.textContent = name;
    const v = document.createElement("strong");
    v.textContent = value == null || value === "" ? "—" : String(value);
    d.append(k, v);
    return d;
  };
  const note = (t, error = false) => {
    $("rd-feedback").textContent = t;
    $("rd-feedback").classList.toggle("rd-error", error);
  };
  async function request(body) {
    const url = body ? api : api + "?id=" + encodeURIComponent(current);
    const r = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      ...(body
        ? {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(body),
          }
        : {}),
    });
    let data;
    try {
      data = await r.json();
    } catch {
      throw Error("Unexpected server response");
    }
    if (!r.ok) throw Error(data.message || "Request failed");
    return data;
  }
  async function open(id) {
    current = Number(id);
    const sequence = ++openSequence;
    panel.hidden = false;
    $("rd-actions").replaceChildren();
    $("rd-proposal").hidden = true;
    for (const childId of ["ri-panel", "ra-panel", "rental-tools-panel"]) {
      const child = $(childId);
      if (child) child.hidden = true;
    }
    panel.scrollIntoView({ behavior: "smooth", block: "start" });
    note("Loading reservation details…");
    try {
      const d = await request();
      if (sequence !== openSequence) return;
      draw(d);
      const choice = $("reservation-action-id");
      if (
        choice &&
        !$("reservation-actions").hidden &&
        Array.from(choice.options).some((option) => option.value === String(current))
      ) {
        choice.value = String(current);
        choice.dispatchEvent(new Event("change", { bubbles: true }));
      }
      window.DriveEaseRentalTools?.open(current);
      window.DriveEaseInspections?.open(current);
      window.DriveEaseReturnAssessment?.open(current);
      note("");
    } catch (e) {
      if (sequence === openSequence) note(e.message, true);
    }
  }
  function draw(d) {
    const r = d.reservation;
    const summary = $("rd-summary");
    summary.replaceChildren();
    [
      ["Reservation", "#RES-" + r.reservation_id],
      ["Vehicle", r.vehicle_name + " · " + r.plate_number],
      ["Status", r.status],
      ["Pickup", r.pickup_date],
      ["Return", r.dropoff_date],
      ["Pickup location", r.pickup_location],
      ["Return location", r.dropoff_location],
      [
        "Daily rate",
        r.daily_rate_snapshot === null
          ? "Legacy rate (see agreed booking total)"
          : money(r.daily_rate_snapshot),
      ],
      ["Booking total", money(r.total_amount)],
    ].forEach(([a, b]) => summary.append(field(a, b)));
    const timeline = $("rd-status-timeline");
    if (timeline) {
      timeline.replaceChildren();
      const changes = d.status_history || [];
      if (!changes.length) {
        timeline.textContent =
          "No recorded changes yet. Earlier updates may predate the history feature.";
      }
      for (const change of changes) {
        const item = document.createElement("div");
        item.className = "rd-timeline-entry";
        item.append(
          field("Status", (change.old_status || "—") + " → " + change.new_status),
          field("Date", change.changed_at),
          field("Updated by", change.changed_by_name || "System"),
          field("Note", change.note || "—"),
        );
        timeline.append(item);
      }
    }
    const history = $("rd-history");
    history.replaceChildren();
    if (!d.replacements.length) history.textContent = "No replacement offers recorded.";
    d.replacements.forEach((p) => {
      const item = document.createElement("div");
      item.className = "rd-offer";
      item.append(
        field("Replacement", p.vehicle_name + " · " + p.plate_number),
        field("Rate", money(p.daily_rate)),
        field("Status", p.status),
        field("Reason", p.reason),
        field("Offered", p.created_at),
      );
      history.append(item);
    });
    const payments = $("rd-payments");
    payments.replaceChildren();
    if (!d.payments.length) payments.textContent = "No payments recorded.";
    d.payments.forEach((p) => {
      const entry = field(
        "Payment #" + p.payment_id,
        p.status + " · " + money(p.amount) + " · " + p.payment_date,
      );
      if (p.status === "Paid") {
        const receipt = document.createElement("button");
        receipt.type = "button";
        receipt.textContent = "View receipt";
        receipt.addEventListener("click", () => window.DriveEaseReceipts.open(p.payment_id));
        entry.append(receipt);
      }
      payments.append(entry);
    });
    const actions = $("rd-actions");
    actions.replaceChildren();
    function button(text, onClick, secondary = false) {
      const b = document.createElement("button");
      b.type = "button";
      b.textContent = text;
      if (secondary) b.className = "rd-secondary";
      b.addEventListener("click", onClick);
      actions.append(b);
    }
    function submit(body, question) {
      if (!window.confirm(question)) return;
      note("Saving…");
      request({ ...body, reservation_id: r.reservation_id, csrf_token: d.csrf_token })
        .then(async (result) => {
          note(result.message);
          await open(r.reservation_id);
          document.getElementById("refresh")?.click();
        })
        .catch((e) => note(e.message, true));
    }
    if (d.role === "customer") {
      const pending = d.replacements.find((p) => p.status === "Proposed");
      if (pending && r.status === "Pending") {
        button("Accept replacement", () =>
          submit(
            { action: "respond", decision: "Accepted", expected_rate: String(pending.daily_rate) },
            "Accept the proposed car and updated price?",
          ),
        );
        button(
          "Reject replacement",
          () => submit({ action: "respond", decision: "Rejected" }, "Reject this vehicle offer?"),
          true,
        );
      }
      if (["Pending", "Confirmed"].includes(r.status))
        button(
          "Cancel reservation",
          () =>
            (() => {
              const reason = window.prompt("Reason for cancellation (at least 5 characters)");
              if (reason && reason.trim().length >= 5)
                submit(
                  { action: "cancel", reason },
                  "Cancel this reservation? This cannot be undone.",
                );
            })(),
          true,
        );
    }
    const proposal = $("rd-proposal");
    proposal.hidden = !(
      d.role === "administrator" &&
      r.status === "Pending" &&
      !d.replacements.some((p) => p.status === "Proposed")
    );
    if (!proposal.hidden) {
      const sel = $("rd-vehicle");
      sel.replaceChildren(new Option("Choose replacement vehicle", ""));
      d.alternatives.forEach((v) =>
        sel.add(
          new Option(
            v.vehicle_name + " · " + v.plate_number + " · " + money(v.daily_rate) + "/day",
            v.vehicle_id,
          ),
        ),
      );
      const form = $("rd-proposal-form");
      form.onsubmit = (e) => {
        e.preventDefault();
        if (!sel.value || !form.reportValidity()) return;
        submit(
          { action: "propose", vehicle_id: Number(sel.value), reason: $("rd-reason").value },
          "Send this replacement offer to the customer?",
        );
      };
    }
  }
  let notificationDialog = null;
  function openNotificationDialog() {
    if (!notificationDialog) {
      notificationDialog = document.createElement("dialog");
      notificationDialog.className = "reservation-notification-dialog";
      notificationDialog.innerHTML =
        '<div class="reservation-notification-dialog-head"><div><p>RESERVATION NOTIFICATION</p><h2>Booking details and actions</h2></div><button type="button" aria-label="Close reservation details">×</button></div><div class="reservation-notification-dialog-body"></div>';
      document.body.append(notificationDialog);
      const style = document.createElement("link");
      style.rel = "stylesheet";
      style.href = "/DriveEase/frontend/css/reservation-notification-dialog.css?v=1";
      document.head.append(style);
      notificationDialog
        .querySelector("button")
        .addEventListener("click", () => notificationDialog.close());
      notificationDialog.addEventListener("close", () => {
        const content = document.querySelector(".content");
        content.append(panel, $("reservation-actions"));
        panel.hidden = true;
        $("reservation-actions").hidden = true;
      });
    }
    $("reservation-detail-panel").hidden = false;
    notificationDialog
      .querySelector(".reservation-notification-dialog-body")
      .append(panel, $("reservation-actions"));
    if (!notificationDialog.open) notificationDialog.showModal();
  }
  $("rd-close").addEventListener("click", () => {
    panel.hidden = true;
    current = null;
    openSequence++;
    if (notificationDialog?.open) notificationDialog.close();
  });
  const openLinkedReservation = async (id) => {
    const linked = new URL(location.href);
    const fromNotification = linked.searchParams.has("reservation_id");
    if (fromNotification) {
      openNotificationDialog();
      linked.searchParams.delete("reservation_id");
      linked.searchParams.delete("module");
      history.replaceState(null, "", linked.pathname + (linked.search || "") + linked.hash);
    }
    return open(id);
  };
  window.DriveEaseReservationDetails = {
    open: openLinkedReservation,
    close: () => {
      panel.hidden = true;
      current = null;
      openSequence++;
      if (notificationDialog?.open) notificationDialog.close();
    },
  };
})();
