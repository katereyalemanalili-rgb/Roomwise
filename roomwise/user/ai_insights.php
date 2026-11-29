
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$pageTitle = 'AI Insights';

$userId = (int) current_user()['user_id'];

$stmt = db()->prepare(
    'SELECT d.device_id, d.device_name, d.location
     FROM devices d
     INNER JOIN device_assignments da
        ON da.device_id = d.device_id
     WHERE da.user_id = ?
       AND d.is_active = 1
     ORDER BY d.device_name'
);

$stmt->execute([$userId]);
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <span class="device-label">ROOMWISE INTELLIGENCE</span>
        <h1>My AI Insights</h1>
        <p>Understand your classroom conditions through AI analysis of your sensor readings.</p>
    </div>
</div>

<section class="card ai-generator-card">
    <h2>Generate an AI Report</h2>
    <p class="ai-section-description">
        Select your assigned device and the period you want RoomWise to analyze.
    </p>

    <?php if (empty($devices)): ?>

        <p>You don't have an active device assigned yet.
           Please contact your administrator.</p>

    <?php else: ?>

        <form id="aiForm">

            <div class="form-group">
                <label for="device_id">My Device</label>
                <select id="device_id" required>
                    <?php foreach ($devices as $device): ?>
                        <option value="<?= (int)$device['device_id'] ?>">
                            <?= e($device['device_name']) ?>
                            - <?= e($device['location'] ?: 'Location not specified') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ai-date-grid">
                <div class="form-group">
                    <label for="start_date">Start Date</label>
                    <input type="date" id="start_date"
                           value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="form-group">
                    <label for="end_date">End Date</label>
                    <input type="date" id="end_date"
                           value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>

            <button type="submit" id="generateBtn">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
                Generate My AI Insights
            </button>

        </form>
    <?php endif; ?>
</section>

<div id="aiMessage" class="ai-message" role="status" aria-live="polite"></div>

<section class="ai-report" id="reportCard" style="display:none;">

    <div class="ai-report-header">
        <div>
            <span class="device-label">GENERATED REPORT</span>
            <h2>Classroom Analysis</h2>
            <p id="reportScope"></p>
            <p id="reportGenerated" class="ai-generated-date"></p>
        </div>

        <span class="ai-report-id" id="reportId"></span>
    </div>

    <!-- MEASURED FACTS -->
    <section class="card ai-report-section">
        <div class="ai-section-heading">
            <span class="ai-section-icon measured-icon">
                <i class="fa-solid fa-database"></i>
            </span>
            <div>
                <h3>Measured Facts</h3>
                <p>Values retrieved from recorded sensor readings.</p>
            </div>
        </div>

        <div class="ai-facts-grid" id="measuredFacts"></div>
    </section>

    <!-- CALCULATED STATISTICS -->
    <section class="card ai-report-section">
        <div class="ai-section-heading">
            <span class="ai-section-icon statistics-icon">
                <i class="fa-solid fa-chart-column"></i>
            </span>
            <div>
                <h3>Calculated Statistics</h3>
                <p>Numerical results calculated by the RoomWise application.</p>
            </div>
        </div>

        <div class="ai-statistics-grid" id="calculatedStatistics"></div>

        <div class="ai-comparison">
            <h4>Previous Period Comparison</h4>
            <p id="comparisonPeriod"></p>
            <div class="ai-comparison-grid" id="periodComparison"></div>
        </div>
    </section>

    <!-- AI INTERPRETATION -->
    <section class="card ai-report-section">
        <div class="ai-section-heading">
            <span class="ai-section-icon interpretation-icon">
                <i class="fa-solid fa-brain"></i>
            </span>
            <div>
                <h3>AI Interpretation</h3>
                <p>Observations and recommendations generated from the supplied statistics.</p>
            </div>
        </div>

        <div id="reportText" class="ai-analysis"></div>
    </section>

    <p class="ai-disclaimer">
        <i class="fa-solid fa-circle-info"></i>
        AI recommendations are suggestions only. Review them before changing device settings.
        Essential device protection operates independently of AI.
    </p>

</section>

<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.2.6/dist/purify.min.js"></script>

<script>
const aiForm = document.getElementById('aiForm');

if (aiForm) {
    aiForm.addEventListener('submit', async function(event) {
        event.preventDefault();

        const button = document.getElementById('generateBtn');
        const message = document.getElementById('aiMessage');
        const reportCard = document.getElementById('reportCard');

        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;
        const deviceId = document.getElementById('device_id').value;

        if (startDate > endDate) {
            message.textContent = 'Start date cannot be later than end date.';
            message.className = 'ai-message error';
            return;
        }

        button.disabled = true;
        button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Analyzing...';

        message.textContent = 'Analyzing your sensor readings. Please wait.';
        message.className = 'ai-message loading';
        reportCard.style.display = 'none';

        try {
            const response = await fetch(
                '<?= BASE_URL ?>/api/ai/analyze.php',
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        start_date: startDate,
                        end_date: endDate,
                        device_id: deviceId
                    })
                }
            );

            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.message || 'Unable to generate AI insights.');
            }

            const stats = data.statistics || {};
            const facts = data.measured_facts || {};
            const comparison = data.comparison || {};

            // Report details
            document.getElementById('reportScope').textContent =
                'Selected period: ' + data.date_range.start +
                ' to ' + data.date_range.end +
                ' | Data scope: ' + data.data_scope;

            document.getElementById('reportGenerated').textContent =
                'Generated: ' + data.generated_at;

            document.getElementById('reportId').textContent =
                'Report #' + data.report_id;

            // Measured facts
            const factItems = [
                ['Total recorded readings', facts.total_recorded_readings],
                ['Devices with readings', facts.devices_with_recorded_readings],
                ['Temperature samples', facts.temperature_samples],
                ['Humidity samples', facts.humidity_samples],
                ['Brightness samples', facts.brightness_samples],
                ['Motion detections', facts.motion_detections],
                ['Light-on readings', facts.light_on_readings],
                ['Fault readings', facts.fault_readings]
            ];

            document.getElementById('measuredFacts').innerHTML =
                factItems.map(item => `
                    <div class="ai-fact-item">
                        <span>${escapeHTML(item[0])}</span>
                        <strong>${escapeHTML(item[1] ?? 0)}</strong>
                    </div>
                `).join('');

            // Calculated statistics
            const statisticItems = [
                ['Average temperature', stats.avg_temperature, '°C'],
                ['Minimum temperature', stats.min_temperature, '°C'],
                ['Maximum temperature', stats.max_temperature, '°C'],
                ['Average humidity', stats.avg_humidity, '%'],
                ['Minimum humidity', stats.min_humidity, '%'],
                ['Maximum humidity', stats.max_humidity, '%'],
                ['Average brightness', stats.avg_brightness, '']
            ];

            document.getElementById('calculatedStatistics').innerHTML =
                statisticItems.map(item => `
                    <div class="ai-stat-item">
                        <span>${escapeHTML(item[0])}</span>
                        <strong>
                            ${item[1] === null || item[1] === undefined
                                ? 'N/A'
                                : escapeHTML(item[1]) + ' ' + escapeHTML(item[2])}
                        </strong>
                    </div>
                `).join('');

            // Previous period comparison
            document.getElementById('comparisonPeriod').textContent =
                'Current period: ' + data.date_range.start + ' to ' +
                data.date_range.end +
                ' | Previous period: ' +
                data.previous_date_range.start + ' to ' +
                data.previous_date_range.end;

            const comparisonLabels = [
                ['avg_temperature', 'Average temperature', '°C'],
                ['avg_humidity', 'Average humidity', '%'],
                ['avg_brightness', 'Average brightness', ''],
                ['motion_detections', 'Motion detections', ''],
                ['light_on_readings', 'Light-on readings', ''],
                ['fault_readings', 'Fault readings', '']
            ];

            document.getElementById('periodComparison').innerHTML =
                comparisonLabels.map(item => {
                    const result = comparison[item[0]] || {};
                    const difference = result.difference;

                    let changeText = 'Comparison unavailable';

                    if (difference !== null && difference !== undefined) {
                        const sign = difference > 0 ? '+' : '';
                        changeText = sign + difference + ' ' + item[2];
                    }

                    return `
                        <div class="ai-comparison-item">
                            <span>${escapeHTML(item[1])}</span>
                            <strong>${escapeHTML(changeText)}</strong>
                            <small>
                                Current: ${escapeHTML(result.current_period ?? 'N/A')}
                                | Previous: ${escapeHTML(result.previous_period ?? 'N/A')}
                            </small>
                        </div>
                    `;
                }).join('');

            // AI interpretation
            const formattedReport = marked.parse(
                String(data.analysis || '')
            );

            document.getElementById('reportText').innerHTML =
                DOMPurify.sanitize(formattedReport);

            reportCard.style.display = 'block';

            message.textContent = 'Your AI report was generated and saved successfully.';
            message.className = 'ai-message success';

        } catch (error) {
            message.textContent = error.message;
            message.className = 'ai-message error';

        } finally {
            button.disabled = false;
            button.innerHTML =
                '<i class="fa-solid fa-wand-magic-sparkles"></i> Generate My AI Insights';
        }
    });
}

function escapeHTML(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[char]);
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
