<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('teacher');
$schoolId = current_school_id();
$teacher = current_teacher_record();
$pdo = db();
if (!$teacher) {
    render_forbidden_page('Teacher profile not linked.');
}
$teacherId = (int)$teacher['id'];
$assignedSections = teacher_assigned_sections($teacherId, $schoolId);
$secIds = array_map(fn($s) => (int)$s['section_id'], $assignedSections);

$selectedSection = (int)($_GET['section_id'] ?? ($secIds[0] ?? 0));
if ($selectedSection > 0 && !in_array($selectedSection, $secIds, true)) {
    render_forbidden_page('You are not assigned to this class section.');
}

$students = [];
if ($selectedSection > 0) {
    $st = $pdo->prepare(
        "SELECT s.*, c.name AS class_name, sec.name AS section_name
         FROM students s INNER JOIN classes c ON c.id=s.class_id INNER JOIN sections sec ON sec.id=s.section_id
         WHERE s.school_id = ? AND s.section_id = ? AND s.status = 'active'
         ORDER BY s.roll_number, s.first_name"
    );
    $st->execute([$schoolId, $selectedSection]);
    $students = $st->fetchAll();
}

$pageTitle = 'Assigned Classes & Students';
$activeMenu = 'classes';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Assigned Classes &amp; Student Lists</h1>
        <p class="page-subtitle">View classes assigned to you and student rosters.</p>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field" style="max-width:320px;">
        <label class="form-label">Select Assigned Class &amp; Section</label>
        <select name="section_id" class="form-select" onchange="this.form.submit()">
            <?php foreach ($assignedSections as $as): ?>
                <option value="<?= (int)$as['section_id'] ?>" <?= $selectedSection === (int)$as['section_id'] ? 'selected' : '' ?>>
                    <?= e($as['class_name'] . ' - ' . $as['section_name']) ?> <?= (int)$as['is_class_teacher'] ? '(Class Teacher)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Load Students</button>
</form>

<div class="card">
    <div class="card-header"><span class="card-title">Student Roster (<?= count($students) ?>)</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Roll #</th><th>Adm #</th><th>Student Name</th><th>Gender</th><th>Emergency Contact</th></tr></thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:24px;">No students in this assigned section.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td><?= e($st['roll_number'] ?: '—') ?></td>
                            <td><code><?= e($st['admission_no']) ?></code></td>
                            <td style="font-weight:700;"><?= e($st['first_name'] . ' ' . $st['last_name']) ?></td>
                            <td><?= e(ucfirst($st['gender'])) ?></td>
                            <td><?= e($st['emergency_contact_phone']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
