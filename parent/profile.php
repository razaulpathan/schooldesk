<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$pageTitle = 'Child Profile';
$activeMenu = 'profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div><h1 class="page-title">Student Profile</h1><p class="page-subtitle">Academic enrollment and contact details.</p></div>
    <?php if ($activeChild): ?>
        <div class="header-actions">
            <a href="<?= e(app_url('/admin/student_id_card.php?id=' . (int)$activeChild['id'])) ?>" class="btn btn-primary"><i data-lucide="id-card"></i> View / Download ID Card</a>
        </div>
    <?php endif; ?>
</div>

<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
<div class="card">
    <div class="card-header"><span class="card-title"><?= e($activeChild['first_name'] . ' ' . $activeChild['last_name']) ?></span><span class="badge badge-success"><?= e($activeChild['status']) ?></span></div>
    <div class="card-body">
        <table class="table">
            <tbody>
                <tr><th>Admission Number</th><td><code><?= e($activeChild['admission_no']) ?></code></td></tr>
                <tr><th>Class &amp; Section</th><td><?= e(($activeChild['class_name'] ?? '—') . ($activeChild['section_name'] ? ' - ' . $activeChild['section_name'] : '')) ?></td></tr>
                <tr><th>Roll Number</th><td><?= e($activeChild['roll_number'] ?: '—') ?></td></tr>
                <tr><th>Date of Birth</th><td><?= e(format_date($activeChild['dob'], $schoolId)) ?></td></tr>
                <tr><th>Gender / Blood Group</th><td><?= e(ucfirst($activeChild['gender'])) ?> &bull; <?= e($activeChild['blood_group'] ?: '—') ?></td></tr>
                <tr><th>Admission Date</th><td><?= e(format_date($activeChild['admission_date'], $schoolId)) ?></td></tr>
                <tr><th>Emergency Contact</th><td><?= e(($activeChild['emergency_contact_name'] ?: 'Parent') . ' — ' . $activeChild['emergency_contact_phone']) ?></td></tr>
                <tr><th>Address</th><td><?= e($activeChild['address']) ?></td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
