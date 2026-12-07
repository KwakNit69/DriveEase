const fs = require("fs"),
  vm = require("vm"),
  assert = require("assert");
const source = fs.readFileSync("frontend/js/documents.js", "utf8");
const code = source.slice(
  source.indexOf("function fieldValue("),
  source.indexOf("async function readOCR("),
);
const ctx = { text: fs.readFileSync("tests/fixtures/ocr/sample-ocr-output.txt", "utf8") };
vm.runInNewContext(code + ";result=suggestions(text);", ctx);
assert.equal(ctx.result.first_name, "ALEX");
assert.equal(ctx.result.last_name, "SAMPLE");
assert.equal(ctx.result.date_of_birth, "1990-01-15");
assert.equal(ctx.result.driver_license_no, "TEST-ONLY-0001");
assert.equal(ctx.result.license_expiry, "2030-12-31");
console.log("PASS: actual OCR output parses name, birth date, license number and expiry correctly");
