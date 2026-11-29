
<?php
require_once __DIR__ . '/../includes/auth.php';

// Clear session data
$_SESSION = [];

// Destroy the session
session_destroy();

// Return to login
header('Location: ' . BASE_URL . '/auth/login.php');
exit;
