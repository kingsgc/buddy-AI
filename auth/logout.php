<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect(app_url('index.php'));
}

verify_csrf();

$scope = (string) ($_POST['scope'] ?? 'vendor');
if ($scope === 'admin') {
    unset($_SESSION['admin_id']);
    session_regenerate_id(true);
    flash('success', 'Admin signed out.');
    redirect(app_url('admin/login.php'));
}

unset($_SESSION['vendor_id']);
session_regenerate_id(true);
flash('success', 'You have been signed out.');
redirect(app_url('index.php'));
