<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('super_admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $keys = [
        'platform_name'           => trim((string)($_POST['platform_name'] ?? 'SchoolDesk')),
        'platform_tagline'        => trim((string)($_POST['platform_tagline'] ?? '')),
        'support_email'           => trim((string)($_POST['support_email'] ?? '')),
        'default_currency_symbol' => trim((string)($_POST['default_currency_symbol'] ?? '$')),
        'default_currency_code'   => trim((string)($_POST['default_currency_code'] ?? 'USD')),
        'session_timeout_minutes' => (string)max(15, min(720, (int)($_POST['session_timeout_minutes'] ?? 120))),
        'maintenance_mode'        => !empty($_POST['maintenance_mode']) ? '1' : '0',
    ];
    $stmt = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    foreach ($keys as $k => $v) {
        $stmt->execute([$k, $v]);
    }
    redirect('/super-admin/settings.php', 'success', 'Platform system settings saved.');
}

$rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'System Settings';
$activeMenu = 'settings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Platform System Settings</h1>
        <p class="page-subtitle">Configure global defaults, security timeout, and platform identity.</p>
    </div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-header"><span class="card-title">Global Configuration</span></div>
    <form method="post" class="card-body form-grid" data-loading>
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label">Platform Name</label>
            <input type="text" name="platform_name" class="form-control" value="<?= e($rows['platform_name'] ?? 'SchoolDesk') ?>" required>
        </div>
        <div class="form-group">
            <label class="form-label">Support Email</label>
            <input type="email" name="support_email" class="form-control" value="<?= e($rows['support_email'] ?? '') ?>">
        </div>
        <div class="form-group full">
            <label class="form-label">Platform Tagline</label>
            <input type="text" name="platform_tagline" class="form-control" value="<?= e($rows['platform_tagline'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Default Currency Symbol</label>
            <input type="text" name="default_currency_symbol" class="form-control" value="<?= e($rows['default_currency_symbol'] ?? '$') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Default Currency Code</label>
            <input type="text" name="default_currency_code" class="form-control" value="<?= e($rows['default_currency_code'] ?? 'USD') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Session Inactivity Timeout (Minutes)</label>
            <input type="number" min="15" max="720" name="session_timeout_minutes" class="form-control" value="<?= e($rows['session_timeout_minutes'] ?? '120') ?>">
        </div>
        <div class="form-group" style="justify-content:flex-end;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" name="maintenance_mode" value="1" <?= ($rows['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>>
                <span>Enable Maintenance Mode Notice</span>
            </label>
        </div>
        <div class="form-group full">
            <button type="submit" class="btn btn-primary">Save System Settings</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
