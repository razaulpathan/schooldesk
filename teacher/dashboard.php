<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('teacher');
$schoolId = current_school_id();
$teacher = current_teacher_record();
$pdo = db();

if (!$teacher) {
    render_forbidden_page('Teacher profile not linked to your account.');
}
$teacherId = (int)$teacher['id'];
$assignedSections = teacher_assigned_sections($teacherId, $schoolId);
$secIds = array_column($assignedSections, 'section_id');

$totalMyStudents = 0;
if (!empty($secIds)) {
    $in = implode(',', array_fill(0, count($secIds), '?'));
    $st = $pdo->prepare("SELECT COUNT(*) FROM students WHERE school_id = ? AND status = 'active' AND section_id IN ({$in})");
    $st->execute(array_merge([$schoolId], $secIds));
    $totalMyStudents = (int)$st->fetchColumn();
}

$todayDay = date('l');
$ttStmt = $pdo->prepare(
    "SELECT tt.*, c.name AS class_name, sec.name AS section_name, sub.name AS subject_name
     FROM timetable tt
     INNER JOIN classes c ON c.id = tt.class_id
     INNER JOIN sections sec ON sec.id = tt.section_id
     LEFT JOIN subjects sub ON sub.id = tt.subject_id
     WHERE tt.school_id = ? AND tt.teacher_id = ? AND tt.day_of_week = ?
     ORDER BY tt.period_number ASC"
);
$ttStmt->execute([$schoolId, $teacherId, $todayDay]);
$todayPeriods = $ttStmt->fetchAll();

$hwStmt = $pdo->prepare(
    "SELECT hw.*, c.name AS class_name, sub.name AS subject_name
     FROM homework hw INNER JOIN classes c ON c.id = hw.class_id INNER JOIN subjects sub ON sub.id = hw.subject_id
     WHERE hw.school_id = ? AND hw.teacher_id = ? ORDER BY hw.due_date DESC LIMIT 5"
);
$hwStmt->execute([$schoolId, $teacherId]);
$myHomework = $hwStmt->fetchAll();

$annStmt = $pdo->prepare(
    "SELECT * FROM announcements WHERE school_id = ? AND target_audience IN ('all','teachers') ORDER BY is_pinned DESC, published_at DESC LIMIT 5"
);
$annStmt->execute([$schoolId]);
$announcements = $annStmt->fetchAll();

$pageTitle = 'Teacher Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Welcome, <?= e($teacher['first_name'] . ' ' . $teacher['last_name']) ?></h1>
        <p class="page-subtitle">Employee ID: <code><?= e($teacher['employee_id']) ?></code> &bull; <?= e($teacher['specialization'] ?: 'Faculty') ?></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/teacher/attendance.php')) ?>" class="btn btn-outline"><i data-lucide="calendar-check"></i> Mark Attendance</a>
        <a href="<?= e(app_url('/teacher/homework.php')) ?>" class="btn btn-primary"><i data-lucide="book-open"></i> Assign Homework</a>
    </div>
</div>

<div class="grid-4">
    <div class="kpi-card"><div><div class="kpi-label">Assigned Sections</div><div class="kpi-value"><?= count($assignedSections) ?></div></div><div class="kpi-icon primary"><i data-lucide="layers"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">My Students</div><div class="kpi-value"><?= $totalMyStudents ?></div></div><div class="kpi-icon secondary"><i data-lucide="users"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Classes Today (<?= e($todayDay) ?>)</div><div class="kpi-value"><?= count($todayPeriods) ?></div></div><div class="kpi-icon info"><i data-lucide="clock"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Active Homework</div><div class="kpi-value"><?= count($myHomework) ?></div></div><div class="kpi-icon success"><i data-lucide="book-open"></i></div></div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Today's Teaching Schedule (<?= e($todayDay) ?>)</span><a href="<?= e(app_url('/teacher/timetable.php')) ?>" class="btn btn-outline btn-sm">Full Week</a></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Period</th><th>Time</th><th>Class</th><th>Subject</th><th>Room</th></tr></thead>
                <tbody>
                    <?php if (empty($todayPeriods)): ?>
                        <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:20px;">No periods scheduled for today.</td></tr>
                    <?php else: ?>
                        <?php foreach ($todayPeriods as $tp): ?>
                            <tr>
                                <td>Period <?= (int)$tp['period_number'] ?></td>
                                <td class="tabular-nums"><?= e(substr($tp['start_time'], 0, 5) . ' - ' . substr($tp['end_time'], 0, 5)) ?></td>
                                <td><strong><?= e($tp['class_name'] . ' - ' . $tp['section_name']) ?></strong></td>
                                <td><?= e($tp['subject_name']) ?></td>
                                <td><?= e($tp['room_number'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">School Notices for Faculty</span></div>
        <div class="card-body">
            <?php if (empty($announcements)): ?>
                <p style="color:var(--text-muted);">No faculty announcements.</p>
            <?php else: ?>
                <div style="display:grid;gap:12px;">
                    <?php foreach ($announcements as $ann): ?>
                        <div style="padding-bottom:10px;border-bottom:1px solid var(--surface-alt);">
                            <div style="display:flex;justify-content:space-between;">
                                <strong><?= e($ann['title']) ?></strong>
                                <span class="badge badge-info"><?= e($ann['category']) ?></span>
                            </div>
                            <p style="font-size:12.5px;color:var(--text-muted);margin-top:4px;"><?= e($ann['content']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
