
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$userId = (int) current_user()['user_id'];

$pageTitle = 'Device Information';
$devices = [];
$error = '';

try {
    $st = db()->prepare(
        'SELECT
            d.device_id,
            d.device_name,
            d.location,
            d.is_active,
            d.last_seen
         FROM device_assignments da
         INNER JOIN devices d
            ON d.device_id = da.device_id
         WHERE da.user_id = ?
         ORDER BY d.device_name ASC'
    );

    $st->execute([$userId]);
    $devices = $st->fetchAll();

} catch (Throwable $e) {
    error_log('RoomWise Device Information Error: ' . $e->getMessage());
    $error = 'Unable to load device information. Please try again later.';
}

function device_status(array $device): array {
    if (!(int)$device['is_active']) {
        return ['Inactive', 'status-offline'];
    }

    if (empty($device['last_seen'])) {
        return ['No Data Yet', 'status-warning'];
    }

    $lastSeen = strtotime($device['last_seen']);

    if ($lastSeen !== false && (time() - $lastSeen) <= DEVICE_OFFLINE_AFTER) {
        return ['Online', 'status-online'];
    }

    return ['Offline', 'status-offline'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <span class="device-label">ROOMWISE PORTAL</span>
        <h1>Device Information</h1>
        <p>View the details and connection status of your assigned devices.</p>
    </div>
</div>

<?php if ($error): ?>

    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>

<?php elseif (empty($devices)): ?>

    <div class="detail-card">
        <div class="empty-state">
            <i class="fa-solid fa-microchip"></i>
            <h3>No Assigned Devices</h3>
            <p>
                You currently have no devices assigned to your account.
                Please contact your administrator for assistance.
            </p>
        </div>
    </div>

<?php else: ?>

    <div class="device-info-grid">

        <?php foreach ($devices as $device): ?>
            <?php [$statusText, $statusClass] = device_status($device); ?>

            <section class="detail-card device-info-card">

                <div class="device-info-heading">
                    <div class="device-icon">
                        <i class="fa-solid fa-microchip"></i>
                    </div>

                    <span class="device-status <?= e($statusClass) ?>">
                        <?= e($statusText) ?>
                    </span>
                </div>

                <span class="device-label">DEVICE NAME</span>
                <h2><?= e($device['device_name']) ?></h2>

                <div class="device-info-details">

                    <div class="device-info-row">
                        <span>Device ID</span>
                        <strong><?= (int)$device['device_id'] ?></strong>
                    </div>

                    <div class="device-info-row">
                        <span>Location</span>
                        <strong>
                            <?= e($device['location'] ?: 'Not specified') ?>
                        </strong>
                    </div>

                    <div class="device-info-row">
                        <span>Controller</span>
                        <strong>ESP32</strong>
                    </div>

                    <div class="device-info-row">
                        <span>Connection</span>
                        <strong>Wi-Fi</strong>
                    </div>

                    <div class="device-info-row">
                        <span>Last Communication</span>
                        <strong>
                            <?php if (!empty($device['last_seen'])): ?>
                                <?= e(date('M d, Y h:i A', strtotime($device['last_seen']))) ?>
                            <?php else: ?>
                                No communication recorded
                            <?php endif; ?>
                        </strong>
                    </div>

                </div>

            </section>
        <?php endforeach; ?>

    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
