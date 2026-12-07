<?php
$pageTitle = $pageTitle ?? "DriveEase - Customer";
$pageCss = $pageCss ?? null;
$customerFlash = function_exists("admin_get_flash") ? admin_get_flash() : null;
$unreadNotifications = 0;
if (isset($pdo) && !empty($_SESSION["user_id"])) {
  try {
    $s = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $s->execute([(int) $_SESSION["user_id"]]);
    $unreadNotifications = (int) $s->fetchColumn();
  } catch (Throwable $e) {
    $unreadNotifications = 0;
  }
}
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
        <link rel="stylesheet" href="../assets/css/customer/<?= htmlspecialchars(
          $pageCss,
        ) ?>"><?php endif; ?>
    <link rel="stylesheet" href="../assets/css/admin-consistency.css">
    <link rel="stylesheet" href="../assets/css/driveease-professional.css">
    <link rel="stylesheet" href="../assets/css/driveease-reference.css">
    <link rel="stylesheet" href="../assets/css/driveease-final-redesign.css">
    <link rel="stylesheet" href="../assets/css/driveease-clean-ui.css?v=1">
    <link rel="stylesheet" href="../assets/css/customer.css">
</head>

<body class="admin-page customer-page">
    <button class="sidebar-toggle" type="button" aria-label="Open navigation" aria-controls="customerSidebar" aria-expanded="false"><span></span><span></span><span></span></button>
    <div class="sidebar-overlay" data-sidebar-overlay></div>
    <div class="admin-globalbar">
        <button class="global-menu" type="button" aria-label="Toggle navigation" onclick="document.querySelector('.sidebar-toggle')?.click()"><span></span><span></span><span></span></button>
        <div class="global-search" role="search"><span class="global-search-icon" aria-hidden="true"></span><input type="search" placeholder="Search vehicles, reservations..." aria-label="Search"></div>
        <div class="global-actions">
            <a class="global-notification" href="notifications.php" aria-label="Notifications"><span class="de-icon de-icon-bell" aria-hidden="true"></span><?php if (
              $unreadNotifications > 0
            ): ?><b><?= min(99, $unreadNotifications) ?></b><?php endif; ?></a>
            <div class="global-avatar"><?= strtoupper(
              substr($_SESSION["first_name"] ?? "C", 0, 1),
            ) ?></div>
            <div class="global-user"><strong><?= htmlspecialchars(
              trim(($_SESSION["first_name"] ?? "") . " " . ($_SESSION["last_name"] ?? "")) ?:
              "Customer",
            ) ?></strong><small>Customer</small></div>
            <span class="global-chevron">⌄</span>
        </div>
    </div>
    <?php if ($customerFlash): ?><div class="flash-message <?= htmlspecialchars(
  $customerFlash["type"],
) ?>" id="customerFlash"><?= htmlspecialchars(
  $customerFlash["message"],
) ?><button type="button" onclick="this.parentElement.remove()" aria-label="Close">×</button></div><?php endif; ?>
