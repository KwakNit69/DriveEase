<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $errors
 * @var mixed $role
 * @var mixed $roles
 * @var mixed $s
 * @var mixed $user
 * @var mixed $userId
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Edit User</h1>
      <p>Update account details and access.</p>
    </div><a class="btn btn-secondary" href="users.php">← Back</a>
  </div><?php if (
          $errors
        ): ?><div class="alert alert-error">
      <ul><?php foreach ($errors as $e): ?><li><?= admin_h(
                                                  $e,
                                                ) ?></li><?php endforeach; ?></ul>
    </div><?php endif; ?><div class="form-card">
    <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                        admin_csrf_token(),
                                                                      ) ?>"><input type="hidden" name="user_id" value="<?= (int) $userId ?>">
      <div class="form-section">
        <h3>Account Information</h3>
        <div class="form-grid">
          <div class="form-group"><label>First Name *</label><input class="form-input" name="first_name" value="<?= admin_h(
                                                                                                                  $user["first_name"],
                                                                                                                ) ?>" required></div>
          <div class="form-group"><label>Last Name *</label><input class="form-input" name="last_name" value="<?= admin_h(
                                                                                                                $user["last_name"],
                                                                                                              ) ?>" required></div>
          <div class="form-group"><label>Email *</label><input class="form-input" type="email" name="email" value="<?= admin_h(
                                                                                                                      $user["email"],
                                                                                                                    ) ?>" required></div>
          <div class="form-group"><label>Phone</label><input class="form-input" name="phone" value="<?= admin_h(
                                                                                                      $user["phone"] ?? "",
                                                                                                    ) ?>"></div>
          <div class="form-group"><label>Role *</label><select class="form-select" name="role_id" required><?php foreach (
                                                                                                              $roles
                                                                                                              as $role
                                                                                                            ): ?><option value="<?= (int) $role["role_id"] ?>" <?= (int) $user["role_id"] ===
                                                                                                                (int) $role["role_id"]
                                                                                                                ? "selected"
                                                                                                                : "" ?>><?= admin_h(
                                                                                                                $role["role_name"],
                                                                                                              ) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label>Status</label><select class="form-select" name="status"><?php foreach (
                                                                                                    ["Active", "Inactive", "Suspended"]
                                                                                                    as $s
                                                                                                  ): ?><option <?= $user["status"] === $s
                                                                                                      ? "selected"
                                                                                                      : "" ?>><?= $s ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label>New Password</label><input class="form-input" type="password" name="password" minlength="8"><small class="form-help">Leave blank to keep the current password.</small></div>
          <div class="form-group"><label>Confirm New Password</label><input class="form-input" type="password" name="confirm_password" minlength="8"></div>
        </div>
      </div>
      <div class="form-section staff-assignment-section" id="staffAssignmentSection" hidden>
        <h3>Staff Assignment</h3>
        <p class="form-help">Assign this account to Staff and provide its employee information.</p>
        <div class="form-grid">
          <div class="form-group"><label>Employee ID *</label><input class="form-input" name="employee_id" value="<?= admin_h(
                                                                                                                    $user["employee_id"] ?? "",
                                                                                                                  ) ?>" id="employee_id"></div>
          <div class="form-group"><label>Position *</label><input class="form-input" name="position" value="<?= admin_h(
                                                                                                              $user["position"] ?? "",
                                                                                                            ) ?>" id="position" placeholder="e.g. Rental Staff"></div>
          <div class="form-group"><label>Department *</label><input class="form-input" name="department" value="<?= admin_h(
                                                                                                                  $user["department"] ?? "",
                                                                                                                ) ?>" id="department" placeholder="e.g. Operations"></div>
        </div>
      </div>
      <div class="form-actions"><a class="btn btn-secondary" href="users.php">Cancel</a><button class="btn btn-primary">Save Changes</button></div>
    </form>
  </div>
  <script>
    (function() {
      const role = document.querySelector('[name="role_id"]');
      const box = document.getElementById('staffAssignmentSection');
      const fields = ['employee_id', 'position', 'department'];

      function sync() {
        const isStaff = role && role.options[role.selectedIndex]?.text.trim() === 'Staff';
        if (box) box.hidden = !isStaff;
        fields.forEach(id => {
          const el = document.getElementById(id);
          if (el) el.required = isStaff;
        });
      }
      if (role) {
        role.addEventListener('change', sync);
        sync();
      }
    })();
  </script>
</main>