<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if (!is_installed()) {
    header('Location: ' . app_url('/install.php'));
    exit;
}

$user = current_user();
if (!$user) {
    header('Location: ' . app_url('/login.php'));
    exit;
}

header('Location: ' . role_home_url($user['role_slug']));
exit;
