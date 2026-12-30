<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$records = [];
$stats = ['tot' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0];
if ($activeChild) {
    $st = $pdo->prepare("SELECT * FROM attendance WHERE student_id = ? AND school_id = ? ORDER BY attendance_date DESC LIMIT 60");
    $st->execute([(int)$activeChild['id'], $schoolId]);
    $records = $st->fetchAll();
    foreach ($records as $r) {
        $stats['tot']++;
        if (isset($stats[$r['status']])) {
            $stats[$r['status']]++;
        }
    }
}
$rate = $stats['tot'] > 0 ? round((($stats['present'] + $stats['late']) / $stats['tot']) * 100, 1) : 0.0;

$pageTitle = 'Child Attendance';
$activeMenu = 'attendance';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row"><div><h1 class="page-title">Attendance Record</h1><p class="page-subtitle">Daily attendance log and summary for your child.</p></div></div>
<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
<div class="grid-4">
    <div class="kpi-card"><div><div class="kpi-label">Attendance Rate</div><div class="kpi-value"><?= $rate ?>%</div></div><div class="kpi-icon info"><i data-lucide="percent"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Present</div><div class="kpi-value" style="color:var(--success);"><?= $stats['present'] ?></div></div><div class="kpi-icon success"><i data-lucide="check"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Late</div><div class="kpi-value" style="color:var(--warning);"><?= $stats['late'] ?></div></div><div class="kpi-icon warning"><i data-lucide="clock"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Absent</div><div class="kpi-value" style="color:var(--danger);"><?= $stats['absent'] ?></div></div><div class="kpi-icon danger"><i data-lucide="x"></i></div></div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Recent Attendance Log</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Date</th><th>Status</th><th>Remarks</th></tr></thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr><td colspan="3" style="text-align:center;color:var(--text-muted);padding:24px;">No attendance entries recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($records as $r):
                        $bc = match ($r['status']) { 'present' => 'badge-success', 'absent' => 'badge-danger', 'late' => 'badge-warning', default => 'badge-info' };
                    ?>
                        <tr>
                            <td><?= e(format_date($r['attendance_date'], $schoolId)) ?></td>
                            <td><span class="badge <?= $bc ?>"><?= e($r['status']) ?></span></td>
                            <td><?= e($r['remarks'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
