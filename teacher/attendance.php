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
$secMap = [];
foreach ($assignedSections as $as) {
    $secMap[(int)$as['section_id']] = $as;
}

$sectionId = (int)($_GET['section_id'] ?? (array_key_first($secMap) ?? 0));
$attDate = trim((string)($_GET['date'] ?? date('Y-m-d')));
if ($sectionId > 0 && !isset($secMap[$sectionId])) {
    render_forbidden_page('You can only mark attendance for your assigned sections.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postSec = (int)($_POST['section_id'] ?? 0);
    $postDate = trim((string)($_POST['attendance_date'] ?? date('Y-m-d')));
    if (!isset($secMap[$postSec])) {
        render_forbidden_page('Unauthorized section.');
    }
    $clsId = (int)$secMap[$postSec]['class_id'];
    $statuses = $_POST['status'] ?? [];
    $remarksMap = $_POST['remarks'] ?? [];
    $sessionId = current_academic_session_id($schoolId);

    try {
        $pdo->beginTransaction();
        $chkExist = $pdo->prepare("SELECT id FROM attendance WHERE school_id = ? AND student_id = ? AND attendance_date = ? LIMIT 1");
        $ins = $pdo->prepare(
            "INSERT INTO attendance (school_id, academic_session_id, student_id, class_id, section_id, attendance_date, status, remarks, marked_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $saved = 0;
        $skipped = 0;
        foreach ($statuses as $stuIdRaw => $status) {
            $stuId = (int)$stuIdRaw;
            if (!in_array($status, ['present', 'absent', 'late', 'leave'], true)) {
                continue;
            }
            $chkExist->execute([$schoolId, $stuId, $postDate]);
            if ($chkExist->fetchColumn()) {
                $skipped++;
                continue; // Duplicate & unauthorized historical edit prevented for teachers
            }
            $rem = trim((string)($remarksMap[$stuId] ?? '')) ?: null;
            $ins->execute([$schoolId, $sessionId, $stuId, $clsId, $postSec, $postDate, $status, $rem, (int)$user['id']]);
            $saved++;
        }
        $pdo->commit();
        $msg = "Marked attendance for {$saved} student(s).";
        if ($skipped > 0) {
            $msg .= " {$skipped} already-marked record(s) were locked against duplicate edits (contact School Admin to amend).";
        }
        redirect("/teacher/attendance.php?section_id={$postSec}&date=" . urlencode($postDate), 'success', $msg);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/teacher/attendance.php', 'danger', $e->getMessage());
    }
}

$students = [];
if ($sectionId > 0) {
    $st = $pdo->prepare(
        "SELECT s.id, s.admission_no, s.first_name, s.last_name, a.status AS existing_status, a.remarks AS existing_remarks
         FROM students s
         LEFT JOIN attendance a ON a.student_id = s.id AND a.school_id = s.school_id AND a.attendance_date = ?
         WHERE s.school_id = ? AND s.section_id = ? AND s.status = 'active'
         ORDER BY s.roll_number, s.first_name"
    );
    $st->execute([$attDate, $schoolId, $sectionId]);
    $students = $st->fetchAll();
}

$pageTitle = 'Mark Daily Attendance';
$activeMenu = 'attendance';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Mark Daily Attendance</h1>
        <p class="page-subtitle">Mark daily attendance for your assigned classes. Existing records are locked against duplicates.</p>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field">
        <label class="form-label">Assigned Class &amp; Section</label>
        <select name="section_id" class="form-select" onchange="this.form.submit()">
            <?php foreach ($assignedSections as $as): ?>
                <option value="<?= (int)$as['section_id'] ?>" <?= $sectionId === (int)$as['section_id'] ? 'selected' : '' ?>><?= e($as['class_name'] . ' - ' . $as['section_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field" style="max-width:220px;">
        <label class="form-label">Date</label>
        <input type="date" name="date" class="form-control" value="<?= e($attDate) ?>" onchange="this.form.submit()">
    </div>
    <button type="submit" class="btn btn-secondary">Load</button>
</form>

<div class="card">
    <div class="card-header"><span class="card-title">Students (<?= count($students) ?>)</span></div>
    <form method="post" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="section_id" value="<?= $sectionId ?>">
        <input type="hidden" name="attendance_date" value="<?= e($attDate) ?>">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Adm #</th><th>Student</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                    <?php foreach ($students as $st):
                        $lockedRow = !empty($st['existing_status']);
                    ?>
                        <tr>
                            <td><code><?= e($st['admission_no']) ?></code></td>
                            <td><strong><?= e($st['first_name'] . ' ' . $st['last_name']) ?></strong></td>
                            <td>
                                <?php if ($lockedRow): ?>
                                    <span class="badge badge-info">Marked: <?= e(ucfirst($st['existing_status'])) ?></span>
                                <?php else: ?>
                                    <select name="status[<?= (int)$st['id'] ?>]" class="form-select" style="max-width:150px;">
                                        <option value="present">Present</option>
                                        <option value="absent">Absent</option>
                                        <option value="late">Late</option>
                                        <option value="leave">Leave</option>
                                    </select>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($lockedRow): ?>
                                    <span style="color:var(--text-muted);"><?= e($st['existing_remarks'] ?: 'Locked') ?></span>
                                <?php else: ?>
                                    <input type="text" name="remarks[<?= (int)$st['id'] ?>]" class="form-control" placeholder="Note...">
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($students)): ?>
            <div style="padding:16px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">Submit Attendance</button>
            </div>
        <?php endif; ?>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
