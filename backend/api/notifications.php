<?php

/** DriveEase notifications: per-user JSON API only. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function notifyReply(int $status, array $data): void
{
  http_response_code($status);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  notifyReply(401, ["message" => "Sign in required"]);
}
$userId = (int) ($_SESSION["user_id"] ?? 0);
if ($userId <= 0) {
  notifyReply(401, ["message" => "Sign in required"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");
  notifyReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
try {
  if ($method === "GET") {
    if (empty($_SESSION["notifications_csrf"])) {
      $_SESSION["notifications_csrf"] = bin2hex(random_bytes(32));
    }
    $columns = $pdo->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_COLUMN);
    $typeColumn = in_array("notification_type", $columns, true)
      ? "notification_type"
      : (in_array("type", $columns, true)
        ? "type"
        : null);
    $typeSql = $typeColumn ? "$typeColumn AS notification_type" : "'General' AS notification_type";
    $stmt = $pdo->prepare(
      "SELECT notification_id,title,message,is_read,created_at,reference_id,$typeSql FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100",
    );
    $stmt->execute([$userId]);
    notifyReply(200, [
      "items" => $stmt->fetchAll(PDO::FETCH_ASSOC),
      "csrf_token" => $_SESSION["notifications_csrf"],
    ]);
  }
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $expected = de_public_origin();
  if ($origin !== "" && $origin !== $expected) {
    notifyReply(403, ["message" => "Invalid origin"]);
  }
  $body = json_decode(file_get_contents("php://input"), true);
  if (!is_array($body)) {
    notifyReply(400, ["message" => "Expected JSON"]);
  }
  if (
    empty($_SESSION["notifications_csrf"]) ||
    !hash_equals($_SESSION["notifications_csrf"], (string) ($body["csrf_token"] ?? ""))
  ) {
    notifyReply(403, ["message" => "Invalid form token"]);
  }
  $action = (string) ($body["action"] ?? "");
  $columns = $pdo->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_COLUMN);
  $readAt = in_array("read_at", $columns, true) ? ",read_at=CURRENT_TIMESTAMP" : "";
  if ($action === "read_all") {
    $stmt = $pdo->prepare(
      "UPDATE notifications SET is_read=1$readAt WHERE user_id=? AND is_read=0",
    );
    $stmt->execute([$userId]);
  } elseif ($action === "read" || $action === "delete") {
    $id = filter_var($body["notification_id"] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id <= 0) {
      notifyReply(422, ["message" => "Valid notification ID required"]);
    }
    $sql =
      $action === "delete"
        ? "DELETE FROM notifications WHERE notification_id=? AND user_id=?"
        : "UPDATE notifications SET is_read=1$readAt WHERE notification_id=? AND user_id=?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id, $userId]);
    if ($stmt->rowCount() === 0 && $action === "delete") {
      notifyReply(404, ["message" => "Notification not found"]);
    }
  } else {
    notifyReply(422, ["message" => "Invalid action"]);
  }
  notifyReply(200, ["ok" => true, "message" => "Notifications updated"]);
} catch (Throwable $e) {
  error_log("DriveEase notifications API: " . $e->getMessage());
  notifyReply(500, ["message" => "Unable to process notifications"]);
}
