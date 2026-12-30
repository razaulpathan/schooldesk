<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if (!is_installed()) {
    header('Location: ' . app_url('/install.php'));
    exit;
}

$existing = current_user();
if ($existing) {
    header('Location: ' . role_home_url($existing['role_slug']));
    exit;
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Please enter both your email/username and password.';
    } else {
        $result = attempt_login($identifier, $password);
        if ($result['ok']) {
            header('Location: ' . role_home_url($result['role']));
            exit;
        }
        $error = $result['error'] ?? 'Login failed.';
    }
}

$flash = flash_get();

// Show quick demo credentials only when local seeded demo users exist
$hasDemoAccounts = false;
try {
    $chkDemo = db()->query("SELECT 1 FROM users WHERE email = 'admin@oakridge.edu' LIMIT 1");
    $hasDemoAccounts = (bool)$chkDemo->fetchColumn();
} catch (Throwable $e) {
    $hasDemoAccounts = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(app_url('/assets/images/default-logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>">
    <script src="<?= e(app_url('/assets/vendor/lucide.min.js')) ?>"></script>
</head>
<body class="auth-page">
<div class="auth-wrapper">
    <div class="auth-hero">
        <div>
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:32px;">
                <img src="<?= e(app_url('/assets/images/default-logo.svg')) ?>" alt="SchoolDesk" style="width:42px;height:42px;border-radius:11px;">
                <div>
                    <div style="font-size:20px;font-weight:700;letter-spacing:-0.02em;">SchoolDesk</div>
                    <div style="font-size:12px;color:#94A3B8;">Unified School Operations Platform</div>
                </div>
            </div>
            <h1 style="color:#FFFFFF;font-size:28px;line-height:1.25;margin-bottom:14px;">Run your entire school from one calm workspace.</h1>
            <p style="color:#CBD5E1;font-size:14px;line-height:1.6;margin-bottom:28px;">
                Admissions, daily attendance, automated fee receipts, examination report cards, homework, transport, and parent collaboration built for real schools.
            </p>
            <div style="display:grid;gap:12px;">
                <div style="display:flex;align-items:center;gap:10px;color:#E2E8F0;font-size:13.5px;">
                    <i data-lucide="shield-check" style="width:18px;height:18px;color:#A5B4FC;"></i>
                    <span>Multi-school isolation &amp; role-based access control</span>
                </div>
                <div style="display:flex;align-items:center;gap:10px;color:#E2E8F0;font-size:13.5px;">
                    <i data-lucide="receipt" style="width:18px;height:18px;color:#A5B4FC;"></i>
                    <span>Immutable fee transactions &amp; instant PDF receipts</span>
                </div>
                <div style="display:flex;align-items:center;gap:10px;color:#E2E8F0;font-size:13.5px;">
                    <i data-lucide="bar-chart-2" style="width:18px;height:18px;color:#A5B4FC;"></i>
                    <span>Real-time MySQL analytics for admins, teachers &amp; parents</span>
                </div>
            </div>
        </div>
        <div style="font-size:12px;color:#94A3B8;margin-top:32px;">
            &copy; <?= date('Y') ?> SchoolDesk SaaS &bull; PHP 8+ &amp; MySQL
        </div>
    </div>

    <div class="auth-card">
        <div style="margin-bottom:24px;">
            <h2 style="font-size:22px;margin-bottom:4px;">Welcome back</h2>
            <p style="color:var(--text-muted);font-size:13.5px;">Sign in to your Super Admin, School Admin, Teacher, or Parent account.</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>">
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(app_url('/login.php')) ?>" data-loading>
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" for="identifier">Email or Username</label>
                <input type="text" id="identifier" name="identifier" class="form-control" value="<?= e($identifier) ?>" placeholder="you@school.edu" required autofocus>
            </div>
            <div class="form-group" style="margin-bottom:20px;">
                <label class="form-label" for="password">Password</label>
                <div style="position:relative;">
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required style="padding-right:42px;">
                    <button type="button" id="togglePwdBtn" aria-label="Show password" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;border:none;color:var(--text-muted);cursor:pointer;">
                        <i data-lucide="eye" style="width:17px;height:17px;"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" data-loading-text="Signing in..." style="width:100%;padding:11px 16px;font-size:14px;">
                <i data-lucide="log-in"></i> Sign In to SchoolDesk
            </button>
        </form>

        <?php if ($hasDemoAccounts): ?>
            <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border);">
                <div style="font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.05em;margin-bottom:10px;">
                    Local Demo Accounts (Click to Fill)
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <button type="button" class="btn btn-outline btn-sm demo-fill" data-email="superadmin@schooldesk.app" data-pass="Admin@1234">Super Admin</button>
                    <button type="button" class="btn btn-outline btn-sm demo-fill" data-email="admin@oakridge.edu" data-pass="School@1234">School Admin</button>
                    <button type="button" class="btn btn-outline btn-sm demo-fill" data-email="elena.vance@oakridge.edu" data-pass="Teacher@1234">Teacher</button>
                    <button type="button" class="btn btn-outline btn-sm demo-fill" data-email="priya.sharma@parent.edu" data-pass="Parent@1234">Parent</button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (window.lucide) window.lucide.createIcons();
    const pwd = document.getElementById('password');
    const toggle = document.getElementById('togglePwdBtn');
    if (toggle && pwd) {
        toggle.addEventListener('click', () => {
            pwd.type = pwd.type === 'password' ? 'text' : 'password';
        });
    }
    document.querySelectorAll('.demo-fill').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('identifier').value = btn.dataset.email;
            document.getElementById('password').value = btn.dataset.pass;
        });
    });
});
</script>
</body>
</html>
