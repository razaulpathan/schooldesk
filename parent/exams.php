<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$examGroups = [];
if ($activeChild) {
    $cid = (int)$activeChild['id'];
    $mSt = $pdo->prepare(
        "SELECT ex.id AS exam_id, ex.name AS exam_name, ex.start_date,
                sub.name AS subject_name, es.max_marks, es.passing_marks,
                m.marks_obtained, m.is_absent, m.grade, m.remarks
         FROM marks m
         INNER JOIN examinations ex ON ex.id = m.exam_id
         INNER JOIN exam_subjects es ON es.id = m.exam_subject_id
         INNER JOIN subjects sub ON sub.id = es.subject_id
         WHERE m.student_id = ? AND m.school_id = ? AND ex.is_published = 1
         ORDER BY ex.start_date DESC, sub.name ASC"
    );
    $mSt->execute([$cid, $schoolId]);
    foreach ($mSt->fetchAll() as $row) {
        $eid = (int)$row['exam_id'];
        if (!isset($examGroups[$eid])) {
            $examGroups[$eid] = ['name' => $row['exam_name'], 'date' => $row['start_date'], 'items' => []];
        }
        $examGroups[$eid]['items'][] = $row;
    }
}

$pageTitle = 'Examination Results';
$activeMenu = 'exams';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row"><div><h1 class="page-title">Examination Results &amp; Report Cards</h1><p class="page-subtitle">View published grades and download official PDF report cards.</p></div></div>
<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
    <?php if (empty($examGroups)): ?>
        <div class="card"><div class="card-body empty-state"><h3>No published results yet</h3><p>Examination grades will appear here once published by your school.</p></div></div>
    <?php else: ?>
        <?php foreach ($examGroups as $eid => $grp): ?>
            <div class="card">
                <div class="card-header">
                    <span class="card-title"><?= e($grp['name']) ?></span>
                    <div style="display:flex;gap:8px;">
                        <a href="<?= e(app_url('/admin/report_card.php?exam_id=' . $eid . '&student_id=' . (int)$activeChild['id'])) ?>" class="btn btn-outline btn-sm">Report Card</a>
                        <a href="<?= e(app_url('/admin/report_card.php?exam_id=' . $eid . '&student_id=' . (int)$activeChild['id'] . '&download=pdf')) ?>" class="btn btn-primary btn-sm">Download PDF</a>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Subject</th><th>Max</th><th>Passing</th><th>Obtained</th><th>Grade</th><th>Remarks</th></tr></thead>
                        <tbody>
                            <?php foreach ($grp['items'] as $it): ?>
                                <tr>
                                    <td style="font-weight:600;"><?= e($it['subject_name']) ?></td>
                                    <td class="tabular-nums"><?= (float)$it['max_marks'] ?></td>
                                    <td class="tabular-nums"><?= (float)$it['passing_marks'] ?></td>
                                    <td class="tabular-nums" style="font-weight:700;"><?= (int)$it['is_absent'] ? 'Absent' : (float)$it['marks_obtained'] ?></td>
                                    <td><span class="badge badge-primary"><?= e($it['grade'] ?: '—') ?></span></td>
                                    <td><?= e($it['remarks'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
