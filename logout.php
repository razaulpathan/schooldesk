<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    logout_user();
    redirect('/login.php', 'success', 'You have been signed out securely.');
}

// Fallback safe GET only redirects cleanly without destroying CSRF-less state if unauthenticated
if (!current_user()) {
    redirect('/login.php');
}
render_forbidden_page('Please use the Sign Out button to log out securely.');
