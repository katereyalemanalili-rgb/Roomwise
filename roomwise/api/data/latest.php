
<?php

require_once __DIR__ . '/../../includes/auth.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_out([
        'ok' => false,
        'error' => 'GET method required.'
    ], 405);
}

// Confirm the user is logged in.
if (!current_user()) {
    json_out([
        'ok' => false,
        'error' => 'Not logged in.'
    ], 401);
}

// Validate device ID.
$deviceId = filter_input(INPUT_GET, 'device_id', FILTER_VALIDATE_INT);

if (!$deviceId || $deviceId <= 0) {
    json_out([
        'ok' => false,
        'error' => 'Invalid device ID.'
    ], 400);
}

// Check whether the user is allowed to access this device.
if (!user_can_access_device((int) $deviceId)) {
    json_out([
        'ok' => false,
        'error' => 'You are not authorized to access this device.'
    ], 403);
}

try {
    // Get device connection information.
    $st = db()->prepare(
        'SELECT device_id, last_seen, is_active
         FROM devices
         WHERE device_id = ?
         LIMIT 1'
    );

    $st->execute([$deviceId]);
    $device = $st->fetch();

    if (!$device) {
        json_out([
            'ok' => false,
            'error' => 'Device not found.'
        ], 404);
    }

    // Get the latest sensor reading.
    $st = db()->prepare(
        'SELECT temperature, humidity, brightness,
                motion_status, light_status, system_state,
                recorded_at
         FROM sensor_readings
         WHERE device_id = ?
         ORDER BY recorded_at DESC
         LIMIT 1'
    );

    $st->execute([$deviceId]);
    $reading = $st->fetch() ?: null;

    // Determine device connection status.
    $lastSeen = $device['last_seen'];
    $online = false;

    if (
        (int) $device['is_active'] === 1 &&
        !empty($lastSeen)
    ) {
        $lastSeenTime = strtotime($lastSeen);

        if ($lastSeenTime !== false) {
            $online = (time() - $lastSeenTime) <= DEVICE_OFFLINE_AFTER;
        }
    }

    json_out([
        'ok' => true,
        'online' => $online,
        'last_seen' => $lastSeen,
        'reading' => $reading
    ]);

} catch (Throwable $e) {
    error_log('RoomWise latest data error: ' . $e->getMessage());

    json_out([
        'ok' => false,
        'error' => 'Unable to retrieve device readings.'
    ], 500);
}
