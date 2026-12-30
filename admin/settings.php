<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $website = trim((string)($_POST['website'] ?? ''));

    $sessionId = (int)($_POST['academic_session_id'] ?? 0) ?: null;
    $currSym = trim((string)($_POST['currency_symbol'] ?? '$')) ?: '$';
    $currCode = strtoupper(trim((string)($_POST['currency_code'] ?? 'USD'))) ?: 'USD';
    $dateFmt = trim((string)($_POST['date_format'] ?? 'M d, Y')) ?: 'M d, Y';
    $rcptPrefix = strtoupper(trim((string)($_POST['receipt_prefix'] ?? 'RCPT'))) ?: 'RCPT';
    $admPrefix = strtoupper(trim((string)($_POST['admission_prefix'] ?? 'ADM'))) ?: 'ADM';
    $empPrefix = strtoupper(trim((string)($_POST['employee_prefix'] ?? 'EMP'))) ?: 'EMP';
    $signatory = trim((string)($_POST['authorized_signatory'] ?? 'Principal'));
    $rcptFooter = trim((string)($_POST['receipt_footer'] ?? ''));
    $lateFee = max(0.0, (float)($_POST['late_fee_per_day'] ?? 0));
    $gradingRaw = trim((string)($_POST['grading_rules_json'] ?? ''));

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        redirect('/admin/settings.php', 'danger', 'School name and valid email are required.');
    }

    $decodedGrading = json_decode($gradingRaw, true);
    if (!is_array($decodedGrading) || empty($decodedGrading)) {
        redirect('/admin/settings.php', 'danger', 'Grading rules must be a valid non-empty JSON array.');
    }

    $curSchool = $pdo->prepare("SELECT logo_path FROM schools WHERE id = ? LIMIT 1");
    $curSchool->execute([$schoolId]);
    $logoPath = $curSchool->fetchColumn() ?: null;

    if (!empty($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $up = handle_secure_upload($_FILES['logo'], 'logos', IMAGE_MIME_TYPES);
        if (!$up['ok']) {
            redirect('/admin/settings.php', 'danger', $up['error']);
        }
        $logoPath = $up['path'];
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE schools SET name = ?, email = ?, phone = ?, address = ?, website = ?, logo_path = ? WHERE id = ?")
            ->execute([$name, $email, $phone, $address, $website, $logoPath, $schoolId]);

        if ($sessionId) {
            $pdo->prepare("UPDATE academic_sessions SET is_current = 0 WHERE school_id = ?")->execute([$schoolId]);
            $pdo->prepare("UPDATE academic_sessions SET is_current = 1 WHERE id = ? AND school_id = ?")->execute([$sessionId, $schoolId]);
        }

        $pdo->prepare(
            "INSERT INTO school_settings (school_id, academic_session_id, currency_symbol, currency_code, date_format, receipt_prefix, receipt_footer, authorized_signatory, admission_prefix, employee_prefix, late_fee_per_day, grading_rules_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               academic_session_id = VALUES(academic_session_id),
               currency_symbol = VALUES(currency_symbol),
               currency_code = VALUES(currency_code),
               date_format = VALUES(date_format),
               receipt_prefix = VALUES(receipt_prefix),
               receipt_footer = VALUES(receipt_footer),
               authorized_signatory = VALUES(authorized_signatory),
               admission_prefix = VALUES(admission_prefix),
               employee_prefix = VALUES(employee_prefix),
               late_fee_per_day = VALUES(late_fee_per_day),
               grading_rules_json = VALUES(grading_rules_json)"
        )->execute([
            $schoolId, $sessionId, $currSym, $currCode, $dateFmt, $rcptPrefix, $rcptFooter, $signatory, $admPrefix, $empPrefix, $lateFee, json_encode($decodedGrading, JSON_PRETTY_PRINT),
        ]);
        $pdo->commit();
        redirect('/admin/settings.php', 'success', 'School profile and settings saved.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/settings.php', 'danger', $e->getMessage());
    }
}

$schStmt = $pdo->prepare("SELECT * FROM schools WHERE id = ? LIMIT 1");
$schStmt->execute([$schoolId]);
$school = $schStmt->fetch();

$settings = school_settings($schoolId);
$sessionsStmt = $pdo->prepare("SELECT * FROM academic_sessions WHERE school_id = ? ORDER BY start_date DESC");
$sessionsStmt->execute([$schoolId]);
$sessions = $sessionsStmt->fetchAll();

$pageTitle = 'School Settings';
$activeMenu = 'settings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">School Profile &amp; Settings</h1>
        <p class="page-subtitle">Configure school logo, contact details, currency, date formatting, receipt settings, and grading rules.</p>
    </div>
</div>

<form method="post" enctype="multipart/form-data" data-loading>
    <?= csrf_field() ?>
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><span class="card-title">School Profile</span></div>
            <div class="card-body form-grid">
                <div class="form-group full"><label class="form-label">School Name *</label><input type="text" name="name" class="form-control" value="<?= e($school['name']) ?>" required></div>
                <div class="form-group"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" value="<?= e($school['email']) ?>" required></div>
                <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($school['phone']) ?>"></div>
                <div class="form-group"><label class="form-label">Website</label><input type="url" name="website" class="form-control" value="<?= e($school['website']) ?>"></div>
                <div class="form-group"><label class="form-label">School Logo (JPG/PNG/WEBP)</label><input type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/webp"></div>
                <div class="form-group full"><label class="form-label">School Address</label><textarea name="address" class="form-control"><?= e($school['address']) ?></textarea></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><span class="card-title">Academic, Currency &amp; Receipt Settings</span></div>
            <div class="card-body form-grid">
                <div class="form-group">
                    <label class="form-label">Active Academic Session</label>
                    <select name="academic_session_id" class="form-select">
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= (int)($settings['academic_session_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Date Format</label>
                    <select name="date_format" class="form-select">
                        <?php foreach (['M d, Y' => 'Dec 30, 2026', 'Y-m-d' => '2026-12-30', 'd/m/Y' => '30/12/2026', 'm/d/Y' => '12/30/2026'] as $fmt => $ex): ?>
                            <option value="<?= $fmt ?>" <?= ($settings['date_format'] ?? 'M d, Y') === $fmt ? 'selected' : '' ?>><?= $ex ?> (<?= $fmt ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label class="form-label">Currency Symbol</label><input type="text" name="currency_symbol" class="form-control" value="<?= e($settings['currency_symbol'] ?? '$') ?>"></div>
                <div class="form-group"><label class="form-label">Currency Code</label><input type="text" name="currency_code" class="form-control" value="<?= e($settings['currency_code'] ?? 'USD') ?>"></div>
                <div class="form-group"><label class="form-label">Receipt Prefix</label><input type="text" name="receipt_prefix" class="form-control" value="<?= e($settings['receipt_prefix'] ?? 'RCPT') ?>"></div>
                <div class="form-group"><label class="form-label">Admission / Emp Prefix</label><div style="display:flex;gap:8px;"><input type="text" name="admission_prefix" class="form-control" value="<?= e($settings['admission_prefix'] ?? 'ADM') ?>"><input type="text" name="employee_prefix" class="form-control" value="<?= e($settings['employee_prefix'] ?? 'EMP') ?>"></div></div>
                <div class="form-group"><label class="form-label">Authorized Signatory</label><input type="text" name="authorized_signatory" class="form-control" value="<?= e($settings['authorized_signatory'] ?? 'Principal') ?>"></div>
                <div class="form-group"><label class="form-label">Default Late Fee / Day</label><input type="number" step="0.01" name="late_fee_per_day" class="form-control" value="<?= e($settings['late_fee_per_day'] ?? '0.00') ?>"></div>
                <div class="form-group full"><label class="form-label">Receipt Footer Message</label><input type="text" name="receipt_footer" class="form-control" value="<?= e($settings['receipt_footer'] ?? '') ?>"></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Grading Rules Configuration (JSON)</span></div>
        <div class="card-body">
            <p style="font-size:12.5px;color:var(--text-muted);margin-bottom:10px;">Used automatically during mark entry and report card generation.</p>
            <textarea name="grading_rules_json" class="form-control" style="min-height:170px;font-family:monospace;font-size:12.5px;"><?= e(json_encode($settings['grading_rules'], JSON_PRETTY_PRINT)) ?></textarea>
            <div style="margin-top:16px;display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary" data-loading-text="Saving...">Save School Settings</button>
            </div>
        </div>
    </div>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
