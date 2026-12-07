<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $errors
 * @var mixed $payment
 * @var mixed $reservations
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Record Payment</h1>
      <p>Record a payment received at the DriveEase counter.</p>
    </div><a class="btn btn-secondary" href="payments.php">← Back</a>
  </div><?php if (
          $errors
        ): ?><div class="alert alert-error">
      <ul><?php foreach ($errors as $e): ?><li><?= admin_h(
                                                  $e,
                                                ) ?></li><?php endforeach; ?></ul>
    </div><?php endif; ?><div class="form-card">
    <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                        admin_csrf_token(),
                                                                      ) ?>">
      <div class="form-grid">
        <div class="form-group full"><label>Reservation *</label><select class="form-select" name="reservation_id" required>
            <option value="">Select reservation</option><?php foreach (
                                                          $reservations
                                                          as $r
                                                        ): ?><option value="<?= (int) $r["reservation_id"] ?>" data-balance="<?= admin_h(
                                                                        max(0, (float) $r["total_amount"] - (float) $r["paid_amount"]),
                                                                      ) ?>" <?= (int) $payment["reservation_id"] === (int) $r["reservation_id"]
                                                            ? "selected"
                                                            : "" ?>>#<?= (int) $r["reservation_id"] ?> — <?= admin_h($r["customer_name"]) ?> — <?= admin_h(
                                                                                        $r["vehicle_name"],
                                                                                      ) ?> — Total <?= admin_money($r["total_amount"]) ?> · Balance <?= admin_money(
                                                                  max(0, (float) $r["total_amount"] - (float) $r["paid_amount"]),
                                                                ) ?></option><?php endforeach; ?>
          </select></div>
        <div class="form-group full">
          <div class="info-banner" id="paymentBalance">Remaining balance: <strong>₱0.00</strong></div>
        </div>
        <div class="form-group"><label>Payment Method *</label><select class="form-select" name="payment_method">
            <option>Cash</option>
            <option>Card</option>
            <option>Other</option>
          </select></div>
        <div class="form-group"><label>Amount * <small class="muted">(cannot exceed remaining balance)</small></label><input class="form-input" type="number" step="0.01" min="0.01" name="amount" value="<?= admin_h(
                                                                                                                                                                                                            $payment["amount"],
                                                                                                                                                                                                          ) ?>" required></div>
        <div class="form-group"><label>Payment Date *</label><input class="form-input" type="datetime-local" name="payment_date" value="<?= admin_h(
                                                                                                                                          date("Y-m-d\TH:i", strtotime($payment["payment_date"])),
                                                                                                                                        ) ?>" required></div>
        <div class="form-group"><label>Reference No.</label><input class="form-input" name="reference_no" value="<?= admin_h(
                                                                                                                    $payment["reference_no"],
                                                                                                                  ) ?>" placeholder="Receipt/reference number"></div>
        <div class="form-group"><label>Status</label><select class="form-select" name="status">
            <option>Paid</option>
            <option>Pending</option>
            <option>Cancelled</option>
          </select></div>
        <div class="form-group full"><label>Remarks</label><textarea class="form-input" name="remarks" rows="4"><?= admin_h(
                                                                                                                  $payment["remarks"],
                                                                                                                ) ?></textarea></div>
      </div>
      <div class="form-actions"><a class="btn btn-secondary" href="payments.php">Cancel</a><button class="btn btn-primary">Save Payment</button></div>
    </form>
  </div>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      const r = document.querySelector("select[name=reservation_id]"),
        a = document.querySelector("input[name=amount]"),
        b = document.getElementById("paymentBalance");

      function sync() {
        const o = r && r.options[r.selectedIndex];
        const v = o ? parseFloat(o.dataset.balance || "0") : 0;
        if (b) b.innerHTML = "Remaining balance: <strong>₱" + v.toLocaleString("en-PH", {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
        }) + "</strong>";
        if (a && (!a.value || parseFloat(a.value) > v)) a.value = v > 0 ? v.toFixed(2) : "";
        if (a) a.max = v.toFixed(2);
      }
      if (r) {
        r.addEventListener("change", sync);
        sync();
      }
    });
  </script>
</main>