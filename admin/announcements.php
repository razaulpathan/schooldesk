<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_announcement') {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $content = trim((string)($_POST['content'] ?? ''));
        $category = (string)($_POST['category'] ?? 'general');
        $audience = (string)($_POST['target_audience'] ?? 'all');
        $targetClassId = ($audience === 'class') ? ((int)($_POST['target_class_id'] ?? 0) ?: null) : null;
        $eventDate = trim((string)($_POST['event_date'] ?? '')) ?: null;
        $isPinned = !empty($_POST['is_pinned']) ? 1 : 0;

        if ($title === '' || $content === '') {
            redirect('/admin/announcements.php', 'danger', 'Title and announcement content are required.');
        }

        if ($id > 0) {
            $pdo->prepare(
                "UPDATE announcements SET title = ?, content = ?, category = ?, target_audience = ?, target_class_id = ?, event_date = ?, is_pinned = ?
                 WHERE id = ? AND school_id = ?"
            )->execute([$title, $content, $category, $audience, $targetClassId, $eventDate, $isPinned, $id, $schoolId]);
            redirect('/admin/announcements.php', 'success', 'Announcement updated.');
        } else {
            $pdo->prepare(
                "INSERT INTO announcements (school_id, title, content, category, target_audience, target_class_id, event_date, is_pinned, published_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)"
            )->execute([$schoolId, $title, $content, $category, $audience, $targetClassId, $eventDate, $isPinned, (int)$user['id']]);
            notify_school_audience($pdo, $schoolId, $audience, $targetClassId, 'announcement', $title, mb_strimwidth($content, 0, 140, '...'), '/parent/announcements.php');
            redirect('/admin/announcements.php', 'success', 'Announcement published and audience notified.');
        }
    } elseif ($action === 'delete_announcement') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM announcements WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/announcements.php', 'success', 'Announcement deleted.');
    }
}

$classesStmt = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level");
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();

$rowsStmt = $pdo->prepare(
    "SELECT a.*, c.name AS class_name, u.full_name AS author_name
     FROM announcements a
     LEFT JOIN classes c ON c.id = a.target_class_id
     LEFT JOIN users u ON u.id = a.created_by
     WHERE a.school_id = ?
     ORDER BY a.is_pinned DESC, a.published_at DESC"
);
$rowsStmt->execute([$schoolId]);
$rows = $rowsStmt->fetchAll();

$editRow = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare("SELECT * FROM announcements WHERE id = ? AND school_id = ? LIMIT 1");
    $st->execute([(int)$_GET['edit'], $schoolId]);
    $editRow = $st->fetch() ?: null;
}

$pageTitle = 'Notice Board & Announcements';
$activeMenu = 'announcements';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Notice Board &amp; Events</h1>
        <p class="page-subtitle">Publish announcements, school events, and targeted notices to teachers, parents, or specific classes.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="annModal"><i data-lucide="megaphone"></i> New Announcement</button>
    </div>
</div>

<div class="grid-2">
    <?php if (empty($rows)): ?>
        <div class="card" style="grid-column:1 / -1;"><div class="card-body empty-state"><h3>No announcements published</h3><p>Click "New Announcement" to broadcast a notice or event.</p></div></div>
    <?php else: ?>
        <?php foreach ($rows as $r): ?>
            <div class="card">
                <div class="card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <?php if ((int)$r['is_pinned']): ?><span class="badge badge-primary">Pinned</span><?php endif; ?>
                        <span class="badge badge-info"><?= e($r['category']) ?></span>
                        <span class="badge badge-muted">Target: <?= e($r['target_audience'] === 'class' ? ($r['class_name'] ?? 'Class') : ucfirst($r['target_audience'])) ?></span>
                    </div>
                    <span style="font-size:12px;color:var(--text-muted);"><?= e(format_date($r['published_at'], $schoolId)) ?></span>
                </div>
                <div class="card-body">
                    <h3 style="font-size:16px;margin-bottom:8px;"><?= e($r['title']) ?></h3>
                    <p style="color:var(--text-muted);font-size:13.5px;margin-bottom:14px;"><?= nl2br(e($r['content'])) ?></p>
                    <?php if (!empty($r['event_date'])): ?>
                        <div style="font-size:12.5px;color:var(--primary);font-weight:600;margin-bottom:12px;">
                            Event Date: <?= e(format_date($r['event_date'], $schoolId)) ?>
                        </div>
                    <?php endif; ?>
                    <div style="display:flex;gap:8px;">
                        <a href="?edit=<?= (int)$r['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                        <form method="post" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_announcement">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete this announcement?">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="modal-backdrop <?= $editRow ? 'open' : '' ?>" id="annModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title"><?= $editRow ? 'Edit Announcement' : 'Publish Announcement / Notice' ?></span>
            <?php if ($editRow): ?>
                <a href="<?= e(app_url('/admin/announcements.php')) ?>" class="btn btn-ghost btn-sm">&times;</a>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="annModal">&times;</button>
            <?php endif; ?>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_announcement">
                <input type="hidden" name="id" value="<?= (int)($editRow['id'] ?? 0) ?>">
                <div class="form-group full">
                    <label class="form-label">Title *</label>
                    <input type="text" name="title" class="form-control" value="<?= e($editRow['title'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Category</label>
                    <select name="category" class="form-select">
                        <?php foreach (['general','notice','event','exam','holiday'] as $cat): ?>
                            <option value="<?= $cat ?>" <?= ($editRow['category'] ?? '') === $cat ? 'selected' : '' ?>><?= ucfirst($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Target Audience</label>
                    <select name="target_audience" class="form-select" id="annAudience" onchange="document.getElementById('annClassWrap').style.display = this.value === 'class' ? 'flex' : 'none';">
                        <?php foreach (['all' => 'Everyone', 'teachers' => 'Teachers Only', 'parents' => 'Parents Only', 'class' => 'Specific Class'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($editRow['target_audience'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="annClassWrap" style="display:<?= ($editRow['target_audience'] ?? '') === 'class' ? 'flex' : 'none' ?>;">
                    <label class="form-label">Target Class</label>
                    <select name="target_class_id" class="form-select">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)($editRow['target_class_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Event Date (if applicable)</label>
                    <input type="date" name="event_date" class="form-control" value="<?= e($editRow['event_date'] ?? '') ?>">
                </div>
                <div class="form-group full">
                    <label class="form-label">Message Content *</label>
                    <textarea name="content" class="form-control" required><?= e($editRow['content'] ?? '') ?></textarea>
                </div>
                <div class="form-group full">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="is_pinned" value="1" <?= !empty($editRow['is_pinned']) ? 'checked' : '' ?>>
                        <span>Pin announcement to top of notice board</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <?php if ($editRow): ?>
                    <a href="<?= e(app_url('/admin/announcements.php')) ?>" class="btn btn-outline">Cancel</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline" data-modal-close="annModal">Cancel</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Publish</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
