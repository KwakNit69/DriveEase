<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $activeReservations
 * @var mixed $count
 * @var mixed $height
 * @var mixed $maxRevenue
 * @var mixed $monthLabels
 * @var mixed $monthlyRevenue
 * @var mixed $recentReservations
 * @var mixed $reservation
 * @var mixed $reservationNumber
 * @var mixed $statusClass
 * @var mixed $statusKey
 * @var mixed $statusLabel
 * @var mixed $statusLabels
 * @var mixed $totalCustomers
 * @var mixed $totalRevenue
 * @var mixed $totalVehicles
 * @var mixed $vehicle
 * @var mixed $vehicleStatus
 */
?>
<main class="main dashboard-page">

    <section class="dashboard-welcome">
        <div class="welcome-copy">
            <span class="eyebrow">Administrator Dashboard</span>
            <h1>Welcome to DriveEase</h1>
            <p>Manage your fleet, reservations, and business operations in one place.</p>
        </div>
        <div class="welcome-date">
            <span class="date-icon"><span class="de-icon de-icon-calendar" aria-hidden="true"></span></span>
            <div>
                <strong><?= date("l, M d, Y") ?></strong>
                <small><?= date("h:i A") ?></small>
            </div>
        </div>
    </section>

    <section class="stats-grid dashboard-stats">
        <div class="stat-card stat-primary">
            <div class="stat-icon blue"><span class="de-icon de-icon-car" aria-hidden="true"></span></div>
            <div><span>Total Vehicles</span><strong><?= $totalVehicles ?></strong><small>Fleet inventory</small></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon purple"><span class="de-icon de-icon-calendar" aria-hidden="true"></span></div>
            <div><span>Active Reservations</span><strong><?= $activeReservations ?></strong><small>Confirmed & active</small></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><span class="de-icon de-icon-users" aria-hidden="true"></span></div>
            <div><span>Total Customers</span><strong><?= $totalCustomers ?></strong><small>Active accounts</small></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon orange"><span class="de-icon de-icon-money" aria-hidden="true"></span></div>
            <div><span>Total Revenue</span><strong>₱<?= number_format(
              $totalRevenue,
              2,
            ) ?></strong><small>Paid transactions</small></div>
        </div>
    </section>

    <section class="dashboard-lower-grid">
        <div class="panel revenue-panel">
            <div class="panel-header">
                <div>
                    <h2>Monthly Revenue</h2>
                    <p>Paid transactions for <?= date("Y") ?></p>
                </div>
                <span class="chart-year"><?= date("Y") ?></span>
            </div>
            <?php
            $monthLabels = [
              "Jan",
              "Feb",
              "Mar",
              "Apr",
              "May",
              "Jun",
              "Jul",
              "Aug",
              "Sep",
              "Oct",
              "Nov",
              "Dec",
            ];
            $maxRevenue = max($monthlyRevenue ?: [0]);
            $maxRevenue = $maxRevenue > 0 ? $maxRevenue : 1;
            ?>
            <div class="revenue-chart">
                <div class="chart-axis">
                    <span>₱<?= number_format($maxRevenue, 0) ?></span>
                    <span>₱<?= number_format($maxRevenue * 0.5, 0) ?></span>
                    <span>₱0</span>
                </div>
                <div class="chart-bars">
                    <?php foreach ($monthlyRevenue as $i => $value): ?>
                        <?php $height = $value > 0 ? max(7, ($value / $maxRevenue) * 100) : 3; ?>
                        <div class="bar-column">
                            <div class="bar-value"><?= $value > 0
                              ? "₱" . number_format($value, 0)
                              : "" ?></div>
                            <div class="bar-track"><div class="bar-fill" style="height:<?= $height ?>%"></div></div>
                            <span><?= $monthLabels[$i - 1] ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="panel reservations-panel">
            <div class="panel-header">
                <div>
                    <h2>Recent Reservations</h2>
                    <p>Latest rental activity</p>
                </div>
                <a href="reservations.php">View All</a>
            </div>

            <?php if (empty($recentReservations)): ?>
                <div class="empty-state"><div class="empty-icon"><span class="de-icon de-icon-calendar" aria-hidden="true"></span></div><p>No reservations yet.</p></div>
            <?php else: ?>
                <div class="reservation-list">
                    <?php foreach ($recentReservations as $reservation): ?>
                        <?php
                        $statusClass = strtolower(str_replace(" ", "-", $reservation["status"]));
                        $reservationNumber =
                          "#RES-" .
                          str_pad((int) $reservation["reservation_id"], 4, "0", STR_PAD_LEFT);
                        ?>
                        <div class="reservation-item">
                            <div class="reservation-ref"><?= htmlspecialchars(
                              $reservationNumber,
                            ) ?></div>
                            <div class="reservation-info">
                                <strong><?= htmlspecialchars(
                                  $reservation["vehicle_name"],
                                ) ?></strong>
                                <span><?= htmlspecialchars($reservation["customer_name"]) ?></span>
                                <small><?= date(
                                  "M d, Y",
                                  strtotime($reservation["pickup_date"]),
                                ) ?></small>
                            </div>
                            <div class="reservation-right">
                                <strong>₱<?= number_format(
                                  (float) $reservation["total_amount"],
                                  2,
                                ) ?></strong>
                                <span class="status <?= $statusClass ?>"><?= htmlspecialchars(
  $reservation["status"],
) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-bottom-grid">
        <div class="panel fleet-panel">
            <div class="panel-header">
                <div><h2>Fleet Status</h2><p>Current vehicle availability</p></div>
                <a href="vehicles.php">Manage</a>
            </div>
            <?php $statusLabels = [
              "Available" => "Available",
              "Rented" => "Rented",
              "Maintenance" => "Maintenance",
              "Unavailable" => "Unavailable",
              "Retired" => "Retired",
            ]; ?>
            <div class="fleet-status">
                <?php foreach ($statusLabels as $statusKey => $statusLabel): ?>
                    <?php
                    $count = 0;
                    foreach ($vehicleStatus as $vehicle) {
                      if ($vehicle["status"] === $statusKey) {
                        $count = (int) $vehicle["total"];
                        break;
                      }
                    }
                    ?>
                    <div class="fleet-row">
                        <div class="fleet-name"><span class="fleet-dot <?= strtolower(
                          $statusKey,
                        ) ?>"></span><?= $statusLabel ?></div>
                        <strong><?= $count ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="panel quick-actions-panel">
            <div class="panel-header">
                <div><h2>Quick Actions</h2><p>Common administrative tasks</p></div>
            </div>
            <div class="quick-actions">
                <a href="add-reservation.php"><span class="quick-action-icon"><span class="de-icon de-icon-plus" aria-hidden="true"></span></span><div><strong>New Reservation</strong><small>Create a customer booking</small></div></a>
                <a href="add-vehicle.php"><span><span class="de-icon de-icon-car" aria-hidden="true"></span></span><div><strong>Add Vehicle</strong><small>Add a vehicle to your fleet</small></div></a>
                <a href="add-payment.php"><span class="quick-action-icon money"><span class="de-icon de-icon-money" aria-hidden="true"></span></span><div><strong>Record Payment</strong><small>Record a counter payment</small></div></a>
                <a href="reports.php"><span class="quick-action-icon reports"><span class="de-icon de-icon-chart" aria-hidden="true"></span></span><div><strong>View Reports</strong><small>Review business analytics</small></div></a>
            </div>
        </div>
    </section>
</main>
