(() => {
  "use strict";
  const root = document.getElementById("ra-panel");
  if (!root) return;
  const $ = (id) => document.getElementById(id),
    url = "/DriveEase/backend/api/return-assessment.php";
  let current = 0,
    csrf = "",
    busy = false,
    loadSequence = 0;
  const money = (n) =>
    "₱" +
    Number(n || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  function message(t, error = false) {
    $("ra-feedback").textContent = t;
    $("ra-feedback").classList.toggle("ra-error", error);
  }
  function line(label, value) {
    const d = document.createElement("div");
    d.className = "ra-line";
    const a = document.createElement("span");
    a.textContent = label;
    const b = document.createElement("strong");
    b.textContent = value ?? "—";
    d.append(a, b);
    return d;
  }
  async function request(data) {
    const r = await window.DriveEaseHttp.fetch(
      url + (data ? "" : "?reservation_id=" + encodeURIComponent(current)),
      {
        credentials: "same-origin",
        cache: "no-store",
        ...(data
          ? {
              method: "POST",
              headers: { "Content-Type": "application/json" },
              body: JSON.stringify({ ...data, reservation_id: current, csrf_token: csrf }),
            }
          : {}),
      },
    );
    let v;
    try {
      v = await r.json();
    } catch {
      throw Error("Unexpected server response");
    }
    if (!r.ok) throw Error(v.message || "Unable to load assessment");
    return v;
  }
  async function open(id) {
    current = Number(id);
    const sequence = ++loadSequence;
    root.hidden = false;
    $("ra-form").hidden = true;
    $("ra-decision").hidden = true;
    $("ra-summary").replaceChildren();
    message("Loading return assessment…");
    const opened = current;
    try {
      const d = await request();
      if (opened !== current || sequence !== loadSequence) return;
      csrf = d.csrf_token;
      const a = d.assessment,
        ins = d.inspections || {},
        p = $("ra-summary");
      p.replaceChildren();
      if (a) {
        [
          ["Status", a.status],
          ["Distance", a.distance_km + " km"],
          ["Fuel", a.checkout_fuel + " → " + a.return_fuel],
          ["Mileage charge", money(a.mileage_charge)],
          ["Fuel charge", money(a.fuel_charge)],
          ["Damage charge", money(a.damage_charge)],
          ["Total proposed", money(a.total_charge)],
          ["Reason", a.notes || "—"],
          ["Proposed by", a.proposed_by_name || "—"],
          ["Decision note", a.decision_note || "—"],
        ].forEach((x) => p.append(line(...x)));
        $("ra-decision").hidden = !(d.role === "administrator" && a.status === "Proposed");
      } else if (ins.Checkout && ins.Return) {
        const c = ins.Checkout,
          r = ins.Return,
          dist = Number(r.mileage_km) - Number(c.mileage_km);
        [
          ["Distance driven", dist + " km"],
          ["Fuel change", c.fuel_level + " → " + r.fuel_level],
          ["Return damage reported", Number(r.has_damage) ? "Yes" : "No"],
        ].forEach((x) => p.append(line(...x)));
        $("ra-form").hidden =
          !(d.role === "administrator" || d.role === "staff") ||
          !["Returned"].includes(d.reservation_status);
      } else {
        p.textContent =
          "Both checkout and return inspections must be saved before an assessment can be created.";
      }
      message("");
    } catch (e) {
      if (sequence === loadSequence) message(e.message, true);
    }
  }
  $("ra-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    if (busy) return;
    busy = true;
    const button = e.currentTarget.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const fields = Object.fromEntries(new FormData($("ra-form")).entries());
      const result = await request({ action: "propose", ...fields });
      message(result.message);
      await open(current);
    } catch (err) {
      message(err.message, true);
    } finally {
      busy = false;
      button.disabled = false;
    }
  });
  async function decide(action) {
    if (busy) return;
    busy = true;
    const a = $("ra-approve"),
      b = $("ra-reject");
    a.disabled = b.disabled = true;
    try {
      const result = await request({ action, decision_note: $("ra-decision-note").value });
      message(result.message);
      await open(current);
    } catch (e) {
      message(e.message, true);
    } finally {
      busy = false;
      a.disabled = b.disabled = false;
    }
  }
  $("ra-approve").addEventListener("click", () => decide("approve"));
  $("ra-reject").addEventListener("click", () => decide("reject"));
  window.DriveEaseReturnAssessment = { open };
})();
