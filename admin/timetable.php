<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$view = (string)($_GET['view'] ?? 'class');
$sectionId = (int)($_GET['section_id'] ?? 0);
$teacherId = (int)($_GET['teacher_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_slot') {
            $secId = (int)($_POST['section_id'] ?? 0);
            $day = (string)($_POST['day_of_week'] ?? 'Monday');
            $period = max(1, (int)($_POST['period_number'] ?? 1));
            $start = trim((string)($_POST['start_time'] ?? ''));
            $end = trim((string)($_POST['end_time'] ?? ''));
            $isBreak = !empty($_POST['is_break']) ? 1 : 0;
            $breakLabel = trim((string)($_POST['break_label'] ?? 'Break')) ?: null;
            $subId = $isBreak ? null : ((int)($_POST['subject_id'] ?? 0) ?: null);
            $tId = $isBreak ? null : ((int)($_POST['teacher_id'] ?? 0) ?: null);
            $room = $isBreak ? null : (trim((string)($_POST['room_number'] ?? '')) ?: null);
            $sessionId = current_academic_session_id($schoolId);

            if ($secId <= 0 || $start === '' || $end === '' || $start >= $end) {
                throw new RuntimeException('Valid section, day, and time range (end after start) are required.');
            }
            $secStmt = $pdo->prepare("SELECT class_id FROM sections WHERE id = ? AND school_id = ? LIMIT 1");
            $secStmt->execute([$secId, $schoolId]);
            $classIdRow = $secStmt->fetchColumn();
            if (!$classIdRow) {
                throw new RuntimeException('Selected section does not exist in your school.');
            }
            $clsId = (int)$classIdRow;

            if (!$isBreak) {
                if (!$subId) {
                    throw new RuntimeException('Please select a subject or mark the slot as a break.');
                }
                // Check Teacher Conflict on same day & overlapping time in another section
                if ($tId) {
                    $tc = $pdo->prepare(
                        "SELECT c.name AS class_name, sec.name AS section_name, tt.period_number
                         FROM timetable tt
                         INNER JOIN classes c ON c.id = tt.class_id
                         INNER JOIN sections sec ON sec.id = tt.section_id
                         WHERE tt.school_id = ? AND tt.teacher_id = ? AND tt.day_of_week = ?
                           AND NOT (tt.section_id = ? AND tt.period_number = ?)
                           AND tt.start_time < ? AND tt.end_time > ?
                         LIMIT 1"
                    );
                    $tc->execute([$schoolId, $tId, $day, $secId, $period, $end, $start]);
                    $conflict = $tc->fetch();
                    if ($conflict) {
                        throw new RuntimeException("Teacher schedule conflict: already assigned to {$conflict['class_name']} - {$conflict['section_name']} (Period {$conflict['period_number']}) on {$day}.");
                    }
                }
                // Check Room Conflict
                if ($room) {
                    $rc = $pdo->prepare(
                        "SELECT c.name AS class_name, sec.name AS section_name, tt.period_number
                         FROM timetable tt
                         INNER JOIN classes c ON c.id = tt.class_id
                         INNER JOIN sections sec ON sec.id = tt.section_id
                         WHERE tt.school_id = ? AND LOWER(tt.room_number) = LOWER(?) AND tt.day_of_week = ?
                           AND NOT (tt.section_id = ? AND tt.period_number = ?)
                           AND tt.start_time < ? AND tt.end_time > ?
                         LIMIT 1"
                    );
                    $rc->execute([$schoolId, $room, $day, $secId, $period, $end, $start]);
                    $rConf = $rc->fetch();
                    if ($rConf) {
                        throw new RuntimeException("Classroom conflict: '{$room}' is already booked for {$rConf['class_name']} - {$rConf['section_name']} (Period {$rConf['period_number']}) on {$day}.");
                    }
                }
            }

            $pdo->prepare(
                "INSERT INTO timetable (school_id, academic_session_id, class_id, section_id, day_of_week, period_number, start_time, end_time, is_break, break_label, subject_id, teacher_id, room_number)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time), is_break = VALUES(is_break), break_label = VALUES(break_label), subject_id = VALUES(subject_id), teacher_id = VALUES(teacher_id), room_number = VALUES(room_number)"
            )->execute([$schoolId, $sessionId, $clsId, $secId, $day, $period, $start, $end, $isBreak, $breakLabel, $subId, $tId, $room]);
            redirect('/admin/timetable.php?view=class&section_id=' . $secId, 'success', 'Timetable slot saved.');
        } elseif ($action === 'delete_slot') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM timetable WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
            redirect('/admin/timetable.php?view=' . urlencode($view) . '&section_id=' . $sectionId, 'success', 'Timetable slot deleted.');
        }
    } catch (Throwable $e) {
        redirect('/admin/timetable.php?view=' . urlencode($view) . '&section_id=' . $sectionId, 'danger', $e->getMessage());
    }
}

$sectionsStmt = $pdo->prepare("SELECT sec.id, sec.name AS section_name, c.name AS class_name, sec.room_number FROM sections sec INNER JOIN classes c ON c.id = sec.class_id WHERE sec.school_id = ? ORDER BY c.numeric_level, sec.name");
$sectionsStmt->execute([$schoolId]);
$sections = $sectionsStmt->fetchAll();
if ($sectionId === 0 && !empty($sections)) {
    $sectionId = (int)$sections[0]['id'];
}

$teachersStmt = $pdo->prepare("SELECT id, first_name, last_name FROM teachers WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$teachersStmt->execute([$schoolId]);
$teachers = $teachersStmt->fetchAll();
if ($teacherId === 0 && !empty($teachers)) {
    $teacherId = (int)$teachers[0]['id'];
}

$subjectsStmt = $pdo->prepare("SELECT id, name, code FROM subjects WHERE school_id = ? ORDER BY name");
$subjectsStmt->execute([$schoolId]);
$subjects = $subjectsStmt->fetchAll();

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
if ($view === 'teacher') {
    $ttStmt = $pdo->prepare(
        "SELECT tt.*, sub.name AS subject_name, c.name AS class_name, sec.name AS section_name
         FROM timetable tt
         LEFT JOIN subjects sub ON sub.id = tt.subject_id
         INNER JOIN classes c ON c.id = tt.class_id
         INNER JOIN sections sec ON sec.id = tt.section_id
         WHERE tt.school_id = ? AND tt.teacher_id = ?
         ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
    );
    $ttStmt->execute([$schoolId, $teacherId]);
} else {
    $ttStmt = $pdo->prepare(
        "SELECT tt.*, sub.name AS subject_name, CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
         FROM timetable tt
         LEFT JOIN subjects sub ON sub.id = tt.subject_id
         LEFT JOIN teachers t ON t.id = tt.teacher_id
         WHERE tt.school_id = ? AND tt.section_id = ?
         ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
    );
    $ttStmt->execute([$schoolId, $sectionId]);
}
$slots = $ttStmt->fetchAll();
$grid = [];
$maxPeriod = 6;
foreach ($slots as $sl) {
    $grid[$sl['day_of_week']][(int)$sl['period_number']] = $sl;
    if ((int)$sl['period_number'] > $maxPeriod) {
        $maxPeriod = (int)$sl['period_number'];
    }
}

$pageTitle = 'Timetable Management';
$activeMenu = 'timetable';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Weekly Timetable</h1>
        <p class="page-subtitle">Create conflict-free class and teacher schedules with break periods and print support.</p>
    </div>
    <div class="header-actions">
        <button type="button" onclick="window.print()" class="btn btn-outline"><i data-lucide="printer"></i> Print Timetable</button>
        <button type="button" class="btn btn-primary" data-modal-open="slotModal"><i data-lucide="plus"></i> Add Period Slot</button>
    </div>
</div>

<div class="tabs no-print">
    <a href="?view=class&section_id=<?= $sectionId ?>" class="tab-link <?= $view === 'class' ? 'active' : '' ?>">Class-Wise Timetable</a>
    <a href="?view=teacher&teacher_id=<?= $teacherId ?>" class="tab-link <?= $view === 'teacher' ? 'active' : '' ?>">Teacher-Wise Timetable</a>
</div>

<form method="get" class="filter-bar no-print">
    <input type="hidden" name="view" value="<?= e($view) ?>">
    <?php if ($view === 'teacher'): ?>
        <div class="filter-field" style="max-width:300px;">
            <label class="form-label">Select Teacher</label>
            <select name="teacher_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($teachers as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" <?= $teacherId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['first_name'] . ' ' . $t['last_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php else: ?>
        <div class="filter-field" style="max-width:300px;">
            <label class="form-label">Select Class &amp; Section</label>
            <select name="section_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($sections as $sec): ?>
                    <option value="<?= (int)$sec['id'] ?>" <?= $sectionId === (int)$sec['id'] ? 'selected' : '' ?>><?= e($sec['class_name'] . ' - ' . $sec['section_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-secondary">Load Schedule</button>
</form>

<div class="card">
    <div class="card-header"><span class="card-title"><?= $view === 'teacher' ? 'Teacher Weekly Schedule' : 'Class Weekly Schedule' ?></span></div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Day</th>
                    <?php for ($p = 1; $p <= $maxPeriod; $p++): ?>
                        <th>Period <?= $p ?></th>
                    <?php endfor; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($days as $day): ?>
                    <tr>
                        <td style="font-weight:700;background:#F8FAFC;"><?= $day ?></td>
                        <?php for ($p = 1; $p <= $maxPeriod; $p++):
                            $cell = $grid[$day][$p] ?? null;
                        ?>
                            <td style="min-width:145px;">
                                <?php if (!$cell): ?>
                                    <span style="color:#CBD5E1;font-size:12px;">—</span>
                                <?php elseif ((int)$cell['is_break'] === 1): ?>
                                    <div style="background:var(--warning-soft);color:#B45309;padding:6px 8px;border-radius:8px;font-size:12px;font-weight:600;text-align:center;">
                                        <?= e($cell['break_label'] ?: 'Break') ?>
                                        <div style="font-size:10.5px;opacity:0.85;"><?= e(substr($cell['start_time'], 0, 5) . ' - ' . substr($cell['end_time'], 0, 5)) ?></div>
                                    </div>
                                <?php else: ?>
                                    <div style="background:var(--bg);border:1px solid var(--border);padding:7px 9px;border-radius:8px;position:relative;">
                                        <div style="font-weight:700;font-size:12.5px;color:var(--primary);"><?= e($cell['subject_name'] ?: 'Subject') ?></div>
                                        <div style="font-size:11.5px;color:var(--text);">
                                            <?= $view === 'teacher' ? e($cell['class_name'] . ' - ' . $cell['section_name']) : e($cell['teacher_name'] ?: 'TBA') ?>
                                        </div>
                                        <div style="font-size:11px;color:var(--text-muted);"><?= e(substr($cell['start_time'], 0, 5) . ' - ' . substr($cell['end_time'], 0, 5)) ?> <?= $cell['room_number'] ? '• ' . e($cell['room_number']) : '' ?></div>
                                        <form method="post" class="no-print" style="margin-top:4px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_slot">
                                            <input type="hidden" name="id" value="<?= (int)$cell['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm" style="padding:1px 6px;font-size:10.5px;color:var(--danger);" data-confirm="Remove period slot?">Remove</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        <?php endfor; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="slotModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Add / Update Timetable Period</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="slotModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_slot">
                <div class="form-group">
                    <label class="form-label">Class &amp; Section *</label>
                    <select name="section_id" class="form-select" required>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>" <?= $sectionId === (int)$sec['id'] ? 'selected' : '' ?>><?= e($sec['class_name'] . ' - ' . $sec['section_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Day of Week *</label>
                    <select name="day_of_week" class="form-select" required>
                        <?php foreach ($days as $d): ?>
                            <option value="<?= $d ?>"><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Period Number *</label>
                    <input type="number" min="1" max="12" name="period_number" class="form-control" value="1" required>
                </div>
                <div class="form-group" style="justify-content:flex-end;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="is_break" id="isBreakChk" value="1" onchange="document.getElementById('breakLabelGroup').style.display = this.checked ? 'flex' : 'none';">
                        <span>Mark as Break Period</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label">Start Time *</label>
                    <input type="time" name="start_time" class="form-control" value="08:30" required>
                </div>
                <div class="form-group">
                    <label class="form-label">End Time *</label>
                    <input type="time" name="end_time" class="form-control" value="09:15" required>
                </div>
                <div class="form-group full" id="breakLabelGroup" style="display:none;">
                    <label class="form-label">Break Label</label>
                    <input type="text" name="break_label" class="form-control" value="Lunch / Recess Break">
                </div>
                <div class="form-group">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-select">
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?= (int)$sub['id'] ?>"><?= e($sub['name']) ?></option>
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
                <div class="form-group full">
                    <label class="form-label">Room Number</label>
                    <input type="text" name="room_number" class="form-control" placeholder="e.g. Room 101">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="slotModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Period (Check Conflicts)</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
