(() => {
  "use strict";
  const root = document.getElementById("ri-panel");
  if (!root) return;
  const api = "/DriveEase/backend/api/rental-inspections.php";
  const $ = (id) => document.getElementById(id);
  let id = null,
    token = "",
    busy = false,
    loadSequence = 0;
  function message(text, error = false) {
    const node = $("ri-feedback");
    node.textContent = text;
    node.classList.toggle("ri-error", error);
  }
  function item(label, value) {
    const div = document.createElement("div");
    div.className = "ri-data";
    const a = document.createElement("span");
    a.textContent = label;
    const b = document.createElement("strong");
    b.textContent = value ?? "—";
    div.append(a, b);
    return div;
  }
  async function open(reservationId) {
    id = Number(reservationId);
    const sequence = ++loadSequence;
    root.hidden = false;
    $("ri-form").hidden = true;
    $("ri-history").replaceChildren();
    message("Loading inspections…");
    try {
      const response = await window.DriveEaseHttp.fetch(
        api + "?reservation_id=" + encodeURIComponent(id),
        { credentials: "same-origin", cache: "no-store" },
      );
      const data = await response.json();
      if (!response.ok) throw Error(data.message || "Unable to load inspections");
      if (sequence !== loadSequence) return;
      token = data.csrf_token;
      const history = $("ri-history");
      history.replaceChildren();
      const stages = new Set(data.items.map((x) => x.inspection_type));
      if (!data.items.length)
        history.textContent = "No vehicle inspections recorded for this rental.";
      for (const inspection of data.items) {
        const card = document.createElement("article");
        card.className = "ri-card";
        const title = document.createElement("h5");
        title.textContent = inspection.inspection_type + " inspection";
        card.append(title);
        [
          ["Recorded", inspection.created_at],
          ["Staff", inspection.inspected_by || "—"],
          ["Mileage", inspection.mileage_km + " km"],
          ["Fuel", inspection.fuel_level],
          ["Condition", inspection.condition_rating],
          ["Damage", inspection.has_damage == 1 ? "Yes" : "No"],
          ["Notes", inspection.notes || "None"],
        ].forEach(([k, v]) => card.append(item(k, v)));
        if (inspection.has_photo == 1) {
          const link = document.createElement("a");
          link.target = "_blank";
          link.rel = "noopener";
          link.textContent = "View inspection photo";
          link.href =
            api +
            "?reservation_id=" +
            encodeURIComponent(id) +
            "&photo_id=" +
            encodeURIComponent(inspection.inspection_id);
          card.append(link);
        }
        history.append(card);
      }
      const canCheckout =
        data.can_edit &&
        ["Confirmed", "For Release"].includes(data.reservation_status) &&
        !stages.has("Checkout");
      const canReturn =
        data.can_edit &&
        data.reservation_status === "Returned" &&
        stages.has("Checkout") &&
        !stages.has("Return");
      const form = $("ri-form");
      form.hidden = !(canCheckout || canReturn);
      if (!form.hidden) {
        $("ri-type").value = canCheckout ? "Checkout" : "Return";
        $("ri-type").disabled = true;
        $("ri-form-title").textContent = canCheckout
          ? "Record checkout inspection"
          : "Record return inspection";
      }
      message(
        data.can_edit
          ? "Record an inspection before changing the rental stage."
          : "Inspection records are read-only.",
      );
    } catch (error) {
      if (sequence === loadSequence) message(error.message, true);
    }
  }
  $("ri-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (busy || !id) return;
    const form = $("ri-form");
    if (!form.reportValidity()) return;
    const body = new FormData(form);
    body.set("reservation_id", String(id));
    body.set("csrf_token", token);
    body.set("inspection_type", $("ri-type").value);
    if (body.get("has_damage") === "1" && String(body.get("notes") || "").trim().length < 5) {
      message("Add a description of the damage.", true);
      return;
    }
    if (!confirm("Save this inspection? Inspection records cannot be edited afterwards.")) return;
    busy = true;
    $("ri-save").disabled = true;
    message("Saving inspection…");
    try {
      const response = await window.DriveEaseHttp.fetch(api, {
        method: "POST",
        credentials: "same-origin",
        body,
      });
      const data = await response.json();
      if (!response.ok) throw Error(data.message || "Unable to save inspection");
      form.reset();
      await open(id);
      await window.DriveEaseReturnAssessment?.open(id);
      message(data.message + " — continue with the required rental checks.");
    } catch (error) {
      message(error.message, true);
    } finally {
      busy = false;
      $("ri-save").disabled = false;
    }
  });
  window.DriveEaseInspections = { open };
})();
