<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$grid = [];
$maxP = 6;
if ($activeChild && !empty($activeChild['section_id'])) {
    $ttStmt = $pdo->prepare(
        "SELECT tt.*, sub.name AS subject_name, CONCAT(t.first_name,' ',t.last_name) AS teacher_name
         FROM timetable tt
         LEFT JOIN subjects sub ON sub.id = tt.subject_id
         LEFT JOIN teachers t ON t.id = tt.teacher_id
         WHERE tt.school_id = ? AND tt.section_id = ?
         ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
    );
    $ttStmt->execute([$schoolId, (int)$activeChild['section_id']]);
    foreach ($ttStmt->fetchAll() as $sl) {
        $grid[$sl['day_of_week']][(int)$sl['period_number']] = $sl;
        $maxP = max($maxP, (int)$sl['period_number']);
    }
}

$pageTitle = 'Class Timetable';
$activeMenu = 'timetable';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div><h1 class="page-title">Class Timetable</h1><p class="page-subtitle">Weekly schedule for your child's class and section.</p></div>
    <div class="header-actions no-print"><button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print</button></div>
</div>
<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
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
                                <?php elseif ((int)$cell['is_break'] === 1): ?>
                                    <span class="badge badge-warning"><?= e($cell['break_label'] ?: 'Break') ?></span>
                                <?php else: ?>
                                    <div style="font-weight:700;color:var(--primary);font-size:12.5px;"><?= e($cell['subject_name']) ?></div>
                                    <div style="font-size:11.5px;"><?= e($cell['teacher_name'] ?: 'TBA') ?></div>
                                    <div style="font-size:11px;color:var(--text-muted);"><?= e(substr($cell['start_time'], 0, 5) . ' - ' . substr($cell['end_time'], 0, 5)) ?></div>
                                <?php endif; ?>
                            </td>
                        <?php endfor; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
