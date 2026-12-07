<?php

/** Account-level document verification and server-enforced rental eligibility. */
function de_eligibility(PDO $pdo, int $customerId): array
{
  $s = $pdo->prepare(
    "SELECT c.*,u.status AS user_status FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=?",
  );
  $s->execute([$customerId]);
  $c = $s->fetch(PDO::FETCH_ASSOC);
  if (!$c || $c["status"] !== "Active" || $c["user_status"] !== "Active") {
    return [false, "Your account must be active before renting."];
  }
  foreach (
    ["address", "date_of_birth", "driver_license_no", "license_expiry", "emergency_contact"]
    as $key
  ) {
    if (empty($c[$key])) {
      return [false, "Complete your account information and required documents before renting."];
    }
  }
  if (strtotime($c["license_expiry"]) < strtotime("today")) {
    return [false, "Your driver license has expired. Update your account information."];
  }
  // An approved driver's license is mandatory for renting a car. Government IDs
  // are accepted as supplementary identity documents, not a substitute to drive.
  $s = $pdo->prepare(
    "SELECT status FROM documents WHERE customer_id=? AND document_type='Driver License' ORDER BY created_at DESC,document_id DESC LIMIT 1",
  );
  $s->execute([$customerId]);
  $licenseStatus = $s->fetchColumn();
  if ($licenseStatus !== "Approved") {
    return [
      false,
      $licenseStatus
        ? "Your latest Driver License must be approved before renting."
        : "Upload your Driver License and wait for admin approval before renting.",
    ];
  }
  return [true, ""];
}

/** A customer may browse after submitting one identity document, even while pending. */
function de_browse_eligibility(PDO $pdo, int $customerId): array
{
  if ($customerId <= 0) {
    return [false, "Customer account not found."];
  }
  $s = $pdo->prepare(
    "SELECT COUNT(*) FROM documents WHERE customer_id=? AND document_type IN ('Driver License','Valid ID') AND status IN ('Pending','Approved')",
  );
  $s->execute([$customerId]);
  return (int) $s->fetchColumn() > 0
    ? [true, ""]
    : [
      false,
      "Upload at least one Driver License or Valid ID to browse vehicles. Approval is required before renting.",
    ];
}

function de_existing_reservation(PDO $pdo, int $customerId, int $except = 0): bool
{
  $s = $pdo->prepare(
    "SELECT COUNT(*) FROM reservations WHERE customer_id=? AND reservation_id<>? AND status IN ('Pending','Confirmed','For Release','Active','Returned') AND NOT (status='Pending' AND expires_at IS NOT NULL AND expires_at <= CURRENT_TIMESTAMP)",
  );
  $s->execute([$customerId, $except]);
  return (int) $s->fetchColumn() > 0;
}
function de_notify(
  PDO $pdo,
  int $userId,
  string $title,
  string $message,
  string $type = "Reservation",
  int $referenceId = 0,
  ?string $eventKey = null,
): void {
  $cols = $pdo->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_COLUMN);
  $data = ["user_id" => $userId, "title" => $title, "message" => $message];
  if (in_array("event_key", $cols, true)) {
    $data["event_key"] = $eventKey;
  }
  foreach (["type", "notification_type"] as $k) {
    if (in_array($k, $cols, true)) {
      $data[$k] = $type;
    }
  }
  if (in_array("reference_id", $cols, true)) {
    $data["reference_id"] = $referenceId ?: null;
  }
  $s = $pdo->prepare(
    "INSERT INTO notifications (" .
      implode(",", array_keys($data)) .
      ") VALUES (" .
      implode(",", array_fill(0, count($data), "?")) .
      ") ON DUPLICATE KEY UPDATE notification_id=notification_id",
  );
  $s->execute(array_values($data));
}
function de_notify_admins(
  PDO $pdo,
  string $title,
  string $message,
  int $reservationId,
  ?string $eventKey = null,
): void {
  $s = $pdo->query(
    "SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name IN ('Administrator','Staff') AND u.status='Active'",
  );
  foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) {
    de_notify($pdo, (int) $id, $title, $message, "Reservation", $reservationId, $eventKey);
  }
}

/** Notify active administrators of new identity documents. */
function de_notify_admin_documents(PDO $pdo, string $title, string $message, int $documentId): void
{
  $s = $pdo->query(
    "SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name IN ('Administrator','Staff') AND u.status='Active'",
  );
  foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) {
    de_notify($pdo, (int) $id, $title, $message, "Document", $documentId);
  }
}
