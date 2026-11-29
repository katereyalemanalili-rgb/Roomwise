
<?php
require_once __DIR__ . '/auth.php';

$u = current_user();
$isAdmin = $u && $u['role'] === 'admin';

$isLoginPage = $isLoginPage ?? false;
$showPortal = $u && !$isLoginPage;

$dashboardUrl = $isAdmin
    ? BASE_URL . '/admin/dashboard.php'
    : BASE_URL . '/user/dashboard.php';

$pageTitle = $pageTitle ?? 'RoomWise';
$currentPage = basename($_SERVER['SCRIPT_NAME']);

$alertCount = 0;

if ($showPortal && !$isAdmin) {
    $st = db()->prepare(
        'SELECT COUNT(*)
         FROM alerts a
         INNER JOIN device_assignments da
            ON a.device_id = da.device_id
         WHERE da.user_id = ?
           AND a.is_resolved = 0'
    );

    $st->execute([(int)$u['user_id']]);
    $alertCount = (int)$st->fetchColumn();
}

$navActive = function (string $page) use ($currentPage): string {
    return ($currentPage === $page) ? 'active' : '';
};
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($pageTitle) ?> | RoomWise</title>

    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>

<body>

<?php if ($showPortal): ?>

<header class="portal-topbar">
    <div class="portal-brand">
        <img
            src="<?= BASE_URL ?>/assets/img/logo.jpg"
            alt="Pampanga State University Lubao Campus Logo"
            class="brand-logo"
        >

        <div>
            <strong>RoomWise</strong>
            <small>SMART CAMPUS SYSTEM</small>
        </div>
    </div>

    <div class="topbar-user">
        <div class="user-info">
            <strong><?= e($u['full_name']) ?></strong>
            <small><?= $isAdmin ? 'Administrator' : 'User Account' ?></small>
        </div>
    </div>
</header>

<div class="portal-layout">

    <aside class="portal-sidebar" id="portalSidebar">

        <?php if ($isAdmin): ?>
            <div class="sidebar-heading">ADMIN MENU</div>
        <?php else: ?>
            <div class="sidebar-heading">USER MENU</div>
        <?php endif; ?>

        <a href="<?= $dashboardUrl ?>"
           class="sidebar-link <?= $navActive('dashboard.php') ?>">
            <i class="fa-solid fa-gauge-high sidebar-symbol"></i>
            <span>Dashboard</span>
        </a>

        <?php if ($isAdmin): ?>

            <a href="<?= BASE_URL ?>/admin/users.php"
               class="sidebar-link <?= $navActive('users.php') ?>">
                <i class="fa-solid fa-users sidebar-symbol"></i>
                <span>Manage Users</span>
            </a>

            <a href="<?= BASE_URL ?>/admin/devices.php"
               class="sidebar-link <?= $navActive('devices.php') ?>">
                <i class="fa-solid fa-microchip sidebar-symbol"></i>
                <span>Device Management</span>
            </a>

            <a href="<?= BASE_URL ?>/admin/analytics.php"
               class="sidebar-link <?= $navActive('analytics.php') ?>">
                <i class="fa-solid fa-chart-line sidebar-symbol"></i>
                <span>System Analytics</span>
            </a>

            <a href="<?= BASE_URL ?>/admin/ai_analytics.php"
               class="sidebar-link <?= $navActive('ai_analytics.php') ?>">
                <i class="fa-solid fa-brain sidebar-symbol"></i>
                <span>AI Analytics</span>
            </a>

            <a href="<?= BASE_URL ?>/admin/alerts.php"
               class="sidebar-link <?= $navActive('alerts.php') ?>">
                <i class="fa-solid fa-bell sidebar-symbol"></i>
                <span>System Alerts</span>
            </a>

            <a href="<?= BASE_URL ?>/admin/create-admin.php"
               class="sidebar-link <?= $navActive('create-admin.php') ?>">
                <i class="fa-solid fa-user-plus sidebar-symbol"></i>
                <span>Add Admin Account</span>
            </a>

        <?php else: ?>

            <a href="<?= BASE_URL ?>/user/device_info.php"
               class="sidebar-link <?= $navActive('device_info.php') ?>">
                <i class="fa-solid fa-microchip sidebar-symbol"></i>
                <span>Device Information</span>
            </a>

            <a href="<?= BASE_URL ?>/user/history.php"
               class="sidebar-link <?= $navActive('history.php') ?>">
                <i class="fa-solid fa-clock-rotate-left sidebar-symbol"></i>
                <span>Historical Readings</span>
            </a>

            <a href="<?= BASE_URL ?>/user/ai_insights.php"
               class="sidebar-link <?= $navActive('ai_insights.php') ?>">
                <i class="fa-solid fa-brain sidebar-symbol"></i>
                <span>AI Insights</span>
            </a>

            <a href="<?= BASE_URL ?>/user/alerts.php"
               class="sidebar-link <?= $navActive('alerts.php') ?>">
                <i class="fa-solid fa-bell sidebar-symbol"></i>
                <span>My Alerts</span>

                <?php if ($alertCount > 0): ?>
                    <span class="alert-count" id="sidebarAlertCount">
                        <?= $alertCount ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="<?= BASE_URL ?>/user/settings.php"
               class="sidebar-link <?= $navActive('settings.php') ?>">
                <i class="fa-solid fa-gear sidebar-symbol"></i>
                <span>Device Settings</span>
            </a>

        <?php endif; ?>

        <div class="sidebar-bottom">
            <span>RoomWise Portal</span>
            <small>Campus Monitoring System</small>

            <a class="logout-link sidebar-logout"
               href="<?= BASE_URL ?>/auth/logout.php">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>
        </div>

    </aside>

    <main class="main-content">

<?php else: ?>

    <main class="public-content">

<?php endif; ?>
