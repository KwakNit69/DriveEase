<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $customerId
 * @var mixed $customers
 * @var mixed $errors
 * @var mixed $reservationId
 * @var mixed $reservations
 * @var mixed $t
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Upload Document</h1>
      <p>Store a customer or reservation document securely.</p>
    </div><a class="btn btn-secondary" href="documents.php">← Back</a>
  </div><?php if (
          $errors
        ): ?><div class="alert alert-error">
      <ul><?php foreach ($errors as $e): ?><li><?= admin_h(
                                                  $e,
                                                ) ?></li><?php endforeach; ?></ul>
    </div><?php endif; ?><div class="form-card">
    <form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                                                      admin_csrf_token(),
                                                                                                    ) ?>">
      <div class="form-grid">
        <div class="form-group"><label>Customer *</label><select class="form-select" name="customer_id" required>
            <option value="">Select customer</option><?php foreach (
                                                        $customers
                                                        as $c
                                                      ): ?><option value="<?= (int) $c["customer_id"] ?>" <?= $customerId === (int) $c["customer_id"]
                                                          ? "selected"
                                                          : "" ?>><?= admin_h(
                                                          $c["name"] . " — " . $c["email"],
                                                        ) ?></option><?php endforeach; ?>
          </select></div>
        <div class="form-group"><label>Reservation</label><select class="form-select" name="reservation_id">
            <option value="0">Not linked</option><?php foreach (
                                                    $reservations
                                                    as $r
                                                  ): ?><option value="<?= (int) $r["reservation_id"] ?>" <?= $reservationId ===
                                                          (int) $r["reservation_id"]
                                                          ? "selected"
                                                          : "" ?>>#<?= (int) $r["reservation_id"] ?> — <?= admin_h(
                                                      $r["pickup_date"] . " to " . $r["dropoff_date"],
                                                    ) ?></option><?php endforeach; ?>
          </select></div>
        <div class="form-group"><label>Document Type *</label><select class="form-select" name="document_type" required><?php foreach (
                                                                                                                          ["Driver License", "Valid ID", "Rental Agreement", "Insurance", "Proof of Payment", "Other"]
                                                                                                                          as $t
                                                                                                                        ): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Document Name *</label><input class="form-input" name="document_name" required placeholder="e.g. Driver License - Front"></div>
        <div class="form-group full"><label>File *</label><input class="form-input" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required><small class="form-help">Maximum 5 MB. PDF, JPG, PNG, DOC and DOCX only.</small></div>
      </div>
      <div class="form-actions"><a class="btn btn-secondary" href="documents.php">Cancel</a><button class="btn btn-primary">Upload Document</button></div>
    </form>
  </div>
</main>