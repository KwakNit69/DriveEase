(() => {
  "use strict";
  const $ = (id) => document.getElementById(id);
  const BASE = "/DriveEase/backend/api/";
  async function request(endpoint, options = {}) {
    const response = await window.DriveEaseHttp.fetch(BASE + endpoint, {
      credentials: "same-origin",
      ...options,
    });
    const data = await response.json().catch(() => ({ message: "Unexpected server response" }));
    if (!response.ok) throw new Error(data.message || "Request failed");
    return data;
  }
  function say(id, msg) {
    $(id).textContent = msg;
  }
  function selectOptions(node, items, valueKey, labelKey, placeholder) {
    node.replaceChildren();
    if (placeholder) {
      const option = document.createElement("option");
      option.value = "";
      option.textContent = placeholder;
      node.append(option);
    }
    for (const item of items) {
      const option = document.createElement("option");
      option.value = item[valueKey];
      option.textContent = item[labelKey];
      node.append(option);
    }
  }
  let users = [],
    accountToken = "",
    myUserId = 0,
    saving = false;
  async function openAccounts() {
    const data = await request("accounts.php");
    users = data.items || [];
    accountToken = data.csrf_token;
    myUserId = Number(data.self_user_id);
    selectOptions($("account-edit"), users, "user_id", "email", "New account");
    selectOptions($("account-role"), data.roles, "role_id", "role_name");
    $("accounts-panel").hidden = false;
    say("account-feedback", "");
    $("account-edit").value = "";
    fillAccount();
    renderAccounts();
  }
  function renderAccounts() {
    const target = $("account-list");
    target.replaceChildren();
    const table = document.createElement("table");
    const h = document.createElement("tr");
    for (const n of ["ID", "Name", "Email", "Role", "Status"]) {
      const th = document.createElement("th");
      th.textContent = n;
      h.append(th);
    }
    const head = document.createElement("thead");
    head.append(h);
    table.append(head);
    const body = document.createElement("tbody");
    for (const u of users) {
      const tr = document.createElement("tr");
      for (const k of ["user_id", "first_name", "email", "role_name", "status"]) {
        const td = document.createElement("td");
        td.textContent =
          k === "first_name" ? [u.first_name, u.last_name].join(" ") : String(u[k] ?? "");
        tr.append(td);
      }
      body.append(tr);
    }
    table.append(body);
    target.append(table);
  }
  function fillAccount() {
    const id = $("account-edit").value;
    const user = users.find((v) => String(v.user_id) === id);
    const form = $("account-form");
    form.reset();
    for (const key of [
      "user_id",
      "role_id",
      "first_name",
      "last_name",
      "email",
      "phone",
      "status",
      "employee_id",
      "position",
      "department",
    ]) {
      const control = form.elements.namedItem(key);
      if (control) control.value = user ? String(user[key] ?? "") : "";
    }
    if (!user) {
      form.elements.namedItem("status").value = "Active";
      form.elements.namedItem("user_id").value = "";
    }
    say(
      "account-feedback",
      user && Number(user.user_id) === myUserId ? "Your own account cannot be edited here." : "",
    );
  }
  $("account-edit").addEventListener("change", fillAccount);
  $("account-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (saving || !(form instanceof HTMLFormElement)) return;
    const btn = form.querySelector("button[type=submit]");
    saving = true;
    btn.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form));
      body.csrf_token = accountToken;
      const result = await request("accounts.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      await openAccounts();
      say("account-feedback", result.message);
    } catch (e) {
      say("account-feedback", e.message);
    } finally {
      saving = false;
      btn.disabled = false;
    }
  });
  let profileToken = "";
  let profileSaving = false;
  async function openProfile() {
    const result = await request("profile.php");
    profileToken = result.csrf_token;
    const form = $("profile-form");
    form.reset();
    for (const [k, v] of Object.entries(result.profile)) {
      const control = form.elements.namedItem(k);
      if (control) control.value = v ?? "";
    }
    $("profile-panel").hidden = false;
    say("profile-feedback", "");
  }
  $("profile-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (profileSaving) return;
    const form = event.currentTarget;
    const btn = form.querySelector("button[type=submit]");
    profileSaving = true;
    btn.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form));
      body.csrf_token = profileToken;
      const result = await request("profile.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      say("profile-feedback", result.message);
      if (form.elements.namedItem("current_password"))
        form.elements.namedItem("current_password").value = "";
      form.elements.namedItem("new_password").value = "";
      form.elements.namedItem("confirm_password").value = "";
    } catch (e) {
      say("profile-feedback", e.message);
    } finally {
      profileSaving = false;
      btn.disabled = false;
    }
  });
  window.DriveEaseAccountProfile = { openAccounts, openProfile };
})();
