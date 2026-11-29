
<?php

require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$userId = (int) current_user()['user_id'];
$pageTitle = 'Device Settings';

$success = '';
$error = '';

// Get devices assigned to this user.
$st = db()->prepare(
    'SELECT d.device_id, d.device_name, d.location
     FROM devices d
     INNER JOIN device_assignments da
        ON da.device_id = d.device_id
     WHERE da.user_id = ?
       AND d.is_active = 1
     ORDER BY d.device_name'
);
$st->execute([$userId]);
$devices = $st->fetchAll();

// Determine selected device.
$selectedDeviceId = (int) (
    $_POST['device_id'] ?? $_GET['device_id'] ?? 0
);

if ($selectedDeviceId <= 0 && !empty($devices)) {
    $selectedDeviceId = (int) $devices[0]['device_id'];
}

$selectedDevice = null;

foreach ($devices as $device) {
    if ((int) $device['device_id'] === $selectedDeviceId) {
        $selectedDevice = $device;
        break;
    }
}

// Process settings form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } elseif (!$selectedDevice) {
        $error = 'You are not authorized to modify this device.';

    } else {

        $brightness = filter_var(
            $_POST['brightness_threshold'] ?? null,
            FILTER_VALIDATE_INT
        );

        $timeout = filter_var(
            $_POST['inactivity_timeout'] ?? null,
            FILTER_VALIDATE_INT
        );

        $temperatureThreshold = filter_var(
            $_POST['temperature_threshold'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $autoMode = $_POST['automatic_mode'] ?? '';

        if (
            $brightness === false ||
            $brightness < 0 ||
            $brightness > 4095
        ) {
            $error = 'Brightness threshold must be between 0 and 4095.';

        } elseif (
            $timeout === false ||
            $timeout < 5 ||
            $timeout > 3600
        ) {
            $error = 'Inactivity timeout must be between 5 and 3600 seconds.';

        } elseif (!in_array($autoMode, ['0', '1'], true)) {
            $error = 'Please select a valid automatic mode.';

        } elseif (
            $temperatureThreshold === false ||
            !is_finite((float) $temperatureThreshold) ||
            $temperatureThreshold < 20 ||
            $temperatureThreshold > 60
        ) {
            $error = 'Temperature threshold must be between 20°C and 60°C.';

        } else {

            $pdo = db();

            try {
                $pdo->beginTransaction();

                // Lock and retrieve existing settings.
                $st = $pdo->prepare(
                    'SELECT brightness_threshold,
                            inactivity_timeout,
                            automatic_mode,
                            temperature_threshold
                     FROM device_settings
                     WHERE device_id = ?
                     FOR UPDATE'
                );

                $st->execute([$selectedDeviceId]);
                $oldSettings = $st->fetch();

                if (!$oldSettings) {
                    throw new Exception(
                        'Device settings record not found.'
                    );
                }

                // Compare old and new settings.
                $newSettings = [
                    'BRIGHTNESS_THRESHOLD' => [
                        'old' => (int) $oldSettings['brightness_threshold'],
                        'new' => $brightness
                    ],
                    'INACTIVITY_TIMEOUT' => [
                        'old' => (int) $oldSettings['inactivity_timeout'],
                        'new' => $timeout
                    ],
                    'AUTO_MODE' => [
                        'old' => (int) $oldSettings['automatic_mode'],
                        'new' => (int) $autoMode
                    ],
                    'TEMPERATURE_THRESHOLD' => [
                        'old' => (float) $oldSettings['temperature_threshold'],
                        'new' => (float) $temperatureThreshold
                    ]
                ];

                // Update database settings.
                $st = $pdo->prepare(
                    'UPDATE device_settings
                     SET brightness_threshold = ?,
                         inactivity_timeout = ?,
                         automatic_mode = ?,
                         temperature_threshold = ?
                     WHERE device_id = ?'
                );

                $st->execute([
                    $brightness,
                    $timeout,
                    (int) $autoMode,
                    $temperatureThreshold,
                    $selectedDeviceId
                ]);

                // Create commands only for changed settings.
                $commandSt = $pdo->prepare(
                    "INSERT INTO device_commands
                     (device_id, requested_by, command_type,
                      command_value, command_status)
                     VALUES (?, ?, ?, ?, 'PENDING')"
                );

                $commandsCreated = 0;

                foreach ($newSettings as $commandType => $values) {

                    if ($values['old'] !== $values['new']) {
                        $commandSt->execute([
                            $selectedDeviceId,
                            $userId,
                            $commandType,
                            (string) $values['new']
                        ]);

                        $commandsCreated++;
                    }
                }

                // Record activity.
                log_activity(
                    $userId,
                    'UPDATE_DEVICE_SETTINGS',
                    'Updated settings for device ID '
                    . $selectedDeviceId
                    . '. Commands created: '
                    . $commandsCreated
                );

                $pdo->commit();

                $_SESSION['settings_success'] =
                    $commandsCreated > 0
                    ? 'Settings saved! Your device will receive the changes during its next connection.'
                    : 'Settings saved. No changes were needed.';

                header(
                    'Location: ' . BASE_URL
                    . '/user/settings.php?device_id='
                    . $selectedDeviceId
                );
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'RoomWise settings update error: '
                    . $e->getMessage()
                );

                $error = 'Unable to save settings. Please try again.';
            }
        }
    }
}

// Display success message after redirect.
if (isset($_SESSION['settings_success'])) {
    $success = $_SESSION['settings_success'];
    unset($_SESSION['settings_success']);
}

// Retrieve selected device settings and command history.
$settings = null;
$commands = [];

if ($selectedDevice) {

    $st = db()->prepare(
        'SELECT brightness_threshold,
                inactivity_timeout,
                automatic_mode,
                temperature_threshold
         FROM device_settings
         WHERE device_id = ?'
    );

    $st->execute([$selectedDeviceId]);
    $settings = $st->fetch();

    $st = db()->prepare(
        'SELECT command_type,
                command_value,
                command_status,
                created_at,
                acknowledged_at
         FROM device_commands
         WHERE device_id = ?
         ORDER BY command_id DESC
         LIMIT 10'
    );

    $st->execute([$selectedDeviceId]);
    $commands = $st->fetchAll();
}

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Device Settings</h1>
        <p>Manage the settings of your assigned classroom device.</p>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        <?= e($success) ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<?php if (empty($devices)): ?>

    <div class="card">
        <p>No active devices are currently assigned to your account.</p>
    </div>

<?php elseif (!$selectedDevice): ?>

    <div class="card">
        <p>Please select a valid assigned device.</p>
    </div>

<?php elseif (!$settings): ?>

    <div class="card">
        <p>No settings record exists for this device.</p>
        <p>Please contact your administrator.</p>
    </div>

<?php else: ?>

    <div class="card">
        <h2><?= e($selectedDevice['device_name']) ?></h2>
        <p><?= e($selectedDevice['location']) ?></p>

        <form method="GET">
            <label for="device_id">Select Device</label>

            <select
                name="device_id"
                id="device_id"
                onchange="this.form.submit()"
            >
                <?php foreach ($devices as $device): ?>
                    <option
                        value="<?= (int) $device['device_id'] ?>"
                        <?= (int) $device['device_id'] === $selectedDeviceId
                            ? 'selected' : '' ?>
                    >
                        <?= e($device['device_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="card">
        <h2>Configure Device</h2>
        <p>Changes will be sent to your ESP32 during its next data update.</p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="device_id"
                value="<?= $selectedDeviceId ?>"
            >

            <div class="form-group">
                <label for="brightness_threshold">
                    Brightness Threshold
                </label>

                <input
                    type="number"
                    id="brightness_threshold"
                    name="brightness_threshold"
                    min="0"
                    max="4095"
                    required
                    value="<?= (int) $settings['brightness_threshold'] ?>"
                >

                <small>Allowed range: 0–4095.</small>
            </div>

            <div class="form-group">
                <label for="inactivity_timeout">
                    Inactivity Timeout (seconds)
                </label>

                <input
                    type="number"
                    id="inactivity_timeout"
                    name="inactivity_timeout"
                    min="5"
                    max="3600"
                    required
                    value="<?= (int) $settings['inactivity_timeout'] ?>"
                >

                <small>Allowed range: 5–3600 seconds.</small>
            </div>

            <div class="form-group">
                <label for="temperature_threshold">
                    High Temperature Warning (°C)
                </label>

                <input
                    type="number"
                    step="0.1"
                    id="temperature_threshold"
                    name="temperature_threshold"
                    min="20"
                    max="60"
                    required
                    value="<?= e((string) $settings['temperature_threshold']) ?>"
                >

                <small>
                    RoomWise will trigger a warning when the temperature reaches this value.
                </small>
            </div>

            <div class="form-group">
                <label for="automatic_mode">Automatic Mode</label>

                <select name="automatic_mode" id="automatic_mode">
                    <option
                        value="1"
                        <?= (int) $settings['automatic_mode'] === 1
                            ? 'selected' : '' ?>
                    >
                        Enabled
                    </option>

                    <option
                        value="0"
                        <?= (int) $settings['automatic_mode'] === 0
                            ? 'selected' : '' ?>
                    >
                        Disabled
                    </option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">
                Save Settings
            </button>

        </form>
    </div>

    <div class="card">
        <h2>Device Command History</h2>
        <p>Check whether your ESP32 has received and acknowledged changes.</p>

        <?php if (empty($commands)): ?>

            <p>No commands have been sent to this device yet.</p>

        <?php else: ?>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Command</th>
                            <th>Value</th>
                            <th>Status</th>
                            <th>Requested</th>
                            <th>Acknowledged</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($commands as $command): ?>
                            <tr>
                                <td><?= e($command['command_type']) ?></td>
                                <td><?= e($command['command_value']) ?></td>
                                <td><?= e($command['command_status']) ?></td>
                                <td><?= e($command['created_at']) ?></td>
                                <td>
                                    <?= e(
                                        $command['acknowledged_at']
                                        ?? 'Waiting for device'
                                    ) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
