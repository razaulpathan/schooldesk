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

$ttStmt = $pdo->prepare(
    "SELECT tt.*, sub.name AS subject_name, c.name AS class_name, sec.name AS section_name
     FROM timetable tt
     INNER JOIN classes c ON c.id = tt.class_id
     INNER JOIN sections sec ON sec.id = tt.section_id
     LEFT JOIN subjects sub ON sub.id = tt.subject_id
     WHERE tt.school_id = ? AND tt.teacher_id = ?
     ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
);
$ttStmt->execute([$schoolId, $teacherId]);
$slots = $ttStmt->fetchAll();

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$grid = [];
$maxP = 6;
foreach ($slots as $sl) {
    $grid[$sl['day_of_week']][(int)$sl['period_number']] = $sl;
    $maxP = max($maxP, (int)$sl['period_number']);
}

$pageTitle = 'My Timetable';
$activeMenu = 'timetable';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">My Teaching Timetable</h1>
        <p class="page-subtitle">Weekly schedule across all assigned classes.</p>
    </div>
    <div class="header-actions">
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Timetable</button>
    </div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Day</th><?php for ($p = 1; $p <= $maxP; $p++): ?><th>Period <?= $p ?></th><?php endfor; ?></tr></thead>
            <tbody>
                <?php foreach ($days as $day): ?>
                    <tr>
                        <td style="font-weight:700;background:#F8FAFC;"><?= $day ?></td>
                        <?php for ($p = 1; $p <= $maxP; $p++):
                            $cell = $grid[$day][$p] ?? null;
                        ?>
                            <td>
                                <?php if (!$cell): ?>
                                    <span style="color:#CBD5E1;">—</span>
                                <?php else: ?>
                                    <div style="background:var(--bg);border:1px solid var(--border);padding:7px 9px;border-radius:8px;">
                                        <div style="font-weight:700;color:var(--primary);font-size:12.5px;"><?= e($cell['subject_name']) ?></div>
                                        <div style="font-size:12px;"><?= e($cell['class_name'] . ' - ' . $cell['section_name']) ?></div>
                                        <div style="font-size:11px;color:var(--text-muted);"><?= e(substr($cell['start_time'], 0, 5) . ' - ' . substr($cell['end_time'], 0, 5)) ?> <?= $cell['room_number'] ? '• ' . e($cell['room_number']) : '' ?></div>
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
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
