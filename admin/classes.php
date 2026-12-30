<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'classes');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_class') {
            $id = (int)($_POST['class_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $level = (int)($_POST['numeric_level'] ?? 1);
            $capacity = max(1, (int)($_POST['capacity'] ?? 40));
            $desc = trim((string)($_POST['description'] ?? ''));
            if ($name === '') {
                throw new RuntimeException('Class name is required.');
            }
            if ($id > 0) {
                $pdo->prepare("UPDATE classes SET name = ?, numeric_level = ?, capacity = ?, description = ? WHERE id = ? AND school_id = ?")
                    ->execute([$name, $level, $capacity, $desc, $id, $schoolId]);
            } else {
                $pdo->prepare("INSERT INTO classes (school_id, name, numeric_level, capacity, description) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$schoolId, $name, $level, $capacity, $desc]);
            }
            redirect('/admin/classes.php?tab=classes', 'success', 'Class saved.');
        } elseif ($action === 'delete_class') {
            $pdo->prepare("DELETE FROM classes WHERE id = ? AND school_id = ?")->execute([(int)$_POST['class_id'], $schoolId]);
            redirect('/admin/classes.php?tab=classes', 'success', 'Class removed.');
        } elseif ($action === 'save_section') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $room = trim((string)($_POST['room_number'] ?? ''));
            $capacity = max(1, (int)($_POST['capacity'] ?? 35));
            $teacherId = (int)($_POST['class_teacher_id'] ?? 0) ?: null;
            if ($classId <= 0 || $name === '') {
                throw new RuntimeException('Class and section name are required.');
            }
            $pdo->prepare("INSERT INTO sections (school_id, class_id, name, room_number, capacity, class_teacher_id) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$schoolId, $classId, $name, $room, $capacity, $teacherId]);
            redirect('/admin/classes.php?tab=classes', 'success', 'Section created.');
        } elseif ($action === 'delete_section') {
            $pdo->prepare("DELETE FROM sections WHERE id = ? AND school_id = ?")->execute([(int)$_POST['section_id'], $schoolId]);
            redirect('/admin/classes.php?tab=classes', 'success', 'Section deleted.');
        } elseif ($action === 'save_subject') {
            $name = trim((string)($_POST['name'] ?? ''));
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $type = (string)($_POST['type'] ?? 'core');
            $desc = trim((string)($_POST['description'] ?? ''));
            if ($name === '' || $code === '') {
                throw new RuntimeException('Subject name and code are required.');
            }
            $pdo->prepare("INSERT INTO subjects (school_id, name, code, type, description) VALUES (?, ?, ?, ?, ?)")
                ->execute([$schoolId, $name, $code, $type, $desc]);
            redirect('/admin/classes.php?tab=subjects', 'success', 'Subject created.');
        } elseif ($action === 'assign_subject') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionId = (int)($_POST['section_id'] ?? 0) ?: null;
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = (int)($_POST['teacher_id'] ?? 0) ?: null;
            $pdo->prepare(
                "INSERT INTO class_subjects (school_id, class_id, section_id, subject_id, teacher_id) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id)"
            )->execute([$schoolId, $classId, $sectionId, $subjectId, $teacherId]);
            redirect('/admin/classes.php?tab=subjects', 'success', 'Subject assigned to class/teacher.');
        } elseif ($action === 'delete_assignment') {
            $pdo->prepare("DELETE FROM class_subjects WHERE id = ? AND school_id = ?")->execute([(int)$_POST['id'], $schoolId]);
            redirect('/admin/classes.php?tab=subjects', 'success', 'Subject assignment removed.');
        } elseif ($action === 'save_session') {
            $name = trim((string)($_POST['name'] ?? ''));
            $start = trim((string)($_POST['start_date'] ?? ''));
            $end = trim((string)($_POST['end_date'] ?? ''));
            $isCurrent = !empty($_POST['is_current']) ? 1 : 0;
            if ($name === '' || $start === '' || $end === '') {
                throw new RuntimeException('Session name, start date, and end date are required.');
            }
            $pdo->beginTransaction();
            if ($isCurrent) {
                $pdo->prepare("UPDATE academic_sessions SET is_current = 0 WHERE school_id = ?")->execute([$schoolId]);
            }
            $pdo->prepare("INSERT INTO academic_sessions (school_id, name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?)")
                ->execute([$schoolId, $name, $start, $end, $isCurrent]);
            $newSessId = (int)$pdo->lastInsertId();
            if ($isCurrent) {
                $pdo->prepare("UPDATE school_settings SET academic_session_id = ? WHERE school_id = ?")->execute([$newSessId, $schoolId]);
            }
            $pdo->commit();
            redirect('/admin/classes.php?tab=sessions', 'success', 'Academic session saved.');
        } elseif ($action === 'activate_session') {
            $sid = (int)($_POST['session_id'] ?? 0);
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE academic_sessions SET is_current = 0 WHERE school_id = ?")->execute([$schoolId]);
            $pdo->prepare("UPDATE academic_sessions SET is_current = 1 WHERE id = ? AND school_id = ?")->execute([$sid, $schoolId]);
            $pdo->prepare("UPDATE school_settings SET academic_session_id = ? WHERE school_id = ?")->execute([$sid, $schoolId]);
            $pdo->commit();
            redirect('/admin/classes.php?tab=sessions', 'success', 'Active academic session switched.');
        } elseif ($action === 'promote_students') {
            $toClassId = (int)($_POST['to_class_id'] ?? 0);
            $toSectionId = (int)($_POST['to_section_id'] ?? 0) ?: null;
            $toSessionId = (int)($_POST['to_session_id'] ?? 0) ?: current_academic_session_id($schoolId);
            $studentIds = array_map('intval', $_POST['student_ids'] ?? []);
            if ($toClassId <= 0 || empty($studentIds)) {
                throw new RuntimeException('Select destination class and at least one student to promote.');
            }
            $pdo->beginTransaction();
            $upd = $pdo->prepare("UPDATE students SET class_id = ?, section_id = ?, academic_session_id = ? WHERE id = ? AND school_id = ?");
            $count = 0;
            foreach ($studentIds as $sid) {
                $upd->execute([$toClassId, $toSectionId, $toSessionId, $sid, $schoolId]);
                $count += $upd->rowCount();
            }
            $pdo->commit();
            redirect('/admin/classes.php?tab=promote', 'success', "Promoted {$count} student(s) successfully.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/classes.php?tab=' . urlencode($tab), 'danger', $e->getMessage());
    }
}

$classesStmt = $pdo->prepare(
    "SELECT c.*, (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = 'active') AS student_count
     FROM classes c WHERE c.school_id = ? ORDER BY c.numeric_level, c.name"
);
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();

$sectionsStmt = $pdo->prepare(
    "SELECT sec.*, c.name AS class_name, CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
            (SELECT COUNT(*) FROM students s WHERE s.section_id = sec.id AND s.status = 'active') AS student_count
     FROM sections sec
     INNER JOIN classes c ON c.id = sec.class_id
     LEFT JOIN teachers t ON t.id = sec.class_teacher_id
     WHERE sec.school_id = ? ORDER BY c.numeric_level, sec.name"
);
$sectionsStmt->execute([$schoolId]);
$sections = $sectionsStmt->fetchAll();

$teachersStmt = $pdo->prepare("SELECT id, first_name, last_name FROM teachers WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$teachersStmt->execute([$schoolId]);
$teachers = $teachersStmt->fetchAll();

$subjectsStmt = $pdo->prepare("SELECT * FROM subjects WHERE school_id = ? ORDER BY name");
$subjectsStmt->execute([$schoolId]);
$subjects = $subjectsStmt->fetchAll();

$assignmentsStmt = $pdo->prepare(
    "SELECT cs.*, c.name AS class_name, sec.name AS section_name, sub.name AS subject_name, sub.code,
            CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
     FROM class_subjects cs
     INNER JOIN classes c ON c.id = cs.class_id
     LEFT JOIN sections sec ON sec.id = cs.section_id
     INNER JOIN subjects sub ON sub.id = cs.subject_id
     LEFT JOIN teachers t ON t.id = cs.teacher_id
     WHERE cs.school_id = ?
     ORDER BY c.numeric_level, sec.name, sub.name"
);
$assignmentsStmt->execute([$schoolId]);
$assignments = $assignmentsStmt->fetchAll();

$sessionsStmt = $pdo->prepare("SELECT * FROM academic_sessions WHERE school_id = ? ORDER BY start_date DESC");
$sessionsStmt->execute([$schoolId]);
$sessions = $sessionsStmt->fetchAll();

$fromClassId = (int)($_GET['from_class_id'] ?? ($classes[0]['id'] ?? 0));
$promoteCandidates = [];
if ($fromClassId > 0) {
    $ps = $pdo->prepare(
        "SELECT s.id, s.admission_no, s.first_name, s.last_name, sec.name AS section_name
         FROM students s LEFT JOIN sections sec ON sec.id = s.section_id
         WHERE s.school_id = ? AND s.class_id = ? AND s.status = 'active' ORDER BY s.first_name"
    );
    $ps->execute([$schoolId, $fromClassId]);
    $promoteCandidates = $ps->fetchAll();
}

$pageTitle = 'Classes, Sections & Academics';
$activeMenu = 'classes';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Classes, Sections &amp; Sessions</h1>
        <p class="page-subtitle">Configure class capacity, sections, class teachers, subject mappings, academic sessions, and promotions.</p>
    </div>
</div>

<div class="tabs">
    <a href="?tab=classes" class="tab-link <?= $tab === 'classes' ? 'active' : '' ?>">Classes &amp; Sections</a>
    <a href="?tab=subjects" class="tab-link <?= $tab === 'subjects' ? 'active' : '' ?>">Subjects &amp; Teacher Mapping</a>
    <a href="?tab=sessions" class="tab-link <?= $tab === 'sessions' ? 'active' : '' ?>">Academic Sessions</a>
    <a href="?tab=promote" class="tab-link <?= $tab === 'promote' ? 'active' : '' ?>">Promote Students</a>
</div>

<?php if ($tab === 'classes'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Create Class</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_class">
            <div class="form-group">
                <label class="form-label">Class Name *</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Grade 10" required>
            </div>
            <div class="form-group">
                <label class="form-label">Numeric Order</label>
                <input type="number" name="numeric_level" class="form-control" value="10" required>
            </div>
            <div class="form-group">
                <label class="form-label">Capacity</label>
                <input type="number" name="capacity" class="form-control" value="40" required>
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <input type="text" name="description" class="form-control" placeholder="Optional">
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Save Class</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Create Section</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_section">
            <div class="form-group">
                <label class="form-label">Class *</label>
                <select name="class_id" class="form-select" required>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Section Name *</label>
                <input type="text" name="name" class="form-control" placeholder="A, B, Rose..." required>
            </div>
            <div class="form-group">
                <label class="form-label">Room Number</label>
                <input type="text" name="room_number" class="form-control" placeholder="Room 105">
            </div>
            <div class="form-group">
                <label class="form-label">Section Capacity</label>
                <input type="number" name="capacity" class="form-control" value="35">
            </div>
            <div class="form-group full">
                <label class="form-label">Class Teacher</label>
                <select name="class_teacher_id" class="form-select">
                    <option value="">-- Unassigned --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int)$t['id'] ?>"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Add Section</button></div>
        </form>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Classes (<?= count($classes) ?>)</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Class</th><th>Level</th><th>Enrolled / Capacity</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($classes as $c): ?>
                        <tr>
                            <td style="font-weight:700;"><?= e($c['name']) ?></td>
                            <td><?= (int)$c['numeric_level'] ?></td>
                            <td class="tabular-nums"><?= (int)$c['student_count'] ?> / <?= (int)$c['capacity'] ?></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_class">
                                    <input type="hidden" name="class_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete class <?= e($c['name']) ?>?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Sections (<?= count($sections) ?>)</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Class - Section</th><th>Room</th><th>Class Teacher</th><th>Enrolled / Cap</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($sections as $sec): ?>
                        <tr>
                            <td style="font-weight:700;"><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></td>
                            <td><?= e($sec['room_number'] ?: '—') ?></td>
                            <td><?= e($sec['teacher_name'] ?: 'Unassigned') ?></td>
                            <td class="tabular-nums"><?= (int)$sec['student_count'] ?> / <?= (int)$sec['capacity'] ?></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_section">
                                    <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete section?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'subjects'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Create Subject</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_subject">
            <div class="form-group">
                <label class="form-label">Subject Name *</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Chemistry" required>
            </div>
            <div class="form-group">
                <label class="form-label">Subject Code *</label>
                <input type="text" name="code" class="form-control" placeholder="CHEM-101" required>
            </div>
            <div class="form-group">
                <label class="form-label">Type</label>
                <select name="type" class="form-select">
                    <option value="core">Core</option>
                    <option value="elective">Elective</option>
                    <option value="practical">Practical</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Description</label>
                <input type="text" name="description" class="form-control">
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Add Subject</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Assign Subject &amp; Teacher to Class</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_subject">
            <div class="form-group">
                <label class="form-label">Class *</label>
                <select name="class_id" class="form-select" required>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Section (Optional)</label>
                <select name="section_id" class="form-select">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Subject *</label>
                <select name="subject_id" class="form-select" required>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int)$sub['id'] ?>"><?= e($sub['name'] . ' (' . $sub['code'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Teacher</label>
                <select name="teacher_id" class="form-select">
                    <option value="">-- Select Teacher --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int)$t['id'] ?>"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Assign Subject</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Class-Subject Assignments</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Class / Section</th><th>Subject</th><th>Code</th><th>Assigned Teacher</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td style="font-weight:600;"><?= e($a['class_name'] . ($a['section_name'] ? ' - ' . $a['section_name'] : ' (All)')) ?></td>
                        <td><?= e($a['subject_name']) ?></td>
                        <td><code><?= e($a['code']) ?></code></td>
                        <td><?= e($a['teacher_name'] ?: 'Unassigned') ?></td>
                        <td>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_assignment">
                                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'sessions'): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Add Academic Session</span></div>
        <form method="post" class="card-body form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_session">
            <div class="form-group full">
                <label class="form-label">Session Name *</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. 2027-2028" required>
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
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" name="is_current" value="1">
                    <span>Set as current active session</span>
                </label>
            </div>
            <div class="form-group full"><button type="submit" class="btn btn-primary">Create Session</button></div>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Academic Sessions</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Name</th><th>Duration</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td style="font-weight:700;"><?= e($s['name']) ?></td>
                            <td><?= e(format_date($s['start_date'], $schoolId)) ?> &ndash; <?= e(format_date($s['end_date'], $schoolId)) ?></td>
                            <td><span class="badge <?= (int)$s['is_current'] === 1 ? 'badge-success' : 'badge-muted' ?>"><?= (int)$s['is_current'] === 1 ? 'Active' : 'Archived' ?></span></td>
                            <td>
                                <?php if ((int)$s['is_current'] !== 1): ?>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="activate_session">
                                        <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Set Active</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'promote'): ?>
<div class="card">
    <div class="card-header"><span class="card-title">Promote Students to Next Class</span></div>
    <div class="card-body">
        <form method="get" class="filter-bar" style="padding:0;border:none;margin-bottom:18px;">
            <input type="hidden" name="tab" value="promote">
            <div class="filter-field">
                <label class="form-label">Select Source Class</label>
                <select name="from_class_id" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $fromClassId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <form method="post" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="promote_students">
            <div class="form-grid-3" style="margin-bottom:18px;">
                <div class="form-group">
                    <label class="form-label">Promote To Class *</label>
                    <select name="to_class_id" class="form-select" required>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Destination Section</label>
                    <select name="to_section_id" class="form-select">
                        <option value="">-- Optional --</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Target Academic Session</label>
                    <select name="to_session_id" class="form-select">
                        <?php foreach ($sessions as $ses): ?>
                            <option value="<?= (int)$ses['id'] ?>" <?= (int)$ses['is_current'] === 1 ? 'selected' : '' ?>><?= e($ses['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="table-wrap" style="margin-bottom:16px;">
                <table class="table">
                    <thead><tr><th style="width:40px;"><input type="checkbox" id="selectAllPromote" onclick="document.querySelectorAll('.promote-chk').forEach(c => c.checked = this.checked)"></th><th>Admission #</th><th>Student Name</th><th>Current Section</th></tr></thead>
                    <tbody>
                        <?php if (empty($promoteCandidates)): ?>
                            <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px;">No active students in selected source class.</td></tr>
                        <?php else: ?>
                            <?php foreach ($promoteCandidates as $cand): ?>
                                <tr>
                                    <td><input type="checkbox" class="promote-chk" name="student_ids[]" value="<?= (int)$cand['id'] ?>"></td>
                                    <td><code><?= e($cand['admission_no']) ?></code></td>
                                    <td style="font-weight:600;"><?= e($cand['first_name'] . ' ' . $cand['last_name']) ?></td>
                                    <td><?= e($cand['section_name'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn btn-primary" data-loading-text="Promoting...">Promote Selected Students</button>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
