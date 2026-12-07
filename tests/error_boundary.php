<?php
// Only run behind PHP's loopback test server; Apache denies the tests directory.
if (PHP_SAPI !== "cli-server") {
  http_response_code(404);
  exit();
}
$_SERVER["SCRIPT_NAME"] = "/DriveEase/backend/api/test-error.php";
require __DIR__ . "/../backend/includes/api-errors.php";
echo "Partial response containing private information";
if (($_GET["kind"] ?? "") === "fatal") {
  trigger_error("Private fatal diagnostics", E_USER_ERROR);
} else {
  throw new RuntimeException("Private exception diagnostics");
}
