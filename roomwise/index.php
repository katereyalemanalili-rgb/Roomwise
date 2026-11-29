<?php
require_once __DIR__ . '/includes/auth.php';
$u = current_user();
if (!$u) { header('Location: ' . BASE_URL . '/auth/login.php'); exit; }
header('Location: ' . BASE_URL . ($u['role'] === 'admin' ? '/admin/dashboard.php' : '/user/dashboard.php'));
