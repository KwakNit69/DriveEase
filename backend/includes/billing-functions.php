<?php
require_once __DIR__ . "/money.php";
/** Exact centavo arithmetic. JSON values remain decimal strings for precision. */
function driveease_billing_summary(PDO $pdo, int $reservationId): array
{
  $q = $pdo->prepare("SELECT total_amount,status FROM reservations WHERE reservation_id=?");
  $q->execute([$reservationId]);
  $reservation = $q->fetch();
  $base = $reservation["total_amount"] ?? false;
  if ($base === false) {
    throw new DomainException("Reservation not found");
  }
  $sum = static function (string $sql) use ($pdo, $reservationId): int {
    $q = $pdo->prepare($sql);
    $q->execute([$reservationId]);
    return de_cents((string) $q->fetchColumn());
  };
  $base = de_cents($base);
  $original = $base;
  $q = $pdo->prepare(
    "SELECT rental_charge FROM rental_terminal_settlements WHERE reservation_id=?",
  );
  $q->execute([$reservationId]);
  $final = $q->fetchColumn();
  $terminal = in_array($reservation["status"], ["Cancelled", "Rejected", "No Show"], true);
  $review = $terminal && $final === false;
  if ($final !== false) {
    $base = de_cents($final);
  }
  $gross = $sum(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=? AND status='Paid'",
  );
  $refund = $sum(
    "SELECT COALESCE(SUM(f.amount),0) FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE p.reservation_id=? AND p.status='Paid' AND f.status='Completed'",
  );
  $charges = $sum(
    "SELECT COALESCE(SUM(total_charge),0) FROM rental_return_assessments WHERE reservation_id=? AND status='Approved'",
  );
  $pending = $sum(
    "SELECT COALESCE(SUM(f.amount),0) FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE p.reservation_id=? AND f.status='Pending'",
  );
  $applied = $sum(
    "SELECT COALESCE(SUM(amount),0) FROM security_deposit_entries WHERE reservation_id=? AND entry_type='Applied'",
  );
  $total = $base + $charges;
  $net = $gross - $refund;
  $settled = $net + $applied;
  $result = [
    "original_rental_amount" => $original,
    "base_amount" => $base,
    "approved_charges" => $charges,
    "total_due" => $total,
    "gross_paid" => $gross,
    "completed_refunds" => $refund,
    "net_paid" => $net,
    "deposit_applied" => $applied,
    "total_settled" => $settled,
    "balance" => max(0, $total - $settled),
    "credit" => max(0, $settled - $total),
  ];
  $state =
    $pending > 0
      ? "Refund Pending"
      : ($gross > 0 && $settled === 0 && $refund > 0
        ? "Refunded"
        : ($settled <= 0
          ? "Unpaid"
          : ($settled < $total
            ? "Partially Paid"
            : "Paid")));
  return array_map("de_decimal", $result) + [
    "payment_status" => $review ? "Settlement Review" : $state,
    "settlement_review_required" => $review,
  ];
}
