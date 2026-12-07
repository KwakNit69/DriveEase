<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $errors
 * @var mixed $user
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>My Profile</h1>
      <p>Manage your administrator account.</p>
    </div>
  </div><?php if (
          $errors
        ): ?><div class="alert alert-error">
      <ul><?php foreach ($errors as $e): ?><li><?= admin_h(
                                                  $e,
                                                ) ?></li><?php endforeach; ?></ul>
    </div><?php endif; ?><div class="profile-layout">
    <div class="form-card">
      <div class="profile-banner">
        <div class="large-avatar"><?= strtoupper(
                                    substr($user["first_name"], 0, 1) . substr($user["last_name"], 0, 1),
                                  ) ?></div>
        <div>
          <h2><?= admin_h(
                $user["first_name"] . " " . $user["last_name"],
              ) ?></h2><span>Administrator</span>
        </div>
      </div>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                          admin_csrf_token(),
                                                                        ) ?>"><input type="hidden" name="action" value="profile">
        <div class="form-grid">
          <div class="form-group"><label>First Name</label><input class="form-input" name="first_name" value="<?= admin_h(
                                                                                                                $user["first_name"],
                                                                                                              ) ?>" required></div>
          <div class="form-group"><label>Last Name</label><input class="form-input" name="last_name" value="<?= admin_h(
                                                                                                              $user["last_name"],
                                                                                                            ) ?>" required></div>
          <div class="form-group"><label>Email</label><input class="form-input" value="<?= admin_h(
                                                                                          $user["email"],
                                                                                        ) ?>" disabled></div>
          <div class="form-group"><label>Phone</label><input class="form-input" name="phone" value="<?= admin_h(
                                                                                                      $user["phone"] ?? "",
                                                                                                    ) ?>"></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Save Profile</button></div>
      </form>
    </div>
    <div class="form-card">
      <h3>Change Password</h3>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                          admin_csrf_token(),
                                                                        ) ?>"><input type="hidden" name="action" value="password">
        <div class="form-group"><label>Current Password</label><input class="form-input" type="password" name="current_password" required></div>
        <div class="form-group"><label>New Password</label><input class="form-input" type="password" name="new_password" minlength="8" required></div>
        <div class="form-group"><label>Confirm New Password</label><input class="form-input" type="password" name="confirm_password" minlength="8" required></div><button class="btn btn-primary">Change Password</button>
      </form>
      <hr class="section-divider">
      <div class="info-item">
        <div class="info-label">Account Created</div>
        <div class="info-value"><?= admin_date(
                                  $user["created_at"],
                                ) ?></div>
      </div>
      <div class="info-item">
        <div class="info-label">Last Login</div>
        <div class="info-value"><?= admin_date(
                                  $user["last_login"],
                                  "M d, Y h:i A",
                                ) ?></div>
      </div>
    </div>
  </div>
</main>