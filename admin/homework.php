<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_homework') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionId = (int)($_POST['section_id'] ?? 0) ?: null;
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = (int)($_POST['teacher_id'] ?? 0) ?: null;
            $title = trim((string)($_POST['title'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $dueDate = trim((string)($_POST['due_date'] ?? ''));
            $sessionId = current_academic_session_id($schoolId);

            if ($classId <= 0 || $subjectId <= 0 || $title === '' || $desc === '' || $dueDate === '') {
                throw new RuntimeException('Class, subject, title, description, and deadline are required.');
            }

            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO homework (school_id, academic_session_id, class_id, section_id, subject_id, teacher_id, title, description, assigned_date, due_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, 'active')"
            )->execute([$schoolId, $sessionId, $classId, $sectionId, $subjectId, $teacherId, $title, $desc, $dueDate]);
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

            // Initialize pending submissions for students in that class/section
            $stSql = "SELECT id FROM students WHERE school_id = ? AND class_id = ? AND status = 'active'";
            $stP = [$schoolId, $classId];
            if ($sectionId) {
                $stSql .= " AND section_id = ?";
                $stP[] = $sectionId;
            }
            $stQ = $pdo->prepare($stSql);
            $stQ->execute($stP);
            $insSub = $pdo->prepare("INSERT IGNORE INTO homework_submissions (school_id, homework_id, student_id, status) VALUES (?, ?, ?, 'pending')");
            foreach ($stQ->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $insSub->execute([$schoolId, $hwId, (int)$sid]);
            }

            notify_school_audience($pdo, $schoolId, 'class', $classId, 'homework', 'New Homework: ' . $title, "Due on {$dueDate}. Check Parent Portal for details.", '/parent/homework.php');
            $pdo->commit();
            redirect('/admin/homework.php', 'success', 'Homework published and students/parents notified.');
        } elseif ($action === 'delete_homework') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM homework WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
            redirect('/admin/homework.php', 'success', 'Homework removed.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/homework.php', 'danger', $e->getMessage());
    }
}

$classFilter = (int)($_GET['class_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$where = 'hw.school_id = ?';
$params = [$schoolId];
if ($classFilter > 0) {
    $where .= ' AND hw.class_id = ?';
    $params[] = $classFilter;
}

$pager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM homework hw WHERE {$where}",
    "SELECT hw.*, c.name AS class_name, sec.name AS section_name, sub.name AS subject_name,
            CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
            (SELECT id FROM homework_attachments ha WHERE ha.homework_id = hw.id LIMIT 1) AS attachment_id,
            (SELECT original_name FROM homework_attachments ha WHERE ha.homework_id = hw.id LIMIT 1) AS attachment_name
     FROM homework hw
     INNER JOIN classes c ON c.id = hw.class_id
     LEFT JOIN sections sec ON sec.id = hw.section_id
     INNER JOIN subjects sub ON sub.id = hw.subject_id
     LEFT JOIN teachers t ON t.id = hw.teacher_id
     WHERE {$where}
     ORDER BY hw.due_date DESC, hw.id DESC",
    $params,
    $page,
    12
);

$classes = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level");
$classes->execute([$schoolId]);
$classesList = $classes->fetchAll();

$sections = $pdo->prepare("SELECT sec.id, sec.name, c.name AS class_name FROM sections sec INNER JOIN classes c ON c.id = sec.class_id WHERE sec.school_id = ? ORDER BY c.numeric_level, sec.name");
$sections->execute([$schoolId]);
$sectionsList = $sections->fetchAll();

$subjects = $pdo->prepare("SELECT id, name FROM subjects WHERE school_id = ? ORDER BY name");
$subjects->execute([$schoolId]);
$subjectsList = $subjects->fetchAll();

$teachers = $pdo->prepare("SELECT id, first_name, last_name FROM teachers WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$teachers->execute([$schoolId]);
$teachersList = $teachers->fetchAll();

$pageTitle = 'Homework Management';
$activeMenu = 'homework';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Homework Assignments</h1>
        <p class="page-subtitle">Publish class homework, attach study files, and monitor submission deadlines.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="hwModal"><i data-lucide="plus"></i> Assign Homework</button>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field" style="max-width:260px;">
        <label class="form-label">Filter by Class</label>
        <select name="class_id" class="form-select" onchange="this.form.submit()">
            <option value="0">All Classes</option>
            <?php foreach ($classesList as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $classFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Filter</button>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Title &amp; Description</th><th>Class</th><th>Subject</th><th>Teacher</th><th>Deadline</th><th>Attachment</th><th>Action</th></tr></thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px;">No homework assignments yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;"><?= e($row['title']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);max-width:340px;"><?= e(mb_strimwidth($row['description'], 0, 100, '...')) ?></div>
                            </td>
                            <td><?= e($row['class_name'] . ($row['section_name'] ? ' - ' . $row['section_name'] : '')) ?></td>
                            <td><?= e($row['subject_name']) ?></td>
                            <td><?= e($row['teacher_name'] ?: 'Admin') ?></td>
                            <td><span class="badge <?= strtotime($row['due_date']) < strtotime(date('Y-m-d')) ? 'badge-danger' : 'badge-info' ?>"><?= e(format_date($row['due_date'], $schoolId)) ?></span></td>
                            <td>
                                <?php if (!empty($row['attachment_id'])): ?>
                                    <a href="<?= e(app_url('/modules/download.php?type=homework&id=' . (int)$row['attachment_id'])) ?>" class="btn btn-outline btn-sm">Download</a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_homework">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete homework assignment?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= render_pagination($pager) ?>
</div>

<div class="modal-backdrop" id="hwModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Create Homework Assignment</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="hwModal">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_homework">
                <div class="form-group">
                    <label class="form-label">Class *</label>
                    <select name="class_id" class="form-select" required>
                        <?php foreach ($classesList as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Section (Optional)</label>
                    <select name="section_id" class="form-select">
                        <option value="0">All Sections</option>
                        <?php foreach ($sectionsList as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Subject *</label>
                    <select name="subject_id" class="form-select" required>
                        <?php foreach ($subjectsList as $sub): ?>
                            <option value="<?= (int)$sub['id'] ?>"><?= e($sub['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Assigned By Teacher</label>
                    <select name="teacher_id" class="form-select">
                        <option value="0">-- Select --</option>
                        <?php foreach ($teachersList as $t): ?>
                            <option value="<?= (int)$t['id'] ?>"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label">Homework Title *</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group full">
                    <label class="form-label">Instructions / Description *</label>
                    <textarea name="description" class="form-control" required></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Submission Deadline *</label>
                    <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Attachment (PDF/Image/Doc)</label>
                    <input type="file" name="attachment" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="hwModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Publish Homework</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
