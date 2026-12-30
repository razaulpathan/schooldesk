<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'exams');
$examId = (int)($_GET['exam_id'] ?? 0);
$classId = (int)($_GET['class_id'] ?? 0);
$examSubjectId = (int)($_GET['exam_subject_id'] ?? 0);
$settings = school_settings($schoolId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_exam') {
            $name = trim((string)($_POST['name'] ?? ''));
            $type = (string)($_POST['exam_type'] ?? 'midterm');
            $start = trim((string)($_POST['start_date'] ?? ''));
            $end = trim((string)($_POST['end_date'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $pub = !empty($_POST['is_published']) ? 1 : 0;
            $sessionId = current_academic_session_id($schoolId);
            if ($name === '' || $start === '' || $end === '') {
                throw new RuntimeException('Exam name, start date, and end date are required.');
            }
            $pdo->prepare(
                "INSERT INTO examinations (school_id, academic_session_id, name, exam_type, start_date, end_date, description, is_published)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, $sessionId, $name, $type, $start, $end, $desc, $pub]);
            redirect('/admin/exams.php?tab=exams', 'success', 'Examination created.');
        } elseif ($action === 'toggle_publish') {
            $eid = (int)($_POST['exam_id'] ?? 0);
            $pub = (int)($_POST['is_published'] ?? 0) === 1 ? 1 : 0;
            $pdo->prepare("UPDATE examinations SET is_published = ? WHERE id = ? AND school_id = ?")->execute([$pub, $eid, $schoolId]);
            if ($pub === 1) {
                notify_school_audience($pdo, $schoolId, 'parents', null, 'exam', 'Exam Results Published', 'New examination results and report cards are available.', '/parent/exams.php');
            }
            redirect('/admin/exams.php?tab=exams', 'success', $pub ? 'Results published to parents.' : 'Exam unpublished.');
        } elseif ($action === 'add_exam_subject') {
            $eid = (int)($_POST['exam_id'] ?? 0);
            $cid = (int)($_POST['class_id'] ?? 0);
            $subId = (int)($_POST['subject_id'] ?? 0);
            $exDate = trim((string)($_POST['exam_date'] ?? date('Y-m-d')));
            $startT = trim((string)($_POST['start_time'] ?? '')) ?: null;
            $endT = trim((string)($_POST['end_time'] ?? '')) ?: null;
            $room = trim((string)($_POST['room_number'] ?? ''));
            $maxM = max(1.0, (float)($_POST['max_marks'] ?? 100));
            $passM = max(0.0, (float)($_POST['passing_marks'] ?? 35));

            $pdo->prepare(
                "INSERT INTO exam_subjects (school_id, exam_id, class_id, subject_id, exam_date, start_time, end_time, room_number, max_marks, passing_marks)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE exam_date = VALUES(exam_date), start_time = VALUES(start_time), end_time = VALUES(end_time), room_number = VALUES(room_number), max_marks = VALUES(max_marks), passing_marks = VALUES(passing_marks)"
            )->execute([$schoolId, $eid, $cid, $subId, $exDate, $startT, $endT, $room, $maxM, $passM]);
            redirect('/admin/exams.php?tab=schedule&exam_id=' . $eid, 'success', 'Exam subject schedule saved.');
        } elseif ($action === 'save_marks') {
            $esId = (int)($_POST['exam_subject_id'] ?? 0);
            $marksMap = $_POST['marks'] ?? [];
            $absentMap = $_POST['is_absent'] ?? [];
            $remarksMap = $_POST['remarks'] ?? [];

            $esStmt = $pdo->prepare("SELECT * FROM exam_subjects WHERE id = ? AND school_id = ? LIMIT 1");
            $esStmt->execute([$esId, $schoolId]);
            $esRow = $esStmt->fetch();
            if (!$esRow) {
                throw new RuntimeException('Exam subject schedule not found.');
            }
            $maxMarks = (float)$esRow['max_marks'];
            $rules = $settings['grading_rules'];

            $pdo->beginTransaction();
            $ins = $pdo->prepare(
                "INSERT INTO marks (school_id, exam_id, exam_subject_id, student_id, marks_obtained, is_absent, grade, remarks, entered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), is_absent = VALUES(is_absent), grade = VALUES(grade), remarks = VALUES(remarks), entered_by = VALUES(entered_by)"
            );
            $cnt = 0;
            foreach ($marksMap as $stuIdRaw => $scoreRaw) {
                $stuId = (int)$stuIdRaw;
                $isAbsent = !empty($absentMap[$stuId]) ? 1 : 0;
                $score = $isAbsent ? 0.0 : max(0.0, min($maxMarks, (float)$scoreRaw));
                $pct = $maxMarks > 0 ? ($score / $maxMarks) * 100 : 0.0;
                $gradeInfo = $isAbsent ? ['grade' => 'AB'] : calculate_grade($pct, $rules);
                $rem = trim((string)($remarksMap[$stuId] ?? '')) ?: null;
                $ins->execute([$schoolId, (int)$esRow['exam_id'], $esId, $stuId, $score, $isAbsent, $gradeInfo['grade'], $rem, (int)$user['id']]);
                $cnt++;
            }
            $pdo->commit();
            redirect('/admin/exams.php?tab=marks&exam_id=' . (int)$esRow['exam_id'] . '&exam_subject_id=' . $esId, 'success', "Marks & grades calculated and saved for {$cnt} student(s).");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/exams.php?tab=' . urlencode($tab), 'danger', $e->getMessage());
    }
}

$examsStmt = $pdo->prepare("SELECT * FROM examinations WHERE school_id = ? ORDER BY start_date DESC");
$examsStmt->execute([$schoolId]);
$exams = $examsStmt->fetchAll();
if ($examId === 0 && !empty($exams)) {
    $examId = (int)$exams[0]['id'];
}

$classesStmt = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level");
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();
if ($classId === 0 && !empty($classes)) {
    $classId = (int)$classes[0]['id'];
}

$subjectsStmt = $pdo->prepare("SELECT id, name, code FROM subjects WHERE school_id = ? ORDER BY name");
$subjectsStmt->execute([$schoolId]);
$subjects = $subjectsStmt->fetchAll();

$scheduleStmt = $pdo->prepare(
    "SELECT es.*, c.name AS class_name, sub.name AS subject_name, sub.code AS subject_code
     FROM exam_subjects es
     INNER JOIN classes c ON c.id = es.class_id
     INNER JOIN subjects sub ON sub.id = es.subject_id
     WHERE es.school_id = ? AND es.exam_id = ?
     ORDER BY es.exam_date, c.numeric_level, sub.name"
);
$scheduleStmt->execute([$schoolId, $examId]);
$schedules = $scheduleStmt->fetchAll();
if ($examSubjectId === 0 && !empty($schedules)) {
    $examSubjectId = (int)$schedules[0]['id'];
}

$pageTitle = 'Examinations & Results';
$activeMenu = 'exams';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Examinations &amp; Report Cards</h1>
        <p class="page-subtitle">Schedule exams, enter marks, calculate grades via configurable rules, and generate PDF report cards.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/admin/settings.php')) ?>" class="btn btn-outline"><i data-lucide="sliders"></i> Grading Rules</a>
    </div>
</div>

<div class="tabs">
    <a href="?tab=exams" class="tab-link <?= $tab === 'exams' ? 'active' : '' ?>">Examinations</a>
    <a href="?tab=schedule&exam_id=<?= $examId ?>" class="tab-link <?= $tab === 'schedule' ? 'active' : '' ?>">Exam Timetable &amp; Subjects</a>
    <a href="?tab=marks&exam_id=<?= $examId ?>" class="tab-link <?= $tab === 'marks' ? 'active' : '' ?>">Enter Marks</a>
    <a href="?tab=results&exam_id=<?= $examId ?>&class_id=<?= $classId ?>" class="tab-link <?= $tab === 'results' ? 'active' : '' ?>">Results &amp; Report Cards</a>
</div>

<?php if ($tab === 'exams'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Create Examination</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_exam">
            <div class="form-group full">
                <label class="form-label">Examination Name *</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Final Examination 2026" required>
            </div>
            <div class="form-group">
                <label class="form-label">Exam Type</label>
                <select name="exam_type" class="form-select">
                    <option value="unit_test">Unit Test</option>
                    <option value="midterm">Midterm</option>
                    <option value="final">Final Exam</option>
                    <option value="practical">Practical</option>
                </select>
            </div>
            <div class="form-group" style="justify-content:flex-end;">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" name="is_published" value="1" checked>
                    <span>Publish results to Parent Portal</span>
                </label>
            </div>
            <div class="form-group">
                <label class="form-label">Start Date *</label>
                <input type="date" name="start_date" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">End Date *</label>
                <input type="date" name="end_date" class="form-control" required>
            </div>
            <div class="form-group full">
                <label class="form-label">Description</label>
                <input type="text" name="description" class="form-control">
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Create Examination</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Scheduled Examinations</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Exam</th><th>Dates</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($exams as $ex): ?>
                        <tr>
                            <td><strong><?= e($ex['name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e(ucfirst(str_replace('_', ' ', $ex['exam_type']))) ?></div></td>
                            <td><?= e(format_date($ex['start_date'], $schoolId)) ?> &ndash; <?= e(format_date($ex['end_date'], $schoolId)) ?></td>
                            <td><span class="badge <?= (int)$ex['is_published'] ? 'badge-success' : 'badge-warning' ?>"><?= (int)$ex['is_published'] ? 'Published' : 'Draft' ?></span></td>
                            <td>
                                <div class="table-actions">
                                    <a href="?tab=schedule&exam_id=<?= (int)$ex['id'] ?>" class="btn btn-outline btn-sm">Timetable</a>
                                    <a href="?tab=results&exam_id=<?= (int)$ex['id'] ?>" class="btn btn-outline btn-sm">Results</a>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_publish">
                                        <input type="hidden" name="exam_id" value="<?= (int)$ex['id'] ?>">
                                        <input type="hidden" name="is_published" value="<?= (int)$ex['is_published'] ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-outline btn-sm"><?= (int)$ex['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'schedule'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Add Subject to Exam Timetable</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_exam_subject">
            <div class="form-group">
                <label class="form-label">Examination *</label>
                <select name="exam_id" class="form-select" required>
                    <?php foreach ($exams as $ex): ?>
                        <option value="<?= (int)$ex['id'] ?>" <?= $examId === (int)$ex['id'] ? 'selected' : '' ?>><?= e($ex['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Class *</label>
                <select name="class_id" class="form-select" required>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Subject *</label>
                <select name="subject_id" class="form-select" required>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int)$sub['id'] ?>"><?= e($sub['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Exam Date *</label>
                <input type="date" name="exam_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Start Time</label>
                <input type="time" name="start_time" class="form-control" value="09:00">
            </div>
            <div class="form-group">
                <label class="form-label">End Time</label>
                <input type="time" name="end_time" class="form-control" value="11:00">
            </div>
            <div class="form-group">
                <label class="form-label">Max Marks *</label>
                <input type="number" step="0.5" name="max_marks" class="form-control" value="100" required>
            </div>
            <div class="form-group">
                <label class="form-label">Passing Marks *</label>
                <input type="number" step="0.5" name="passing_marks" class="form-control" value="35" required>
            </div>
            <div class="form-group full">
                <label class="form-label">Room Number</label>
                <input type="text" name="room_number" class="form-control" placeholder="Hall A / Room 101">
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Save Exam Subject</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Examination Timetable</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Class</th><th>Subject</th><th>Date &amp; Time</th><th>Max / Pass</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($schedules as $sc): ?>
                        <tr>
                            <td style="font-weight:700;"><?= e($sc['class_name']) ?></td>
                            <td><?= e($sc['subject_name']) ?></td>
                            <td><?= e(format_date($sc['exam_date'], $schoolId)) ?><div style="font-size:11.5px;color:var(--text-muted);"><?= e(substr((string)$sc['start_time'], 0, 5) . ' - ' . substr((string)$sc['end_time'], 0, 5)) ?> (<?= e($sc['room_number'] ?: 'TBA') ?>)</div></td>
                            <td class="tabular-nums"><?= (float)$sc['max_marks'] ?> / <?= (float)$sc['passing_marks'] ?></td>
                            <td><a href="?tab=marks&exam_id=<?= $examId ?>&exam_subject_id=<?= (int)$sc['id'] ?>" class="btn btn-outline btn-sm">Enter Marks</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'marks'):
    $selectedEs = null;
    foreach ($schedules as $sc) {
        if ((int)$sc['id'] === $examSubjectId) {
            $selectedEs = $sc;
            break;
        }
    }
    $stuMarksRows = [];
    if ($selectedEs) {
        $smStmt = $pdo->prepare(
            "SELECT s.id, s.admission_no, s.first_name, s.last_name, m.marks_obtained, m.is_absent, m.grade, m.remarks
             FROM students s
             LEFT JOIN marks m ON m.student_id = s.id AND m.exam_subject_id = ? AND m.school_id = s.school_id
             WHERE s.school_id = ? AND s.class_id = ? AND s.status = 'active'
             ORDER BY s.first_name, s.last_name"
        );
        $smStmt->execute([$examSubjectId, $schoolId, (int)$selectedEs['class_id']]);
        $stuMarksRows = $smStmt->fetchAll();
    }
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="marks">
        <div class="filter-field">
            <label class="form-label">Examination</label>
            <select name="exam_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($exams as $ex): ?>
                    <option value="<?= (int)$ex['id'] ?>" <?= $examId === (int)$ex['id'] ? 'selected' : '' ?>><?= e($ex['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Class &amp; Subject</label>
            <select name="exam_subject_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($schedules as $sc): ?>
                    <option value="<?= (int)$sc['id'] ?>" <?= $examSubjectId === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['class_name'] . ' — ' . $sc['subject_name']) ?> (Max <?= (float)$sc['max_marks'] ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary">Load</button>
    </form>

    <?php if ($selectedEs): ?>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Enter Marks: <?= e($selectedEs['class_name'] . ' — ' . $selectedEs['subject_name']) ?> (Max: <?= (float)$selectedEs['max_marks'] ?>)</span>
        </div>
        <form method="post" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_marks">
            <input type="hidden" name="exam_subject_id" value="<?= $examSubjectId ?>">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Adm #</th><th>Student</th><th>Marks Obtained</th><th>Absent</th><th>Current Grade</th><th>Remarks</th></tr></thead>
                    <tbody>
                        <?php foreach ($stuMarksRows as $sm): ?>
                            <tr>
                                <td><code><?= e($sm['admission_no']) ?></code></td>
                                <td style="font-weight:600;"><?= e($sm['first_name'] . ' ' . $sm['last_name']) ?></td>
                                <td><input type="number" step="0.5" min="0" max="<?= (float)$selectedEs['max_marks'] ?>" name="marks[<?= (int)$sm['id'] ?>]" class="form-control" style="max-width:120px;" value="<?= e($sm['marks_obtained'] ?? '') ?>"></td>
                                <td><input type="checkbox" name="is_absent[<?= (int)$sm['id'] ?>]" value="1" <?= !empty($sm['is_absent']) ? 'checked' : '' ?>></td>
                                <td><span class="badge badge-primary"><?= e($sm['grade'] ?? '—') ?></span></td>
                                <td><input type="text" name="remarks[<?= (int)$sm['id'] ?>]" class="form-control" value="<?= e($sm['remarks'] ?? '') ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="padding:16px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">Save Marks &amp; Auto-Grade</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

<?php elseif ($tab === 'results'):
    $resStmt = $pdo->prepare(
        "SELECT s.id, s.admission_no, s.first_name, s.last_name,
                SUM(CASE WHEN m.is_absent = 0 THEN m.marks_obtained ELSE 0 END) AS obtained_total,
                SUM(es.max_marks) AS max_total,
                SUM(CASE WHEN m.is_absent = 1 OR m.marks_obtained < es.passing_marks THEN 1 ELSE 0 END) AS failed_subjects,
                COUNT(m.id) AS subjects_graded
         FROM students s
         INNER JOIN marks m ON m.student_id = s.id AND m.exam_id = ? AND m.school_id = s.school_id
         INNER JOIN exam_subjects es ON es.id = m.exam_subject_id
         WHERE s.school_id = ? AND s.class_id = ?
         GROUP BY s.id
         ORDER BY obtained_total DESC"
    );
    $resStmt->execute([$examId, $schoolId, $classId]);
    $resultRows = $resStmt->fetchAll();
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="results">
        <div class="filter-field">
            <label class="form-label">Examination</label>
            <select name="exam_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($exams as $ex): ?>
                    <option value="<?= (int)$ex['id'] ?>" <?= $examId === (int)$ex['id'] ? 'selected' : '' ?>><?= e($ex['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Class</label>
            <select name="class_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary">View Results</button>
    </form>

    <div class="card">
        <div class="card-header"><span class="card-title">Class Result Summary &amp; Report Cards</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Adm #</th><th>Student</th><th>Subjects</th><th>Total Score</th><th>Percentage</th><th>Grade</th><th>Result</th><th>Report Card</th></tr></thead>
                <tbody>
                    <?php if (empty($resultRows)): ?>
                        <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:24px;">No marks graded yet for this exam &amp; class.</td></tr>
                    <?php else: ?>
                        <?php foreach ($resultRows as $rr):
                            $pct = (float)$rr['max_total'] > 0 ? round(((float)$rr['obtained_total'] / (float)$rr['max_total']) * 100, 2) : 0.0;
                            $gr = calculate_grade($pct, $settings['grading_rules']);
                            $passed = ((int)$rr['failed_subjects'] === 0) && $gr['pass'];
                        ?>
                            <tr>
                                <td><code><?= e($rr['admission_no']) ?></code></td>
                                <td style="font-weight:700;"><?= e($rr['first_name'] . ' ' . $rr['last_name']) ?></td>
                                <td class="tabular-nums"><?= (int)$rr['subjects_graded'] ?></td>
                                <td class="tabular-nums"><?= (float)$rr['obtained_total'] ?> / <?= (float)$rr['max_total'] ?></td>
                                <td class="tabular-nums" style="font-weight:600;"><?= $pct ?>%</td>
                                <td><span class="badge badge-primary"><?= e($gr['grade']) ?></span></td>
                                <td><span class="badge <?= $passed ? 'badge-success' : 'badge-danger' ?>"><?= $passed ? 'Pass' : 'Fail' ?></span></td>
                                <td>
                                    <a href="<?= e(app_url('/admin/report_card.php?exam_id=' . $examId . '&student_id=' . (int)$rr['id'])) ?>" class="btn btn-outline btn-sm">View</a>
                                    <a href="<?= e(app_url('/admin/report_card.php?exam_id=' . $examId . '&student_id=' . (int)$rr['id'] . '&download=pdf')) ?>" class="btn btn-outline btn-sm">PDF</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
