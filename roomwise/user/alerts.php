
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('user');

$pageTitle = 'My Alerts';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <span class="device-label">ROOMWISE PORTAL</span>
    <h1>My Alerts</h1>
    <p>Alerts from your assigned classroom devices.</p>
</div>

<div class="dashboard-card alerts-section">

    <div class="alerts-heading">
        <div>
            <h2>Device Alerts</h2>
            <p>Monitor warnings and notifications from your assigned devices.</p>
        </div>

        <span id="unresolvedCount" class="alert-count">0</span>
    </div>

    <div class="alerts-table-wrapper">
        <table class="alerts-table">
            <thead>
                <tr>
                    <th>Device</th>
                    <th>Alert Type</th>
                    <th>Message</th>
                    <th>Date</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody id="alertsTable">
                <tr>
                    <td colspan="5" class="alerts-empty">
                        Loading alerts...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</div>

<script>
const alertsApi = '<?= BASE_URL ?>/api/data/user-alerts.php';

async function loadAlerts() {
    try {
        const response = await fetch(alertsApi, {
            cache: 'no-store'
        });

        if (!response.ok) {
            throw new Error('Unable to load alerts');
        }

        const data = await response.json();

        if (!data.ok) {
            throw new Error('Invalid alert response');
        }

        const table = document.getElementById('alertsTable');
        const count = document.getElementById('unresolvedCount');
        const sidebarBadge = document.getElementById('sidebarAlertCount');

        const unresolvedCount = Number(data.unresolved_count) || 0;

        count.textContent = unresolvedCount;
        count.style.display = unresolvedCount > 0 ? 'inline-flex' : 'none';

        if (sidebarBadge) {
            sidebarBadge.textContent = unresolvedCount;
            sidebarBadge.style.display =
                unresolvedCount > 0 ? 'inline-flex' : 'none';
        }

        if (!data.alerts.length) {
            table.innerHTML = `
                <tr>
                    <td colspan="5" class="alerts-empty">
                        <i class="fa-solid fa-bell-slash"></i>
                        <strong>No Alerts Yet</strong>
                        <span>No alerts recorded for your assigned devices.</span>
                    </td>
                </tr>
            `;
            return;
        }

        table.innerHTML = data.alerts.map(alert => {
            const resolved = Number(alert.is_resolved) === 1;

            return `
                <tr>
                    <td>
                        <span class="alert-device-name">
                            ${escapeHTML(alert.device_name)}
                        </span>
                        <span class="alert-device-location">
                            ${escapeHTML(alert.location || 'Location not specified')}
                        </span>
                    </td>

                    <td>
                        <span class="alert-type">
                            ${escapeHTML(alert.alert_type)}
                        </span>
                    </td>

                    <td class="alert-message">
                        ${escapeHTML(alert.message)}
                    </td>

                    <td class="alert-date">
                        ${escapeHTML(alert.created_at)}
                    </td>

                    <td>
                        <span class="alert-status ${resolved ? 'resolved' : 'unresolved'}">
                            ${resolved ? 'Resolved' : 'Unresolved'}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');

    } catch (error) {
        console.error('Alert update error:', error);
    }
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

loadAlerts();
setInterval(loadAlerts, 5000);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
