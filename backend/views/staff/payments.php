<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $m
 * @var mixed $method
 * @var mixed $p
 * @var mixed $payments
 * @var mixed $s
 * @var mixed $search
 * @var mixed $stats
 * @var mixed $status
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Payment Management</h1>
      <p>Record and monitor counter payments for reservations.</p>
    </div><a class="btn btn-primary" href="add-payment.php"><span class="de-icon de-icon-money" aria-hidden="true"></span> Record Payment</a>
  </div>
  <div class="stats-grid compact-stats">
    <div class="stat-card">
      <div class="stat-icon green"><span class="de-icon de-icon-money" aria-hidden="true"></span></div>
      <div><span>Paid Amount</span><strong><?= admin_money(
                                              $stats["total"],
                                            ) ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue"><span class="de-icon de-icon-check" aria-hidden="true"></span></div>
      <div><span>Paid Records</span><strong><?= $stats["paidCount"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon orange"><span class="de-icon de-icon-clock" aria-hidden="true"></span></div>
      <div><span>Pending</span><strong><?= $stats["pendingCount"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><span class="de-icon de-icon-trash" aria-hidden="true"></span></div>
      <div><span>Cancelled</span><strong><?= $stats["cancelledCount"] ?></strong></div>
    </div>
  </div>
  <div class="notice-box"><strong>Counter payment only.</strong> DriveEase does not process online payment gateways. Payments are recorded by an authorized administrator or staff member at the counter.</div>
  <div class="filter-card">
    <form method="get" class="filter-form"><input class="input" name="search" value="<?= admin_h(
                                                                                        $search,
                                                                                      ) ?>" placeholder="Search customer, vehicle, reference..."><select class="input" name="method">
        <option value="">All Methods</option><?php foreach (
                                                ["Cash", "Card", "Other"]
                                                as $m
                                              ): ?><option <?= $method === $m
                                                  ? "selected"
                                                  : "" ?>><?= $m ?></option><?php endforeach; ?>
      </select><select class="input" name="status">
        <option value="">All Status</option><?php foreach (
                                              ["Pending", "Paid", "Cancelled"]
                                              as $s
                                            ): ?><option <?= $status === $s
                                                ? "selected"
                                                : "" ?>><?= $s ?></option><?php endforeach; ?>
      </select><button class="btn btn-primary">Filter</button><a class="btn btn-secondary" href="payments.php">Reset</a></form>
  </div>
  <div class="table-card">
    <div class="table-header">
      <h3>Payment Records</h3><span><?= count(
                                      $payments,
                                    ) ?> result(s)</span>
    </div>
    <div class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>Payment</th>
            <th>Reservation</th>
            <th>Customer</th>
            <th>Method</th>
            <th>Amount</th>
            <th>Date</th>
            <th>Status</th>
            <th>Received By</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody><?php foreach (
                  $payments
                  as $p
                ): ?><tr>
              <td>#<?= (int) $p["payment_id"] ?><small class="muted block"><?= admin_h(
                                                                              $p["reference_no"] ?: "No reference",
                                                                            ) ?></small></td>
              <td><a href="reservation-details.php?id=<?= (int) $p["reservation_id"] ?>">#<?= (int) $p["reservation_id"] ?></a></td>
              <td><strong><?= admin_h(
                            $p["customer_name"],
                          ) ?></strong><small class="muted block"><?= admin_h(
                                          $p["vehicle_name"],
                                        ) ?></small></td>
              <td><?= admin_h($p["payment_method"]) ?></td>
              <td><strong><?= admin_money(
                            $p["amount"],
                          ) ?></strong></td>
              <td><?= admin_date(
                    $p["payment_date"],
                    "M d, Y h:i A",
                  ) ?></td>
              <td><span class="status <?= admin_status_class($p["status"]) ?>"><?= admin_h(
                                                                                  $p["status"],
                                                                                ) ?></span></td>
              <td><?= admin_h(trim($p["received_by_name"]) ?: "—") ?></td>
              <td><?php if (
                    $p["status"] !== "Paid"
                  ): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                          admin_csrf_token(),
                                                                        ) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="payment_id" value="<?= (int) $p["payment_id"] ?>"><input type="hidden" name="status" value="Paid"><button class="btn btn-success" data-confirm="Mark this payment as paid?">Mark Paid</button></form><?php else: ?><span class="muted">Recorded</span><?php endif; ?></td>
            </tr><?php endforeach; ?></tbody>
      </table><?php if (
                !$payments
              ): ?><div class="empty-state">
          <div class="empty-icon"><span class="de-icon de-icon-money" aria-hidden="true"></span></div>
          <p>No payment records found.</p>
        </div><?php endif; ?>
    </div>
  </div>
</main>