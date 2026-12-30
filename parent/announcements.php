<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$classIds = array_values(array_filter(array_unique(array_map(fn($c) => (int)$c['class_id'], $children))));
$inClause = !empty($classIds) ? implode(',', array_fill(0, count($classIds), '?')) : '0';

$sql = "SELECT a.*, c.name AS class_name FROM announcements a LEFT JOIN classes c ON c.id = a.target_class_id
        WHERE a.school_id = ? AND (a.target_audience IN ('all','parents') OR (a.target_audience = 'class' AND a.target_class_id IN ({$inClause})))
        ORDER BY a.is_pinned DESC, a.published_at DESC";
$st = $pdo->prepare($sql);
$st->execute(array_merge([$schoolId], $classIds));
$items = $st->fetchAll();

$pageTitle = 'School Announcements & Notices';
$activeMenu = 'announcements';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row"><div><h1 class="page-title">School Notices &amp; Announcements</h1><p class="page-subtitle">Important updates, upcoming events, and class notices.</p></div></div>
<?php render_child_switcher($children, $activeChild); ?>

<div class="grid-2">
    <?php if (empty($items)): ?>
        <div class="card" style="grid-column:1 / -1;"><div class="card-body empty-state"><h3>No announcements</h3></div></div>
    <?php else: ?>
        <?php foreach ($items as $ann): ?>
            <div class="card">
                <div class="card-header">
                    <div style="display:flex;gap:6px;">
                        <?php if ((int)$ann['is_pinned']): ?><span class="badge badge-primary">Pinned</span><?php endif; ?>
                        <span class="badge badge-info"><?= e($ann['category']) ?></span>
                    </div>
                    <span style="font-size:12px;color:var(--text-muted);"><?= e(format_date($ann['published_at'], $schoolId)) ?></span>
                </div>
                <div class="card-body">
                    <h3 style="font-size:16px;margin-bottom:8px;"><?= e($ann['title']) ?></h3>
                    <p style="font-size:13.5px;color:var(--text-muted);"><?= nl2br(e($ann['content'])) ?></p>
                    <?php if (!empty($ann['event_date'])): ?>
                        <div style="margin-top:10px;font-size:12.5px;color:var(--primary);font-weight:600;">Event Date: <?= e(format_date($ann['event_date'], $schoolId)) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
