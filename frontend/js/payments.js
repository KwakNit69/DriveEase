(() => {
  "use strict";
  const url = "/DriveEase/backend/api/payment-manage.php";
  const panel = document.getElementById("payment-manage-panel");
  const form = document.getElementById("payment-manage-form");
  const reservationSelect = document.getElementById("payment-reservation");
  const hint = document.getElementById("payment-balance");
  const status = document.getElementById("payment-feedback");
  let reservations = [];
  let token = "";
  let saving = false;
  let requestKey = "";
  form.addEventListener("input", () => {
    requestKey = "";
  });
  form.addEventListener("change", () => {
    requestKey = "";
  });
  const detail = document.createElement("div");
  detail.id = "payment-billing-detail";
  detail.className = "billing-breakdown";
  detail.setAttribute("aria-live", "polite");
  if (!panel || !form || !reservationSelect || !hint || !status) return;
  panel.appendChild(detail);
  const money = (pesoValue) => peso(pesoValue);
  const safe = (value) =>
    String(value ?? "").replace(
      /[&<>"']/g,
      (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
    );
  let detailRequest = 0;
  async function loadBreakdown() {
    const id = reservationSelect.value;
    const request = ++detailRequest;
    if (!id) {
      detail.replaceChildren();
      return;
    }
    detail.textContent = "Loading billing breakdown…";
    try {
      const res = await window.DriveEaseHttp.fetch(
        "/DriveEase/backend/api/billing.php?reservation_id=" + encodeURIComponent(id),
        { credentials: "same-origin" },
      );
      const data = await res.json();
      if (!res.ok) throw new Error(data.message || "Billing unavailable");
      if (request !== detailRequest) return;
      const b = data.summary;
      if (b.settlement_review_required) {
        detail.textContent =
          "Awaiting administrator financial review. The original quote is not a final cancellation charge.";
        return;
      }
      detail.innerHTML = `<h4>Reservation #${safe(id)} · Billing summary</h4>
      <div class="billing-metrics"><div><span>Rental price</span><strong>${money(b.base_amount)}</strong></div>
      <div><span>Approved return charges</span><strong>${money(b.approved_charges)}</strong></div>
      <div><span>Deposit applied to charges</span><strong>${money(b.deposit_applied)}</strong></div><div><span>Total due</span><strong>${money(b.total_due)}</strong></div>
      <div><span>Paid</span><strong>${money(b.gross_paid)}</strong></div>
      <div><span>Completed refunds</span><strong>${money(b.completed_refunds)}</strong></div>
      <div><span>Outstanding balance</span><strong>${money(b.balance)}</strong></div></div>
      <p class="billing-caption">Only approved assessments affect the bill. Only completed refunds reduce net payments. No automatic card charge is made.</p>`;
    } catch (error) {
      if (request === detailRequest) detail.textContent = error.message;
    }
  }
  const peso = (value) =>
    "₱" +
    Number(value || 0).toLocaleString("en-PH", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  function chosen() {
    return reservations.find((r) => String(r.reservation_id) === reservationSelect.value);
  }
  function updateBalance() {
    const item = chosen();
    hint.textContent = item
      ? "Outstanding balance: " + peso(item.balance) + " · " + item.customer_name
      : "Select an approved reservation with an outstanding balance.";
    if (item) form.elements.namedItem("amount").value = Number(item.balance).toFixed(2);
    loadBreakdown();
  }
  async function fetchJson(options) {
    const response = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      ...options,
    });
    const json = await response.json();
    if (!response.ok) throw new Error(json.message || "Payment request failed");
    return json;
  }
  async function open(reservationId = null) {
    panel.hidden = false;
    status.textContent = "";
    try {
      const data = await fetchJson();
      token = data.csrf_token;
      reservations = (data.reservations || []).filter((r) => Number(r.balance) > 0.009);
      reservationSelect.replaceChildren();
      for (const r of reservations) {
        const option = new Option(
          "#" + r.reservation_id + " · " + r.vehicle_name + " · " + r.customer_name,
          String(r.reservation_id),
        );
        reservationSelect.add(option);
      }
      form.querySelector('button[type="submit"]').disabled = !reservations.length;
      if (
        reservationId &&
        reservations.some((r) => String(r.reservation_id) === String(reservationId))
      )
        reservationSelect.value = String(reservationId);

      updateBalance();
      panel.scrollIntoView({ behavior: "smooth", block: "nearest" });
    } catch (error) {
      status.textContent = error.message;
    }
  }
  reservationSelect.addEventListener("change", updateBalance);
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (saving || !form.reportValidity()) return;
    const item = chosen();
    const amount = Number(form.elements.namedItem("amount").value);
    if (!item || amount <= 0 || amount > Number(item.balance) + 0.009) {
      status.textContent = "Amount must be positive and cannot exceed the outstanding balance.";
      return;
    }
    const button = form.querySelector('button[type="submit"]');
    const payload = Object.fromEntries(new FormData(form));
    payload.csrf_token = token;
    requestKey ||= crypto.randomUUID();
    payload.request_key = requestKey;
    saving = true;
    button.disabled = true;
    status.textContent = "Recording payment…";
    try {
      const data = await fetchJson({
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      requestKey = "";
      form.reset();
      await open();
      status.textContent = data.message;
      document.dispatchEvent(new CustomEvent("driveease:payment-saved"));
    } catch (error) {
      status.textContent = error.message;
    } finally {
      saving = false;
      button.disabled = !reservations.length;
    }
  });
  window.DriveEasePayments = { open };
})();
