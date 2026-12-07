<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $d
 * @var mixed $from
 * @var mixed $label
 * @var mixed $report
 * @var mixed $rows
 * @var mixed $summary
 * @var mixed $to
 */
?>
<main class="main">
  <div class="page-header">
    <div><span class="eyebrow">BUSINESS INSIGHTS</span>
      <h1>Reports &amp; Analytics</h1>
      <p>Review reservations, revenue, fleet utilization, maintenance, and customers.</p>
    </div>
  </div>
  <div class="report-tabs"><?php foreach (
                              [
                                "overview" => "Overview",
                                "revenue" => "Revenue",
                                "reservations" => "Reservations",
                                "fleet" => "Fleet Utilization",
                                "maintenance" => "Maintenance",
                                "customers" => "Customers",
                              ]
                              as $key => $label
                            ): ?><a class="report-tab <?= $report === $key
                                ? "active"
                                : "" ?>" href="reports.php?report=<?= $key ?>"><?= $label ?></a><?php endforeach; ?></div>
  <?php if (
    $report === "overview"
  ): ?><div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon blue"><span class="de-icon de-icon-chart" aria-hidden="true"></span></div>
        <div><span>Total Reservations</span><strong><?= $summary["reservations"] ?></strong></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon green">₱</div>
        <div><span>Total Paid Revenue</span><strong><?= admin_money(
                                                      $summary["revenue"],
                                                    ) ?></strong></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon orange"><span class="de-icon de-icon-car" aria-hidden="true"></span></div>
        <div><span>Vehicles</span><strong><?= $summary["vehicles"] ?></strong></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon purple"><span class="de-icon de-icon-settings" aria-hidden="true"></span></div>
        <div><span>Open Maintenance</span><strong><?= $summary["maintenance"] ?></strong></div>
      </div>
    </div>
    <div class="panel">
      <div class="panel-header">
        <div>
          <h2>Available Reports</h2>
          <p>Choose a report above to filter and export detailed records.</p>
        </div>
      </div>
      <div class="report-cards"><?php foreach (
                                  [
                                    "revenue" => "Revenue report by payment date.",
                                    "reservations" => "Reservation activity and values.",
                                    "fleet" => "Vehicle rental days and utilization.",
                                    "maintenance" => "Maintenance schedules and costs.",
                                    "customers" => "Customer reservation activity and value.",
                                  ]
                                  as $k => $d
                                ): ?><a class="report-card" href="reports.php?report=<?= $k ?>"><strong><?= ucfirst(
                                                                          $k,
                                                                        ) ?></strong><span><?= $d ?></span></a><?php endforeach; ?></div>
    </div>
  <?php else: ?><div class="filter-card">
      <form method="get" class="filter-form"><input type="hidden" name="report" value="<?= admin_h(
                                                                                          $report,
                                                                                        ) ?>">
        <div><label>From</label><input class="input" type="date" name="from" value="<?= admin_h(
                                                                                      $from,
                                                                                    ) ?>"></div>
        <div><label>To</label><input class="input" type="date" name="to" value="<?= admin_h(
                                                                                  $to,
                                                                                ) ?>"></div><button class="btn btn-primary">Generate</button><a class="btn btn-success" href="reports.php?report=<?= admin_h(
                                                                                                                    $report,
                                                                                                                  ) ?>&from=<?= admin_h($from) ?>&to=<?= admin_h(
                                      $to,
                                    ) ?>&export=csv">Export CSV</a>
      </form>
    </div>
    <div class="stats-grid compact-stats">
      <div class="stat-card">
        <div class="stat-icon blue">▥</div>
        <div><span>Records</span><strong><?= (int) ($summary["records"] ??
                                            ($summary["vehicles"] ?? ($summary["customers"] ?? 0))) ?></strong></div>
      </div><?php if (
              isset($summary["total"])
            ): ?><div class="stat-card">
          <div class="stat-icon green">₱</div>
          <div><span>Revenue</span><strong><?= admin_money(
                                              $summary["total"],
                                            ) ?></strong></div>
        </div><?php elseif (
              isset($summary["amount"])
            ): ?><div class="stat-card">
          <div class="stat-icon green">₱</div>
          <div><span>Reservation Value</span><strong><?= admin_money(
                                                        $summary["amount"],
                                                      ) ?></strong></div>
        </div><?php elseif (
              isset($summary["cost"])
            ): ?><div class="stat-card">
          <div class="stat-icon orange">₱</div>
          <div><span>Maintenance Cost</span><strong><?= admin_money(
                                                      $summary["cost"],
                                                    ) ?></strong></div>
        </div><?php elseif (
              isset($summary["value"])
            ): ?><div class="stat-card">
          <div class="stat-icon purple">₱</div>
          <div><span>Reservation Value</span><strong><?= admin_money(
                                                        $summary["value"],
                                                      ) ?></strong></div>
        </div><?php endif; ?>
    </div>
    <div class="table-card">
      <div class="table-header">
        <h3><?= ucfirst(
              $report,
            ) ?> Report</h3><span><?= count(
                        $rows,
                      ) ?> row(s)</span>
      </div>
      <div class="table-wrapper">
        <table>
          <thead>
            <tr><?php if (
                  $report === "revenue"
                ): ?><th>Date</th>
                <th>Payments</th>
                <th>Amount</th><?php elseif (
                                $report === "reservations"
                              ): ?><th>ID</th>
                <th>Pickup</th>
                <th>Dropoff</th>
                <th>Customer</th>
                <th>Vehicle</th>
                <th>Status</th>
                <th>Total</th><?php elseif (
                                $report === "fleet"
                              ): ?><th>Vehicle</th>
                <th>Category</th>
                <th>Status</th>
                <th>Rate</th>
                <th>Reservations</th>
                <th>Rental Days</th><?php elseif (
                                    $report === "maintenance"
                                  ): ?><th>ID</th>
                <th>Date</th>
                <th>Vehicle</th>
                <th>Type</th>
                <th>Provider</th>
                <th>Cost</th>
                <th>Status</th><?php else: ?><th>Customer</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Status</th>
                <th>Reservations</th>
                <th>Value</th><?php endif; ?>
            </tr>
          </thead>
          <tbody><?php foreach (
                    $rows
                    as $r
                  ): ?><tr><?php if ($report === "revenue"): ?><td><?= admin_date(
                                                    $r["report_date"],
                                                  ) ?></td>
                  <td><?= (int) $r["payments"] ?></td>
                  <td><?= admin_money($r["amount"]) ?></td><?php elseif (
                                                            $report === "reservations"
                                                          ): ?><td>#<?= (int) $r["reservation_id"] ?></td>
                  <td><?= admin_date(
                                                              $r["pickup_date"],
                                                            ) ?></td>
                  <td><?= admin_date($r["dropoff_date"]) ?></td>
                  <td><?= admin_h(
                                                              $r["customer_name"],
                                                            ) ?></td>
                  <td><?= admin_h($r["vehicle_name"]) ?></td>
                  <td><span class="status <?= admin_status_class(
                                                              $r["status"],
                                                            ) ?>"><?= admin_h($r["status"]) ?></span></td>
                  <td><?= admin_money(
                                                              $r["total_amount"],
                                                            ) ?></td><?php elseif ($report === "fleet"): ?><td><?= admin_h(
                                                              $r["vehicle_name"],
                                                            ) ?><small class="muted block"><?= admin_h($r["plate_number"]) ?></small></td>
                  <td><?= admin_h(
                                                              $r["category_name"] ?? "—",
                                                            ) ?></td>
                  <td><span class="status <?= admin_status_class($r["status"]) ?>"><?= admin_h(
                                                                                      $r["status"],
                                                                                    ) ?></span></td>
                  <td><?= admin_money($r["daily_rate"]) ?></td>
                  <td><?= (int) $r["reservations_count"] ?></td>
                  <td><?= (int) $r["rental_days"] ?></td><?php elseif (
                                                            $report === "maintenance"
                                                          ): ?><td>#<?= (int) $r["maintenance_id"] ?></td>
                  <td><?= admin_date(
                                                              $r["scheduled_date"],
                                                            ) ?></td>
                  <td><?= admin_h($r["vehicle_name"]) ?></td>
                  <td><?= admin_h(
                                                              $r["maintenance_type"],
                                                            ) ?></td>
                  <td><?= admin_h($r["service_provider"] ?? "—") ?></td>
                  <td><?= admin_money(
                                                              $r["cost"],
                                                            ) ?></td>
                  <td><span class="status <?= admin_status_class($r["status"]) ?>"><?= admin_h(
                                                                                      $r["status"],
                                                                                    ) ?></span></td><?php else: ?><td><?= admin_h($r["customer_name"]) ?></td>
                  <td><?= admin_h(
                                                              $r["email"],
                                                            ) ?></td>
                  <td><?= admin_h($r["phone"] ?? "—") ?></td>
                  <td><?= admin_h(
                                                              $r["status"],
                                                            ) ?></td>
                  <td><?= (int) $r["reservations_count"] ?></td>
                  <td><?= admin_money(
                                                              $r["reservation_value"],
                                                            ) ?></td><?php endif; ?>
              </tr><?php endforeach; ?></tbody>
        </table><?php if (
                  !$rows
                ): ?><div class="empty-state">
            <div>▥</div>
            <p>No report data found for the selected period.</p>
          </div><?php endif; ?>
      </div>
    </div><?php endif; ?>
</main>