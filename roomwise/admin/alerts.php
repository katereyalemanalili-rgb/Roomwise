
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle = 'System Alerts';

$error = '';
$success = '';

// Mark an alert as resolved or unresolved.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $alertId = (int)($_POST['alert_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($alertId <= 0 || !in_array($action, ['resolve', 'reopen'], true)) {
            $error = 'Invalid alert action.';
        } else {
            $newStatus = $action === 'resolve' ? 1 : 0;

            $stmt = db()->prepare(
                'UPDATE alerts SET is_resolved = ?
                 WHERE alert_id = ?'
            );

            $stmt->execute([$newStatus, $alertId]);

            log_activity(
                (int)current_user()['user_id'],
                $newStatus ? 'RESOLVE_ALERT' : 'REOPEN_ALERT',
                'Alert ID: ' . $alertId
            );

            $success = $newStatus
                ? 'Alert marked as resolved.'
                : 'Alert reopened.';
        }
    }
}

// Get all system alerts.
$alerts = db()->query(
    'SELECT a.alert_id, a.alert_type, a.message,
            a.is_resolved, a.created_at,
            d.device_name, d.location
     FROM alerts a
     INNER JOIN devices d ON d.device_id = a.device_id
     ORDER BY a.created_at DESC'
)->fetchAll();

$totalAlerts = count($alerts);
$unresolved = 0;
$resolved = 0;

foreach ($alerts as $alert) {
    if ((int)$alert['is_resolved'] === 1) {
        $resolved++;
    } else {
        $unresolved++;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="user-dashboard">

    <div class="user-welcome">
        <div>
            <span class="portal-label">ROOMWISE | ADMIN PORTAL</span>
            <h1>System Alerts</h1>
            <p>Monitor device faults and system notifications.</p>
        </div>
    </div>

    <div class="user-sensor-grid">

        <div class="user-sensor-card">
            <span class="sensor-title">Total Alerts</span>
            <div class="sensor-reading"><?= $totalAlerts ?></div>
        </div>

        <div class="user-sensor-card">
            <span class="sensor-title">Unresolved Alerts</span>
            <div class="sensor-reading"><?= $unresolved ?></div>
        </div>

        <div class="user-sensor-card">
            <span class="sensor-title">Resolved Alerts</span>
            <div class="sensor-reading"><?= $resolved ?></div>
        </div>

    </div>

    <?php if ($error): ?>
        <div class="no-device-card"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="no-device-card"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="dashboard-section-heading">
        <div>
            <h2>Alert Records</h2>
            <p>Alerts from all registered RoomWise devices.</p>
        </div>
    </div>

    <div class="device-details-card" style="overflow-x:auto;">

        <table style="width:100%; border-collapse:collapse; min-width:750px;">

            <thead>
                <tr>
                    <th>Device</th>
                    <th>Alert Type</th>
                    <th>Message</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($alerts as $alert): ?>

                    <tr>
                        <td>
                            <strong><?= e($alert['device_name']) ?></strong>
                            <br>
                            <small><?= e($alert['location'] ?? '') ?></small>
                        </td>

                        <td><?= e($alert['alert_type']) ?></td>

                        <td><?= e($alert['message']) ?></td>

                        <td><?= e($alert['created_at']) ?></td>

                        <td>
                            <?= (int)$alert['is_resolved'] === 1
                                ? 'RESOLVED'
                                : 'UNRESOLVED' ?>
                        </td>

                        <td>
                            <form method="POST">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="alert_id"
                                    value="<?= (int)$alert['alert_id'] ?>"
                                >

                                <?php if ((int)$alert['is_resolved'] === 1): ?>

                                    <button type="submit" name="action" value="reopen">
                                        Reopen
                                    </button>

                                <?php else: ?>

                                    <button type="submit" name="action" value="resolve">
                                        Mark Resolved
                                    </button>

                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (!$alerts): ?>
                    <tr>
                        <td colspan="6">No alerts recorded yet.</td>
                    </tr>
                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
