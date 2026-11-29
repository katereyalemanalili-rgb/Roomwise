
<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle = 'Manage Users';

$error = '';
$success = '';

// Handle account actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } else {
        $userId = (int)($_POST['user_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($userId <= 0) {
            $error = 'Invalid user account.';

        } elseif ($userId === (int)current_user()['user_id']) {
            $error = 'You cannot change your own account here.';

        } else {
            $check = db()->prepare(
                'SELECT user_id, full_name, email, role, is_active
                 FROM users WHERE user_id = ?'
            );

            $check->execute([$userId]);
            $target = $check->fetch();

            if (!$target) {
                $error = 'User account not found.';

            } else {
                try {

                    // Activate or deactivate account
                    if ($action === 'toggle_status') {

                        $newStatus = (int)!$target['is_active'];

                        // Prevent deactivating the last active admin
                        if (
                            $target['role'] === 'admin'
                            && $newStatus === 0
                        ) {
                            $count = db()->query(
                                "SELECT COUNT(*) FROM users
                                 WHERE role = 'admin'
                                 AND is_active = 1"
                            )->fetchColumn();

                            if ((int)$count <= 1) {
                                throw new Exception(
                                    'You cannot deactivate the last active administrator.'
                                );
                            }
                        }

                        $update = db()->prepare(
                            'UPDATE users SET is_active = ?
                             WHERE user_id = ?'
                        );

                        $update->execute([$newStatus, $userId]);

                        log_activity(
                            (int)current_user()['user_id'],
                            $newStatus ? 'ACTIVATE_USER' : 'DEACTIVATE_USER',
                            'Account: ' . $target['email']
                        );

                        $success = $newStatus
                            ? 'Account activated successfully.'
                            : 'Account deactivated successfully.';
                    }

                    // Change account role
                    elseif ($action === 'change_role') {

                        $newRole = $_POST['role'] ?? '';

                        if (!in_array($newRole, ['user', 'admin'], true)) {
                            throw new Exception('Invalid account role.');
                        }

                        // Prevent removing the last active administrator
                        if (
                            $target['role'] === 'admin'
                            && $newRole === 'user'
                            && (int)$target['is_active'] === 1
                        ) {
                            $count = db()->query(
                                "SELECT COUNT(*) FROM users
                                 WHERE role = 'admin'
                                 AND is_active = 1"
                            )->fetchColumn();

                            if ((int)$count <= 1) {
                                throw new Exception(
                                    'You cannot remove the role of the last active administrator.'
                                );
                            }
                        }

                        $update = db()->prepare(
                            'UPDATE users SET role = ?
                             WHERE user_id = ?'
                        );

                        $update->execute([$newRole, $userId]);

                        log_activity(
                            (int)current_user()['user_id'],
                            'CHANGE_USER_ROLE',
                            $target['email'] . ' changed to ' . $newRole
                        );

                        $success = 'Account role updated successfully.';
                    }

                    else {
                        throw new Exception('Invalid account action.');
                    }

                } catch (Exception $ex) {
                    $error = $ex->getMessage();
                }
            }
        }
    }
}

// Retrieve all accounts
$users = db()->query(
    'SELECT user_id, full_name, email, role, is_active, created_at
     FROM users
     ORDER BY created_at DESC'
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Manage User Accounts</h1>
    <p>View and manage registered RoomWise accounts.</p>
</div>

<div class="card">

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endif; ?>

    <?php if ($success): ?>
        <p class="success"><?= e($success) ?></p>
    <?php endif; ?>

    <h2>Registered Accounts (<?= count($users) ?>)</h2>

    <div style="overflow-x:auto;">

        <table class="user-management-table">

            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Date Registered</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($users as $user): ?>

                    <tr>
                        <td><?= e($user['full_name']) ?></td>

                        <td><?= e($user['email']) ?></td>

                        <td>
                            <strong>
                                <?= ucfirst(e($user['role'])) ?>
                            </strong>
                        </td>

                        <td>
                            <?php if ($user['is_active']): ?>
                                <span class="account-active">Active</span>
                            <?php else: ?>
                                <span class="account-inactive">Inactive</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= e($user['created_at']) ?>
                        </td>

                        <td>
                            <?php if (
                                (int)$user['user_id']
                                !== (int)current_user()['user_id']
                            ): ?>

                                <form method="POST" class="account-action-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$user['user_id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle_status"
                                    >

                                    <button type="submit"
                                        onclick="return confirm('Change this account status?')">

                                        <?= $user['is_active']
                                            ? 'Deactivate'
                                            : 'Activate' ?>

                                    </button>

                                </form>

                                <form method="POST" class="account-action-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$user['user_id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="change_role"
                                    >

                                    <select name="role">
                                        <option value="user"
                                            <?= $user['role'] === 'user' ? 'selected' : '' ?>>
                                            User
                                        </option>

                                        <option value="admin"
                                            <?= $user['role'] === 'admin' ? 'selected' : '' ?>>
                                            Admin
                                        </option>
                                    </select>

                                    <button type="submit">
                                        Update Role
                                    </button>

                                </form>

                            <?php else: ?>

                                <span>Current Account</span>

                            <?php endif; ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (!$users): ?>
                    <tr>
                        <td colspan="6">No accounts found.</td>
                    </tr>
                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
