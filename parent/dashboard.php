<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$attPct = 0.0;
$pendingFeeTotal = 0.0;
$activeHwCount = 0;
$latestExamPct = '—';

if ($activeChild) {
    $cid = (int)$activeChild['id'];
    $aSt = $pdo->prepare("SELECT COUNT(*) AS tot, SUM(status IN ('present','late')) AS ok_cnt FROM attendance WHERE student_id = ? AND school_id = ?");
    $aSt->execute([$cid, $schoolId]);
    $ar = $aSt->fetch();
    $attPct = (int)$ar['tot'] > 0 ? round(((int)$ar['ok_cnt'] / (int)$ar['tot']) * 100, 1) : 0.0;

    $fSt = $pdo->prepare(
        "SELECT COALESCE(SUM(GREATEST(0, (base_amount + late_fee_amount) - (discount_amount + scholarship_amount) - paid_amount)), 0)
         FROM student_fees WHERE student_id = ? AND school_id = ? AND status != 'waived'"
    );
    $fSt->execute([$cid, $schoolId]);
    $pendingFeeTotal = (float)$fSt->fetchColumn();

    if (!empty($activeChild['class_id'])) {
        $hSt = $pdo->prepare("SELECT COUNT(*) FROM homework WHERE school_id = ? AND class_id = ? AND due_date >= CURDATE() AND status = 'active'");
        $hSt->execute([$schoolId, (int)$activeChild['class_id']]);
        $activeHwCount = (int)$hSt->fetchColumn();
    }

    $mSt = $pdo->prepare(
        "SELECT SUM(IF(m.is_absent=0,m.marks_obtained,0)) AS obt, SUM(es.max_marks) AS mx
         FROM marks m INNER JOIN examinations ex ON ex.id=m.exam_id INNER JOIN exam_subjects es ON es.id=m.exam_subject_id
         WHERE m.student_id = ? AND m.school_id = ? AND ex.is_published = 1
         GROUP BY m.exam_id ORDER BY ex.start_date DESC LIMIT 1"
    );
    $mSt->execute([$cid, $schoolId]);
    $mr = $mSt->fetch();
    if ($mr && (float)$mr['mx'] > 0) {
        $latestExamPct = round(((float)$mr['obt'] / (float)$mr['mx']) * 100, 1) . '%';
    }
}

$annStmt = $pdo->prepare(
    "SELECT * FROM announcements
     WHERE school_id = ? AND (target_audience IN ('all','parents') OR (target_audience = 'class' AND target_class_id = ?))
     ORDER BY is_pinned DESC, published_at DESC LIMIT 5"
);
$annStmt->execute([$schoolId, (int)($activeChild['class_id'] ?? 0)]);
$announcements = $annStmt->fetchAll();

$pageTitle = 'Parent Portal Overview';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Welcome, <?= e($parent['guardian_name']) ?></h1>
        <p class="page-subtitle">Monitor attendance, fee receipts, exam report cards, homework, and school notices.</p>
    </div>
</div>

<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
<div class="grid-4">
    <div class="kpi-card">
        <div><div class="kpi-label">Attendance Rate</div><div class="kpi-value"><?= $attPct ?>%</div><div class="kpi-meta"><a href="<?= e(app_url('/parent/attendance.php')) ?>">View attendance &rarr;</a></div></div>
        <div class="kpi-icon info"><i data-lucide="calendar-check"></i></div>
    </div>
    <div class="kpi-card">
        <div><div class="kpi-label">Pending Fees</div><div class="kpi-value" style="color:<?= $pendingFeeTotal > 0 ? 'var(--danger)' : 'var(--success)' ?>;"><?= e(format_money($pendingFeeTotal, $schoolId)) ?></div><div class="kpi-meta"><a href="<?= e(app_url('/parent/fees.php')) ?>">Fees &amp; receipts &rarr;</a></div></div>
        <div class="kpi-icon <?= $pendingFeeTotal > 0 ? 'danger' : 'success' ?>"><i data-lucide="wallet"></i></div>
    </div>
    <div class="kpi-card">
        <div><div class="kpi-label">Latest Exam Score</div><div class="kpi-value"><?= e($latestExamPct) ?></div><div class="kpi-meta"><a href="<?= e(app_url('/parent/exams.php')) ?>">Report cards &rarr;</a></div></div>
        <div class="kpi-icon primary"><i data-lucide="award"></i></div>
    </div>
    <div class="kpi-card">
        <div><div class="kpi-label">Active Homework</div><div class="kpi-value"><?= $activeHwCount ?></div><div class="kpi-meta"><a href="<?= e(app_url('/parent/homework.php')) ?>">View homework &rarr;</a></div></div>
        <div class="kpi-icon warning"><i data-lucide="book-open"></i></div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><span class="card-title">Recent School Announcements &amp; Notices</span><a href="<?= e(app_url('/parent/announcements.php')) ?>" class="btn btn-outline btn-sm">View All</a></div>
    <div class="card-body">
        <?php if (empty($announcements)): ?>
            <p style="color:var(--text-muted);">No announcements right now.</p>
        <?php else: ?>
            <div style="display:grid;gap:12px;">
                <?php foreach ($announcements as $ann): ?>
                    <div style="padding-bottom:10px;border-bottom:1px solid var(--surface-alt);">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <strong><?= e($ann['title']) ?></strong>
                            <span class="badge badge-info"><?= e(format_date($ann['published_at'], $schoolId)) ?></span>
                        </div>
                        <p style="font-size:13px;color:var(--text-muted);margin-top:4px;"><?= e($ann['content']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
