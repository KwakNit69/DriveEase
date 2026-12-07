<?php
function de_identity_fingerprint(array $profile): string
{
  $fields = [];
  foreach (
    ["first_name", "last_name", "date_of_birth", "driver_license_no", "license_expiry"]
    as $key
  ) {
    $fields[] = trim((string) ($profile[$key] ?? ""));
  }
  return hash("sha256", json_encode($fields));
}
/** Called inside the identity update transaction, after locking the customer. */
function de_invalidate_identity(
  PDO $pdo,
  array $before,
  array $after,
  int $customerId,
  int $actor,
): bool {
  foreach (
    ["first_name", "last_name", "date_of_birth", "driver_license_no", "license_expiry"]
    as $key
  ) {
    if (trim((string) ($before[$key] ?? "")) === trim((string) ($after[$key] ?? ""))) {
      continue;
    }
    $pdo
      ->prepare(
        "UPDATE documents SET status='Pending',verified_by=NULL,verified_at=NULL,remarks='Identity details changed; review required' WHERE customer_id=? AND document_type IN ('Driver License','Valid ID') AND status='Approved'",
      )
      ->execute([$customerId]);
    require_once __DIR__ . "/audit-events.php";
    require_once __DIR__ . "/driveease-enhancements.php";
    driveease_audit(
      $pdo,
      $actor,
      "identity.review_required",
      "customer",
      $customerId,
      "Identity details changed; approved identity documents require review",
    );
    de_notify(
      $pdo,
      (int) $before["user_id"],
      "Identity review required",
      "Your identity information changed. Your identification must be reviewed again.",
      "Document",
    );
    de_notify_admin_documents(
      $pdo,
      "Identity review required",
      "Customer #" . $customerId . " changed identity information. Review the updated details.",
      0,
    );
    return true;
  }
  return false;
}
