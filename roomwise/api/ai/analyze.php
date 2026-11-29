
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/ai.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'POST method required.'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    json_out(['ok' => false, 'message' => 'Invalid JSON request.'], 400);
}

$startDate = $input['start_date'] ?? date('Y-m-d');
$endDate = $input['end_date'] ?? date('Y-m-d');

$deviceId = isset($input['device_id']) && $input['device_id'] !== ''
    ? filter_var($input['device_id'], FILTER_VALIDATE_INT)
    : null;

if (
    !is_string($startDate) ||
    !is_string($endDate) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) ||
    !checkdate((int)substr($startDate, 5, 2), (int)substr($startDate, 8, 2), (int)substr($startDate, 0, 4)) ||
    !checkdate((int)substr($endDate, 5, 2), (int)substr($endDate, 8, 2), (int)substr($endDate, 0, 4)) ||
    $startDate > $endDate ||
    ($deviceId !== null && $deviceId === false) ||
    ($deviceId !== null && $deviceId <= 0)
) {
    json_out(['ok' => false, 'message' => 'Invalid date range or device selection.'], 422);
}

$user = current_user();
$userId = (int)$user['user_id'];
$isAdmin = $user['role'] === 'admin';

if ($deviceId !== null && !user_can_access_device((int)$deviceId)) {
    json_out(['ok' => false, 'message' => 'Device access denied.'], 403);
}

// Build the data scope.
$where = [];
$params = [];

if ($deviceId !== null) {
    $where[] = 'sr.device_id = ?';
    $params[] = (int)$deviceId;
} elseif (!$isAdmin) {
    $where[] = 'EXISTS (
        SELECT 1
        FROM device_assignments da
        WHERE da.device_id = sr.device_id
          AND da.user_id = ?
    )';
    $params[] = $userId;
}

$scope = $isAdmin
    ? ($deviceId !== null ? "Device ID {$deviceId}" : 'All system devices')
    : ($deviceId !== null ? "Assigned device ID {$deviceId}" : 'All devices assigned to the current user');

// Calculate previous equivalent date range.
$currentStart = new DateTimeImmutable($startDate);
$currentEnd = new DateTimeImmutable($endDate);

$periodDays = (int)$currentStart->diff($currentEnd)->days + 1;

$previousEnd = $currentStart->modify('-1 day');
$previousStart = $previousEnd->modify('-' . ($periodDays - 1) . ' days');

$previousStartDate = $previousStart->format('Y-m-d');
$previousEndDate = $previousEnd->format('Y-m-d');

// Fetch statistics.
// NULL and zero temperature/humidity readings are excluded.
function roomwise_fetch_ai_statistics(
    array $scopeWhere,
    array $scopeParams,
    string $start,
    string $end
): array {
    $conditions = $scopeWhere;
    $params = $scopeParams;

    $conditions[] = 'sr.recorded_at >= ?';
    $params[] = $start . ' 00:00:00';

    $conditions[] = 'sr.recorded_at < ?';
    $params[] = (new DateTimeImmutable($end))
        ->modify('+1 day')
        ->format('Y-m-d') . ' 00:00:00';

    $sql = '
        SELECT
            COUNT(*) AS total_readings,

            COUNT(CASE WHEN sr.temperature BETWEEN 10 AND 50 THEN 1 END) AS temperature_samples,
ROUND(AVG(CASE WHEN sr.temperature BETWEEN 10 AND 50 THEN sr.temperature END), 2) AS avg_temperature,
ROUND(MIN(CASE WHEN sr.temperature BETWEEN 10 AND 50 THEN sr.temperature END), 2) AS min_temperature,
ROUND(MAX(CASE WHEN sr.temperature BETWEEN 10 AND 50 THEN sr.temperature END), 2) AS max_temperature,

COUNT(CASE WHEN sr.humidity BETWEEN 10 AND 100 THEN 1 END) AS humidity_samples,
ROUND(AVG(CASE WHEN sr.humidity BETWEEN 10 AND 100 THEN sr.humidity END), 2) AS avg_humidity,
ROUND(MIN(CASE WHEN sr.humidity BETWEEN 10 AND 100 THEN sr.humidity END), 2) AS min_humidity,
ROUND(MAX(CASE WHEN sr.humidity BETWEEN 10 AND 100 THEN sr.humidity END), 2) AS max_humidity,

            COUNT(sr.brightness) AS brightness_samples,
            ROUND(AVG(sr.brightness), 2) AS avg_brightness,
            MIN(sr.brightness) AS min_brightness,
            MAX(sr.brightness) AS max_brightness,

            SUM(CASE WHEN sr.motion_status = 1 THEN 1 ELSE 0 END)
                AS motion_detections,

            SUM(CASE WHEN sr.light_status = 1 THEN 1 ELSE 0 END)
                AS light_on_readings,

            SUM(CASE WHEN sr.system_state = "FAULT" THEN 1 ELSE 0 END)
                AS fault_readings,

            COUNT(DISTINCT sr.device_id) AS devices_with_readings

        FROM sensor_readings sr
        WHERE ' . implode(' AND ', $conditions);

    $st = db()->prepare($sql);
    $st->execute($params);

    $stats = $st->fetch(PDO::FETCH_ASSOC);

    foreach ([
        'total_readings',
        'temperature_samples',
        'humidity_samples',
        'brightness_samples',
        'motion_detections',
        'light_on_readings',
        'fault_readings',
        'devices_with_readings'
    ] as $field) {
        $stats[$field] = (int)($stats[$field] ?? 0);
    }

    return $stats;
}

try {
    $currentStats = roomwise_fetch_ai_statistics(
        $where,
        $params,
        $startDate,
        $endDate
    );

    if ($currentStats['total_readings'] === 0) {
        json_out([
            'ok' => false,
            'message' => 'No sensor readings found for the selected date range.'
        ], 404);
    }

    $previousStats = roomwise_fetch_ai_statistics(
        $where,
        $params,
        $previousStartDate,
        $previousEndDate
    );

} catch (Throwable $e) {
    error_log('RoomWise AI statistics error: ' . $e->getMessage());

    json_out([
        'ok' => false,
        'message' => 'Unable to retrieve sensor statistics.'
    ], 500);
}

// Calculate changes between periods.
$comparison = [];

$comparisonFields = [
    'avg_temperature',
    'avg_humidity',
    'avg_brightness',
    'motion_detections',
    'light_on_readings',
    'fault_readings'
];

foreach ($comparisonFields as $field) {
    $currentValue = $currentStats[$field] !== null
        ? (float)$currentStats[$field]
        : null;

    $previousValue = $previousStats[$field] !== null
        ? (float)$previousStats[$field]
        : null;

    $comparison[$field] = [
        'current_period' => $currentValue,
        'previous_period' => $previousValue,
        'difference' => (
            $currentValue !== null && $previousValue !== null
        ) ? round($currentValue - $previousValue, 2) : null
    ];
}

// Assess sensor data quality.
$dataQuality = [
    'temperature' => [
        'valid_samples' => $currentStats['temperature_samples'],
        'missing_samples' => $currentStats['total_readings'] - $currentStats['temperature_samples'],
        'status' => $currentStats['temperature_samples'] > 0
            ? 'Available'
            : 'Insufficient data'
    ],
    'humidity' => [
        'valid_samples' => $currentStats['humidity_samples'],
        'missing_samples' => $currentStats['total_readings'] - $currentStats['humidity_samples'],
        'status' => $currentStats['humidity_samples'] > 0
            ? 'Available'
            : 'Insufficient data'
    ],
    'brightness' => [
        'valid_samples' => $currentStats['brightness_samples'],
        'status' => $currentStats['brightness_samples'] > 0
            ? 'Available'
            : 'Insufficient data'
    ]
];

// Separate measured facts and calculated statistics.
$reportData = [
    'date_range' => [
        'start' => $startDate,
        'end' => $endDate
    ],

    'previous_date_range' => [
        'start' => $previousStartDate,
        'end' => $previousEndDate
    ],

    'data_scope' => $scope,

    'measured_facts' => [
        'total_recorded_readings' => $currentStats['total_readings'],
        'devices_with_recorded_readings' => $currentStats['devices_with_readings'],
        'temperature_samples' => $currentStats['temperature_samples'],
        'humidity_samples' => $currentStats['humidity_samples'],
        'brightness_samples' => $currentStats['brightness_samples'],
        'motion_detections' => $currentStats['motion_detections'],
        'light_on_readings' => $currentStats['light_on_readings'],
        'fault_readings' => $currentStats['fault_readings']
    ],

    'data_quality' => $dataQuality,

    'calculated_statistics' => [
        'current_period' => $currentStats,
        'previous_period' => $previousStats,
        'period_comparison' => $comparison
    ]
];

// Check AI configuration.
if (
    !defined('OPENROUTER_API_KEY') ||
    !defined('OPENROUTER_MODEL') ||
    trim(OPENROUTER_API_KEY) === '' ||
    trim(OPENROUTER_MODEL) === ''
) {
    error_log('RoomWise OpenRouter configuration is incomplete.');

    json_out([
        'ok' => false,
        'message' => 'AI configuration is incomplete. Check config/ai.php.'
    ], 500);
}

// Prepare AI prompt.
$prompt = "
You are RoomWise, a smart classroom monitoring assistant.

Analyze ONLY the supplied database measurements and PHP-calculated statistics.

SELECTED PERIOD:
{$startDate} to {$endDate}

PREVIOUS EQUIVALENT PERIOD:
{$previousStartDate} to {$previousEndDate}

DATA SCOPE:
{$scope}

Provide these sections:

1. OVERALL CONDITIONS
Summarize the recorded classroom conditions.

2. ENVIRONMENTAL TRENDS
Explain temperature, humidity, and brightness statistics.
If a sensor has no valid samples, clearly state that data is unavailable.

3. PERIOD COMPARISON
Compare the selected period with the previous equivalent period.
Mention increases, decreases, or unavailable comparisons.

4. MOTION AND LIGHTING ACTIVITY
Discuss recorded motion detections and light-on readings.
Do not claim actual electricity consumption or verified energy savings.

5. DATA QUALITY
Discuss missing temperature or humidity readings.
Explain when there are too few valid samples to make reliable conclusions.

6. UNUSUAL PATTERNS
Identify possible unusual patterns only when supported by the supplied data.

7. RECOMMENDATIONS
Give practical suggestions supported by the recorded measurements.
Recommendations must be reviewed by a human before changing settings.

IMPORTANT:
- Do not invent readings or statistics.
- Do not claim a fire, health issue, or emergency.
- Do not treat missing values as zero.
- Explain when there is insufficient data.
- Distinguish observations from possible interpretations.
- Keep the report concise and easy to understand.

SUPPLIED DATA:
" . json_encode($reportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

// Send request to OpenRouter.
$url = 'https://openrouter.ai/api/v1/chat/completions';

$payload = [
    'model' => OPENROUTER_MODEL,
    'messages' => [
        [
            'role' => 'system',
            'content' => 'You are RoomWise. Analyze only supplied database measurements and calculated statistics. Never invent readings or claim an emergency.'
        ],
        [
            'role' => 'user',
            'content' => $prompt
        ]
    ],
    'temperature' => 0.3,
    'max_tokens' => 4000,
    'reasoning' => [
        'effort' => 'low',
        'exclude' => true
    ]
];

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . OPENROUTER_API_KEY,
        'HTTP-Referer: http://localhost/roomwise',
        'X-OpenRouter-Title: RoomWise'
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 60
]);

$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

if ($response === false) {
    error_log('OpenRouter connection error: ' . $curlError);

    json_out([
        'ok' => false,
        'message' => 'Could not connect to OpenRouter. Please try again.'
    ], 502);
}

$result = json_decode($response, true);

if ($httpCode < 200 || $httpCode >= 300) {
    error_log('OpenRouter API error (HTTP ' . $httpCode . '): ' . $response);

    if (in_array($httpCode, [429, 500, 502, 503, 504], true)) {
        json_out([
            'ok' => false,
            'message' => 'The AI model is busy or unavailable. Please try again later.'
        ], 503);
    }

    if (in_array($httpCode, [401, 403], true)) {
        json_out([
            'ok' => false,
            'message' => 'OpenRouter rejected the API key or access. Check your configuration.'
        ], 502);
    }

    json_out([
        'ok' => false,
        'message' => 'OpenRouter returned an error. Check the server error log.'
    ], 502);
}

if (!empty($result['error'])) {
    error_log('OpenRouter generation error: ' . json_encode($result['error']));

    json_out([
        'ok' => false,
        'message' => 'The AI model could not complete the analysis.'
    ], 502);
}

$analysis = $result['choices'][0]['message']['content'] ?? '';

if (!is_string($analysis) || trim($analysis) === '') {
    error_log('OpenRouter returned no analysis: ' . $response);

    json_out([
        'ok' => false,
        'message' => 'The AI did not return an analysis. Please try again.'
    ], 502);
}

// Save generated report in ai_reports.
try {
    $statsJson = json_encode(
        $reportData,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );

    $save = db()->prepare(
        'INSERT INTO ai_reports
            (user_id, device_id, report_type, range_start, range_end, stats_json, ai_response)
         VALUES (?, ?, "ENVIRONMENT", ?, ?, ?, ?)'
    );

    $save->execute([
        $userId,
        $deviceId,
        $startDate . ' 00:00:00',
        $endDate . ' 23:59:59',
        $statsJson,
        $analysis
    ]);

    $reportId = (int)db()->lastInsertId();

    $timestampQuery = db()->prepare(
        'SELECT created_at FROM ai_reports WHERE report_id = ? AND user_id = ?'
    );

    $timestampQuery->execute([$reportId, $userId]);
    $generatedAt = $timestampQuery->fetchColumn();

    if (!$generatedAt) {
        throw new RuntimeException('Could not retrieve report timestamp.');
    }

} catch (Throwable $e) {
    error_log('RoomWise AI report save error: ' . $e->getMessage());

    json_out([
        'ok' => false,
        'message' => 'The AI report was generated, but could not be saved. Please check the database.'
    ], 500);
}

// Return report to the website.
json_out([
    'ok' => true,
    'report_id' => $reportId,
    'generated_at' => $generatedAt,
    'date_range' => $reportData['date_range'],
    'previous_date_range' => $reportData['previous_date_range'],
    'data_scope' => $scope,
    'measured_facts' => $reportData['measured_facts'],
    'data_quality' => $dataQuality,
    'statistics' => $currentStats,
    'previous_statistics' => $previousStats,
    'comparison' => $comparison,
    'analysis' => $analysis
]);
