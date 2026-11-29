
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle = 'System Analytics';

$devices = db()->query(
    'SELECT device_id, device_name
     FROM devices
     ORDER BY device_name'
)->fetchAll();

$users = db()->query(
    "SELECT user_id, full_name
     FROM users
     WHERE role = 'user'
     ORDER BY full_name"
)->fetchAll();

$selectedDevice = (int)($_GET['device_id'] ?? 0);
$selectedUser = (int)($_GET['user_id'] ?? 0);
$startDate = $_GET['start_date'] ?? date('Y-m-d');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

function analyticsValidDate(string $date): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

$error = '';
$stats = [
    'total' => 0,
    'avg_temp' => null,
    'avg_humidity' => null,
    'motion_count' => 0,
    'fault_count' => 0
];

$chartRows = [];

if (
    analyticsValidDate($startDate) &&
    analyticsValidDate($endDate) &&
    $startDate <= $endDate
) {
    $sql = "
        SELECT
            COUNT(*) AS total,
            AVG(sr.temperature) AS avg_temp,
            AVG(sr.humidity) AS avg_humidity,
            SUM(sr.motion_status = 1) AS motion_count,
            SUM(sr.system_state = 'FAULT') AS fault_count
        FROM sensor_readings sr
        INNER JOIN devices d ON d.device_id = sr.device_id
        WHERE sr.recorded_at >= ?
          AND sr.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
    ";

    $params = [
        $startDate . ' 00:00:00',
        $endDate
    ];

    if ($selectedDevice > 0) {
        $sql .= ' AND d.device_id = ?';
        $params[] = $selectedDevice;
    }

    if ($selectedUser > 0) {
        $sql .= "
            AND EXISTS (
                SELECT 1
                FROM device_assignments da
                WHERE da.device_id = d.device_id
                  AND da.user_id = ?
            )
        ";
        $params[] = $selectedUser;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $stats = $stmt->fetch();

    // Retrieve chart data grouped by time.
    $chartSql = "
        SELECT
            DATE_FORMAT(sr.recorded_at, '%Y-%m-%d %H:%i') AS reading_time,
            AVG(sr.temperature) AS temperature,
            AVG(sr.humidity) AS humidity
        FROM sensor_readings sr
        INNER JOIN devices d ON d.device_id = sr.device_id
        WHERE sr.recorded_at >= ?
          AND sr.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
    ";

    $chartParams = [
        $startDate . ' 00:00:00',
        $endDate
    ];

    if ($selectedDevice > 0) {
        $chartSql .= ' AND d.device_id = ?';
        $chartParams[] = $selectedDevice;
    }

    if ($selectedUser > 0) {
        $chartSql .= "
            AND EXISTS (
                SELECT 1
                FROM device_assignments da
                WHERE da.device_id = d.device_id
                  AND da.user_id = ?
            )
        ";
        $chartParams[] = $selectedUser;
    }

    $chartSql .= "
        GROUP BY DATE_FORMAT(sr.recorded_at, '%Y-%m-%d %H:%i')
        ORDER BY MIN(sr.recorded_at)
        LIMIT 500
    ";

    $chartStmt = db()->prepare($chartSql);
    $chartStmt->execute($chartParams);
    $chartRows = $chartStmt->fetchAll();

} else {
    $error = 'Please select a valid date range.';
}

$labels = array_column($chartRows, 'reading_time');
$temperatures = array_map(
    fn($r) => $r['temperature'] === null ? null : (float)$r['temperature'],
    $chartRows
);
$humidities = array_map(
    fn($r) => $r['humidity'] === null ? null : (float)$r['humidity'],
    $chartRows
);

require __DIR__ . '/../includes/header.php';
?>

<div class="user-dashboard">

    <div class="user-welcome">
        <div>
            <span class="portal-label">ROOMWISE | ADMIN PORTAL</span>
            <h1>System Analytics</h1>
            <p>Monitor and analyze sensor data across RoomWise devices.</p>
        </div>
    </div>

    <div class="device-details-card">
        <h3>Analytics Filters</h3>

        <form method="GET">

            <div class="device-details-grid">

                <div class="device-detail">
                    <label for="device_id">Device</label>
                    <select name="device_id" id="device_id">
                        <option value="0">All Devices</option>

                        <?php foreach ($devices as $device): ?>
                            <option
                                value="<?= (int)$device['device_id'] ?>"
                                <?= $selectedDevice === (int)$device['device_id'] ? 'selected' : '' ?>
                            >
                                <?= e($device['device_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="device-detail">
                    <label for="user_id">Assigned User</label>
                    <select name="user_id" id="user_id">
                        <option value="0">All Users</option>

                        <?php foreach ($users as $user): ?>
                            <option
                                value="<?= (int)$user['user_id'] ?>"
                                <?= $selectedUser === (int)$user['user_id'] ? 'selected' : '' ?>
                            >
                                <?= e($user['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="device-detail">
                    <label for="start_date">Start Date</label>
                    <input
                        type="date"
                        name="start_date"
                        id="start_date"
                        value="<?= e($startDate) ?>"
                        required
                    >
                </div>

                <div class="device-detail">
                    <label for="end_date">End Date</label>
                    <input
                        type="date"
                        name="end_date"
                        id="end_date"
                        value="<?= e($endDate) ?>"
                        required
                    >
                </div>

            </div>

            <button type="submit">Apply Filters</button>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="no-device-card">
            <?= e($error) ?>
        </div>
    <?php else: ?>

        <div class="dashboard-section-heading">
            <div>
                <h2>System Overview</h2>
                <p>Summary of readings within the selected filters.</p>
            </div>
        </div>

        <div class="user-sensor-grid">

            <div class="user-sensor-card">
                <span class="sensor-title">Total Readings</span>
                <div class="sensor-reading">
                    <?= number_format((int)$stats['total']) ?>
                </div>
            </div>

            <div class="user-sensor-card">
                <span class="sensor-title">Average Temperature</span>
                <div class="sensor-reading">
                    <?= $stats['avg_temp'] !== null
                        ? number_format((float)$stats['avg_temp'], 1) . ' °C'
                        : '--' ?>
                </div>
            </div>

            <div class="user-sensor-card">
                <span class="sensor-title">Average Humidity</span>
                <div class="sensor-reading">
                    <?= $stats['avg_humidity'] !== null
                        ? number_format((float)$stats['avg_humidity'], 1) . ' %'
                        : '--' ?>
                </div>
            </div>

            <div class="user-sensor-card">
                <span class="sensor-title">Motion Detections</span>
                <div class="sensor-reading">
                    <?= number_format((int)$stats['motion_count']) ?>
                </div>
            </div>

            <div class="user-sensor-card">
                <span class="sensor-title">Fault Records</span>
                <div class="sensor-reading">
                    <?= number_format((int)$stats['fault_count']) ?>
                </div>
            </div>

        </div>

        <div class="dashboard-section-heading">
            <div>
                <h2>System-wide Trends</h2>
                <p>Average temperature and humidity over time.</p>
            </div>
        </div>

        <div class="device-details-card">
            <h3>Temperature Trend</h3>
            <canvas id="adminTemperatureChart"></canvas>
        </div>

        <div class="device-details-card">
            <h3>Humidity Trend</h3>
            <canvas id="adminHumidityChart"></canvas>
        </div>

        <?php if (!$chartRows): ?>
            <p>No sensor readings found for the selected filters.</p>
        <?php else: ?>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

            <script>
                const labels = <?= json_encode(
                    $labels,
                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                ) ?>;

                const temperatures = <?= json_encode($temperatures) ?>;
                const humidities = <?= json_encode($humidities) ?>;

                function createAdminChart(id, title, values, unit) {
                    new Chart(document.getElementById(id), {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: title,
                                data: values,
                                borderColor: '#7b1e32',
                                backgroundColor: 'rgba(123, 30, 50, 0.12)',
                                borderWidth: 2,
                                tension: 0.3,
                                fill: true,
                                spanGaps: true
                            }]
                        },
                        options: {
                            responsive: true,
                            interaction: {
                                intersect: false,
                                mode: 'index'
                            },
                            scales: {
                                x: {
                                    title: {
                                        display: true,
                                        text: 'Recorded Date and Time'
                                    }
                                },
                                y: {
                                    title: {
                                        display: true,
                                        text: unit
                                    }
                                }
                            }
                        }
                    });
                }

                createAdminChart(
                    'adminTemperatureChart',
                    'Average Temperature',
                    temperatures,
                    'Temperature (°C)'
                );

                createAdminChart(
                    'adminHumidityChart',
                    'Average Humidity',
                    humidities,
                    'Humidity (%)'
                );
            </script>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
