const fs = require("node:fs");
const vm = require("node:vm");
const assert = require("node:assert/strict");
let respond;
const context = {
  window: { fetch: (...args) => respond(...args) },
  AbortController,
  setTimeout,
  clearTimeout,
};
vm.runInNewContext(fs.readFileSync("frontend/js/http.js", "utf8"), context);
const request = context.window.DriveEaseHttp.fetch;
let checks = 0;
async function check(name, work) {
  await work();
  ++checks;
  console.log("PASS: " + name);
}
(async () => {
  await check("Successful JSON", async () => {
    respond = async () => new Response('{"ok":true}');
    assert.equal((await (await request("/api")).json()).ok, true);
  });
  await check("Preserve validation feedback", async () => {
    respond = async () => new Response('{"message":"Pickup date is required"}', { status: 422 });
    assert.equal((await (await request("/api")).json()).message, "Pickup date is required");
  });
  await check("Hide server diagnostics and attach reference", async () => {
    respond = async () =>
      new Response('{"message":"SQL password secret"}', {
        status: 500,
        headers: { "X-Request-ID": "0123456789abcdef" },
      });
    const d = await (await request("/api")).json();
    assert(!d.message.includes("secret"));
    assert(d.message.includes("0123456789abcdef"));
  });
  await check("Session expiry feedback", async () => {
    respond = async () => new Response("{}", { status: 401 });
    assert.match((await (await request("/api")).json()).message, /session has expired/);
  });
  await check("HTML gateway failure", async () => {
    respond = async () => new Response("<h1>Bad gateway</h1>", { status: 502 });
    await assert.rejects(
      request("/api"),
      (e) => e.code === "invalid_response" && !e.message.includes("<h1>"),
    );
  });
  await check("Malformed successful response", async () => {
    respond = async () => new Response("null");
    await assert.rejects(request("/api"), (e) => e.code === "invalid_response");
  });
  await check("Network failure and save uncertainty", async () => {
    let calls = 0;
    respond = async () => {
      calls++;
      throw new TypeError("Failed to fetch");
    };
    await assert.rejects(
      request("/api", { method: "POST" }),
      (e) => e.code === "network" && e.message.includes("may already have been saved"),
    );
    assert.equal(calls, 1);
  });
  await check("Timeout includes response body", async () => {
    respond = async (_url, options) => ({
      text: () =>
        new Promise((_resolve, reject) =>
          options.signal.addEventListener("abort", () => reject(new Error("abort"))),
        ),
    });
    await assert.rejects(request("/api", { timeoutMs: 10 }), (e) => e.code === "timeout");
  });
  await check("Caller cancellation", async () => {
    respond = async (_url, options) => {
      if (options.signal.aborted) throw new Error("abort");
    };
    const c = new AbortController();
    c.abort();
    await assert.rejects(request("/api", { signal: c.signal }), (e) => e.code === "cancelled");
  });
  await check("Empty 204 response", async () => {
    respond = async () => new Response(null, { status: 204 });
    assert.deepEqual(JSON.stringify(await (await request("/api")).json()), "{}");
  });
  await check("Optional OCR gives a safe actionable message", async () => {
    respond = async () =>
      new Response('{"code":"ocr_unavailable","message":"private executable path"}', {
        status: 503,
      });
    const d = await (await request("/api", { method: "POST", readOnly: true })).json();
    assert.match(d.message, /review it manually/);
    assert(!d.message.includes("saved"));
    assert(!d.message.includes("private"));
  });
  await check("Read-only POST network failure has no save uncertainty", async () => {
    respond = async () => {
      throw new TypeError("Failed to fetch");
    };
    await assert.rejects(
      request("/api", { method: "POST", readOnly: true }),
      (e) => e.code === "network" && !e.message.includes("saved"),
    );
  });
  console.log(`PASS: ${checks} HTTP error assertions`);
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
