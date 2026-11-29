<?php
require_once __DIR__ . '/../includes/auth.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
        $error = 'Fill in all fields. Password must be at least 8 characters.';
    } else {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetchColumn()) {
            $error = 'Email already registered.';
        } else {
            // Role is ALWAYS "user" here. Admins are created by the seed script / another admin.
            $st = db()->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?, "user")');
            $st->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            header('Location: login.php');
            exit;
        }
    }
}
$pageTitle = 'Register';
require __DIR__ . '/../includes/header.php';
?>
<h1>Register</h1>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="card">
  <label>Full name <input type="text" name="full_name" required></label>
  <label>Email <input type="email" name="email" required></label>
  <label>Password <input type="password" name="password" minlength="8" required></label>
  <button type="submit">Create account</button>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
