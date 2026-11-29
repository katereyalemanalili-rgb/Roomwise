
<?php

require_once __DIR__ . '/../../config/database.php';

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
    out([
        'ok' => false,
        'error' => 'POST method required.'
    ], 405);
}

// Authenticate ESP32.
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (!is_string($apiKey) || $apiKey === '') {
    out([
        'ok' => false,
        'error' => 'Missing API key.'
    ], 401);
}

$st = db()->prepare(
    'SELECT device_id
     FROM devices
     WHERE api_key = ?
       AND is_active = 1
     LIMIT 1'
);

$st->execute([$apiKey]);
$deviceId = (int) $st->fetchColumn();

if ($deviceId <= 0) {
    out([
        'ok' => false,
        'error' => 'Invalid API key or inactive device.'
    ], 401);
}

// Read JSON request.
$rawInput = file_get_contents('php://input');

if ($rawInput === false || trim($rawInput) === '') {
    out([
        'ok' => false,
        'error' => 'Empty request body.'
    ], 400);
}

$data = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
    out([
        'ok' => false,
        'error' => 'Invalid JSON format.'
    ], 400);
}

// Validate command ID.
if (
    !isset($data['command_id']) ||
    filter_var($data['command_id'], FILTER_VALIDATE_INT) === false ||
    (int) $data['command_id'] <= 0
) {
    out([
        'ok' => false,
        'error' => 'Invalid command ID.'
    ], 400);
}

$commandId = (int) $data['command_id'];

try {
    // Only acknowledge commands belonging to this device.
    // Only SENT commands can be acknowledged.
    $st = db()->prepare(
        "UPDATE device_commands
         SET command_status = 'ACKNOWLEDGED',
             acknowledged_at = NOW()
         WHERE command_id = ?
           AND device_id = ?
           AND command_status = 'SENT'"
    );

    $st->execute([$commandId, $deviceId]);

    if ($st->rowCount() > 0) {
        out([
            'ok' => true,
            'message' => 'Command acknowledged successfully.',
            'command_id' => $commandId
        ]);
    }

    // Determine why no command was updated.
    $check = db()->prepare(
        'SELECT command_status
         FROM device_commands
         WHERE command_id = ?
           AND device_id = ?
         LIMIT 1'
    );

    $check->execute([$commandId, $deviceId]);
    $status = $check->fetchColumn();

    if ($status === false) {
        out([
            'ok' => false,
            'error' => 'Command not found for this device.'
        ], 404);
    }

    if ($status === 'ACKNOWLEDGED') {
        out([
            'ok' => true,
            'message' => 'Command was already acknowledged.',
            'command_id' => $commandId
        ]);
    }

    out([
        'ok' => false,
        'error' => 'Command is not in SENT status.'
    ], 409);

} catch (Throwable $e) {
    error_log('RoomWise acknowledgment error: ' . $e->getMessage());

    out([
        'ok' => false,
        'error' => 'Unable to process command acknowledgment.'
    ], 500);
}
