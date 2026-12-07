<?php
$currentPage = basename($_SERVER["PHP_SELF"]);
$adminName =
  trim(($_SESSION["first_name"] ?? "") . " " . ($_SESSION["last_name"] ?? "")) ?: "Administrator";
$unreadNotifications = $unreadNotifications ?? 0;
$navItems = [
  ["file" => "dashboard.php", "label" => "Dashboard", "icon" => "dashboard.svg"],
  ["file" => "vehicles.php", "label" => "Vehicles", "icon" => "car.svg"],
  ["file" => "vehicle-availability.php", "label" => "Availability", "icon" => "check.svg"],
  ["file" => "reservations.php", "label" => "Reservations", "icon" => "calendar.svg"],
  ["file" => "customers.php", "label" => "Customers", "icon" => "users.svg"],
  ["file" => "maintenance.php", "label" => "Maintenance", "icon" => "wrench.svg"],
  ["file" => "payments.php", "label" => "Payments", "icon" => "card.svg"],
  ["file" => "documents.php", "label" => "Documents", "icon" => "document.svg"],
  ["file" => "reports.php", "label" => "Reports", "icon" => "chart.svg"],
  ["file" => "rental-analytics.php", "label" => "Rental Analytics", "icon" => "chart.svg"],
  ["file" => "users.php", "label" => "Users", "icon" => "users.svg"],
  ["file" => "notifications.php", "label" => "Notifications", "icon" => "bell.svg"],
  ["file" => "settings.php", "label" => "Settings", "icon" => "settings.svg"],
];
?>
<aside class="sidebar" id="adminSidebar" aria-label="Administrator navigation">
    <div class="sidebar-logo">
        <img class="logo-image" src="../assets/images/driveease-logo.png" alt="DriveEase">
        <div><strong>DriveEase</strong><small>Admin Panel</small></div>
    </div>

    <div class="sidebar-user">
        <div class="sidebar-user-avatar"><?= strtoupper(substr($adminName, 0, 1)) ?></div>
        <div class="sidebar-user-copy">
            <small>Signed in as</small>
            <strong><?= htmlspecialchars($adminName) ?></strong>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Workspace</div>
        <?php foreach ($navItems as $item): ?>
            <?php $active = $currentPage === $item["file"]; ?>
            <a href="<?= htmlspecialchars($item["file"]) ?>" class="nav-item<?= $active
  ? " active"
  : "" ?>" <?= $active ? 'aria-current="page"' : "" ?>>
                <span class="nav-icon" aria-hidden="true">
                    <span class="nav-icon-asset nav-icon-<?= htmlspecialchars(pathinfo($item["icon"], PATHINFO_FILENAME), ENT_QUOTES, "UTF-8") ?>"></span>
                </span>
                <span class="nav-label"><?= htmlspecialchars($item["label"]) ?></span>
                <?php if ($item["file"] === "notifications.php" && $unreadNotifications > 0): ?>
                    <b class="nav-badge"><?= min(99, (int) $unreadNotifications) ?></b>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <a href="profile.php" class="sidebar-profile-link">
            <span class="nav-icon" aria-hidden="true"><span class="nav-icon-asset nav-icon-users"></span></span>
            <span class="nav-label">My Profile</span>
        </a>
        <a href="../auth/logout.php" class="logout">
            <span class="nav-icon" aria-hidden="true"><span class="nav-icon-asset nav-icon-logout"></span></span>
            <span class="nav-label">Logout</span>
        </a>
    </div>
</aside>
