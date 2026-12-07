/* Shared transport for DriveEase JSON APIs. Mutations are never retried automatically. */
(() => {
  "use strict";
  const nativeFetch = window.fetch.bind(window);
  class ApiError extends Error {
    constructor(message, code, status = 0) {
      super(message);
      this.name = "ApiError";
      this.code = code;
      this.status = status;
    }
  }
  function failure(status) {
    if (status === 401) return "Your session has expired. Please sign in again.";
    if (status === 403)
      return "This action is not allowed, or the form has expired. Refresh the page and try again.";
    if (status === 404) return "This record is no longer available. Refresh the list.";
    if (status === 409) return "This record has changed. Refresh it before trying again.";
    if (status === 413) return "The file is too large. Choose a smaller file.";
    if (status === 429) return "Too many requests. Please wait a few minutes before trying again.";
    if (status >= 500) return "The service is temporarily unavailable. Please try again shortly.";
    return "The request could not be completed. Check your entries and try again.";
  }
  async function request(url, options = {}) {
    const controller = new AbortController();
    const { timeoutMs = 20000, signal, readOnly = false, ...init } = options;
    const mutation =
      !readOnly && !["GET", "HEAD"].includes(String(init.method || "GET").toUpperCase());
    let timedOut = false;
    const cancel = () => controller.abort();
    if (signal?.aborted) cancel();
    signal?.addEventListener("abort", cancel, { once: true });
    const timer = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, timeoutMs);
    const uncertain = mutation
      ? " Check the record before submitting again; it may already have been saved."
      : "";
    try {
      const response = await nativeFetch(url, {
        credentials: "same-origin",
        ...init,
        signal: controller.signal,
      });
      const raw = await response.text();
      let data;
      try {
        data = raw === "" && response.status === 204 ? {} : JSON.parse(raw);
      } catch {
        throw new ApiError(
          response.ok
            ? "The server returned an unexpected response. Refresh the page and try again." +
                uncertain
            : failure(response.status) + uncertain,
          "invalid_response",
          response.status,
        );
      }
      if (!data || typeof data !== "object" || Array.isArray(data))
        throw new ApiError(
          "The server returned an unexpected response." + uncertain,
          "invalid_response",
          response.status,
        );
      if (!response.ok) {
        // Validation/business errors are public API messages. Never expose server diagnostics.
        const publicMessage =
          response.status < 500 && typeof data.message === "string" && data.message.trim();
        data.message =
          data.code === "ocr_unavailable"
            ? "Text recognition is unavailable on this machine. You can still preview the document and review it manually."
            : response.status === 401
              ? failure(401)
              : publicMessage || failure(response.status);
        if (response.status >= 500 && mutation) data.message += uncertain;
        const reference = response.headers.get("X-Request-ID");
        if (response.status >= 500 && reference && /^[a-f0-9]{16}$/.test(reference))
          data.message += " Reference: " + reference + ".";
      }
      response.json = async () => data;
      return response;
    } catch (error) {
      if (error instanceof ApiError) throw error;
      if (timedOut)
        throw new ApiError(
          "The request took too long." + (mutation ? uncertain : " Please try again."),
          "timeout",
        );
      if (signal?.aborted)
        throw new ApiError("The request was cancelled." + uncertain, "cancelled");
      throw new ApiError(
        "Unable to connect. Check your connection and try again." + uncertain,
        "network",
      );
    } finally {
      clearTimeout(timer);
      signal?.removeEventListener("abort", cancel);
    }
  }
  window.DriveEaseHttp = { fetch: request, ApiError };
})();
