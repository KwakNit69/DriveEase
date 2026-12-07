(() => {
  "use strict";
  const panel = document.getElementById("refunds-panel");
  if (!panel) return;
  const form = document.getElementById("refund-form"),
    list = document.getElementById("refund-list");
  const payment = document.getElementById("refund-payment"),
    info = document.getElementById("refund-feedback");
  const api = "/DriveEase/backend/api/refunds.php";
  let token = "",
    busy = false,
    canComplete = false;
  const money = (n) =>
    "₱" +
    Number(n || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  async function request(options = {}) {
    const response = await window.DriveEaseHttp.fetch(api, {
      credentials: "same-origin",
      ...options,
    });
    let data;
    try {
      data = await response.json();
    } catch {
      throw Error("Server response was not JSON");
    }
    if (!response.ok) throw Error(data.message || "Refund request failed");
    return data;
  }
  function item(text, tag = "td") {
    const el = document.createElement(tag);
    el.textContent = text;
    return el;
  }
  async function open() {
    panel.hidden = false;
    info.textContent = "";
    try {
      const data = await request();
      token = data.csrf_token;
      canComplete = !!data.can_complete;
      payment.replaceChildren();
      for (const p of data.payments) {
        const left = Number(p.amount) - Number(p.allocated_refunds);
        if (left <= 0.009) continue;
        payment.add(
          new Option(
            "#" +
              p.payment_id +
              " · Reservation #" +
              p.reservation_id +
              " · Refundable " +
              money(left),
            String(p.payment_id),
          ),
        );
      }
      form.querySelector('button[type="submit"]').disabled = !payment.options.length;
      list.replaceChildren();
      if (!data.refunds.length) {
        list.textContent = "No refund records yet.";
        return;
      }
      const table = document.createElement("table"),
        head = document.createElement("tr");
      ["Refund", "Payment", "Amount", "Status", "Reason", "Reference", "Action"].forEach((x) =>
        head.append(item(x, "th")),
      );
      table.append(head);
      for (const r of data.refunds) {
        const tr = document.createElement("tr");
        [
          r.refund_id,
          r.payment_id,
          money(r.amount),
          r.status,
          r.reason,
          r.reference_no || "—",
        ].forEach((x) => tr.append(item(String(x))));
        const actions = document.createElement("td");
        if (r.status === "Pending") {
          for (const action of canComplete ? ["complete", "cancel"] : ["cancel"]) {
            const b = document.createElement("button");
            b.type = "button";
            b.textContent = action === "complete" ? "Record completion" : "Cancel request";
            b.addEventListener("click", () => change(r.refund_id, action, b));
            actions.append(b);
          }
        }
        tr.append(actions);
        table.append(tr);
      }
      list.append(table);
    } catch (e) {
      info.textContent = e.message;
    }
  }
  async function change(refund_id, action, button) {
    if (busy) return;
    let reference_no = "";
    if (action === "complete") {
      reference_no =
        window.prompt(
          "Enter the external refund transaction/reference number (money must already have been returned):",
          "",
        ) || "";
      if (!reference_no) return;
    }
    if (
      !window.confirm(
        action === "complete"
          ? "Confirm the refund was actually sent externally?"
          : "Cancel this pending refund request?",
      )
    )
      return;
    busy = true;
    button.disabled = true;
    try {
      const result = await request({
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action, refund_id, reference_no, csrf_token: token }),
      });
      await open();
      info.textContent = result.message;
    } catch (e) {
      info.textContent = e.message;
    } finally {
      busy = false;
      button.disabled = false;
    }
  }
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (busy || !form.reportValidity()) return;
    const payload = Object.fromEntries(new FormData(form));
    payload.action = "create";
    payload.csrf_token = token;
    busy = true;
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const result = await request({
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      form.reset();
      await open();
      info.textContent = result.message;
    } catch (e) {
      info.textContent = e.message;
    } finally {
      busy = false;
      button.disabled = false;
    }
  });
  window.DriveEaseRefunds = { open };
})();
