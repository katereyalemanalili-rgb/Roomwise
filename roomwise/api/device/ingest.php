
<?php

require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Only accept POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    out(['ok' => false, 'error' => 'POST method required.'], 405);
}

// Limit request size to 10 KB.
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($contentLength > 10240) {
    out(['ok' => false, 'error' => 'Request is too large.'], 413);
}

// Authenticate ESP32 using its device API key.
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (!is_string($apiKey) || $apiKey === '') {
    out(['ok' => false, 'error' => 'Missing API key.'], 401);
}

$st = db()->prepare(
    'SELECT device_id
     FROM devices
     WHERE api_key = ? AND is_active = 1
     LIMIT 1'
);
$st->execute([$apiKey]);

$deviceId = (int) $st->fetchColumn();

if ($deviceId <= 0) {
    out(['ok' => false, 'error' => 'Invalid API key or inactive device.'], 401);
}

// Read and validate JSON.
$rawInput = file_get_contents('php://input');

if ($rawInput === false || trim($rawInput) === '') {
    out(['ok' => false, 'error' => 'Empty request body.'], 400);
}

$data = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
    out(['ok' => false, 'error' => 'Invalid JSON format.'], 400);
}

// Required fields.
$requiredFields = [
    'temperature',
    'humidity',
    'brightness',
    'motion',
    'light_status',
    'system_state'
];

foreach ($requiredFields as $field) {
    if (!array_key_exists($field, $data)) {
        out([
            'ok' => false,
            'error' => "Missing required field: {$field}"
        ], 400);
    }
}

// Validate temperature.
// NULL and 0 are treated as invalid DHT11 readings.
$temp = null;

if ($data['temperature'] !== null) {
    if (
        !is_numeric($data['temperature']) ||
        !is_finite((float) $data['temperature'])
    ) {
        out(['ok' => false, 'error' => 'Invalid temperature value.'], 400);
    }

    $value = (float) $data['temperature'];

    if ($value < -10 || $value > 80) {
        out(['ok' => false, 'error' => 'Temperature out of range.'], 400);
    }

    if ($value !== 0.0) {
        $temp = $value;
    }
}

// Validate humidity.
// NULL and 0 are treated as invalid DHT11 readings.
$hum = null;

if ($data['humidity'] !== null) {
    if (
        !is_numeric($data['humidity']) ||
        !is_finite((float) $data['humidity'])
    ) {
        out(['ok' => false, 'error' => 'Invalid humidity value.'], 400);
    }

    $value = (float) $data['humidity'];

    if ($value < 0 || $value > 100) {
        out(['ok' => false, 'error' => 'Humidity out of range.'], 400);
    }

    if ($value > 0) {
        $hum = $value;
    }
}

// Validate brightness.
$bright = filter_var($data['brightness'], FILTER_VALIDATE_INT);

if ($bright === false || $bright < 0 || $bright > 4095) {
    out(['ok' => false, 'error' => 'Invalid brightness value.'], 400);
}

// Validate motion and light status.
$motion = filter_var($data['motion'], FILTER_VALIDATE_INT);
$light = filter_var($data['light_status'], FILTER_VALIDATE_INT);

if (!in_array($motion, [0, 1], true)) {
    out(['ok' => false, 'error' => 'Invalid motion value.'], 400);
}

if (!in_array($light, [0, 1], true)) {
    out(['ok' => false, 'error' => 'Invalid light status.'], 400);
}

// Validate system state.
$state = $data['system_state'];

if (!is_string($state) || !in_array($state, ['IDLE', 'ACTIVE', 'FAULT'], true)) {
    out(['ok' => false, 'error' => 'Invalid system state.'], 400);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    // Save sensor readings. Invalid DHT11 values are stored as SQL NULL.
    $st = $pdo->prepare(
        'INSERT INTO sensor_readings
        (device_id, temperature, humidity, brightness,
         motion_status, light_status, system_state)
        VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    $st->execute([
        $deviceId,
        $temp,
        $hum,
        $bright,
        $motion,
        $light,
        $state
    ]);

    // Update device connection.
    $pdo->prepare(
        'UPDATE devices
         SET last_seen = NOW()
         WHERE device_id = ?'
    )->execute([$deviceId]);

    // Retrieve device settings.
    $st = $pdo->prepare(
        'SELECT brightness_threshold,
                inactivity_timeout,
                automatic_mode,
                temperature_threshold
         FROM device_settings
         WHERE device_id = ?'
    );
    $st->execute([$deviceId]);

    $settings = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    // Generate SENSOR_FAULT alert only if no unresolved one exists.
    $faultCheck = $pdo->prepare(
        'SELECT alert_id
         FROM alerts
         WHERE device_id = ?
           AND alert_type = ?
           AND is_resolved = 0
         LIMIT 1'
    );
    $faultCheck->execute([$deviceId, 'SENSOR_FAULT']);

    if ($state === 'FAULT') {
        if (!$faultCheck->fetch()) {
            $pdo->prepare(
                'INSERT INTO alerts (device_id, alert_type, message)
                 VALUES (?, ?, ?)'
            )->execute([
                $deviceId,
                'SENSOR_FAULT',
                'Device reported FAULT state.'
            ]);
        }
    } else {
        $pdo->prepare(
            'UPDATE alerts
             SET is_resolved = 1
             WHERE device_id = ?
               AND alert_type = ?
               AND is_resolved = 0'
        )->execute([$deviceId, 'SENSOR_FAULT']);
    }

    // Handle high-temperature alerts only with valid temperature data.
    if ($settings && $temp !== null && $state !== 'FAULT') {
        $temperatureThreshold = (float) $settings['temperature_threshold'];
        $resetTemperature = $temperatureThreshold - 2.0;

        if ($temp >= $temperatureThreshold) {
            $check = $pdo->prepare(
                'SELECT alert_id
                 FROM alerts
                 WHERE device_id = ?
                   AND alert_type = ?
                   AND is_resolved = 0
                 LIMIT 1'
            );

            $check->execute([$deviceId, 'HIGH_TEMPERATURE']);

            if (!$check->fetch()) {
                $pdo->prepare(
                    'INSERT INTO alerts (device_id, alert_type, message)
                     VALUES (?, ?, ?)'
                )->execute([
                    $deviceId,
                    'HIGH_TEMPERATURE',
                    "High temperature detected: {$temp}°C. Warning threshold: {$temperatureThreshold}°C."
                ]);

                log_activity(
                    null,
                    'HIGH_TEMPERATURE_ALERT',
                    "Device ID {$deviceId}: {$temp}°C"
                );
            }
        } elseif ($temp <= $resetTemperature) {
            $pdo->prepare(
                'UPDATE alerts
                 SET is_resolved = 1
                 WHERE device_id = ?
                   AND alert_type = ?
                   AND is_resolved = 0'
            )->execute([$deviceId, 'HIGH_TEMPERATURE']);
        }
    }

    // Retrieve pending commands.
    $st = $pdo->prepare(
        "SELECT command_id, command_type, command_value
         FROM device_commands
         WHERE device_id = ?
           AND command_status IN ('PENDING', 'SENT')
         ORDER BY command_id"
    );
    $st->execute([$deviceId]);

    $commands = $st->fetchAll(PDO::FETCH_ASSOC);

    // Mark pending commands as sent.
    $pdo->prepare(
        "UPDATE device_commands
         SET command_status = 'SENT'
         WHERE device_id = ?
           AND command_status = 'PENDING'"
    )->execute([$deviceId]);

    $pdo->commit();

    out([
        'ok' => true,
        'settings' => $settings,
        'commands' => $commands
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('RoomWise ingest error: ' . $e->getMessage());

    out([
        'ok' => false,
        'error' => 'Unable to process device readings. Please try again.'
    ], 500);
}
