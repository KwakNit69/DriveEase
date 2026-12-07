<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $n
 * @var mixed $notifications
 * @var mixed $unread
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Notifications</h1>
      <p>Review reservation, payment, maintenance, document, and system alerts.</p>
    </div>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                        admin_csrf_token(),
                                                                      ) ?>"><input type="hidden" name="action" value="read_all"><button class="btn btn-secondary">Mark All Read</button></form>
  </div>
  <div class="panel">
    <div class="panel-header">
      <div>
        <h2>Notification Center</h2>
        <p><?= (int) $unread ?> unread notification(s)</p>
      </div>
    </div><?php if (
            $notifications
          ): ?><div class="notification-list"><?php foreach (
                                        $notifications
                                        as $n
                                      ): ?><div class="notification-item <?= !$n["is_read"]
                                          ? "unread"
                                          : "" ?>">
            <div class="notification-icon"><span class="de-icon de-icon-bell" aria-hidden="true"></span></div>
            <div class="notification-content"><strong><?= admin_h(
                                                        $n["title"],
                                                      ) ?></strong>
              <p><?= nl2br(admin_h($n["message"])) ?></p><small><?= admin_date(
                                                                  $n["created_at"],
                                                                  "M d, Y h:i A",
                                                                ) ?> · <?= admin_h(
                                          $n["notification_type"],
                                        ) ?></small>
            </div>
            <div class="notification-actions"><?php if (
                                                !$n["is_read"]
                                              ): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                          admin_csrf_token(),
                                                                        ) ?>"><input type="hidden" name="action" value="read"><input type="hidden" name="notification_id" value="<?= (int) $n["notification_id"] ?>"><button class="btn btn-view">Read</button></form><?php endif; ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                                                                                          admin_csrf_token(),
                                                                                                                                        ) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="notification_id" value="<?= (int) $n["notification_id"] ?>"><button class="btn btn-danger" data-confirm="Delete this notification?">Delete</button></form>
            </div>
          </div><?php endforeach; ?></div><?php else: ?><div class="empty-state">
        <div><span class="de-icon de-icon-bell" aria-hidden="true"></span></div>
        <p>You have no notifications.</p>
      </div><?php endif; ?>
  </div>
</main>