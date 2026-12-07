import { readdir, readFile } from "node:fs/promises";
import assert from "node:assert/strict";
const root = "deployment/frontend-dist";
async function walk(dir) {
  let all = [];
  for (const e of await readdir(dir, { withFileTypes: true })) {
    const p = dir + "/" + e.name;
    all.push(p);
    if (e.isDirectory()) all.push(...(await walk(p)));
  }
  return all;
}
const files = await walk(root);
assert(
  !files.some(
    (p) =>
      /\.(php|sql|debackup|key)$/.test(p) ||
      /\/(backend|database|storage|tests)\//.test(p) ||
      (/\/uploads\//.test(p) && !p.includes("/assets/uploads/vehicles")),
  ),
  "Private/backend files must not be published",
);
const config = JSON.parse(await readFile(root + "/vercel.json", "utf8"));
assert.equal(config.rewrites.length, 2);
assert(config.rewrites.every((r) => r.destination.startsWith("https://")));
assert(files.includes(root + "/DriveEase/frontend/workspace.html"));
for (const page of ["login", "register", "vehicles", "workspace"]) {
  const html = await readFile(root + "/DriveEase/frontend/" + page + ".html", "utf8");
  for (const match of html.matchAll(
    /(?:src|href)="(\/DriveEase\/frontend\/[^"?#]+)(?:[?#][^"]*)?"/g,
  )) {
    if (!match[1].includes("/uploads/"))
      assert(files.includes(root + match[1]), "Missing packaged asset " + match[1]);
  }
}
console.log(
  "PASS: frontend artifact excludes private/backend files and contains referenced page assets",
);
