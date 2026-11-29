<?php
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}


function require_login(): void {

    $user = current_user();

    // No active login session
    if (!$user) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }

    // Check the latest account status from the database
    $st = db()->prepare(
        'SELECT full_name, role, is_active
         FROM users
         WHERE user_id = ?'
    );

    $st->execute([(int)$user['user_id']]);
    $account = $st->fetch();

    // Account no longer exists or has been deactivated
    if (!$account || !(int)$account['is_active']) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }

    // Refresh the session role and name from the database
    $_SESSION['user']['full_name'] = $account['full_name'];
    $_SESSION['user']['role'] = $account['role'];
}


// Page guard: must have a specific role (checked on the SERVER, not in JS)
function require_role(string $role): void {
    require_login();
    if (current_user()['role'] !== $role) {
        http_response_code(403);
        exit('403 - You are not allowed to open this page.');
    }
}

// Can this user see this device? Admin = all, user = only assigned
function user_can_access_device(int $deviceId): bool {
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'admin') return true;
    $st = db()->prepare('SELECT 1 FROM device_assignments WHERE user_id = ? AND device_id = ?');
    $st->execute([$u['user_id'], $deviceId]);
    return (bool)$st->fetchColumn();
}

function log_activity(?int $userId, string $action, ?string $details = null): void {
    $st = db()->prepare('INSERT INTO activity_logs (user_id, action, details) VALUES (?,?,?)');
    $st->execute([$userId, $action, $details]);
}

function e(?string $s): string {   // escape output (prevents XSS)
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
// Generate a CSRF token for secure forms
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// Verify the submitted CSRF token
function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';

    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}