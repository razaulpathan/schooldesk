<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_role('parent');
$schoolId = current_school_id();
$parent = current_parent_record();
$pdo = db();

if (!$parent) {
    render_forbidden_page('No parent profile is linked to your account.');
}

$children = parent_children((int)$parent['id'], $schoolId);
$childMap = [];
foreach ($children as $ch) {
    $childMap[(int)$ch['id']] = $ch;
}

$requestedId = (int)($_GET['student_id'] ?? ($_SESSION['parent_active_child_id'] ?? 0));
if (isset($_GET['student_id']) && $requestedId > 0 && !isset($childMap[$requestedId])) {
    render_forbidden_page('Unauthorized access: you may only view your own linked children.');
}

$activeChild = null;
if ($requestedId > 0 && isset($childMap[$requestedId])) {
    $activeChild = $childMap[$requestedId];
} elseif (!empty($children)) {
    $activeChild = $children[0];
}
if ($activeChild) {
    $_SESSION['parent_active_child_id'] = (int)$activeChild['id'];
}

function render_child_switcher(array $children, ?array $activeChild): void
{
    if (empty($children)) {
        echo '<div class="alert alert-warning">No students are currently linked to your parent account. Please contact your school administrator.</div>';
        return;
    }
    echo '<div class="card" style="margin-bottom:18px;"><div class="card-body" style="padding:14px 18px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">';
    echo '<div style="display:flex;align-items:center;gap:10px;"><span class="badge badge-primary">Active Child</span><strong>' . e($activeChild['first_name'] . ' ' . $activeChild['last_name']) . '</strong> <span style="color:var(--text-muted);font-size:13px;">(' . e(($activeChild['class_name'] ?? '—') . ($activeChild['section_name'] ? ' - ' . $activeChild['section_name'] : '')) . ' &bull; ' . e($activeChild['admission_no']) . ')</span></div>';
    if (count($children) > 1) {
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;">';
        foreach ($children as $ch) {
            $isActive = $activeChild && (int)$ch['id'] === (int)$activeChild['id'];
            $cls = $isActive ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
            echo '<a href="?student_id=' . (int)$ch['id'] . '" class="' . $cls . '">' . e($ch['first_name'] . ' ' . $ch['last_name']) . '</a>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}
