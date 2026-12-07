<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $s
 * @var mixed $settings
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>System Settings</h1>
      <p>Configure core DriveEase application settings.</p>
    </div>
  </div>
  <div class="form-card">
    <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                        admin_csrf_token(),
                                                                      ) ?>">
      <div class="form-section">
        <h3>General Settings</h3>
        <div class="form-grid">
          <div class="form-group"><label>Company Name</label><input class="form-input" name="settings[company_name]" value="<?= admin_h(
                                                                                                                              $settings["company_name"] ?? "DriveEase",
                                                                                                                            ) ?>"></div>
          <div class="form-group"><label>Currency</label><select class="form-select" name="settings[currency]">
              <option value="PHP" <?= ($settings["currency"] ??
                                    "PHP") ===
                                    "PHP"
                                    ? "selected"
                                    : "" ?>>PHP — Philippine Peso</option>
            </select></div>
          <div class="form-group"><label>Payment Mode</label><select class="form-select" name="settings[payment_mode]">
              <option value="Counter Payment">Counter Payment</option>
            </select><small class="form-help">Online payment gateways are not enabled for this system.</small></div>
          <div class="form-group"><label>Default Reservation Status</label><select class="form-select" name="settings[reservation_status]"><?php foreach (
                                                                                                                                              ["Pending", "Confirmed"]
                                                                                                                                              as $s
                                                                                                                                            ): ?><option <?= ($settings["reservation_status"] ?? "Pending") === $s
                                                                                                                                                ? "selected"
                                                                                                                                                : "" ?>><?= $s ?></option><?php endforeach; ?></select></div>
        </div>
      </div>
      <div class="form-actions"><button class="btn btn-primary">Save Settings</button></div>
    </form>
  </div>
  <div class="panel">
    <div class="panel-header">
      <div>
        <h2>System Information</h2>
        <p>DriveEase administrator configuration.</p>
      </div>
    </div>
    <div class="info-grid">
      <div class="info-item">
        <div class="info-label">Application</div>
        <div class="info-value">DriveEase</div>
      </div>
      <div class="info-item">
        <div class="info-label">Environment</div>
        <div class="info-value">PHP / MySQL / XAMPP</div>
      </div>
      <div class="info-item">
        <div class="info-label">Payment</div>
        <div class="info-value">Counter only</div>
      </div>
      <div class="info-item">
        <div class="info-label">Access</div>
        <div class="info-value">Administrator</div>
      </div>
    </div>
  </div>
</main>