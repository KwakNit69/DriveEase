<?php
$pageTitle = $pageTitle ?? "DriveEase - Admin";
$pageCss = $pageCss ?? null;
$adminFlash = function_exists("admin_get_flash") ? admin_get_flash() : null;
if (!isset($unreadNotifications) && isset($pdo) && !empty($_SESSION["user_id"])) {
  try {
    $notificationStmt = $pdo->prepare(
      "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
    );
    $notificationStmt->execute([(int) $_SESSION["user_id"]]);
    $unreadNotifications = (int) $notificationStmt->fetchColumn();
  } catch (Throwable $e) {
    $unreadNotifications = 0;
  }
}
$unreadNotifications = $unreadNotifications ?? 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#092f52">
    <link rel="icon" type="image/png" href="../assets/images/favicon.png">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <!-- Base admin styles first. Page-specific styles may customize content. -->
    <link rel="stylesheet" href="../assets/css/admin.css">
    <?php if ($pageCss): ?>
        <?php $cssHref = is_file(__DIR__ . "/../assets/css/" . $pageCss)
          ? "../assets/css/" . $pageCss
          : "../assets/css/admin/" . $pageCss; ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($cssHref) ?>">
    <?php endif; ?>
    <!-- This is intentionally LAST: it is the single source of truth for the shared admin shell/sidebar. -->
    <link rel="stylesheet" href="../assets/css/admin-consistency.css">
    <link rel="stylesheet" href="../assets/css/driveease-professional.css">
    <link rel="stylesheet" href="../assets/css/driveease-reference.css">
    <link rel="stylesheet" href="../assets/css/driveease-final-redesign.css">
    <link rel="stylesheet" href="../assets/css/driveease-clean-ui.css?v=1">
</head>

<body class="admin-page">
    <button class="sidebar-toggle" type="button" aria-label="Open navigation" aria-controls="adminSidebar" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
    <div class="sidebar-overlay" data-sidebar-overlay></div>

    <div class="admin-globalbar">
        <button class="global-menu" type="button" aria-label="Toggle navigation" onclick="document.querySelector('.sidebar-toggle')?.click()">
            <span></span><span></span><span></span>
        </button>

        <div class="global-search" role="search">
            <span class="global-search-icon">⌕</span>
            <input type="search" placeholder="Search here..." aria-label="Search">
        </div>

        <div class="global-actions">
            <a class="global-notification" href="notifications.php" aria-label="Notifications">
                <span class="de-icon de-icon-bell" aria-hidden="true"></span>
                <?php if ((int) $unreadNotifications > 0): ?>
                    <b><?= min(99, (int) $unreadNotifications) ?></b>
                <?php endif; ?>
            </a>
            <div class="global-avatar"><?= strtoupper(
              substr($_SESSION["first_name"] ?? "A", 0, 1),
            ) ?></div>
            <div class="global-user">
                <strong><?= htmlspecialchars(
                  trim(($_SESSION["first_name"] ?? "") . " " . ($_SESSION["last_name"] ?? "")) ?:
                  "Administrator",
                ) ?></strong>
                <small>System Admin</small>
            </div>
            <span class="global-chevron">⌄</span>
        </div>
    </div>
    <?php if ($adminFlash): ?>
        <div class="flash-message <?= htmlspecialchars($adminFlash["type"]) ?>" id="adminFlash">
            <?= htmlspecialchars($adminFlash["message"]) ?>
            <button type="button" onclick="this.parentElement.remove()" aria-label="Close">×</button>
        </div>
    <?php endif; ?>
