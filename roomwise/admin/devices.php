
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle = 'Device Management';

$pdo = db();
$adminId = (int) current_user()['user_id'];

$success = '';
$error = '';
$newApiKey = '';

/*
|--------------------------------------------------------------------------
| Flash messages
|--------------------------------------------------------------------------
*/
if (!empty($_SESSION['device_success'])) {
    $success = $_SESSION['device_success'];
    unset($_SESSION['device_success']);
}

if (!empty($_SESSION['device_error'])) {
    $error = $_SESSION['device_error'];
    unset($_SESSION['device_error']);
}

if (!empty($_SESSION['new_device_api_key'])) {
    $newApiKey = $_SESSION['new_device_api_key'];
    unset($_SESSION['new_device_api_key']);
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function device_redirect(): void {
    header('Location: ' . BASE_URL . '/admin/devices.php');
    exit;
}

function valid_device_id($value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return ($id !== false && $id > 0) ? $id : 0;
}

/*
|--------------------------------------------------------------------------
| Handle form submissions
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $_SESSION['device_error'] = 'Invalid or expired form token. Please try again.';
        device_redirect();
    }

    $action = $_POST['action'] ?? '';

    try {

        /*
        | Add a new device
        */
        if ($action === 'add_device') {

            $deviceName = trim($_POST['device_name'] ?? '');
            $location = trim($_POST['location'] ?? '');

            if ($deviceName === '') {
                throw new RuntimeException('Device name is required.');
            }

            if (mb_strlen($deviceName) > 100) {
                throw new RuntimeException('Device name must not exceed 100 characters.');
            }

            if (mb_strlen($location) > 100) {
                throw new RuntimeException('Location must not exceed 100 characters.');
            }

            // Generate a unique 64-character API key.
            $apiKey = bin2hex(random_bytes(32));

            $st = $pdo->prepare(
                'INSERT INTO devices (device_name, location, api_key, is_active)
                 VALUES (?, ?, ?, 1)'
            );

            $st->execute([
                $deviceName,
                $location !== '' ? $location : null,
                $apiKey
            ]);

            $deviceId = (int) $pdo->lastInsertId();

            log_activity(
                $adminId,
                'DEVICE_CREATED',
                'Created device #' . $deviceId . ': ' . $deviceName
            );

            // Show the API key only once after registration.
            $_SESSION['new_device_api_key'] = $apiKey;
            $_SESSION['device_success'] = 'Device registered successfully.';
        }

        /*
        | Edit device information
        */
        elseif ($action === 'edit_device') {

            $deviceId = valid_device_id($_POST['device_id'] ?? null);
            $deviceName = trim($_POST['device_name'] ?? '');
            $location = trim($_POST['location'] ?? '');

            if (!$deviceId || $deviceName === '') {
                throw new RuntimeException('Please provide a valid device and device name.');
            }

            if (mb_strlen($deviceName) > 100 || mb_strlen($location) > 100) {
                throw new RuntimeException('Device name and location must not exceed 100 characters.');
            }

            $st = $pdo->prepare(
                'UPDATE devices
                 SET device_name = ?, location = ?
                 WHERE device_id = ?'
            );

            $st->execute([
                $deviceName,
                $location !== '' ? $location : null,
                $deviceId
            ]);

            log_activity(
                $adminId,
                'DEVICE_UPDATED',
                'Updated device #' . $deviceId
            );

            $_SESSION['device_success'] = 'Device information updated.';
        }

        /*
        | Activate or deactivate a device
        */
        elseif ($action === 'toggle_device') {

            $deviceId = valid_device_id($_POST['device_id'] ?? null);
            $newStatus = isset($_POST['new_status']) ? (int) $_POST['new_status'] : -1;

            if (!$deviceId || !in_array($newStatus, [0, 1], true)) {
                throw new RuntimeException('Invalid device status request.');
            }

            $st = $pdo->prepare(
                'UPDATE devices SET is_active = ? WHERE device_id = ?'
            );

            $st->execute([$newStatus, $deviceId]);

            log_activity(
                $adminId,
                $newStatus ? 'DEVICE_ACTIVATED' : 'DEVICE_DEACTIVATED',
                'Changed status of device #' . $deviceId
            );

            $_SESSION['device_success'] = $newStatus
                ? 'Device activated successfully.'
                : 'Device deactivated successfully.';
        }

        /*
        | Assign a user to a device
        */
        elseif ($action === 'assign_user') {

            $deviceId = valid_device_id($_POST['device_id'] ?? null);
            $userId = valid_device_id($_POST['user_id'] ?? null);

            if (!$deviceId || !$userId) {
                throw new RuntimeException('Please select a valid device and user.');
            }

            // Confirm the device exists and is active.
            $st = $pdo->prepare(
                'SELECT device_name FROM devices
                 WHERE device_id = ? AND is_active = 1'
            );
            $st->execute([$deviceId]);
            $device = $st->fetch();

            if (!$device) {
                throw new RuntimeException('The selected device does not exist or is inactive.');
            }

            // Only active regular user accounts can be assigned.
            $st = $pdo->prepare(
                "SELECT full_name FROM users
                 WHERE user_id = ? AND role = 'user' AND is_active = 1"
            );
            $st->execute([$userId]);
            $user = $st->fetch();

            if (!$user) {
                throw new RuntimeException('The selected user does not exist or is inactive.');
            }

            // Avoid duplicate assignments.
            $st = $pdo->prepare(
                'SELECT COUNT(*) FROM device_assignments
                 WHERE user_id = ? AND device_id = ?'
            );
            $st->execute([$userId, $deviceId]);

            if ((int) $st->fetchColumn() > 0) {
                throw new RuntimeException('This user is already assigned to the device.');
            }

            $st = $pdo->prepare(
                'INSERT INTO device_assignments (user_id, device_id)
                 VALUES (?, ?)'
            );
            $st->execute([$userId, $deviceId]);

            log_activity(
                $adminId,
                'DEVICE_USER_ASSIGNED',
                'Assigned user #' . $userId . ' to device #' . $deviceId
            );

            $_SESSION['device_success'] = 'User assigned to device successfully.';
        }

        /*
        | Remove a user assignment
        */
        elseif ($action === 'remove_assignment') {

            $assignmentId = valid_device_id($_POST['assignment_id'] ?? null);
            $deviceId = valid_device_id($_POST['device_id'] ?? null);

            if (!$assignmentId || !$deviceId) {
                throw new RuntimeException('Invalid assignment request.');
            }

            $st = $pdo->prepare(
                'DELETE FROM device_assignments
                 WHERE assignment_id = ? AND device_id = ?'
            );
            $st->execute([$assignmentId, $deviceId]);

            if ($st->rowCount() === 0) {
                throw new RuntimeException('Assignment was not found.');
            }

            log_activity(
                $adminId,
                'DEVICE_USER_UNASSIGNED',
                'Removed assignment #' . $assignmentId . ' from device #' . $deviceId
            );

            $_SESSION['device_success'] = 'User access removed successfully.';
        }

        else {
            throw new RuntimeException('Unknown request.');
        }

    } catch (RuntimeException $ex) {
        $_SESSION['device_error'] = $ex->getMessage();

    } catch (Throwable $ex) {
        error_log('RoomWise device management error: ' . $ex->getMessage());
        $_SESSION['device_error'] = 'Something went wrong. Please check your input and try again.';
    }

    device_redirect();
}

/*
|--------------------------------------------------------------------------
| Fetch devices and their assignment counts
|--------------------------------------------------------------------------
*/
$st = $pdo->prepare(
    'SELECT d.*,
        (SELECT COUNT(*)
         FROM device_assignments da
         WHERE da.device_id = d.device_id) AS assigned_users
     FROM devices d
     ORDER BY d.created_at DESC'
);
$st->execute();
$devices = $st->fetchAll();

/*
|--------------------------------------------------------------------------
| Fetch users available for assignment
|--------------------------------------------------------------------------
*/
$users = $pdo->query(
    "SELECT user_id, full_name, email
     FROM users
     WHERE role = 'user' AND is_active = 1
     ORDER BY full_name ASC"
)->fetchAll();

/*
|--------------------------------------------------------------------------
| Fetch assignments
|--------------------------------------------------------------------------
*/
$assignments = $pdo->query(
    'SELECT da.assignment_id, da.device_id, u.user_id, u.full_name, u.email
     FROM device_assignments da
     INNER JOIN users u ON u.user_id = da.user_id
     ORDER BY u.full_name ASC'
)->fetchAll();

$assignmentsByDevice = [];

foreach ($assignments as $assignment) {
    $assignmentsByDevice[$assignment['device_id']][] = $assignment;
}

/*
|--------------------------------------------------------------------------
| Device status counts
|--------------------------------------------------------------------------
*/
$onlineCount = 0;
$offlineCount = 0;
$inactiveCount = 0;

foreach ($devices as $device) {
    if (!(int) $device['is_active']) {
        $inactiveCount++;
    } elseif (
        !empty($device['last_seen']) &&
        strtotime($device['last_seen']) >= time() - DEVICE_OFFLINE_AFTER
    ) {
        $onlineCount++;
    } else {
        $offlineCount++;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="admin-dashboard">

    <div class="admin-welcome">
        <div>
            <span class="portal-label">ROOMWISE | ADMINISTRATION</span>
            <h1>Device Management</h1>
            <p>Register prototypes, monitor connections, and manage user access.</p>
        </div>

        <div class="admin-date">
            <span>Administration</span>
            <strong>Devices</strong>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($newApiKey): ?>
        <div class="admin-info-card">
            <div>
                <h2>New device API key</h2>
                <p>Copy and save this key. It will not be displayed again.</p>

                <code id="newApiKey"><?= e($newApiKey) ?></code>

                <button type="button"
                        class="sidebar-link"
                        onclick="copyDeviceKey()">
                    Copy API Key
                </button>
            </div>
        </div>
    <?php endif; ?>

    <div class="dashboard-section-heading">
        <div>
            <h2>Device Overview</h2>
            <p>Current registration and connection status.</p>
        </div>
    </div>

    <div class="admin-stats-grid">

        <div class="admin-stat-card">
            <div class="stat-icon devices-icon">
                <i class="fa-solid fa-microchip"></i>
            </div>
            <span class="stat-title">Total Devices</span>
            <h2><?= count($devices) ?></h2>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon online-icon">
                <i class="fa-solid fa-wifi"></i>
            </div>
            <span class="stat-title">Online</span>
            <h2><?= $onlineCount ?></h2>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon offline-icon">
                <i class="fa-solid fa-wifi"></i>
            </div>
            <span class="stat-title">Offline</span>
            <h2><?= $offlineCount ?></h2>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon users-icon">
                <i class="fa-solid fa-user-slash"></i>
            </div>
            <span class="stat-title">Inactive</span>
            <h2><?= $inactiveCount ?></h2>
        </div>

    </div>

    <!-- ADD DEVICE -->
    <div class="admin-info-card" style="display:block; margin-top:25px;">
        <h2><i class="fa-solid fa-plus"></i> Register New Device</h2>
        <p>Add a prototype to the RoomWise system.</p>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_device">

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:15px;">

                <div>
                    <label for="device_name">Device Name</label>
                    <input type="text"
                           id="device_name"
                           name="device_name"
                           maxlength="100"
                           placeholder="e.g. RoomWise Prototype 1"
                           required>
                </div>

                <div>
                    <label for="location">Location / Classroom</label>
                    <input type="text"
                           id="location"
                           name="location"
                           maxlength="100"
                           placeholder="e.g. Room 101">
                </div>

            </div>

            <button type="submit" class="sidebar-link" style="margin-top:15px;">
                Register Device
            </button>
        </form>
    </div>

    <!-- DEVICE LIST -->
    <div class="dashboard-section-heading" style="margin-top:35px;">
        <div>
            <h2>Registered Devices</h2>
            <p>View and manage all prototypes.</p>
        </div>
    </div>

    <?php if (!$devices): ?>
        <div class="admin-info-card">
            <p>No devices have been registered yet.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($devices as $device): ?>

        <?php
        $deviceId = (int) $device['device_id'];
        $isActive = (int) $device['is_active'] === 1;

        $isOnline = $isActive
            && !empty($device['last_seen'])
            && strtotime($device['last_seen']) >= time() - DEVICE_OFFLINE_AFTER;

        $deviceAssignments = $assignmentsByDevice[$deviceId] ?? [];
        ?>

        <div class="admin-info-card"
             style="display:block; margin-bottom:20px;">

            <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:15px;">

                <div>
                    <h2><?= e($device['device_name']) ?></h2>
                    <p>
                        Device ID: <?= $deviceId ?><br>
                        Location: <?= e($device['location'] ?: 'Not specified') ?><br>
                        Assigned users: <?= count($deviceAssignments) ?>
                    </p>

                    <p>
                        Last seen:
                        <?= $device['last_seen']
                            ? e($device['last_seen'])
                            : 'Never connected' ?>
                    </p>

                    <?php if (!$isActive): ?>
                        <span class="stat-status offline-status">● Inactive</span>
                    <?php elseif ($isOnline): ?>
                        <span class="stat-status online-status">● Online</span>
                    <?php else: ?>
                        <span class="stat-status offline-status">● Offline</span>
                    <?php endif; ?>
                </div>

                <div>
                    <form method="POST" style="margin-bottom:10px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="toggle_device">
                        <input type="hidden" name="device_id" value="<?= $deviceId ?>">
                        <input type="hidden" name="new_status" value="<?= $isActive ? 0 : 1 ?>">

                        <button type="submit" class="sidebar-link">
                            <?= $isActive ? 'Deactivate Device' : 'Activate Device' ?>
                        </button>
                    </form>
                </div>

            </div>

            <!-- EDIT DEVICE -->
            <details style="margin-top:15px;">
                <summary>Edit Device Information</summary>

                <form method="POST" style="margin-top:15px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="edit_device">
                    <input type="hidden" name="device_id" value="<?= $deviceId ?>">

                    <label>Device Name</label>
                    <input type="text"
                           name="device_name"
                           maxlength="100"
                           value="<?= e($device['device_name']) ?>"
                           required>

                    <label>Location</label>
                    <input type="text"
                           name="location"
                           maxlength="100"
                           value="<?= e($device['location']) ?>">

                    <button type="submit" class="sidebar-link" style="margin-top:10px;">
                        Save Changes
                    </button>
                </form>
            </details>

            <!-- ASSIGN USERS -->
            <details style="margin-top:15px;">
                <summary>Manage Assigned Users</summary>

                <form method="POST"
                      style="margin-top:15px; display:flex; flex-wrap:wrap; gap:10px;">

                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="assign_user">
                    <input type="hidden" name="device_id" value="<?= $deviceId ?>">

                    <select name="user_id" required>
                        <option value="">Select an active user</option>

                        <?php foreach ($users as $user): ?>
                            <option value="<?= (int) $user['user_id'] ?>">
                                <?= e($user['full_name']) ?> (<?= e($user['email']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="sidebar-link">
                        Assign User
                    </button>
                </form>

                <h3 style="margin-top:20px;">Currently Assigned Users</h3>

                <?php if (!$deviceAssignments): ?>
                    <p>No users assigned to this device.</p>
                <?php else: ?>

                    <?php foreach ($deviceAssignments as $assignment): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding:10px 0; border-bottom:1px solid #ddd;">

                            <span>
                                <?= e($assignment['full_name']) ?>
                                <small>(<?= e($assignment['email']) ?>)</small>
                            </span>

                            <form method="POST"
                                  onsubmit="return confirm('Remove this user from the device?');">

                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="remove_assignment">
                                <input type="hidden" name="device_id" value="<?= $deviceId ?>">
                                <input type="hidden" name="assignment_id"
                                       value="<?= (int) $assignment['assignment_id'] ?>">

                                <button type="submit" class="sidebar-link">
                                    Remove Access
                                </button>
                            </form>

                        </div>
                    <?php endforeach; ?>

                <?php endif; ?>
            </details>

        </div>

    <?php endforeach; ?>

</div>

<script>
function copyDeviceKey() {
    const key = document.getElementById('newApiKey');

    if (!key) return;

    navigator.clipboard.writeText(key.textContent.trim())
        .then(() => alert('API key copied. Save it somewhere secure.'))
        .catch(() => alert('Copy failed. Please select and copy the key manually.'));
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
