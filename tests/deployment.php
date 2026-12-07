<?php
require_once __DIR__ . "/../backend/includes/deployment.php";
require_once __DIR__ . "/../backend/includes/storage.php";
$count = 0;
function checkDeployment(bool $ok, string $message): void
{
  global $count;
  if (!$ok) {
    throw new RuntimeException($message);
  }
  $count++;
  echo "PASS: " . $message . PHP_EOL;
}
$old = getenv("DRIVEEASE_PUBLIC_ORIGIN");
$oldVehicle = getenv("DRIVEEASE_VEHICLE_STORAGE_ROOT");
try {
  putenv("DRIVEEASE_PUBLIC_ORIGIN");
  $_SERVER["HTTP_HOST"] = "localhost:8093";
  $_SERVER["HTTPS"] = "off";
  checkDeployment(
    de_public_origin() === "http://localhost:8093" && !de_secure_cookie(),
    "Local installation retains its origin and HTTP cookie behavior",
  );
  putenv("DRIVEEASE_PUBLIC_ORIGIN=https://rental.example.com");
  $_SERVER["HTTP_X_FORWARDED_HOST"] = "evil.example";
  $_SERVER["HTTP_X_FORWARDED_PROTO"] = "http";
  checkDeployment(
    de_public_origin() === "https://rental.example.com" && de_secure_cookie(),
    "HTTPS proxy origin produces secure cookies without trusting forwarded headers",
  );
  foreach (
    [
      "https://owner:secret@example.com",
      "https://example.com/path",
      "https://example.com?secret=1",
      "javascript:alert(1)",
    ]
    as $invalid
  ) {
    putenv("DRIVEEASE_PUBLIC_ORIGIN=" . $invalid);
    $rejected = false;
    try {
      de_public_origin();
    } catch (RuntimeException) {
      $rejected = true;
    }
    checkDeployment($rejected, "Reject malformed public origin");
  }
  putenv("DRIVEEASE_VEHICLE_STORAGE_ROOT=/data/vehicles");
  checkDeployment(
    de_vehicle_storage_root() === "/data/vehicles",
    "Vehicle uploads can live entirely outside frontend source",
  );
} finally {
  putenv($old === false ? "DRIVEEASE_PUBLIC_ORIGIN" : "DRIVEEASE_PUBLIC_ORIGIN=" . $old);
  putenv(
    $oldVehicle === false
      ? "DRIVEEASE_VEHICLE_STORAGE_ROOT"
      : "DRIVEEASE_VEHICLE_STORAGE_ROOT=" . $oldVehicle,
  );
}
echo "PASS: $count deployment configuration assertions\n";
