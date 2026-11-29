
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$userId = (int) current_user()['user_id'];

// Get only devices assigned to this user.
$deviceStmt = db()->prepare(
    'SELECT d.device_id, d.device_name, d.location
     FROM devices d
     INNER JOIN device_assignments a ON a.device_id = d.device_id
     WHERE a.user_id = ?
     ORDER BY d.device_name'
);

$deviceStmt->execute([$userId]);
$devices = $deviceStmt->fetchAll();

$selectedDevice = (int) ($_GET['device_id'] ?? 0);
$startDate = $_GET['start_date'] ?? date('Y-m-d');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

$readings = [];
$error = '';

function validDate(string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

// Load readings only after the user clicks View Readings.
if (isset($_GET['view'])) {

    if (
        !validDate($startDate) ||
        !validDate($endDate) ||
        $startDate > $endDate
    ) {
        $error = 'Please select a valid date range.';
    } else {

        // Confirm that the selected device belongs to this user.
        $accessStmt = db()->prepare(
            'SELECT 1
             FROM device_assignments
             WHERE user_id = ? AND device_id = ?'
        );

        $accessStmt->execute([$userId, $selectedDevice]);

        if (!$accessStmt->fetchColumn()) {
            $error = 'You do not have access to this device.';
        } else {

            $readingStmt = db()->prepare(
                'SELECT temperature, humidity, brightness,
                        motion_status, light_status,
                        system_state, recorded_at
                 FROM sensor_readings
                 WHERE device_id = ?
                   AND recorded_at >= ?
                   AND recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
                 ORDER BY recorded_at DESC
                 LIMIT 500'
            );

            $readingStmt->execute([
                $selectedDevice,
                $startDate . ' 00:00:00',
                $endDate
            ]);

            $readings = $readingStmt->fetchAll();
        }
    }
}

$pageTitle = 'Historical Readings';
require __DIR__ . '/../includes/header.php';
?>

<div class="user-dashboard">

    <div class="user-welcome">
        <div>
            <span class="portal-label">ROOMWISE | USER PORTAL</span>
            <h1>Historical Readings</h1>
            <p>View and review your classroom's previous sensor readings.</p>
        </div>
    </div>

    <div class="device-details-card">

        <h3>Filter Readings</h3>

        <form method="GET" action="">

            <div class="device-details-grid">

                <div class="device-detail">
                    <label for="device_id">Select Device</label>

                    <select name="device_id" id="device_id" required>
                        <option value="">Choose a device</option>

                        <?php foreach ($devices as $device): ?>
                            <option
                                value="<?= (int) $device['device_id'] ?>"
                                <?= $selectedDevice === (int) $device['device_id'] ? 'selected' : '' ?>
                            >
                                <?= e($device['device_name']) ?>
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

            <button type="submit" name="view" value="1">
                View Readings
            </button>

        </form>

    </div>

    <?php if ($error): ?>

        <div class="no-device-card">
            <p><?= e($error) ?></p>
        </div>

    <?php elseif (isset($_GET['view'])): ?>

        <div class="dashboard-section-heading">
            <div>
                <h2>Reading Records</h2>
                <p>
                    <?= count($readings) ?> record(s) found.
                    Showing up to 500 records.
                </p>
            </div>
        </div>

        <?php if (!$readings): ?>

            <div class="no-device-card">
                <h2>No Readings Found</h2>
                <p>No sensor records were found for the selected device and date range.</p>
            </div>

        <?php else: ?>

            <div class="device-details-card" style="overflow-x: auto;">

                <table style="width: 100%; border-collapse: collapse; min-width: 850px;">

                    <thead>
                        <tr>
                            <th>Temperature</th>
                            <th>Humidity</th>
                            <th>Brightness</th>
                            <th>Movement</th>
                            <th>Light</th>
                            <th>System State</th>
                            <th>Recorded At</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($readings as $reading): ?>

                            <tr>
                                <td>
                                    <?= $reading['temperature'] !== null
                                        ? e((string) $reading['temperature']) . ' °C'
                                        : '--' ?>
                                </td>

                                <td>
                                    <?= $reading['humidity'] !== null
                                        ? e((string) $reading['humidity']) . ' %'
                                        : '--' ?>
                                </td>

                                <td>
                                    <?php
                                    if ($reading['brightness'] === null) {
                                        echo '--';
                                    } else {
                                        echo (int) $reading['brightness'] >= 2048
                                            ? 'Bright'
                                            : 'Dark';
                                    }
                                    ?>
                                </td>

                                <td>
                                    <?= (int) $reading['motion_status'] === 1
                                        ? 'Detected'
                                        : 'None' ?>
                                </td>

                                <td>
                                    <?= (int) $reading['light_status'] === 1
                                        ? 'ON'
                                        : 'OFF' ?>
                                </td>

                                <td><?= e($reading['system_state']) ?></td>

                                <td><?= e($reading['recorded_at']) ?></td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

          
            </div>

            <!-- Historical Charts -->
            <div class="dashboard-section-heading">
                <div>
                    <h2>Visual Analytics</h2>
                    <p>Track changes in your classroom environment.</p>
                </div>
            </div>

            <div class="device-details-card">
                <h3>Temperature Trend</h3>
                <canvas id="temperatureChart"></canvas>
            </div>

            <div class="device-details-card">
                <h3>Humidity Trend</h3>
                <canvas id="humidityChart"></canvas>
            </div>

            <div class="device-details-card">
                <h3>Brightness Trend</h3>
                <canvas id="brightnessChart"></canvas>
            </div>

            <?php
            $chartReadings = array_reverse($readings);

            $chartLabels = array_column($chartReadings, 'recorded_at');
            $temperatureData = array_map(
                fn($r) => $r['temperature'] === null ? null : (float)$r['temperature'],
                $chartReadings
            );
            $humidityData = array_map(
                fn($r) => $r['humidity'] === null ? null : (float)$r['humidity'],
                $chartReadings
            );
            $brightnessData = array_map(
                fn($r) => $r['brightness'] === null ? null : (int)$r['brightness'],
                $chartReadings
            );
            ?>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

            <script>
                const labels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
                const temperatures = <?= json_encode($temperatureData) ?>;
                const humidity = <?= json_encode($humidityData) ?>;
                const brightness = <?= json_encode($brightnessData) ?>;

                function createRoomChart(canvasId, label, values, unit) {
                    const canvas = document.getElementById(canvasId);

                    new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: label,
                                data: values,
                                borderWidth: 2,
                                tension: 0.3,
                                spanGaps: true,
                                fill: false
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: true,
                            interaction: {
                                intersect: false,
                                mode: 'index'
                            },
                            plugins: {
                                legend: {
                                    display: true
                                }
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

                createRoomChart(
                    'temperatureChart',
                    'Temperature',
                    temperatures,
                    'Temperature (°C)'
                );

                createRoomChart(
                    'humidityChart',
                    'Humidity',
                    humidity,
                    'Humidity (%)'
                );

                createRoomChart(
                    'brightnessChart',
                    'Brightness',
                    brightness,
                    'Brightness Sensor Value'
                );
            </script>

        <?php endif; ?>

    <?php endif; ?>


</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
