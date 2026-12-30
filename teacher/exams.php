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
$settings = school_settings($schoolId);

$assignedSections = teacher_assigned_sections($teacherId, $schoolId);
$allowedClassIds = array_unique(array_map(fn($s) => (int)$s['class_id'], $assignedSections));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $esId = (int)($_POST['exam_subject_id'] ?? 0);
    $marksMap = $_POST['marks'] ?? [];
    $absentMap = $_POST['is_absent'] ?? [];
    $remarksMap = $_POST['remarks'] ?? [];

    $esStmt = $pdo->prepare("SELECT * FROM exam_subjects WHERE id = ? AND school_id = ? LIMIT 1");
    $esStmt->execute([$esId, $schoolId]);
    $esRow = $esStmt->fetch();
    if (!$esRow || !in_array((int)$esRow['class_id'], $allowedClassIds, true)) {
        render_forbidden_page('You are not authorized to enter marks for this class.');
    }

    $maxMarks = (float)$esRow['max_marks'];
    $rules = $settings['grading_rules'];
    $pdo->beginTransaction();
    $ins = $pdo->prepare(
        "INSERT INTO marks (school_id, exam_id, exam_subject_id, student_id, marks_obtained, is_absent, grade, remarks, entered_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), is_absent = VALUES(is_absent), grade = VALUES(grade), remarks = VALUES(remarks), entered_by = VALUES(entered_by)"
    );
    foreach ($marksMap as $stuIdRaw => $scoreRaw) {
        $stuId = (int)$stuIdRaw;
        $isAbsent = !empty($absentMap[$stuId]) ? 1 : 0;
        $score = $isAbsent ? 0.0 : max(0.0, min($maxMarks, (float)$scoreRaw));
        $pct = $maxMarks > 0 ? ($score / $maxMarks) * 100 : 0.0;
        $gr = $isAbsent ? ['grade' => 'AB'] : calculate_grade($pct, $rules);
        $rem = trim((string)($remarksMap[$stuId] ?? '')) ?: null;
        $ins->execute([$schoolId, (int)$esRow['exam_id'], $esId, $stuId, $score, $isAbsent, $gr['grade'], $rem, (int)$user['id']]);
    }
    $pdo->commit();
    redirect('/teacher/exams.php?exam_subject_id=' . $esId, 'success', 'Marks saved and graded successfully.');
}

$schedules = [];
if (!empty($allowedClassIds)) {
    $in = implode(',', array_fill(0, count($allowedClassIds), '?'));
    $scStmt = $pdo->prepare(
        "SELECT es.*, ex.name AS exam_name, c.name AS class_name, sub.name AS subject_name
         FROM exam_subjects es
         INNER JOIN examinations ex ON ex.id = es.exam_id
         INNER JOIN classes c ON c.id = es.class_id
         INNER JOIN subjects sub ON sub.id = es.subject_id
         WHERE es.school_id = ? AND es.class_id IN ({$in})
         ORDER BY es.exam_date DESC, c.numeric_level"
    );
    $scStmt->execute(array_merge([$schoolId], $allowedClassIds));
    $schedules = $scStmt->fetchAll();
}

$examSubjectId = (int)($_GET['exam_subject_id'] ?? ($schedules[0]['id'] ?? 0));
$selectedEs = null;
foreach ($schedules as $sc) {
    if ((int)$sc['id'] === $examSubjectId) {
        $selectedEs = $sc;
        break;
    }
}

$stuMarks = [];
if ($selectedEs) {
    $smStmt = $pdo->prepare(
        "SELECT s.id, s.admission_no, s.first_name, s.last_name, m.marks_obtained, m.is_absent, m.grade, m.remarks
         FROM students s
         LEFT JOIN marks m ON m.student_id = s.id AND m.exam_subject_id = ? AND m.school_id = s.school_id
         WHERE s.school_id = ? AND s.class_id = ? AND s.status = 'active' ORDER BY s.first_name"
    );
    $smStmt->execute([$examSubjectId, $schoolId, (int)$selectedEs['class_id']]);
    $stuMarks = $smStmt->fetchAll();
}

$pageTitle = 'Upload Marks & Exam Results';
$activeMenu = 'exams';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Upload Marks &amp; Results</h1>
        <p class="page-subtitle">Enter marks for your assigned classes; grades are computed automatically.</p>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field" style="max-width:420px;">
        <label class="form-label">Select Exam, Class &amp; Subject</label>
        <select name="exam_subject_id" class="form-select" onchange="this.form.submit()">
            <?php foreach ($schedules as $sc): ?>
                <option value="<?= (int)$sc['id'] ?>" <?= $examSubjectId === (int)$sc['id'] ? 'selected' : '' ?>>
                    <?= e($sc['exam_name'] . ' — ' . $sc['class_name'] . ' (' . $sc['subject_name'] . ')') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Load Students</button>
</form>

<?php if ($selectedEs): ?>
<div class="card">
    <div class="card-header"><span class="card-title"><?= e($selectedEs['exam_name'] . ' — ' . $selectedEs['subject_name']) ?> (Max: <?= (float)$selectedEs['max_marks'] ?>)</span></div>
    <form method="post" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="exam_subject_id" value="<?= $examSubjectId ?>">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Adm #</th><th>Student</th><th>Marks</th><th>Absent</th><th>Grade</th><th>Remarks</th></tr></thead>
                <tbody>
                    <?php foreach ($stuMarks as $sm): ?>
                        <tr>
                            <td><code><?= e($sm['admission_no']) ?></code></td>
                            <td style="font-weight:600;"><?= e($sm['first_name'] . ' ' . $sm['last_name']) ?></td>
                            <td><input type="number" step="0.5" min="0" max="<?= (float)$selectedEs['max_marks'] ?>" name="marks[<?= (int)$sm['id'] ?>]" class="form-control" style="max-width:110px;" value="<?= e($sm['marks_obtained'] ?? '') ?>"></td>
                            <td><input type="checkbox" name="is_absent[<?= (int)$sm['id'] ?>]" value="1" <?= !empty($sm['is_absent']) ? 'checked' : '' ?>></td>
                            <td><span class="badge badge-primary"><?= e($sm['grade'] ?? '—') ?></span></td>
                            <td><input type="text" name="remarks[<?= (int)$sm['id'] ?>]" class="form-control" value="<?= e($sm['remarks'] ?? '') ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="padding:16px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">Save Marks</button>
        </div>
    </form>
</div>
<?php else: ?>
<div class="card"><div class="card-body empty-state"><h3>No exam subjects assigned</h3><p>Ask School Admin to schedule subjects for your classes.</p></div></div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
