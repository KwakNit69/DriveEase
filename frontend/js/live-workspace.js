/* DriveEase workspace enhancements: authenticated, best-effort polling. */
(() => {
  "use strict";
  const API = "/DriveEase/backend/api/notifications.php";
  const POLL_MS = 45000,
    OVERVIEW_MS = 90000;
  let lastUnread = -1,
    requestActive = false;
  const nav = document.getElementById("nav");
  const list = document.getElementById("notification-list");
  const findTab = () => nav?.querySelector('button[data-name="notifications"]');
  function renderBadge(count) {
    const tab = findTab();
    if (!tab) return;
    let badge = tab.querySelector(".unread-count");
    if (count <= 0) {
      badge?.remove();
      tab.setAttribute("aria-label", "Notifications, no unread messages");
      return;
    }
    if (!badge) {
      badge = document.createElement("span");
      badge.className = "unread-count";
      badge.setAttribute("aria-hidden", "true");
      tab.append(badge);
    }
    badge.textContent = count > 99 ? "99+" : String(count);
    tab.setAttribute("aria-label", `Notifications, ${count} unread`);
  }
  async function fetchCount() {
    if (document.hidden || requestActive || !findTab()) return;
    requestActive = true;
    try {
      const response = await window.DriveEaseHttp.fetch(API, {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
        cache: "no-store",
      });
      if (!response.ok) return;
      const data = await response.json();
      if (!Array.isArray(data.items)) return;
      const unread = data.items.reduce((n, item) => n + (Number(item.is_read) === 0 ? 1 : 0), 0);
      if (unread !== lastUnread) {
        lastUnread = unread;
        renderBadge(unread);
      }
    } catch (_error) {
      /* Silent polling failure: manual Notifications remains available. */
    } finally {
      requestActive = false;
    }
  }
  function refreshOverview() {
    if (document.hidden) return;
    const selected = nav?.querySelector('button[data-name="summary"].active');
    const refresh = document.getElementById("refresh");
    if (selected && refresh && !refresh.disabled) refresh.click();
  }
  let notificationTimer = 0,
    overviewTimer = 0;
  function start() {
    if (notificationTimer) return;
    notificationTimer = window.setInterval(fetchCount, POLL_MS);
    overviewTimer = window.setInterval(refreshOverview, OVERVIEW_MS);
    if (nav?.querySelector('button[data-name="notifications"].active')) fetchCount();
  }
  function stop() {
    window.clearInterval(notificationTimer);
    window.clearInterval(overviewTimer);
    notificationTimer = 0;
    overviewTimer = 0;
  }
  nav?.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-name]");
    if (!button) return;
    if (button.dataset.name === "notifications") fetchCount();
    else {
      lastUnread = 0;
      renderBadge(0);
    }
  });
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) stop();
    else start();
  });
  // After an explicit mark-as-read, update the badge without another full delay.
  list?.addEventListener("click", () => window.setTimeout(fetchCount, 1000));
  document
    .getElementById("notification-read-all")
    ?.addEventListener("click", () => window.setTimeout(fetchCount, 1000));
  const observer = nav
    ? new MutationObserver(() => {
        if (lastUnread >= 0) renderBadge(lastUnread);
      })
    : null;
  if (observer) observer.observe(nav, { childList: true });
  start();
})();
