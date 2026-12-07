/* DriveEase: booking quote UI. PHP remains the authority for cost and availability. */
(() => {
  "use strict";
  const form = document.getElementById("booking-form");
  if (!form) return;
  const bookingPanel = document.getElementById("booking-panel");
  const bookingDialog = document.createElement("dialog");
  bookingDialog.className = "booking-dialog";
  bookingDialog.innerHTML =
    '<div class="booking-dialog-head"><div><p>BOOK A VEHICLE</p><h2>Plan your next drive</h2></div><button type="button" aria-label="Close booking">×</button></div><div class="booking-dialog-body"></div>';
  bookingDialog.querySelector(".booking-dialog-body").append(bookingPanel);
  document.body.append(bookingDialog);
  const bookingStyle = document.createElement("link");
  bookingStyle.rel = "stylesheet";
  bookingStyle.href = "/DriveEase/frontend/css/booking-dialog.css?v=1";
  document.head.append(bookingStyle);
  const closeBookingDialog = () => {
    if (bookingDialog.open) bookingDialog.close();
  };
  const openBookingDialog = () => {
    bookingPanel.hidden = false;
    if (!bookingDialog.open) bookingDialog.showModal();
    form.elements.namedItem("pickup_date")?.focus({ preventScroll: true });
  };
  bookingDialog.querySelector("button").addEventListener("click", closeBookingDialog);
  bookingDialog.addEventListener("close", () => {
    bookingPanel.hidden = true;
  });
  new MutationObserver(() => {
    if (bookingPanel.hidden) closeBookingDialog();
  }).observe(bookingPanel, { attributes: true, attributeFilter: ["hidden"] });
  // Locations are agreed at confirmation, not chosen during the customer request.
  for (const name of ["pickup_location", "dropoff_location"]) {
    const field = form.elements.namedItem(name);
    field?.closest("label")?.remove();
  }
  const select = form.elements.namedItem("vehicle_id");
  const pickup = form.elements.namedItem("pickup_date");
  const dropoff = form.elements.namedItem("dropoff_date");
  const check = document.getElementById("booking-check");
  const submit = document.getElementById("booking-submit");
  const total = document.getElementById("booking-total");
  const detail = document.getElementById("booking-detail");
  const feedback = document.getElementById("booking-availability");
  let approvedKey = "";
  let checking = false;
  let approvedRate = "";
  let approvedPolicy = "";
  const terms = document.createElement("div");
  terms.setAttribute("aria-live", "polite");
  detail.after(terms);
  const key = () => JSON.stringify([select.value, pickup.value, dropoff.value]);
  function invalidate() {
    approvedKey = "";
    approvedRate = "";
    approvedPolicy = "";
    terms.replaceChildren();
    submit.disabled = true;
    total.textContent = "Check availability for an estimate";
    detail.textContent = "The quote uses the same 24-hour rounding rules as the booking backend.";
    feedback.textContent = "";
  }
  for (const field of [select, pickup, dropoff]) field.addEventListener("change", invalidate);
  // The workspace repopulates the vehicle selector when customers open Vehicles.
  new MutationObserver(invalidate).observe(select, { childList: true });
  check.addEventListener("click", async () => {
    invalidate();
    if (!select.value || !pickup.value || !dropoff.value) {
      feedback.textContent = "Choose a vehicle and both rental dates first.";
      return;
    }
    if (new Date(dropoff.value) <= new Date(pickup.value) || new Date(pickup.value) <= new Date()) {
      feedback.textContent = "Pickup must be in the future, and return must be after pickup.";
      return;
    }
    if (checking) return;
    checking = true;
    check.disabled = true;
    const requestKey = key();
    try {
      const query = new URLSearchParams(new FormData(form));
      const response = await window.DriveEaseHttp.fetch(
        "/DriveEase/backend/api/booking-quote.php?" + query.toString(),
        { credentials: "same-origin", cache: "no-store" },
      );
      const data = await response.json();
      if (!response.ok || !data.available) throw new Error(data.message || "Vehicle unavailable.");
      if (requestKey !== key()) return;
      total.textContent = new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
      }).format(data.estimated_total);
      detail.textContent = `${data.days} rental day${data.days === 1 ? "" : "s"} × ₱${Number(data.daily_rate).toLocaleString("en-PH")} per day`;
      terms.replaceChildren();
      for (const [key, label] of [
        ["security_deposit", "Refundable security deposit (separate)"],
        ["included_mileage", "Mileage"],
        ["fuel_policy", "Fuel"],
        ["cancellation_policy", "Cancellation"],
      ]) {
        const p = document.createElement("p");
        p.textContent = label + ": " + (key === "security_deposit" ? "₱" : "") + data.policy[key];
        terms.append(p);
      }
      approvedPolicy = data.policy_hash;
      feedback.textContent = data.message;
      approvedKey = requestKey;
      approvedRate = String(data.daily_rate);
      submit.disabled = false;
    } catch (error) {
      if (requestKey === key()) feedback.textContent = error.message;
    } finally {
      checking = false;
      check.disabled = false;
    }
  });
  window.DriveEaseBooking = {
    requireQuote(payload) {
      if (
        !approvedKey ||
        approvedKey !==
          JSON.stringify([
            String(payload.vehicle_id),
            String(payload.pickup_date),
            String(payload.dropoff_date),
          ])
      ) {
        throw new Error("Check availability for your selected dates before submitting.");
      }
      submit.disabled = true;
      payload.expected_rate = approvedRate;
      payload.expected_policy = approvedPolicy;
      return () => {
        submit.disabled = !approvedKey;
      };
    },
    reset: invalidate,
    openDialog: openBookingDialog,
    closeDialog: closeBookingDialog,
  };
})();
