<?php

/** Append-only, metadata-only audit event writer. Call within the business transaction when possible. */

declare(strict_types=1);
function driveease_audit(
  PDO $pdo,
  int $actor,
  string $action,
  string $entityType,
  int $entityId,
  string $description,
): void {
  if ($actor < 1 || $entityId < 1) {
    throw new InvalidArgumentException("Invalid audit actor or record");
  }
  $q = $pdo->prepare(
    "INSERT INTO audit_events (actor_user_id,action,entity_type,entity_id,description) VALUES (?,?,?,?,?)",
  );
  $q->execute([
    $actor,
    substr($action, 0, 80),
    substr($entityType, 0, 50),
    $entityId,
    substr($description, 0, 255),
  ]);
}
