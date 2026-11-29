
// Refresh every device card every 5 seconds.
const BASE = '/roomwise';

async function refreshCard(card) {
    const id = card.dataset.deviceId;

    try {
        const res = await fetch(
            `${BASE}/api/data/latest.php?device_id=${encodeURIComponent(id)}`
        );

        if (!res.ok) {
            throw new Error(`HTTP error: ${res.status}`);
        }

        const data = await res.json();

        const status = card.querySelector('.js-status');
        status.textContent = data.online ? 'ONLINE' : 'OFFLINE';
        status.className = 'js-status ' + (data.online ? 'online' : 'offline');

        const r = data.reading;

        if (!r) {
            card.querySelector('.js-temp').textContent = '--';
            card.querySelector('.js-hum').textContent = '--';
            card.querySelector('.js-bright').textContent = '--';
            card.querySelector('.js-motion').textContent = '--';
            card.querySelector('.js-light').textContent = '--';
            card.querySelector('.js-state').textContent = '--';
            card.querySelector('.js-time').textContent = 'No readings yet';
            return;
        }

        card.querySelector('.js-temp').textContent =
            r.temperature ?? '--';

        card.querySelector('.js-hum').textContent =
            r.humidity ?? '--';

        card.querySelector('.js-bright').textContent =
            r.brightness == null
                ? '--'
                : (Number(r.brightness) >= 2048 ? 'Bright' : 'Dark');

        card.querySelector('.js-motion').textContent =
            Number(r.motion_status) === 1 ? 'Detected' : 'None';

        card.querySelector('.js-light').textContent =
            Number(r.light_status) === 1 ? 'ON' : 'OFF';

        card.querySelector('.js-state').textContent =
            r.system_state ?? '--';

        card.querySelector('.js-time').textContent =
            r.recorded_at ?? '--';

    } catch (error) {
        console.error('Dashboard refresh error:', error);

        const status = card.querySelector('.js-status');
        status.textContent = 'CONNECTION ERROR';
        status.className = 'js-status offline';
    }
}

function refreshAll() {
    document.querySelectorAll('.user-device-section').forEach(refreshCard);
}

refreshAll();
setInterval(refreshAll, 5000);
