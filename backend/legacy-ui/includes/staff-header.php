<?php
$pageTitle = $pageTitle ?? "DriveEase - Staff";
$pageCss = $pageCss ?? null;
$staffFlash = function_exists("admin_get_flash") ? admin_get_flash() : null;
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
<link rel="stylesheet" href="../assets/css/admin.css">
<?php if ($pageCss): ?>
<?php $cssHref = is_file(__DIR__ . "/../assets/css/" . $pageCss)
  ? "../assets/css/" . $pageCss
  : "../assets/css/admin/" . $pageCss; ?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssHref) ?>">
<?php endif; ?>
<link rel="stylesheet" href="../assets/css/admin-consistency.css">
<link rel="stylesheet" href="../assets/css/driveease-professional.css">
<link rel="stylesheet" href="../assets/css/driveease-reference.css">
<link rel="stylesheet" href="../assets/css/driveease-final-redesign.css">
<link rel="stylesheet" href="../assets/css/driveease-clean-ui.css?v=1">
<style>
/* Staff shell uses the exact DriveEase professional visual system. */
.staff-role-badge{display:inline-flex;align-items:center;gap:6px;margin-left:6px;padding:4px 8px;border-radius:999px;background:#eaf4ff;color:#1769e8;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.08em}
</style>
</head>
<body class="admin-page staff-page">
<button class="sidebar-toggle" type="button" aria-label="Open navigation" aria-controls="staffSidebar" aria-expanded="false"><span></span><span></span><span></span></button>
<div class="sidebar-overlay" data-sidebar-overlay></div>
<div class="admin-globalbar">
<button class="global-menu" type="button" aria-label="Toggle navigation" onclick="document.querySelector('.sidebar-toggle')?.click()"><span></span><span></span><span></span></button>
<div class="global-search" role="search">
<span class="global-search-icon" aria-hidden="true"></span>
<input type="search" placeholder="Search here..." aria-label="Search">
</div>
<div class="global-actions">
<a class="global-notification" href="notifications.php" aria-label="Notifications">
<span class="de-icon de-icon-bell" aria-hidden="true"></span>
<?php if ((int) $unreadNotifications > 0): ?><b><?= min(
  99,
  (int) $unreadNotifications,
) ?></b><?php endif; ?>
</a>
<div class="global-avatar"><?= strtoupper(substr($_SESSION["first_name"] ?? "S", 0, 1)) ?></div>
<div class="global-user">
<strong><?= htmlspecialchars(
  trim(($_SESSION["first_name"] ?? "") . " " . ($_SESSION["last_name"] ?? "")) ?: "Staff",
) ?></strong>
<small>Staff</small>
</div>
<span class="global-chevron">⌄</span>
</div>
</div>
<?php if ($staffFlash): ?>
<div class="flash-message <?= htmlspecialchars($staffFlash["type"]) ?>" id="adminFlash">
<?= htmlspecialchars($staffFlash["message"]) ?>
<button type="button" onclick="this.parentElement.remove()" aria-label="Close">×</button>
</div>
<?php endif; ?>
