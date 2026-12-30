<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $activeChild) {
    verify_csrf();
    $hwId = (int)($_POST['homework_id'] ?? 0);
    $cid = (int)$activeChild['id'];
    $pdo->prepare(
        "INSERT INTO homework_submissions (school_id, homework_id, student_id, status, submitted_at)
         VALUES (?, ?, ?, 'submitted', NOW())
         ON DUPLICATE KEY UPDATE status = 'submitted', submitted_at = NOW()"
    )->execute([$schoolId, $hwId, $cid]);
    redirect('/parent/homework.php?student_id=' . $cid, 'success', 'Homework marked as completed.');
}

$hwList = [];
if ($activeChild && !empty($activeChild['class_id'])) {
    $cid = (int)$activeChild['id'];
    $st = $pdo->prepare(
        "SELECT hw.*, sub.name AS subject_name, CONCAT(t.first_name,' ',t.last_name) AS teacher_name,
                (SELECT id FROM homework_attachments ha WHERE ha.homework_id = hw.id LIMIT 1) AS attachment_id,
                hs.status AS sub_status
         FROM homework hw
         INNER JOIN subjects sub ON sub.id = hw.subject_id
         LEFT JOIN teachers t ON t.id = hw.teacher_id
         LEFT JOIN homework_submissions hs ON hs.homework_id = hw.id AND hs.student_id = ?
         WHERE hw.school_id = ? AND hw.class_id = ? AND (hw.section_id IS NULL OR hw.section_id = ?)
         ORDER BY hw.due_date DESC"
    );
    $st->execute([$cid, $schoolId, (int)$activeChild['class_id'], (int)($activeChild['section_id'] ?? 0)]);
    $hwList = $st->fetchAll();
}

$pageTitle = 'Homework Assignments';
$activeMenu = 'homework';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row"><div><h1 class="page-title">Homework &amp; Deadlines</h1><p class="page-subtitle">View assigned homework, download attachments, and track completion status.</p></div></div>
<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Subject</th><th>Assignment</th><th>Teacher</th><th>Deadline</th><th>Attachment</th><th>Status</th></tr></thead>
            <tbody>
                <?php if (empty($hwList)): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--text-muted);padding:24px;">No homework assigned for this class yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($hwList as $h):
                        $st = $h['sub_status'] ?: 'pending';
                    ?>
                        <tr>
                            <td><span class="badge badge-primary"><?= e($h['subject_name']) ?></span></td>
                            <td><strong><?= e($h['title']) ?></strong><div style="font-size:12.5px;color:var(--text-muted);max-width:340px;"><?= e($h['description']) ?></div></td>
                            <td><?= e($h['teacher_name'] ?: 'Faculty') ?></td>
                            <td><span class="badge <?= strtotime($h['due_date']) < strtotime(date('Y-m-d')) ? 'badge-danger' : 'badge-info' ?>"><?= e(format_date($h['due_date'], $schoolId)) ?></span></td>
                            <td>
                                <?php if (!empty($h['attachment_id'])): ?>
                                    <a href="<?= e(app_url('/modules/download.php?type=homework&id=' . (int)$h['attachment_id'])) ?>" class="btn btn-outline btn-sm">Download</a>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td>
                                <?php if ($st === 'pending'): ?>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="homework_id" value="<?= (int)$h['id'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm">Mark Done</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= e($st) ?></span>
                                <?php endif; ?>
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
