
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

require_role('user');

$userId = (int) current_user()['user_id'];

try {

    // Retrieve alerts from the user's assigned devices.
    $st = db()->prepare(
        'SELECT a.alert_id,
                a.alert_type,
                a.message,
                a.is_resolved,
                a.created_at,
                d.device_name,
                d.location
         FROM alerts a
         INNER JOIN devices d
            ON a.device_id = d.device_id
         INNER JOIN device_assignments da
            ON d.device_id = da.device_id
         WHERE da.user_id = ?
         ORDER BY a.created_at DESC
         LIMIT 100'
    );

    $st->execute([$userId]);
    $alerts = $st->fetchAll();

    // Count unresolved alerts for assigned devices.
    $countSt = db()->prepare(
        'SELECT COUNT(*)
         FROM alerts a
         INNER JOIN device_assignments da
            ON a.device_id = da.device_id
         WHERE da.user_id = ?
           AND a.is_resolved = 0'
    );

    $countSt->execute([$userId]);

    json_out([
        'ok' => true,
        'alerts' => $alerts,
        'unresolved_count' => (int) $countSt->fetchColumn()
    ]);

} catch (Throwable $e) {

    error_log(
        'RoomWise user alerts error: ' . $e->getMessage()
    );

    json_out([
        'ok' => false,
        'error' => 'Unable to retrieve alerts.'
    ], 500);
}
