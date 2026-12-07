<?php

/** DriveEase administrator settings: JSON API, no rendered UI. */

declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function settingsReply(int $code, array $data): void
{
  http_response_code($code);

  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);

  exit();
}

if (!isLoggedIn()) {
  settingsReply(401, ["message" => "Sign in required"]);
}

if (strcasecmp(currentUserRole(), "Administrator") !== 0) {
  settingsReply(403, ["message" => "Administrator access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");

  settingsReply(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/audit-events.php";

require_once __DIR__ . "/../includes/rental-policy.php";

$defaults =
  [
    "company_name" => "DriveEase",

    "currency" => "PHP",

    "payment_mode" => "Counter Payment",

    "reservation_status" => "Pending",
  ] + de_policy_defaults();

try {
  if ($method === "GET") {
    if (empty($_SESSION["settings_csrf"])) {
      $_SESSION["settings_csrf"] = bin2hex(random_bytes(32));
    }

    $stmt = $pdo->prepare(
      "SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN (" .
        implode(",", array_fill(0, count($defaults), "?")) .
        ")",
    );

    $stmt->execute(array_keys($defaults));

    $settings = $defaults;

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $settings[$row["setting_key"]] = $row["setting_value"];
    }

    settingsReply(200, ["settings" => $settings, "csrf_token" => $_SESSION["settings_csrf"]]);
  }

  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $expected = de_public_origin();

  if ($origin !== "" && $origin !== $expected) {
    settingsReply(403, ["message" => "Invalid origin"]);
  }

  $body = json_decode(file_get_contents("php://input"), true);

  if (!is_array($body) || !isset($body["settings"]) || !is_array($body["settings"])) {
    settingsReply(400, ["message" => "Invalid JSON settings request"]);
  }

  if (
    empty($_SESSION["settings_csrf"]) ||
    !hash_equals($_SESSION["settings_csrf"], (string) ($body["csrf_token"] ?? ""))
  ) {
    settingsReply(403, ["message" => "Invalid form token"]);
  }

  $posted = $body["settings"];

  foreach (array_keys($posted) as $key) {
    if (!array_key_exists($key, $defaults)) {
      settingsReply(422, ["message" => "Unknown setting"]);
    }
  }

  $company = trim((string) ($posted["company_name"] ?? ""));

  $currency = (string) ($posted["currency"] ?? "");

  $paymentMode = (string) ($posted["payment_mode"] ?? "");

  $reservationStatus = (string) ($posted["reservation_status"] ?? "");

  if ($company === "" || strlen($company) > 120 || preg_match('/[\x00-\x1F\x7F]/', $company)) {
    settingsReply(422, ["message" => "Enter a company name up to 120 characters"]);
  }

  if (
    $currency !== "PHP" ||
    $paymentMode !== "Counter Payment" ||
    !in_array($reservationStatus, ["Pending", "Confirmed"], true)
  ) {
    settingsReply(422, ["message" => "Unsupported settings selection"]);
  }

  $settings = [
    "company_name" => $company,
    "currency" => $currency,
    "payment_mode" => $paymentMode,
    "reservation_status" => $reservationStatus,
  ];

  foreach (de_policy_defaults() as $key => $fallback) {
    $value = trim((string) ($posted[$key] ?? $fallback));
    if ($value === "" || strlen($value) > 2000) {
      settingsReply(422, [
        "message" => "Complete the rental terms (maximum 2000 characters per field)",
      ]);
    }
    if ($key === "security_deposit") {
      try {
        $cents = de_cents($value);
      } catch (InvalidArgumentException $e) {
        settingsReply(422, ["message" => "Enter a valid deposit amount"]);
      }
      if ($cents > 100000000) {
        settingsReply(422, ["message" => "Deposit exceeds the limit"]);
      }
      $value = de_decimal($cents);
    }
    $settings[$key] = $value;
  }

  $pdo->beginTransaction();

  $stmt = $pdo->prepare(
    "INSERT INTO system_settings (setting_key, setting_value, updated_by, updated_at) VALUES (?,?,?,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by), updated_at=CURRENT_TIMESTAMP",
  );

  foreach ($settings as $key => $value) {
    $stmt->execute([$key, $value, (int) $_SESSION["user_id"]]);
  }

  driveease_audit(
    $pdo,
    (int) $_SESSION["user_id"],
    "settings.updated",
    "settings",
    (int) $pdo
      ->query("SELECT setting_id FROM system_settings WHERE setting_key='company_name'")
      ->fetchColumn(),
    "Administrator updated business settings and rental terms",
  );

  $pdo->commit();

  settingsReply(200, ["ok" => true, "message" => "Settings saved", "settings" => $settings]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }

  error_log("DriveEase settings API: " . $e->getMessage());

  settingsReply(500, [
    "message" =>
      "Settings could not be loaded or saved. Verify the system_settings table in your local database.",
  ]);
}
