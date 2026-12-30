<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$type = ($_GET['type'] ?? 'teacher') === 'staff' ? 'staff' : 'teacher';
$id = (int)($_GET['id'] ?? 0);

if ($type === 'staff') {
    $st = $pdo->prepare(
        "SELECT st.*, st.full_name AS display_name, st.designation AS subtitle,
                sch.name AS school_name, sch.address AS school_address, sch.phone AS school_phone, sch.logo_path AS school_logo
         FROM staff st INNER JOIN schools sch ON sch.id = st.school_id
         WHERE st.id = ? AND st.school_id = ? LIMIT 1"
    );
    $st->execute([$id, $schoolId]);
    $emp = $st->fetch();
} else {
    $st = $pdo->prepare(
        "SELECT t.*, CONCAT(t.first_name, ' ', t.last_name) AS display_name, COALESCE(t.specialization, 'Faculty') AS subtitle,
                sch.name AS school_name, sch.address AS school_address, sch.phone AS school_phone, sch.logo_path AS school_logo
         FROM teachers t INNER JOIN schools sch ON sch.id = t.school_id
         WHERE t.id = ? AND t.school_id = ? LIMIT 1"
    );
    $st->execute([$id, $schoolId]);
    $emp = $st->fetch();
}

if (!$emp) {
    redirect('/admin/teachers.php', 'danger', 'Employee record not found.');
}

if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $pdf = new SimplePdf('P', 'Employee ID Card - ' . $emp['employee_id']);
    $pdf->drawHeader($emp['school_name'], (string)($emp['school_address'] ?? ''), 'OFFICIAL EMPLOYEE ID CARD', $emp['employee_id']);
    $pdf->addSectionTitle('Staff Identification');
    $pdf->addKeyValues([
        'Full Name'    => $emp['display_name'],
        'Employee ID'  => $emp['employee_id'],
        'Role / Dept'  => $emp['subtitle'],
        'Joined On'    => format_date($emp['joining_date'], $schoolId),
        'Phone'        => $emp['phone'],
        'Email'        => $emp['email'] ?: '—',
    ], 2);
    $settings = school_settings($schoolId);
    $pdf->addSignatureBox('Authorized School Personnel Identification', (string)($settings['authorized_signatory'] ?? 'Principal'));
    $pdf->output('Employee_ID_' . $emp['employee_id'] . '.pdf');
}

$pageTitle = 'Employee ID Card';
$activeMenu = 'teachers';
require dirname(__DIR__) . '/includes/header.php';
$logo = !empty($emp['school_logo']) ? app_url('/' . $emp['school_logo']) : app_url('/assets/images/default-logo.svg');
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Employee ID Card</h1>
        <p class="page-subtitle"><?= e($emp['display_name']) ?> &bull; <code><?= e($emp['employee_id']) ?></code></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/admin/teachers.php')) ?>" class="btn btn-outline">&larr; Back</a>
        <a href="?type=<?= e($type) ?>&id=<?= $id ?>&download=pdf" class="btn btn-outline"><i data-lucide="download"></i> Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Card</button>
    </div>
</div>

<div class="id-card">
    <div style="background:linear-gradient(135deg,#111827,#1E293B);color:#FFFFFF;padding:18px 20px;text-align:center;border-bottom:4px solid var(--secondary);">
        <img src="<?= e($logo) ?>" alt="Logo" style="width:38px;height:38px;border-radius:9px;margin-bottom:6px;">
        <div style="font-size:15px;font-weight:700;"><?= e($emp['school_name']) ?></div>
        <div style="font-size:11px;color:#94A3B8;">FACULTY &amp; STAFF ID CARD</div>
    </div>
    <div style="padding:22px 20px;text-align:center;">
        <div class="avatar-circle" style="width:88px;height:88px;font-size:26px;margin:0 auto 12px;border:3px solid var(--secondary);">
            <?php if (!empty($emp['photo_path'])): ?>
                <img src="<?= e(app_url('/' . $emp['photo_path'])) ?>" alt="">
            <?php else: ?>
                <?= e(avatar_initials($emp['display_name'])) ?>
            <?php endif; ?>
        </div>
        <div style="font-size:18px;font-weight:700;"><?= e($emp['display_name']) ?></div>
        <div style="font-size:13px;color:var(--secondary);font-weight:600;margin-top:2px;"><?= e($emp['subtitle']) ?></div>
        <div style="margin:6px 0 14px;"><code><?= e($emp['employee_id']) ?></code></div>
        <div style="text-align:left;font-size:12.5px;display:grid;gap:6px;background:#F8FAFC;padding:12px;border-radius:10px;border:1px solid var(--border);">
            <div><strong>Joining Date:</strong> <?= e(format_date($emp['joining_date'], $schoolId)) ?></div>
            <div><strong>Phone:</strong> <?= e($emp['phone']) ?></div>
            <div><strong>Email:</strong> <?= e($emp['email'] ?: '—') ?></div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
