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
$assignedSections = teacher_assigned_sections($teacherId, $schoolId);
$secMap = [];
foreach ($assignedSections as $as) {
    $secMap[(int)$as['section_id']] = $as;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_homework') {
            $secId = (int)($_POST['section_id'] ?? 0);
            if (!isset($secMap[$secId])) {
                throw new RuntimeException('You can only assign homework to your assigned classes.');
            }
            $classId = (int)$secMap[$secId]['class_id'];
            $subId = (int)($_POST['subject_id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $dueDate = trim((string)($_POST['due_date'] ?? ''));
            $sessionId = current_academic_session_id($schoolId);
            if ($subId <= 0 || $title === '' || $desc === '' || $dueDate === '') {
                throw new RuntimeException('Subject, title, description, and deadline are required.');
            }

            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO homework (school_id, academic_session_id, class_id, section_id, subject_id, teacher_id, title, description, assigned_date, due_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, 'active')"
            )->execute([$schoolId, $sessionId, $classId, $secId, $subId, $teacherId, $title, $desc, $dueDate]);
            $hwId = (int)$pdo->lastInsertId();

            if (!empty($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
                $up = handle_secure_upload($_FILES['attachment'], 'homework', DOC_MIME_TYPES);
                if (!$up['ok']) {
                    throw new RuntimeException($up['error']);
                }
                $pdo->prepare(
                    "INSERT INTO homework_attachments (school_id, homework_id, original_name, file_path, mime_type, file_size)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$schoolId, $hwId, $up['original_name'], $up['path'], $up['mime_type'], $up['size']]);
            }

            $stQ = $pdo->prepare("SELECT id FROM students WHERE school_id = ? AND section_id = ? AND status = 'active'");
            $stQ->execute([$schoolId, $secId]);
            $insSub = $pdo->prepare("INSERT IGNORE INTO homework_submissions (school_id, homework_id, student_id, status) VALUES (?, ?, ?, 'pending')");
            foreach ($stQ->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $insSub->execute([$schoolId, $hwId, (int)$sid]);
            }

            notify_school_audience($pdo, $schoolId, 'class', $classId, 'homework', 'New Homework: ' . $title, "Due {$dueDate}", '/parent/homework.php');
            $pdo->commit();
            redirect('/teacher/homework.php', 'success', 'Homework created and assigned.');
        } elseif ($action === 'update_submission') {
            $subId = (int)($_POST['submission_id'] ?? 0);
            $status = (string)($_POST['status'] ?? 'submitted');
            $pdo->prepare(
                "UPDATE homework_submissions hs
                 INNER JOIN homework hw ON hw.id = hs.homework_id
                 SET hs.status = ?, hs.submitted_at = IF(?='submitted', NOW(), hs.submitted_at)
                 WHERE hs.id = ? AND hs.school_id = ? AND hw.teacher_id = ?"
            )->execute([$status, $status, $subId, $schoolId, $teacherId]);
            redirect('/teacher/homework.php', 'success', 'Submission status updated.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/teacher/homework.php', 'danger', $e->getMessage());
    }
}

$hwStmt = $pdo->prepare(
    "SELECT hw.*, c.name AS class_name, sec.name AS section_name, sub.name AS subject_name,
            (SELECT id FROM homework_attachments ha WHERE ha.homework_id = hw.id LIMIT 1) AS attachment_id
     FROM homework hw
     INNER JOIN classes c ON c.id = hw.class_id
     LEFT JOIN sections sec ON sec.id = hw.section_id
     INNER JOIN subjects sub ON sub.id = hw.subject_id
     WHERE hw.school_id = ? AND hw.teacher_id = ?
     ORDER BY hw.due_date DESC"
);
$hwStmt->execute([$schoolId, $teacherId]);
$myHw = $hwStmt->fetchAll();

$subsStmt = $pdo->prepare("SELECT id, name FROM subjects WHERE school_id = ? ORDER BY name");
$subsStmt->execute([$schoolId]);
$subjects = $subsStmt->fetchAll();

$pageTitle = 'Teacher Homework';
$activeMenu = 'homework';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Homework Assignments</h1>
        <p class="page-subtitle">Create homework with file attachments for your classes and track deadlines.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="tHwModal"><i data-lucide="plus"></i> Add Homework</button>
    </div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Title</th><th>Class</th><th>Subject</th><th>Due Date</th><th>Attachment</th></tr></thead>
            <tbody>
                <?php if (empty($myHw)): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:24px;">No homework posted yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($myHw as $h): ?>
                        <tr>
                            <td><strong><?= e($h['title']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e(mb_strimwidth($h['description'], 0, 90, '...')) ?></div></td>
                            <td><?= e($h['class_name'] . ($h['section_name'] ? ' - ' . $h['section_name'] : '')) ?></td>
                            <td><?= e($h['subject_name']) ?></td>
                            <td><span class="badge badge-info"><?= e(format_date($h['due_date'], $schoolId)) ?></span></td>
                            <td>
                                <?php if (!empty($h['attachment_id'])): ?>
                                    <a href="<?= e(app_url('/modules/download.php?type=homework&id=' . (int)$h['attachment_id'])) ?>" class="btn btn-outline btn-sm">Download</a>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="tHwModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Create Homework</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="tHwModal">&times;</button></div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?><input type="hidden" name="action" value="create_homework">
                <div class="form-group">
                    <label class="form-label">Class &amp; Section *</label>
                    <select name="section_id" class="form-select" required>
                        <?php foreach ($assignedSections as $as): ?>
                            <option value="<?= (int)$as['section_id'] ?>"><?= e($as['class_name'] . ' - ' . $as['section_name']) ?></option>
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
                <div class="form-group full"><label class="form-label">Homework Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="form-group full"><label class="form-label">Description *</label><textarea name="description" class="form-control" required></textarea></div>
                <div class="form-group"><label class="form-label">Deadline *</label><input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required></div>
                <div class="form-group"><label class="form-label">Attachment</label><input type="file" name="attachment" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="tHwModal">Cancel</button><button type="submit" class="btn btn-primary">Publish Homework</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
