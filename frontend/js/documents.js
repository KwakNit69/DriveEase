(() => {
  "use strict";
  let token = "";
  let busy = false;
  let admin = false;
  let ocrController = null;
  const $ = (id) => document.getElementById(id);
  const base = "/DriveEase/backend/api/documents.php";
  const fb = $("doc-feedback");
  const list = $("doc-list");
  const form = $("doc-upload-form");
  function feedback(text) {
    fb.textContent = text || "";
  }
  async function api(url, options) {
    let response = await window.DriveEaseHttp.fetch(url, {
      credentials: "same-origin",
      ...options,
    });
    let result = await response.json();
    if (!response.ok) throw Error(result.message || "Request failed");
    return result;
  }
  async function load(role) {
    ocrController?.abort();
    admin = role === "administrator" || role === "staff";
    form.hidden = admin;
    feedback("");
    const data = await api(base);
    token = data.csrf_token;
    list.replaceChildren();
    if (!(data.items || []).length) {
      list.textContent = "No documents yet.";
      return;
    }
    const table = document.createElement("table"),
      head = document.createElement("tr");
    for (const t of ["ID", "Customer", "Document", "Type", "Status", "Uploaded", "Actions"]) {
      const th = document.createElement("th");
      th.textContent = t;
      head.append(th);
    }
    table.append(head);
    for (const d of data.items) {
      const row = document.createElement("tr");
      for (const value of [
        d.document_id,
        d.customer_name,
        d.document_name,
        d.document_type,
        d.status,
        d.created_at,
      ]) {
        const td = document.createElement("td");
        td.textContent = value ?? "";
        row.append(td);
      }
      const actions = document.createElement("td");
      const link = document.createElement("a");
      link.href = base + "?action=file&id=" + encodeURIComponent(d.document_id);
      link.addEventListener("click", (e) => {
        e.preventDefault();
        showPreview(d);
      });
      link.textContent = "Preview";
      actions.append(link);
      {
        const ocr = document.createElement("button");
        ocr.type = "button";
        ocr.textContent = "Read text (OCR)";
        ocr.addEventListener("click", () => readOCR(d.document_id, ocr));
        actions.append(ocr);
      }
      if (admin && d.status === "Pending") {
        for (const status of ["Approved", "Rejected"]) {
          const button = document.createElement("button");
          button.type = "button";
          button.textContent = status === "Approved" ? "Approve" : "Reject";
          button.addEventListener("click", () =>
            review(d.document_id, status, button, d.review_fingerprint),
          );
          actions.append(button);
        }
      }
      row.append(actions);
      table.append(row);
    }
    list.append(table);
  }
  function el(tag, text, cls) {
    const e = document.createElement(tag);
    if (text !== undefined) e.textContent = text;
    if (cls) e.className = cls;
    return e;
  }
  function showPreview(d) {
    let panel = $("doc-preview");
    if (!panel) {
      panel = el("div", undefined, "doc-modal");
      panel.id = "doc-preview";
      panel.setAttribute("role", "dialog");
      panel.setAttribute("aria-modal", "true");
      panel.setAttribute("aria-label", "Document preview");
      panel.addEventListener("click", (e) => {
        if (e.target === panel) panel.hidden = true;
      });
      document.body.append(panel);
    }
    panel.replaceChildren();
    const body = el("div", undefined, "doc-modal-card"),
      head = el("div", undefined, "doc-modal-head");
    head.append(
      el("h3", (d.document_type || "Document") + " — " + (d.document_name || "Uploaded ID")),
    );
    const close = el("button", "Close");
    close.type = "button";
    close.addEventListener("click", () => (panel.hidden = true));
    head.append(close);
    body.append(head);
    const fileUrl = base + "?action=file&id=" + encodeURIComponent(d.document_id);
    if (/\.pdf$/i.test(d.document_name || "")) {
      const frame = document.createElement("iframe");
      frame.title = "Secure document preview";
      frame.src = fileUrl;
      frame.className = "doc-preview-frame";
      body.append(frame);
    } else {
      const image = document.createElement("img");
      image.alt = "Preview of " + (d.document_name || "uploaded document");
      image.src = fileUrl;
      image.className = "doc-preview-image";
      body.append(image);
    }
    body.append(
      el(
        "p",
        "Review the original document carefully. OCR text is never a substitute for the image.",
      ),
    );
    panel.append(body);
    panel.hidden = false;
    close.focus();
  }
  function fieldValue(text, patterns) {
    for (const pattern of patterns) {
      const match = text.match(pattern);
      if (match && match[1]) return match[1].trim().slice(0, 100);
    }
    return "";
  }
  function suggestions(text) {
    const lines = text
      .split(/\r?\n/)
      .map((x) => x.trim())
      .filter(Boolean);
    const find = (patterns) => fieldValue(text, patterns);
    let name = find([/(?:full\s*name|name)\s*[:\-]\s*([^\r\n]+)/i]);
    let given = find([/(?:first|given)\s*name\s*[:\-]\s*([^\r\n]+)/i]);
    let family = find([/(?:surname|last|family)\s*name\s*[:\-]\s*([^\r\n]+)/i]);
    if (name && !given && !family) {
      const parts = name.split(/\s+/);
      if (parts.length >= 2) {
        given = parts.slice(0, -1).join(" ");
        family = parts.at(-1);
      }
    }
    const birth = find([
      /(?:date\s*of\s*birth|birth\s*date|dob)\s*[:\-]\s*(\d{4}[-/]\d{1,2}[-/]\d{1,2})/i,
      /(?:date\s*of\s*birth|birth\s*date|dob)\s*[:\-]\s*(\d{1,2}[-/]\d{1,2}[-/]\d{4})/i,
    ]);
    const license = find([
      /(?:license|licence)\s*(?:no\.?|number|#)\s*[:\-]\s*([A-Z0-9\- ]{5,30})/i,
    ]);
    return {
      first_name: given,
      last_name: family,
      date_of_birth: birth,
      driver_license_no: license,
      license_expiry: find([
        /(?:license\s*)?(?:expiry|expiration|expiry\s*date)\s*[:\-]\s*(\d{4}[-/]\d{1,2}[-/]\d{1,2})/i,
      ]),
    };
  }
  function normalizeDate(raw) {
    if (!raw) return "";
    const s = raw.replace(/\//g, "-");
    if (/^\d{4}-\d{1,2}-\d{1,2}$/.test(s)) {
      const [y, m, d] = s.split("-");
      return y + "-" + m.padStart(2, "0") + "-" + d.padStart(2, "0");
    }
    return "";
  }
  async function readOCR(id, button) {
    if (busy) return;
    busy = true;
    button.disabled = true;
    try {
      ocrController = new AbortController();
      const signal = ocrController.signal;
      feedback("Preparing document text reader…");
      const cancel = el("button", "Cancel text reading");
      cancel.id = "doc-ocr-cancel";
      cancel.type = "button";
      cancel.addEventListener("click", () => ocrController?.abort());
      fb.after(cancel);
      const payload = new FormData();
      payload.set("action", "ocr");
      payload.set("document_id", id);
      payload.set("csrf_token", token);
      payload.set("engine", "browser");
      const prepared = await api(base + "?action=ocr", {
        method: "POST",
        readOnly: true,
        body: payload,
        signal,
      });
      if (prepared.engine !== "browser" || prepared.document_id !== Number(id))
        throw Error("Could not prepare this document for text reading.");
      const blob = await window.DriveEaseOCR.readDocument(
        base + "?action=file&id=" + encodeURIComponent(id),
        { signal },
      );
      const result = await window.DriveEaseOCR.recognize(blob, { signal, onProgress: feedback });
      let panel = $("doc-ocr-result");
      if (!panel) {
        panel = el("section", undefined, "doc-review-card");
        panel.id = "doc-ocr-result";
        list.before(panel);
      }
      panel.replaceChildren();
      panel.append(
        el("h4", "OCR suggestions — document #" + id),
        el("p", result.message || "Verify all details against the original document."),
      );
      const raw = document.createElement("textarea");
      raw.readOnly = true;
      raw.rows = 5;
      raw.value = result.text || "";
      raw.setAttribute("aria-label", "OCR detected text");
      panel.append(raw);
      if (!admin && result.text) {
        const info = el(
          "p",
          "These are unverified suggestions. Edit them and confirm explicitly before applying to your profile. Unrecognized fields remain blank.",
        );
        panel.append(info);
        const fields = suggestions(result.text);
        const review = el("form", undefined, "doc-ocr-fields");
        review.id = "doc-ocr-confirm";
        for (const [key, title] of Object.entries({
          first_name: "First name",
          last_name: "Last name",
          date_of_birth: "Date of birth (YYYY-MM-DD)",
          driver_license_no: "Driver license number",
          license_expiry: "License expiry (YYYY-MM-DD)",
        })) {
          const label = el("label", title);
          const inp = document.createElement("input");
          inp.name = key;
          inp.type = "text";
          inp.autocomplete = "off";
          inp.value = ["date_of_birth", "license_expiry"].includes(key)
            ? normalizeDate(fields[key])
            : fields[key];
          inp.placeholder = "Leave blank to keep current value";
          label.append(inp);
          review.append(label);
        }
        const acknowledgement = el("label", undefined, "doc-ocr-ack");
        const check = document.createElement("input");
        check.type = "checkbox";
        check.required = true;
        acknowledgement.append(
          check,
          document.createTextNode(
            " I compared these fields with my actual ID and confirm they are correct.",
          ),
        );
        review.append(acknowledgement);
        const submit = el("button", "Confirm and update my profile");
        submit.type = "submit";
        review.append(submit);
        review.addEventListener("submit", async (e) => {
          e.preventDefault();
          submit.disabled = true;
          try {
            const response = await api("/DriveEase/backend/api/profile.php");
            const saved = response.profile || {};
            const body = { ...saved, csrf_token: response.csrf_token };
            for (const [k, value] of new FormData(review)) {
              if (k in fields && String(value).trim()) body[k] = String(value).trim();
            }
            if (!body.first_name || !body.last_name)
              throw Error("Your name is incomplete. Please edit your profile manually.");
            delete body.new_password;
            delete body.confirm_password;
            const updated = await api("/DriveEase/backend/api/profile.php", {
              method: "POST",
              headers: { "Content-Type": "application/json" },
              body: JSON.stringify(body),
            });
            feedback(updated.message || "Profile updated.");
            panel.append(el("p", "Profile saved. Document approval status remains unchanged."));
            review.remove();
          } catch (err) {
            feedback(err.message);
          } finally {
            submit.disabled = false;
          }
        });
        panel.append(review);
      }
      feedback(
        result.text
          ? "OCR complete. Review the suggestions; no profile or approval status has changed."
          : "No readable text found. Try a clearer image or enter your details manually.",
      );
      panel.scrollIntoView({ behavior: "smooth", block: "nearest" });
    } catch (e) {
      feedback(e.name === "AbortError" ? "Text reading cancelled." : e.message);
    } finally {
      $("doc-ocr-cancel")?.remove();
      ocrController = null;
      busy = false;
      button.disabled = false;
    }
  }
  async function review(id, status, button, fingerprint) {
    if (busy) return;
    let reason = "";
    if (status === "Rejected") {
      reason = prompt("Reason for rejection (at least 5 characters)") || "";
      if (reason.trim().length < 5) return;
    }
    if (!confirm(status + " document #" + id + "?")) return;
    busy = true;
    button.disabled = true;
    try {
      const body = new FormData();
      body.set("action", "review");
      body.set("review_fingerprint", fingerprint);
      body.set("reason", reason);
      body.set("document_id", id);
      body.set("status", status);
      body.set("csrf_token", token);
      const result = await api(base, { method: "POST", body });
      await load("administrator");
      document.querySelectorAll(".doc-notification-actions").forEach((actions) => actions.remove());
      feedback(result.message);
    } catch (e) {
      feedback(e.message);
    } finally {
      busy = false;
      button.disabled = false;
    }
  }
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (busy) return;
    busy = true;
    const btn = form.querySelector("button[type=submit]");
    btn.disabled = true;
    try {
      const body = new FormData(form);
      body.set("action", "upload");
      body.set("csrf_token", token);
      const result = await api(base, { method: "POST", body });
      form.reset();
      await load("customer");
      feedback(result.message);
    } catch (e) {
      feedback(e.message);
    } finally {
      busy = false;
      btn.disabled = false;
    }
  });
  async function openDocument(id) {
    const data = await api(base);
    const item = (data.items || []).find((document) => Number(document.document_id) === Number(id));
    if (!item) throw Error("The document linked to this notification is no longer available.");
    showPreview(item);
    if (admin && item.status === "Pending") {
      const panel = $("doc-preview");
      const actions = el("div", undefined, "doc-notification-actions");
      actions.append(el("p", "Review this document and choose an action."));
      for (const [status, label] of [
        ["Approved", "Approve document"],
        ["Rejected", "Reject document"],
      ]) {
        const button = el("button", label);
        button.type = "button";
        button.addEventListener("click", () =>
          review(item.document_id, status, button, item.review_fingerprint),
        );
        actions.append(button);
      }
      panel.querySelector(".doc-modal-card").append(actions);
    }
  }
  window.DriveEaseDocs = {
    load: async (role) => {
      await load(role);
      const id = new URLSearchParams(location.search).get("document_id");
      if (id) {
        await openDocument(id);
        const linked = new URL(location.href);
        linked.searchParams.delete("document_id");
        linked.searchParams.delete("module");
        history.replaceState(null, "", linked.pathname + (linked.search || "") + linked.hash);
      }
    },
    openDocument,
    cancelOCR: () => ocrController?.abort(),
  };
})();
