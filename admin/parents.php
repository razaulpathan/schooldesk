<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_parent') {
        $id = (int)($_POST['parent_id'] ?? 0);
        $guardianName = trim((string)($_POST['guardian_name'] ?? ''));
        $fatherName = trim((string)($_POST['father_name'] ?? ''));
        $motherName = trim((string)($_POST['mother_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $altPhone = trim((string)($_POST['alternate_phone'] ?? ''));
        $occupation = trim((string)($_POST['occupation'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $password = (string)($_POST['portal_password'] ?? '');
        $studentIds = array_map('intval', $_POST['student_ids'] ?? []);
        $relationship = trim((string)($_POST['relationship'] ?? 'Guardian')) ?: 'Guardian';

        if ($guardianName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
            redirect('/admin/parents.php', 'danger', 'Guardian name, valid email, and phone are required.');
        }

        try {
            $pdo->beginTransaction();
            $parentUserId = null;

            if ($id > 0) {
                $cur = $pdo->prepare("SELECT user_id FROM parents WHERE id = ? AND school_id = ? LIMIT 1");
                $cur->execute([$id, $schoolId]);
                $row = $cur->fetch();
                if (!$row) {
                    throw new RuntimeException('Parent record not found.');
                }
                $parentUserId = $row['user_id'] ? (int)$row['user_id'] : null;

                if ($password !== '' && strlen($password) >= 8) {
                    if ($parentUserId) {
                        $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password_hash = ? WHERE id = ? AND school_id = ?")
                            ->execute([$guardianName, $email, $phone, password_hash($password, PASSWORD_BCRYPT), $parentUserId, $schoolId]);
                    } else {
                        $pRoleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'parent' LIMIT 1")->fetchColumn();
                        $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                            ->execute([$schoolId, $pRoleId, $guardianName, $email, $email, password_hash($password, PASSWORD_BCRYPT), $phone]);
                        $parentUserId = (int)$pdo->lastInsertId();
                    }
                }
                $pdo->prepare(
                    "UPDATE parents SET user_id = ?, father_name = ?, mother_name = ?, guardian_name = ?, email = ?, phone = ?, alternate_phone = ?, occupation = ?, address = ?
                     WHERE id = ? AND school_id = ?"
                )->execute([$parentUserId, $fatherName, $motherName, $guardianName, $email, $phone, $altPhone, $occupation, $address, $id, $schoolId]);
                $parentId = $id;
            } else {
                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new RuntimeException('Portal password must be at least 8 characters.');
                    }
                    $chkU = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
                    $chkU->execute([$email]);
                    if ($chkU->fetchColumn()) {
                        throw new RuntimeException('A user with this email already exists.');
                    }
                    $pRoleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'parent' LIMIT 1")->fetchColumn();
                    $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                        ->execute([$schoolId, $pRoleId, $guardianName, $email, $email, password_hash($password, PASSWORD_BCRYPT), $phone]);
                    $parentUserId = (int)$pdo->lastInsertId();
                }
                $pdo->prepare(
                    "INSERT INTO parents (school_id, user_id, father_name, mother_name, guardian_name, email, phone, alternate_phone, occupation, address)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([$schoolId, $parentUserId, $fatherName, $motherName, $guardianName, $email, $phone, $altPhone, $occupation, $address]);
                $parentId = (int)$pdo->lastInsertId();
            }

            // Sync linked students (strictly same school)
            $pdo->prepare("DELETE FROM parent_students WHERE parent_id = ? AND school_id = ?")->execute([$parentId, $schoolId]);
            $chkStu = $pdo->prepare("SELECT 1 FROM students WHERE id = ? AND school_id = ?");
            $insLink = $pdo->prepare("INSERT INTO parent_students (school_id, parent_id, student_id, relationship, is_primary) VALUES (?, ?, ?, ?, 1)");
            foreach (array_unique($studentIds) as $sid) {
                if ($sid <= 0) {
                    continue;
                }
                $chkStu->execute([$sid, $schoolId]);
                if ($chkStu->fetchColumn()) {
                    $insLink->execute([$schoolId, $parentId, $sid, $relationship]);
                }
            }

            $pdo->commit();
            redirect('/admin/parents.php', 'success', 'Parent profile and child links saved.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/admin/parents.php', 'danger', $e->getMessage());
        }
    } elseif ($action === 'delete_parent') {
        $id = (int)($_POST['parent_id'] ?? 0);
        $pdo->prepare("DELETE FROM parents WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/parents.php', 'success', 'Parent record removed.');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$where = 'p.school_id = ?';
$params = [$schoolId];
if ($search !== '') {
    $where .= ' AND (p.guardian_name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$pager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM parents p WHERE {$where}",
    "SELECT p.*, u.is_active AS portal_active,
            (SELECT GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ')
             FROM parent_students ps INNER JOIN students s ON s.id = ps.student_id
             WHERE ps.parent_id = p.id) AS children_names
     FROM parents p
     LEFT JOIN users u ON u.id = p.user_id
     WHERE {$where}
     ORDER BY p.id DESC",
    $params,
    $page,
    12
);

$studentsStmt = $pdo->prepare("SELECT id, first_name, last_name, admission_no FROM students WHERE school_id = ? AND status = 'active' ORDER BY first_name, last_name");
$studentsStmt->execute([$schoolId]);
$allStudents = $studentsStmt->fetchAll();

$editParent = null;
$editChildIds = [];
if (!empty($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $st = $pdo->prepare("SELECT * FROM parents WHERE id = ? AND school_id = ? LIMIT 1");
    $st->execute([$eid, $schoolId]);
    $editParent = $st->fetch() ?: null;
    if ($editParent) {
        $cs = $pdo->prepare("SELECT student_id FROM parent_students WHERE parent_id = ? AND school_id = ?");
        $cs->execute([$eid, $schoolId]);
        $editChildIds = array_map('intval', $cs->fetchAll(PDO::FETCH_COLUMN));
    }
}

$pageTitle = 'Parents & Guardians';
$activeMenu = 'parents';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Parents &amp; Guardians</h1>
        <p class="page-subtitle">Manage parent records, link multiple children per account, and provision Parent Portal access.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="parentModal"><i data-lucide="plus"></i> Add Parent</button>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field">
        <label class="form-label">Search Parent</label>
        <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, email, or phone...">
    </div>
    <button type="submit" class="btn btn-secondary">Search</button>
    <a href="<?= e(app_url('/admin/parents.php')) ?>" class="btn btn-outline">Reset</a>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Guardian</th><th>Contact</th><th>Linked Children</th><th>Portal Login</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:28px;">No parent records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;"><?= e($row['guardian_name']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= e($row['occupation'] ?: 'Parent/Guardian') ?></div>
                            </td>
                            <td>
                                <div><?= e($row['email']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= e($row['phone']) ?></div>
                            </td>
                            <td><?= e($row['children_names'] ?: 'No linked students') ?></td>
                            <td>
                                <?php if (!empty($row['user_id'])): ?>
                                    <span class="badge badge-success">Enabled</span>
                                <?php else: ?>
                                    <span class="badge badge-muted">Not Set</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="?edit=<?= (int)$row['id'] ?>" class="btn btn-outline btn-sm">Edit / Link Children</a>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_parent">
                                        <input type="hidden" name="parent_id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete parent profile?">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= render_pagination($pager) ?>
</div>

<div class="modal-backdrop <?= $editParent ? 'open' : '' ?>" id="parentModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <span class="modal-title"><?= $editParent ? 'Edit Parent Profile' : 'Add Parent & Link Children' ?></span>
            <?php if ($editParent): ?>
                <a href="<?= e(app_url('/admin/parents.php')) ?>" class="btn btn-ghost btn-sm">&times;</a>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="parentModal">&times;</button>
            <?php endif; ?>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_parent">
                <input type="hidden" name="parent_id" value="<?= (int)($editParent['id'] ?? 0) ?>">
                <div class="form-group">
                    <label class="form-label">Primary Guardian Name *</label>
                    <input type="text" name="guardian_name" class="form-control" value="<?= e($editParent['guardian_name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Email (Portal Login ID) *</label>
                    <input type="email" name="email" class="form-control" value="<?= e($editParent['email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone *</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($editParent['phone'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Alternate Phone</label>
                    <input type="text" name="alternate_phone" class="form-control" value="<?= e($editParent['alternate_phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Father Name</label>
                    <input type="text" name="father_name" class="form-control" value="<?= e($editParent['father_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Mother Name</label>
                    <input type="text" name="mother_name" class="form-control" value="<?= e($editParent['mother_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Occupation</label>
                    <input type="text" name="occupation" class="form-control" value="<?= e($editParent['occupation'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label"><?= $editParent ? 'Reset Portal Password (optional)' : 'Portal Password (min 8 chars, optional)' ?></label>
                    <input type="password" name="portal_password" class="form-control" minlength="8" placeholder="Leave empty to keep unchanged">
                </div>
                <div class="form-group full">
                    <label class="form-label">Link Children (Hold Ctrl/Cmd to select multiple)</label>
                    <select name="student_ids[]" class="form-select" multiple style="min-height:110px;">
                        <?php foreach ($allStudents as $st): ?>
                            <option value="<?= (int)$st['id'] ?>" <?= in_array((int)$st['id'], $editChildIds, true) ? 'selected' : '' ?>>
                                <?= e($st['first_name'] . ' ' . $st['last_name'] . ' (' . $st['admission_no'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control"><?= e($editParent['address'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <?php if ($editParent): ?>
                    <a href="<?= e(app_url('/admin/parents.php')) ?>" class="btn btn-outline">Cancel</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline" data-modal-close="parentModal">Cancel</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Save Parent</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
