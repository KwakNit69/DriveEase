(() => {
  "use strict";
  const parent = document.getElementById("reservation-detail-panel");
  if (!parent) return;
  const host = document.createElement("section");
  host.id = "rental-tools-panel";
  host.className = "settings-panel";
  parent.append(host);
  let selected = 0,
    generation = 0;
  const money = (x) => "₱" + Number(x || 0).toLocaleString("en-PH", { minimumFractionDigits: 2 });
  function el(tag, text) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    return node;
  }
  async function api(id, body = null, extra = "") {
    const r = await window.DriveEaseHttp.fetch(
      "/DriveEase/backend/api/rental-tools.php?reservation_id=" + id + extra,
      body
        ? {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ ...body, reservation_id: id }),
          }
        : {},
    );
    const d = await r.json();
    if (!r.ok) throw Error(d.message);
    return d;
  }
  async function open(id) {
    selected = id;
    host.hidden = false;
    const version = ++generation;
    host.replaceChildren(el("p", "Loading extensions and deposits…"));
    try {
      const d = await api(id);
      if (version !== generation) return;
      render(id, d);
    } catch (e) {
      if (version === generation) host.replaceChildren(el("p", e.message));
    }
  }
  function render(id, d) {
    host.replaceChildren(el("h3", "Extensions and security deposit"));
    const feedback = el("p");
    feedback.setAttribute("role", "status");
    host.append(feedback);
    const staff = d.reservation.actor_role !== "customer";
    function formButton(form, label, handler) {
      const b = el("button", label);
      b.type = "submit";
      form.append(b);
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        if (b.disabled) return;
        b.disabled = true;
        try {
          await handler();
        } catch (error) {
          feedback.textContent = error.message;
        } finally {
          b.disabled = false;
        }
      });
    }
    function input(form, label, type, name) {
      const wrap = el("label", label);
      const field = document.createElement("input");
      field.type = type;
      field.name = name;
      field.required = true;
      wrap.append(field);
      form.append(wrap);
      return field;
    }
    async function save(data) {
      await api(id, { ...data, csrf_token: d.csrf_token });
      if (selected === id) await window.DriveEaseReservationDetails.open(id);
      document.dispatchEvent(
        new CustomEvent("driveease:rental-updated", { detail: { reservation_id: id } }),
      );
    }
    if (["Cancelled", "Rejected", "No Show"].includes(d.reservation.status)) {
      host.append(el("h4", "Cancellation / no-show financial review"));
      if (d.settlement) {
        host.append(
          el(
            "p",
            "Final rental charge: " +
              money(d.settlement.rental_charge) +
              " · " +
              d.settlement.reason,
          ),
          el(
            "p",
            "Rental balance: " +
              money(d.bill.balance) +
              " · Refundable rental-payment credit: " +
              money(d.bill.credit) +
              ". Deposits are handled separately.",
          ),
        );
      } else {
        host.append(
          el(
            "p",
            "Awaiting administrator review. The original quote is not a final cancellation charge. No penalty or refund is applied automatically.",
          ),
        );
        if (d.reservation.actor_role === "administrator") {
          const f = el("form");
          f.className = "settings-form";
          const amount = input(
            f,
            "Final rental charge (PHP, zero to waive)",
            "number",
            "rental_charge",
          );
          amount.min = "0";
          amount.max = d.reservation.total_amount;
          amount.step = "0.01";
          const reason = input(f, "Decision and agreed policy explanation", "text", "reason");
          reason.minLength = 10;
          reason.maxLength = 1000;
          formButton(f, "Record final financial decision", async () => {
            if (
              window.confirm("Record this final charge? This decision cannot be edited silently.")
            )
              await save({
                action: "terminal_settlement",
                rental_charge: amount.value,
                reason: reason.value,
              });
          });
          host.append(f);
        }
      }
    }
    if (
      ["Confirmed", "For Release", "Active"].includes(d.reservation.status) &&
      !d.extensions.some((e) => e.status === "Pending")
    ) {
      const f = el("form");
      f.className = "settings-form";
      const end = input(f, "Requested return", "datetime-local", "requested_dropoff");
      end.min = d.reservation.dropoff_date.replace(" ", "T").slice(0, 16);
      const quote = el("p");
      let quoted = "",
        quotedEnd = "";
      const check = el("button", "Calculate extension");
      check.type = "button";
      const send = el("button", "Request extension");
      send.type = "submit";
      send.disabled = true;
      end.addEventListener("input", () => {
        quoted = "";
        send.disabled = true;
        quote.textContent = "";
      });
      check.addEventListener("click", async () => {
        if (!f.reportValidity()) return;
        check.disabled = true;
        send.disabled = true;
        try {
          const date = end.value;
          const result = await api(id, null, "&requested_dropoff=" + encodeURIComponent(date));
          if (end.value !== date) return;
          quoted = result.extension_total;
          quotedEnd = date;
          quote.textContent =
            "New rental total: " +
            money(quoted) +
            " · Additional rental charge: " +
            money(Number(quoted) - Number(d.reservation.total_amount)) +
            ". Requires staff approval.";
          send.disabled = false;
        } catch (e) {
          feedback.textContent = e.message;
        } finally {
          check.disabled = false;
        }
      });
      f.append(check, quote, send);
      f.addEventListener("submit", async (e) => {
        e.preventDefault();
        if (send.disabled || !quoted || quotedEnd !== end.value) return;
        send.disabled = true;
        try {
          await save({
            action: "extension_request",
            requested_dropoff: end.value,
            expected_total: quoted,
          });
        } catch (error) {
          feedback.textContent = error.message;
          send.disabled = false;
        }
      });
      host.append(el("h4", "Request more rental time"), f);
    }
    for (const extension of d.extensions) {
      const row = el(
        "div",
        "Return " +
          extension.requested_dropoff +
          " · " +
          extension.status +
          " · New rental total " +
          money(extension.quoted_total),
      );
      host.append(row);
      if (staff && extension.status === "Pending")
        for (const action of ["approve", "reject"]) {
          const b = el("button", action === "approve" ? "Approve extension" : "Reject extension");
          b.type = "button";
          b.addEventListener("click", async () => {
            const note =
              action === "reject"
                ? window.prompt("Reason for rejection (at least 5 characters)")
                : "";
            if (action === "reject" && !note) return;
            b.disabled = true;
            try {
              await save({
                action: "extension_" + action,
                extension_id: extension.extension_id,
                note,
              });
            } catch (e) {
              feedback.textContent = e.message;
              b.disabled = false;
            }
          });
          row.append(b);
        }
    }
    host.append(el("p", "Agreed required deposit: " + money(d.reservation.required_deposit)));
    if (d.reservation.policy_snapshot) {
      try {
        const policy = JSON.parse(d.reservation.policy_snapshot);
        for (const key of ["included_mileage", "fuel_policy", "cancellation_policy"])
          host.append(el("p", policy[key]));
      } catch {
        host.append(el("p", "Stored terms unavailable; contact the counter."));
      }
    }
    host.append(
      el("h4", "Security deposit held: " + money(d.deposit.held)),
      el(
        "p",
        "Deposits are separate from rental payments. Record money only after receiving or returning it. Only administrators may apply a documented deduction against approved return charges. No automatic deductions are applied.",
      ),
    );
    if (staff) {
      const canCollect = ["Confirmed", "For Release", "Active"].includes(d.reservation.status);
      const canRefund =
        ["Returned", "Completed", "Cancelled", "Rejected", "No Show"].includes(
          d.reservation.status,
        ) && Number(d.deposit.held) > 0;
      if (canCollect || canRefund) {
        const f = el("form");
        f.className = "settings-form";
        const amount = input(f, "Amount (PHP)", "number", "amount");
        amount.min = "0.01";
        amount.max = canRefund ? d.deposit.held : "1000000";
        amount.step = "0.01";
        const ref = input(
          f,
          "Counter receipt or external transaction reference",
          "text",
          "reference",
        );
        ref.minLength = 3;
        ref.maxLength = 150;
        let key = crypto.randomUUID();
        f.addEventListener("input", () => {
          key = crypto.randomUUID();
        });
        formButton(
          f,
          canCollect ? "Record received deposit" : "Record returned deposit",
          async () => {
            await save({
              action: canCollect ? "deposit_collect" : "deposit_refund",
              amount: amount.value,
              reference: ref.value,
              request_key: key,
            });
          },
        );
        host.append(f);
      }
    }
    if (
      d.reservation.actor_role === "administrator" &&
      d.reservation.status === "Returned" &&
      Number(d.deposit.held) > 0
    ) {
      const f = el("form");
      f.className = "settings-form";
      host.append(el("h4", "Apply deposit to approved return charges"));
      const amount = input(f, "Deduction amount (PHP)", "number", "amount");
      amount.min = "0.01";
      amount.step = "0.01";
      amount.max = d.deposit.held;
      const ref = input(f, "Deduction approval reference", "text", "reference");
      ref.minLength = 3;
      ref.maxLength = 150;
      const reason = input(f, "Documented reason", "text", "reason");
      reason.minLength = 5;
      reason.maxLength = 500;
      let key = crypto.randomUUID();
      f.addEventListener("input", () => {
        key = crypto.randomUUID();
      });
      formButton(f, "Apply approved deduction", async () =>
        save({
          action: "deposit_apply",
          amount: amount.value,
          reference: ref.value,
          reason: reason.value,
          request_key: key,
        }),
      );
      host.append(f);
    }
    for (const entry of d.deposit_entries)
      host.append(
        el(
          "p",
          entry.entry_type +
            " · " +
            money(entry.amount) +
            " · " +
            entry.reference +
            " · " +
            (entry.reason || "") +
            " · " +
            entry.created_at,
        ),
      );
  }
  window.DriveEaseRentalTools = { open };
})();
