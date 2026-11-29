
<?php
require_once __DIR__ . '/../includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $user = $st->fetch();

    if ($user && $user['is_active'] && password_verify($pass, $user['password_hash'])) {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'user_id'   => (int)$user['user_id'],
            'full_name' => $user['full_name'],
            'role'      => $user['role'],
        ];

        log_activity((int)$user['user_id'], 'LOGIN');

        // Redirect based on account role
        if ($user['role'] === 'admin') {
            header('Location: ' . BASE_URL . '/admin/dashboard.php');
        } else {
            header('Location: ' . BASE_URL . '/index.php');
        }
        exit;
    }

    $error = 'Invalid email or password, or account is deactivated.';
}

$pageTitle = 'Login';
$isLoginPage = true;

require __DIR__ . '/../includes/header.php';
?>

<div class="login-page">
    <div class="login-card">

        <div class="login-brand">
            <h1>RoomWise</h1>
            <p>Smart Classroom Monitoring System</p>
        </div>

        <div class="login-heading">
            <h2>Welcome Back!</h2>
            <p>Sign in to access your RoomWise account.</p>
        </div>

        <?php if ($error): ?>
            <p class="error"><?= e($error) ?></p>
        <?php endif; ?>

        <form method="post" class="login-form">

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email"
                required
            >

            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter your password"
                required
            >

            <button type="submit">Sign In</button>
        </form>

        <p class="login-register">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
