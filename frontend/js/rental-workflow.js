(() => {
  "use strict";
  const panel = document.getElementById("reservation-actions");
  if (!panel) return;
  const selector = document.getElementById("reservation-action-id");
  const status = document.querySelector("#reservation-status-form select[name=status]");
  const note = document.querySelector("#reservation-status-form textarea[name=note]");
  const endpoint = "/DriveEase/backend/api/reservation-status.php";
  let transitions = {},
    token = "",
    loading = false;
  const box = document.createElement("section");
  box.className = "workflow-checkin";
  box.hidden = true;
  box.innerHTML =
    [
      "<h4>Counter check-in</h4>",
      "<p>Before confirming a booking, review the customer's identity documents and",
      " availability. When the customer arrives, verify their identity, confirm ",
      "they are physically present, and record the signed rental agreement ",
      "reference. Then record counter payment and save the checkout inspection with",
      " a photo before releasing the vehicle.</p>",
      "<form id=\"counter-checkin-form\">",
      "<label>Signed agreement reference<input name=\"agreement_reference\" ",
      "minlength=\"5\" maxlength=\"200\" required placeholder=\"Agreement number or ",
      "signed paper reference\">",
      "</label>",
      "<label class=\"workflow-presence\">",
      "<input type=\"checkbox\" name=\"customer_present\" required> Customer is ",
      "physically present and has accepted/signed the agreement</label>",
      "<button type=\"submit\">Record check-in</button>",
      "</form>",
      "<p role=\"status\" class=\"workflow-feedback\">",
      "</p>",
    ].join("");
  panel.append(box);
  const guide = document.createElement("p");
  guide.className = "workflow-guide";
  panel.prepend(guide);
  const stageGuidance = {
    Pending: [
      "Review the customer's identity documents and booking details.",
      "Confirm only after approval; reject or cancel with a reason.",
    ].join(" "),
    Active: [
      "Mark Returned only after physically receiving the vehicle.",
      "Record a return inspection, then settle any balance.",
    ].join(" "),
    Returned: [
      "Complete the return inspection and assessment.",
      "Obtain administrator approval for charges, settle the bill, then mark Completed.",
    ].join(" "),
    "For Release": [
      "Handover in progress: verify identity approval, signed agreement, full counter payment,",
      "and checkout inspection with a photo before release.",
    ].join(" "),
    Confirmed: [
      "Booking approved. At pickup, verify the customer and signed agreement, record payment",
      "and checkout inspection, then record check-in below.",
    ].join(" "),
  };
  function currentStatus() {
    return (selector.selectedOptions[0]?.textContent || "").split("·").pop().trim();
  }
  function update() {
    const stage = currentStatus(),
      previous = status.value;
    const next = (transitions[stage] || []).filter((x) => x !== "For Release");
    status.replaceChildren();
    for (const value of next) status.add(new Option(value, value));
    if (next.includes(previous)) status.value = previous;
    status.disabled = !next.length;
    document.querySelector("#reservation-status-form button[type=submit]").disabled = !next.length;
    note.required = ["Cancelled", "Rejected", "No Show"].includes(status.value);
    note.minLength = note.required ? 5 : 0;
    note.placeholder = note.required
      ? "Reason required (at least 5 characters)"
      : "Optional operational note";
    const caption = [...note.parentElement.childNodes].find(
      (node) => node.nodeType === Node.TEXT_NODE,
    );
    if (caption)
      caption.textContent = note.required
        ? "Reason (required) "
        : "Handover / return note (optional) ";
    box.hidden = stage !== "Confirmed";
    guide.textContent =
      stageGuidance[stage] || "Choose only a permitted transition for the selected booking.";
  }
  async function load() {
    if (loading) return;
    loading = true;
    try {
      const response = await window.DriveEaseHttp.fetch(endpoint, {
        credentials: "same-origin",
        cache: "no-store",
      });
      const data = await response.json();
      if (!response.ok) throw Error(data.message);
      transitions = data.transitions;
      token = data.csrf_token;
      update();
    } catch (e) {
      box.querySelector("[role=status]").textContent = e.message;
    } finally {
      loading = false;
    }
  }
  const observer = new MutationObserver(() => {
    if (!panel.hidden) load();
  });
  observer.observe(panel, { attributes: true, attributeFilter: ["hidden"] });
  new MutationObserver(() => {
    if (!panel.hidden) update();
  }).observe(selector, { childList: true });
  selector.addEventListener("change", update);
  status.addEventListener("change", update);
  box.querySelector("form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget,
      button = form.querySelector("button");
    if (button.disabled) return;
    button.disabled = true;
    const feedback = box.querySelector("[role=status]");
    feedback.textContent = "Recording counter check-in…";
    try {
      const response = await window.DriveEaseHttp.fetch(endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "checkin",
          reservation_id: Number(selector.value),
          csrf_token: token,
          customer_present: form.elements.customer_present.checked,
          agreement_reference: form.elements.agreement_reference.value,
        }),
      });
      const data = await response.json();
      if (!response.ok) throw Error(data.message);
      form.reset();
      feedback.textContent = data.message;
      document.getElementById("refresh").click();
    } catch (e) {
      feedback.textContent = e.message;
    } finally {
      button.disabled = false;
    }
  });
  if (!panel.hidden) load();
})();
