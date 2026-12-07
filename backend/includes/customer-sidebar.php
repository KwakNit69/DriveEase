<?php
$currentPage = basename($_SERVER["PHP_SELF"]);
$customerName =
  trim(($_SESSION["first_name"] ?? "") . " " . ($_SESSION["last_name"] ?? "")) ?: "Customer";
$navItems = [
  ["file" => "dashboard.php", "label" => "Dashboard", "icon" => "dashboard.svg"],
  ["file" => "vehicles.php", "label" => "Browse Vehicles", "icon" => "car.svg"],
  ["file" => "reservations.php", "label" => "My Reservations", "icon" => "calendar.svg"],
  ["file" => "payment-history.php", "label" => "Payment History", "icon" => "card.svg"],
  ["file" => "documents.php", "label" => "My Documents", "icon" => "document.svg"],
  ["file" => "notifications.php", "label" => "Notifications", "icon" => "bell.svg"],
];
?>
<aside class="sidebar" id="customerSidebar" aria-label="Customer navigation">
    <div class="sidebar-logo"><img class="logo-image" src="../assets/images/driveease-logo.png" alt="DriveEase">
        <div><strong>DriveEase</strong><small>Customer Portal</small></div>
    </div>
    <div class="sidebar-user">
        <div class="sidebar-user-avatar"><?= strtoupper(substr($customerName, 0, 1)) ?></div>
        <div class="sidebar-user-copy"><small>Signed in as</small><strong><?= htmlspecialchars(
          $customerName,
        ) ?></strong></div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-label">My DriveEase</div>
        <?php foreach ($navItems as $item):
          $active = $currentPage === $item["file"]; ?>
            <a href="<?= htmlspecialchars($item["file"]) ?>" class="nav-item<?= $active
  ? " active"
  : "" ?>" <?= $active
  ? 'aria-current="page"'
  : "" ?>><span class="nav-icon" aria-hidden="true"><span class="nav-icon-asset nav-icon-<?= htmlspecialchars(pathinfo($item["icon"], PATHINFO_FILENAME), ENT_QUOTES, "UTF-8") ?>"></span></span><span class="nav-label"><?= htmlspecialchars(
  $item["label"],
) ?></span><?php if (
  $item["file"] === "notifications.php" &&
  !empty($unreadNotifications)
): ?><b class="nav-badge"><?= min(99, (int) $unreadNotifications) ?></b><?php endif; ?></a>
        <?php
        endforeach; ?>
    </nav>
    <div class="sidebar-bottom"><a href="profile.php" class="sidebar-profile-link"><span class="nav-icon"><span class="nav-icon-asset nav-icon-users"></span></span><span class="nav-label">My Profile</span></a><a href="../auth/logout.php" class="logout"><span class="nav-icon"><span class="nav-icon-asset nav-icon-logout"></span></span><span class="nav-label">Logout</span></a></div>
</aside>