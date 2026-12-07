<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $editing
 * @var mixed $records
 * @var mixed $s
 * @var mixed $search
 * @var mixed $stats
 * @var mixed $status
 * @var mixed $vehicles
 */
?>
<main class="main">
    <div class="page-header">
        <div>
            <span class="eyebrow">FLEET OPERATIONS</span>
            <h1>Maintenance Management</h1>
            <p>Schedule, track, and review vehicle maintenance.</p>
        </div>
        <a href="#maintenance-form" class="btn btn-primary"><span class="de-icon de-icon-plus" aria-hidden="true"></span> Add Maintenance</a>
    </div>

    <div class="stats-grid compact-stats">
        <div class="stat-card"><div class="stat-icon orange"><span class="de-icon de-icon-calendar" aria-hidden="true"></span></div><div><span>Scheduled / Pending</span><strong><?= (int) $stats[
          "scheduled"
        ] ?></strong></div></div>
        <div class="stat-card"><div class="stat-icon purple"><span class="de-icon de-icon-wrench" aria-hidden="true"></span></div><div><span>In Progress</span><strong><?= (int) $stats[
          "progress"
        ] ?></strong></div></div>
        <div class="stat-card"><div class="stat-icon green"><span class="de-icon de-icon-check" aria-hidden="true"></span></div><div><span>Completed</span><strong><?= (int) $stats[
          "completed"
        ] ?></strong></div></div>
        <div class="stat-card"><div class="stat-icon blue"><span class="de-icon de-icon-money" aria-hidden="true"></span></div><div><span>Listed Cost</span><strong><?= admin_money(
          $stats["cost"],
        ) ?></strong></div></div>
    </div>

    <div class="filter-card">
        <form class="filter-form" method="get">
            <input class="input" name="search" value="<?= admin_h(
              $search,
            ) ?>" placeholder="Search vehicle, plate, service...">
            <select class="input" name="status">
                <option value="">All Status</option>
                <?php foreach (["Pending", "In Progress", "Completed", "Cancelled"] as $s): ?>
                    <option value="<?= admin_h($s) ?>" <?= $status === $s
  ? "selected"
  : "" ?>><?= admin_h($s) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary">Filter</button>
            <a class="btn btn-secondary" href="maintenance.php">Reset</a>
        </form>
    </div>

    <div class="table-card">
        <div class="table-header">
            <h3>Maintenance Records</h3>
            <span><?= count($records) ?> record(s)</span>
        </div>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>Vehicle</th><th>Service</th><th>Schedule</th><th>Completed</th><th>Cost</th><th>Status</th><th>Created By</th><th>Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><strong><?= admin_h(
                          $r["vehicle_name"],
                        ) ?></strong><small class="muted block"><?= admin_h(
  $r["plate_number"],
) ?></small></td>
                        <td><?= admin_h(
                          $r["maintenance_type"],
                        ) ?><small class="muted block"><?= admin_h(
  $r["description"] ?: "No description",
) ?></small></td>
                        <td><?= admin_date($r["scheduled_date"]) ?></td>
                        <td><?= admin_date($r["completed_date"]) ?></td>
                        <td><?= admin_money($r["cost"]) ?></td>
                        <td><span class="status <?= admin_status_class(
                          $r["status"],
                        ) ?>"><?= admin_h($r["status"]) ?></span></td>
                        <td><?= admin_h(trim($r["created_by_name"]) ?: "—") ?></td>
                        <td>
                            <div class="action-buttons">
                                <a class="btn btn-view" href="maintenance.php?edit=<?= (int) $r[
                                  "maintenance_id"
                                ] ?>#maintenance-form" aria-label="Edit" title="Edit"><span class="de-icon de-icon-edit" aria-hidden="true"></span></a>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= admin_h(
                                      admin_csrf_token(),
                                    ) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="maintenance_id" value="<?= (int) $r[
                                      "maintenance_id"
                                    ] ?>">
                                    <button class="btn btn-danger" data-confirm="Delete this maintenance record?" aria-label="Delete" title="Delete"><span class="de-icon de-icon-trash" aria-hidden="true"></span></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$records): ?>
                <div class="empty-state"><div><span class="de-icon de-icon-wrench" aria-hidden="true"></span></div><p>No maintenance records found.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-card" id="maintenance-form">
        <div class="form-section">
            <h3><?= $editing ? "Edit Maintenance Record" : "Add Maintenance Record" ?></h3>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= admin_h(admin_csrf_token()) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="maintenance_id" value="<?= (int) ($editing[
                  "maintenance_id"
                ] ?? 0) ?>">

                <div class="form-grid">
                    <div class="form-group">
                        <label>Vehicle *</label>
                        <select class="form-select" name="vehicle_id" required>
                            <option value="">Select vehicle</option>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?= (int) $v["vehicle_id"] ?>" <?= (int) ($editing[
  "vehicle_id"
] ?? 0) === (int) $v["vehicle_id"]
  ? "selected"
  : "" ?>>
                                    <?= admin_h($v["vehicle_name"] . " — " . $v["plate_number"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Service Type *</label>
                        <input class="form-input" name="maintenance_type" value="<?= admin_h(
                          $editing["maintenance_type"] ?? "",
                        ) ?>" placeholder="Oil change, tire service..." required>
                    </div>

                    <div class="form-group">
                        <label>Cost</label>
                        <input class="form-input" type="number" step="0.01" min="0" name="cost" value="<?= admin_h(
                          $editing["cost"] ?? "0",
                        ) ?>">
                    </div>

                    <div class="form-group">
                        <label>Scheduled Date</label>
                        <input class="form-input" type="date" name="scheduled_date" value="<?= admin_h(
                          $editing["scheduled_date"] ?? "",
                        ) ?>">
                    </div>

                    <div class="form-group">
                        <label>Completed Date</label>
                        <input class="form-input" type="date" name="completed_date" value="<?= admin_h(
                          $editing["completed_date"] ?? "",
                        ) ?>">
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <select class="form-select" name="status">
                            <?php foreach (
                              ["Pending", "In Progress", "Completed", "Cancelled"]
                              as $s
                            ): ?>
                                <option value="<?= admin_h($s) ?>" <?= ($editing["status"] ??
  "Pending") ===
$s
  ? "selected"
  : "" ?>><?= admin_h($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label>Description</label>
                        <textarea class="form-input" name="description" rows="4" placeholder="Describe the maintenance work..."><?= admin_h(
                          $editing["description"] ?? "",
                        ) ?></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="reset" class="btn btn-secondary">Clear</button>
                    <button class="btn btn-primary">Save Maintenance</button>
                </div>
            </form>
        </div>
    </div>
</main>
