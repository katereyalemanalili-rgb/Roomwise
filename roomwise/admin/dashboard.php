
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle = 'Admin Dashboard';

$stats = [
    'users' => (int) db()->query(
        "SELECT COUNT(*) FROM users WHERE role = 'user'"
    )->fetchColumn(),

    'devices' => (int) db()->query(
        "SELECT COUNT(*) FROM devices"
    )->fetchColumn(),

    'online' => (int) db()->query(
        "SELECT COUNT(*) FROM devices
         WHERE last_seen >= NOW() - INTERVAL "
         . (int)DEVICE_OFFLINE_AFTER . " SECOND"
    )->fetchColumn(),
];

$stats['offline'] = max(0, $stats['devices'] - $stats['online']);

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-dashboard">

    <div class="admin-welcome">
        <div>
            <span class="portal-label">ROOMWISE | ADMINISTRATION</span>
            <h1>Admin Dashboard</h1>
            <p>Welcome to your RoomWise management portal.</p>
        </div>

            <span>System Overview</span>
            <strong>Dashboard</strong>
        </div>
    </div>
<div style="margin-bottom: 20px;">
</div>
    <div class="dashboard-section-heading">
        <div>
            <h2>Overview</h2>
            <p>Monitor your users and connected devices.</p>
        </div>
    </div>

    <div class="admin-stats-grid">

        <div class="admin-stat-card">
            <div class="stat-icon users-icon">
    <i class="fa-solid fa-users"></i>
</div>
            <span class="stat-title">Registered Users</span>
            <h2><?= $stats['users'] ?></h2>
            <span class="stat-description">Total system accounts</span>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon devices-icon">
    <i class="fa-solid fa-microchip"></i>
</div>
            <span class="stat-title">Registered Devices</span>
            <h2><?= $stats['devices'] ?></h2>
            <span class="stat-description">Total registered devices</span>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon online-icon">
    <i class="fa-solid fa-wifi"></i>
</div>
            <span class="stat-title">Online Devices</span>
            <h2><?= $stats['online'] ?></h2>
            <span class="stat-description">Currently connected devices</span>
            <span class="stat-status online-status">● Online</span>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon offline-icon">
   <i class="fa-solid fa-wifi"></i>
</div>
            <span class="stat-title">Offline Devices</span>
            <h2><?= $stats['offline'] ?></h2>
            <span class="stat-description">Devices not recently connected</span>
            <span class="stat-status offline-status">● Offline</span>
        </div>

    </div>

    <div class="admin-info-card">
        <div>
            <h2>System Monitoring</h2>
            <p>
                Manage your registered users, monitor device connections,
                and review system activity through the administrator portal.
            </p>
        </div>
        <span class="monitoring-badge">RoomWise System</span>
    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
