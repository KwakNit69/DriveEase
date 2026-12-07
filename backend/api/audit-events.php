<?php

/** Administrator-only, read-only audit log. No raw ID files or sensitive profile data returned. */

declare(strict_types=1);
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function auditReply(int $code, array $data): never
{
  http_response_code($code);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  auditReply(401, ["message" => "Sign in required"]);
}
if (strtolower(trim(currentUserRole())) !== "administrator") {
  auditReply(403, ["message" => "Administrator access required"]);
}
if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "GET") {
  header("Allow: GET");
  auditReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
try {
  $entity = trim((string) ($_GET["entity_type"] ?? ""));
  $actions = [
    "customer",
    "document",
    "reservation",
    "payment",
    "refund",
    "vehicle",
    "maintenance",
    "user",
    "settings",
  ];
  if ($entity !== "" && !in_array($entity, $actions, true)) {
    auditReply(422, ["message" => "Unsupported record type"]);
  }
  $limit = filter_var($_GET["limit"] ?? 75, FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 1, "max_range" => 150],
  ]);
  if ($limit === false) {
    auditReply(422, ["message" => "Invalid page size"]);
  }
  $sql =
    "SELECT a.audit_id,a.actor_user_id,a.action,a.entity_type,a.entity_id,a.description,a.created_at, CONCAT(u.first_name,' ',u.last_name) AS actor_name FROM audit_events a LEFT JOIN users u ON u.user_id=a.actor_user_id";
  if ($entity !== "") {
    $sql .= " WHERE a.entity_type=?";
  }
  $sql .= " ORDER BY a.audit_id DESC LIMIT " . (int) $limit;
  $stmt = $pdo->prepare($sql);
  $stmt->execute($entity !== "" ? [$entity] : []);
  auditReply(200, ["items" => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
} catch (Throwable $e) {
  error_log("DriveEase audit feed: " . $e->getMessage());
  auditReply(500, [
    "message" => "Audit history unavailable. Confirm the audit migration is imported.",
  ]);
}
