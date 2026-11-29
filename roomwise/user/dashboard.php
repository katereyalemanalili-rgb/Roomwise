
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$st = db()->prepare(
    'SELECT d.device_id, d.device_name, d.location
     FROM devices d
     JOIN device_assignments a ON a.device_id = d.device_id
     WHERE a.user_id = ?'
);

$st->execute([current_user()['user_id']]);
$devices = $st->fetchAll();

$pageTitle = 'My Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="user-dashboard">

    <div class="user-welcome">
        <div>
            <span class="portal-label">ROOMWISE | USER PORTAL</span>
            <h1>My Dashboard</h1>
            <p>Welcome! Here's an overview of your assigned room monitoring device.</p>
        </div>
    </div>

    <div class="dashboard-section-heading">
        <div>
            <h2>My Assigned Devices</h2>
            <p>Monitor your classroom environment in real time.</p>
        </div>
    </div>

    <?php if (!$devices): ?>

        <div class="no-device-card">
            <div class="no-device-icon">!</div>
            <h2>No Device Assigned</h2>
            <p>
                You don't have an assigned RoomWise device yet.
                Please contact your administrator for assistance.
            </p>
        </div>

    <?php endif; ?>

    <?php foreach ($devices as $d): ?>

        <section class="user-device-section" data-device-id="<?= (int)$d['device_id'] ?>">

            <div class="device-heading">
                <div>
                    <span class="device-label">MONITORED DEVICE</span>
                    <h2><?= e($d['device_name']) ?></h2>
                    <p><?= e($d['location']) ?></p>
                </div>

                <div class="device-connection">
                    <span class="connection-dot"></span>
                    <span class="js-status">Checking...</span>
                </div>
            </div>

            <div class="user-sensor-grid">

                <div class="user-sensor-card">
                    <div class="sensor-icon temperature-icon">°C</div>
                    <span class="sensor-title">Temperature</span>
                    <div class="sensor-reading">
                        <span class="js-temp">--</span>
                        <small>°C</small>
                    </div>
                    <span class="sensor-description">Room temperature</span>
                </div>

                <div class="user-sensor-card">
                    <div class="sensor-icon humidity-icon">%</div>
                    <span class="sensor-title">Humidity</span>
                    <div class="sensor-reading">
                        <span class="js-hum">--</span>
                        <small>%</small>
                    </div>
                    <span class="sensor-description">Humidity level</span>
                </div>

                <div class="user-sensor-card">
                    <div class="sensor-icon brightness-icon">☀</div>
                    <span class="sensor-title">Brightness</span>
                    <div class="sensor-reading">
                        <span class="js-bright">--</span>
                    </div>
                    <span class="sensor-description">Light sensor reading</span>
                </div>

                <div class="user-sensor-card">
                    <div class="sensor-icon motion-icon">↗</div>
                    <span class="sensor-title">Movement</span>
                    <div class="sensor-reading">
                        <span class="js-motion">--</span>
                    </div>
                    <span class="sensor-description">Motion detection</span>
                </div>

            </div>

            <div class="device-details-card">

                <h3>Device Information</h3>

                <div class="device-details-grid">

                    <div class="device-detail">
                        <span>Light Status</span>
                        <strong class="js-light">--</strong>
                    </div>

                    <div class="device-detail">
                        <span>Operating State</span>
                        <strong class="js-state">--</strong>
                    </div>

                    <div class="device-detail">
                        <span>Last Update</span>
                        <strong class="js-time">--</strong>
                    </div>

                </div>

            </div>

        </section>

    <?php endforeach; ?>

</div>

<script src="<?= BASE_URL ?>/assets/js/dashboard.js"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
