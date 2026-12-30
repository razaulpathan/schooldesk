<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role(['school_admin', 'parent']);
$schoolId = current_school_id();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);

// If parent, verify child ownership
if ($user['role_slug'] === 'parent') {
    $parent = current_parent_record();
    $chk = $pdo->prepare("SELECT 1 FROM parent_students WHERE parent_id = ? AND student_id = ? AND school_id = ?");
    $chk->execute([(int)($parent['id'] ?? 0), $id, $schoolId]);
    if (!$chk->fetchColumn()) {
        render_forbidden_page('You may only view ID cards for your linked children.');
    }
}

$stmt = $pdo->prepare(
    "SELECT s.*, c.name AS class_name, sec.name AS section_name, acs.name AS session_name,
            sch.name AS school_name, sch.address AS school_address, sch.phone AS school_phone, sch.logo_path AS school_logo
     FROM students s
     INNER JOIN schools sch ON sch.id = s.school_id
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     LEFT JOIN academic_sessions acs ON acs.id = s.academic_session_id
     WHERE s.id = ? AND s.school_id = ? LIMIT 1"
);
$stmt->execute([$id, $schoolId]);
$student = $stmt->fetch();
if (!$student) {
    render_forbidden_page('Student record not found.');
}

if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $pdf = new SimplePdf('P', 'Student ID Card - ' . $student['admission_no']);
    $pdf->drawHeader(
        $student['school_name'],
        (string)($student['school_address'] ?? ''),
        'OFFICIAL STUDENT IDENTITY CARD',
        'ID: ' . $student['admission_no']
    );
    $pdf->addSectionTitle('Student Identification');
    $pdf->addKeyValues([
        'Full Name'     => $student['first_name'] . ' ' . $student['last_name'],
        'Admission No'  => $student['admission_no'],
        'Class / Sec'   => ($student['class_name'] ?? '—') . ($student['section_name'] ? ' - ' . $student['section_name'] : ''),
        'Roll Number'   => $student['roll_number'] ?: '—',
        'Date of Birth' => format_date($student['dob'], $schoolId),
        'Blood Group'   => $student['blood_group'] ?: '—',
        'Session'       => $student['session_name'] ?: date('Y'),
        'Emergency'     => $student['emergency_contact_phone'],
    ], 2);
    $pdf->addParagraph('Address: ' . $student['address'], 9);
    $settings = school_settings($schoolId);
    $pdf->addSignatureBox('If found, please return to ' . $student['school_name'] . ' (' . ($student['school_phone'] ?? '') . ')', (string)($settings['authorized_signatory'] ?? 'Principal'));
    $pdf->output('ID_Card_' . $student['admission_no'] . '.pdf');
}

$pageTitle = 'Student ID Card';
$activeMenu = 'students';
require dirname(__DIR__) . '/includes/header.php';
$logo = !empty($student['school_logo']) ? app_url('/' . $student['school_logo']) : app_url('/assets/images/default-logo.svg');
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Student ID Card</h1>
        <p class="page-subtitle"><?= e($student['first_name'] . ' ' . $student['last_name']) ?> &bull; <?= e($student['admission_no']) ?></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/admin/student_profile.php?id=' . $id)) ?>" class="btn btn-outline">&larr; Back to Profile</a>
        <a href="?id=<?= $id ?>&download=pdf" class="btn btn-outline"><i data-lucide="download"></i> Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print ID Card</button>
    </div>
</div>

<div class="id-card">
    <div style="background:linear-gradient(135deg,#111827,#1E293B);color:#FFFFFF;padding:18px 20px;text-align:center;border-bottom:4px solid var(--primary);">
        <img src="<?= e($logo) ?>" alt="Logo" style="width:38px;height:38px;border-radius:9px;margin-bottom:6px;">
        <div style="font-size:15px;font-weight:700;"><?= e($student['school_name']) ?></div>
        <div style="font-size:11px;color:#94A3B8;">STUDENT IDENTITY CARD &bull; <?= e($student['session_name'] ?: date('Y')) ?></div>
    </div>
    <div style="padding:22px 20px;text-align:center;">
        <div class="avatar-circle" style="width:88px;height:88px;font-size:26px;margin:0 auto 12px;border:3px solid var(--primary);">
            <?php if (!empty($student['photo_path'])): ?>
                <img src="<?= e(app_url('/' . $student['photo_path'])) ?>" alt="">
            <?php else: ?>
                <?= e(avatar_initials($student['first_name'] . ' ' . $student['last_name'])) ?>
            <?php endif; ?>
        </div>
        <div style="font-size:18px;font-weight:700;"><?= e($student['first_name'] . ' ' . $student['last_name']) ?></div>
        <div style="font-size:12.5px;color:var(--primary);font-weight:700;margin-top:2px;"><code><?= e($student['admission_no']) ?></code></div>
        <div style="margin:14px 0;text-align:left;font-size:12.5px;display:grid;gap:6px;background:#F8FAFC;padding:12px;border-radius:10px;border:1px solid var(--border);">
            <div><strong>Class:</strong> <?= e(($student['class_name'] ?? '—') . ($student['section_name'] ? ' - ' . $student['section_name'] : '')) ?></div>
            <div><strong>DOB:</strong> <?= e(format_date($student['dob'], $schoolId)) ?></div>
            <div><strong>Blood Group:</strong> <?= e($student['blood_group'] ?: '—') ?></div>
            <div><strong>Emergency:</strong> <?= e($student['emergency_contact_phone']) ?></div>
        </div>
        <div style="font-size:11px;color:var(--text-muted);border-top:1px dashed var(--border);padding-top:10px;">
            <?= e($student['school_address'] ?: '') ?>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
