<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $role
 * @var mixed $roleId
 * @var mixed $roles
 * @var mixed $s
 * @var mixed $search
 * @var mixed $stats
 * @var mixed $status
 * @var mixed $users
 */
?>
<main class="main">
  <div class="page-header">
    <div><span class="eyebrow">ADMINISTRATION</span>
      <h1>User Management</h1>
      <p>Manage administrator, staff, and customer accounts.</p>
    </div><a class="btn btn-primary" href="add-user.php"><span class="de-icon de-icon-plus" aria-hidden="true"></span> Add User</a>
  </div>
  <div class="stats-grid compact-stats">
    <div class="stat-card">
      <div class="stat-icon blue"><span class="de-icon de-icon-users" aria-hidden="true"></span></div>
      <div><span>Total Users</span><strong><?= (int) $stats["total"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><span class="de-icon de-icon-check" aria-hidden="true"></span></div>
      <div><span>Active</span><strong><?= (int) $stats["active"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><span class="de-icon de-icon-users" aria-hidden="true"></span></div>
      <div><span>Staff</span><strong><?= (int) $stats["staff"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon orange"><span class="de-icon de-icon-users" aria-hidden="true"></span></div>
      <div><span>Customers</span><strong><?= (int) $stats["customers"] ?></strong></div>
    </div>
  </div>
  <div class="filter-card">
    <form method="get" class="filter-form"><input class="input" name="search" value="<?= admin_h(
                                                                                        $search,
                                                                                      ) ?>" placeholder="Search name, email, phone..."><select class="input" name="role_id">
        <option value="0">All Roles</option><?php foreach (
                                              $roles
                                              as $role
                                            ): ?><option value="<?= (int) $role["role_id"] ?>" <?= $roleId == (int) $role["role_id"]
                                                      ? "selected"
                                                      : "" ?>><?= admin_h(
                                                $role["role_name"],
                                              ) ?></option><?php endforeach; ?>
      </select><select class="input" name="status">
        <option value="">All Status</option><?php foreach (
                                              ["Active", "Inactive", "Suspended"]
                                              as $s
                                            ): ?><option <?= $status === $s
                                                ? "selected"
                                                : "" ?>><?= $s ?></option><?php endforeach; ?>
      </select><button class="btn btn-primary">Search</button><a class="btn btn-secondary" href="users.php">Reset</a></form>
  </div>
  <div class="table-card">
    <div class="table-header">
      <div>
        <h3>Accounts</h3>
        <p class="table-subtitle">All DriveEase accounts and access status.</p>
      </div><span><?= count(
                    $users,
                  ) ?> result(s)</span>
    </div>
    <div class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Phone</th>
            <th>Status</th>
            <th>Last Login</th>
            <th>Created</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $item): ?><tr>
              <td><strong><?= admin_h(
                            $item["first_name"] . " " . $item["last_name"],
                          ) ?></strong><small class="muted block"><?= admin_h(
                                          $item["email"],
                                        ) ?></small></td>
              <td><span class="role-pill"><?= admin_h(
                                            $item["role_name"],
                                          ) ?></span></td>
              <td><?= admin_h(
                    $item["phone"] ?: "—",
                  ) ?></td>
              <td><span class="status <?= admin_status_class($item["status"]) ?>"><?= admin_h(
                                                                                    $item["status"],
                                                                                  ) ?></span></td>
              <td><?= admin_date($item["last_login"], "M d, Y h:i A") ?></td>
              <td><?= admin_date(
                    $item["created_at"],
                  ) ?></td>
              <td>
                <div class="action-buttons"><a class="btn btn-view" href="edit-user.php?id=<?= (int) $item["user_id"] ?>" aria-label="Edit" title="Edit"><span class="de-icon de-icon-edit" aria-hidden="true"></span></a><?php if (
                                                                                                        (int) $item["user_id"] !== admin_current_user_id()
                                                                                                      ): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                                                          admin_csrf_token(),
                                                                                                        ) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int) $item["user_id"] ?>"><button class="btn <?= $item["status"] === "Active"
                                                                                                          ? "btn-danger"
                                                                                                          : "btn-success" ?>" data-confirm="Change this user's status?" type="submit"><?= $item["status"] === "Active"
                                                                                                          ? "Deactivate"
                                                                                                          : "Activate" ?></button></form><?php endif; ?></div>
              </td>
            </tr><?php endforeach; ?>
        </tbody>
      </table><?php if (
                !$users
              ): ?><div class="empty-state">
          <div><span class="de-icon de-icon-users" aria-hidden="true"></span></div>
          <p>No users match your filters.</p>
        </div><?php endif; ?>
    </div>
  </div>
</main>