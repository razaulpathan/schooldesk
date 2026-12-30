<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'teachers');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_teacher') {
        $id = (int)($_POST['teacher_id'] ?? 0);
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $gender = (string)($_POST['gender'] ?? 'female');
        $dob = trim((string)($_POST['dob'] ?? '')) ?: null;
        $qualification = trim((string)($_POST['qualification'] ?? ''));
        $specialization = trim((string)($_POST['specialization'] ?? ''));
        $joiningDate = trim((string)($_POST['joining_date'] ?? '')) ?: date('Y-m-d');
        $salary = (float)($_POST['salary'] ?? 0);
        $address = trim((string)($_POST['address'] ?? ''));
        $status = (string)($_POST['status'] ?? 'active');
        $portalPwd = (string)($_POST['portal_password'] ?? '');

        if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
            redirect('/admin/teachers.php', 'danger', 'First name, last name, valid email, and phone are required.');
        }

        $photoPath = null;
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = handle_secure_upload($_FILES['photo'], 'teachers', IMAGE_MIME_TYPES);
            if (!$up['ok']) {
                redirect('/admin/teachers.php', 'danger', $up['error']);
            }
            $photoPath = $up['path'];
        }

        try {
            $pdo->beginTransaction();
            $fullName = $firstName . ' ' . $lastName;
            if ($id > 0) {
                $cur = $pdo->prepare("SELECT user_id, photo_path FROM teachers WHERE id = ? AND school_id = ? LIMIT 1");
                $cur->execute([$id, $schoolId]);
                $existing = $cur->fetch();
                if (!$existing) {
                    throw new RuntimeException('Teacher not found.');
                }
                $uid = $existing['user_id'] ? (int)$existing['user_id'] : null;
                if ($portalPwd !== '' && strlen($portalPwd) >= 8) {
                    if ($uid) {
                        $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password_hash = ? WHERE id = ? AND school_id = ?")
                            ->execute([$fullName, $email, $phone, password_hash($portalPwd, PASSWORD_BCRYPT), $uid, $schoolId]);
                    } else {
                        $tRoleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'teacher' LIMIT 1")->fetchColumn();
                        $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                            ->execute([$schoolId, $tRoleId, $fullName, $email, $email, password_hash($portalPwd, PASSWORD_BCRYPT), $phone]);
                        $uid = (int)$pdo->lastInsertId();
                    }
                }
                $pdo->prepare(
                    "UPDATE teachers SET user_id = ?, first_name = ?, last_name = ?, email = ?, phone = ?, gender = ?, dob = ?,
                                         qualification = ?, specialization = ?, joining_date = ?, salary = ?, address = ?, photo_path = ?, status = ?
                     WHERE id = ? AND school_id = ?"
                )->execute([
                    $uid, $firstName, $lastName, $email, $phone, $gender, $dob,
                    $qualification, $specialization, $joiningDate, $salary, $address,
                    $photoPath ?? $existing['photo_path'], $status, $id, $schoolId,
                ]);
                $pdo->commit();
                redirect('/admin/teachers.php', 'success', 'Teacher profile updated.');
            } else {
                $empId = generate_employee_id($pdo, $schoolId, 'teachers');
                $uid = null;
                if ($portalPwd !== '') {
                    if (strlen($portalPwd) < 8) {
                        throw new RuntimeException('Teacher password must be at least 8 characters.');
                    }
                    $chkU = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
                    $chkU->execute([$email]);
                    if ($chkU->fetchColumn()) {
                        throw new RuntimeException('Email already exists in user accounts.');
                    }
                    $tRoleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'teacher' LIMIT 1")->fetchColumn();
                    $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                        ->execute([$schoolId, $tRoleId, $fullName, $email, $email, password_hash($portalPwd, PASSWORD_BCRYPT), $phone]);
                    $uid = (int)$pdo->lastInsertId();
                }
                $pdo->prepare(
                    "INSERT INTO teachers (school_id, user_id, employee_id, first_name, last_name, email, phone, gender, dob, qualification, specialization, joining_date, salary, address, photo_path, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $schoolId, $uid, $empId, $firstName, $lastName, $email, $phone, $gender, $dob,
                    $qualification, $specialization, $joiningDate, $salary, $address, $photoPath, $status,
                ]);
                $pdo->commit();
                redirect('/admin/teachers.php', 'success', "Teacher added ({$empId}).");
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/admin/teachers.php', 'danger', $e->getMessage());
        }
    } elseif ($action === 'delete_teacher') {
        $id = (int)($_POST['teacher_id'] ?? 0);
        $pdo->prepare("DELETE FROM teachers WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/teachers.php', 'success', 'Teacher record deleted.');
    } elseif ($action === 'save_staff') {
        $id = (int)($_POST['staff_id'] ?? 0);
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $designation = trim((string)($_POST['designation'] ?? ''));
        $department = trim((string)($_POST['department'] ?? 'Administration'));
        $email = trim((string)($_POST['email'] ?? '')) ?: null;
        $phone = trim((string)($_POST['phone'] ?? ''));
        $joiningDate = trim((string)($_POST['joining_date'] ?? '')) ?: date('Y-m-d');
        $salary = (float)($_POST['salary'] ?? 0);
        $address = trim((string)($_POST['address'] ?? ''));
        $status = (string)($_POST['status'] ?? 'active');

        if ($fullName === '' || $designation === '' || $phone === '') {
            redirect('/admin/teachers.php?tab=staff', 'danger', 'Full name, designation, and phone are required.');
        }

        if ($id > 0) {
            $pdo->prepare("UPDATE staff SET full_name = ?, designation = ?, department = ?, email = ?, phone = ?, joining_date = ?, salary = ?, address = ?, status = ? WHERE id = ? AND school_id = ?")
                ->execute([$fullName, $designation, $department, $email, $phone, $joiningDate, $salary, $address, $status, $id, $schoolId]);
            redirect('/admin/teachers.php?tab=staff', 'success', 'Staff record updated.');
        } else {
            $empId = generate_employee_id($pdo, $schoolId, 'staff');
            $pdo->prepare("INSERT INTO staff (school_id, employee_id, full_name, designation, department, email, phone, joining_date, salary, address, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$schoolId, $empId, $fullName, $designation, $department, $email, $phone, $joiningDate, $salary, $address, $status]);
            redirect('/admin/teachers.php?tab=staff', 'success', "Staff member added ({$empId}).");
        }
    } elseif ($action === 'delete_staff') {
        $id = (int)($_POST['staff_id'] ?? 0);
        $pdo->prepare("DELETE FROM staff WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/teachers.php?tab=staff', 'success', 'Staff record removed.');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

$whereT = 't.school_id = ?';
$paramsT = [$schoolId];
if ($search !== '') {
    $whereT .= ' AND (t.first_name LIKE ? OR t.last_name LIKE ? OR t.employee_id LIKE ? OR t.specialization LIKE ?)';
    $like = '%' . $search . '%';
    array_push($paramsT, $like, $like, $like, $like);
}
$teacherPager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM teachers t WHERE {$whereT}",
    "SELECT t.*,
            (SELECT GROUP_CONCAT(DISTINCT sub.name SEPARATOR ', ') FROM class_subjects cs INNER JOIN subjects sub ON sub.id = cs.subject_id WHERE cs.teacher_id = t.id) AS assigned_subjects,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(c.name, '-', sec.name) SEPARATOR ', ') FROM sections sec INNER JOIN classes c ON c.id = sec.class_id WHERE sec.class_teacher_id = t.id) AS class_teacher_of
     FROM teachers t
     WHERE {$whereT}
     ORDER BY t.id DESC",
    $paramsT,
    $page,
    12
);

$staffStmt = $pdo->prepare("SELECT * FROM staff WHERE school_id = ? ORDER BY id DESC");
$staffStmt->execute([$schoolId]);
$staffRows = $staffStmt->fetchAll();

$editTeacher = null;
if (!empty($_GET['edit_teacher'])) {
    $st = $pdo->prepare("SELECT * FROM teachers WHERE id = ? AND school_id = ? LIMIT 1");
    $st->execute([(int)$_GET['edit_teacher'], $schoolId]);
    $editTeacher = $st->fetch() ?: null;
}

$pageTitle = 'Teachers & Staff Management';
$activeMenu = 'teachers';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Teachers &amp; Staff</h1>
        <p class="page-subtitle">Manage teaching faculty, non-teaching staff, salaries, portal logins, and employee ID cards.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/admin/attendance.php?tab=teachers')) ?>" class="btn btn-outline"><i data-lucide="calendar-check"></i> Teacher Attendance</a>
        <?php if ($tab === 'staff'): ?>
            <button type="button" class="btn btn-primary" data-modal-open="staffModal"><i data-lucide="plus"></i> Add Staff</button>
        <?php else: ?>
            <button type="button" class="btn btn-primary" data-modal-open="teacherModal"><i data-lucide="user-plus"></i> Add Teacher</button>
        <?php endif; ?>
    </div>
</div>

<div class="tabs">
    <a href="?tab=teachers" class="tab-link <?= $tab === 'teachers' ? 'active' : '' ?>">Teachers (<?= (int)$teacherPager['total'] ?>)</a>
    <a href="?tab=staff" class="tab-link <?= $tab === 'staff' ? 'active' : '' ?>">Non-Teaching Staff (<?= count($staffRows) ?>)</a>
</div>

<?php if ($tab === 'staff'): ?>
    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Employee ID</th><th>Full Name</th><th>Designation / Dept</th><th>Contact</th><th>Joined</th><th>Salary</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($staffRows)): ?>
                        <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:28px;">No staff members recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($staffRows as $sr): ?>
                            <tr>
                                <td><code><?= e($sr['employee_id']) ?></code></td>
                                <td style="font-weight:700;"><?= e($sr['full_name']) ?></td>
                                <td><?= e($sr['designation']) ?><div style="font-size:12px;color:var(--text-muted);"><?= e($sr['department']) ?></div></td>
                                <td><?= e($sr['phone']) ?><div style="font-size:12px;color:var(--text-muted);"><?= e($sr['email'] ?: '—') ?></div></td>
                                <td><?= e(format_date($sr['joining_date'], $schoolId)) ?></td>
                                <td class="tabular-nums"><?= e(format_money($sr['salary'], $schoolId)) ?></td>
                                <td><span class="badge badge-success"><?= e($sr['status']) ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <a href="<?= e(app_url('/admin/teacher_id_card.php?type=staff&id=' . (int)$sr['id'])) ?>" class="btn btn-outline btn-sm">ID Card</a>
                                        <form method="post" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_staff">
                                            <input type="hidden" name="staff_id" value="<?= (int)$sr['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Remove staff record?">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <form method="get" class="filter-bar">
        <div class="filter-field">
            <label class="form-label">Search Teacher</label>
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, employee ID, subject...">
        </div>
        <button type="submit" class="btn btn-secondary">Search</button>
        <a href="<?= e(app_url('/admin/teachers.php')) ?>" class="btn btn-outline">Reset</a>
    </form>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Teacher</th><th>Emp ID</th><th>Assigned Subjects &amp; Class</th><th>Contact</th><th>Salary</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($teacherPager['rows'])): ?>
                        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px;">No teachers found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($teacherPager['rows'] as $row): ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <span class="avatar-circle">
                                            <?php if (!empty($row['photo_path'])): ?>
                                                <img src="<?= e(app_url('/' . $row['photo_path'])) ?>" alt="">
                                            <?php else: ?>
                                                <?= e(avatar_initials($row['first_name'] . ' ' . $row['last_name'])) ?>
                                            <?php endif; ?>
                                        </span>
                                        <div>
                                            <div style="font-weight:700;"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></div>
                                            <div style="font-size:12px;color:var(--text-muted);"><?= e($row['qualification'] ?: $row['specialization'] ?: 'Faculty') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><code><?= e($row['employee_id']) ?></code></td>
                                <td>
                                    <div><?= e($row['assigned_subjects'] ?: '—') ?></div>
                                    <?php if (!empty($row['class_teacher_of'])): ?>
                                        <div style="font-size:11.5px;color:var(--primary);font-weight:600;">Class Teacher: <?= e($row['class_teacher_of']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= e($row['email']) ?></div>
                                    <div style="font-size:12px;color:var(--text-muted);"><?= e($row['phone']) ?></div>
                                </td>
                                <td class="tabular-nums"><?= e(format_money($row['salary'], $schoolId)) ?></td>
                                <td><span class="badge <?= $row['status'] === 'active' ? 'badge-success' : 'badge-warning' ?>"><?= e($row['status']) ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <a href="<?= e(app_url('/admin/teacher_id_card.php?id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-sm">ID Card</a>
                                        <a href="?edit_teacher=<?= (int)$row['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                        <form method="post" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_teacher">
                                            <input type="hidden" name="teacher_id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete teacher record?">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($teacherPager) ?>
    </div>
<?php endif; ?>

<!-- Teacher Modal -->
<div class="modal-backdrop <?= $editTeacher ? 'open' : '' ?>" id="teacherModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <span class="modal-title"><?= $editTeacher ? 'Edit Teacher: ' . e($editTeacher['first_name'] . ' ' . $editTeacher['last_name']) : 'Add New Teacher' ?></span>
            <?php if ($editTeacher): ?>
                <a href="<?= e(app_url('/admin/teachers.php')) ?>" class="btn btn-ghost btn-sm">&times;</a>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="teacherModal">&times;</button>
            <?php endif; ?>
        </div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_teacher">
                <input type="hidden" name="teacher_id" value="<?= (int)($editTeacher['id'] ?? 0) ?>">
                <div class="form-group">
                    <label class="form-label">First Name *</label>
                    <input type="text" name="first_name" class="form-control" value="<?= e($editTeacher['first_name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Last Name *</label>
                    <input type="text" name="last_name" class="form-control" value="<?= e($editTeacher['last_name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Email (Login ID) *</label>
                    <input type="email" name="email" class="form-control" value="<?= e($editTeacher['email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone *</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($editTeacher['phone'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Qualification</label>
                    <input type="text" name="qualification" class="form-control" value="<?= e($editTeacher['qualification'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Specialization</label>
                    <input type="text" name="specialization" class="form-control" value="<?= e($editTeacher['specialization'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Joining Date</label>
                    <input type="date" name="joining_date" class="form-control" value="<?= e($editTeacher['joining_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Monthly Salary</label>
                    <input type="number" step="0.01" name="salary" class="form-control" value="<?= e($editTeacher['salary'] ?? '0.00') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Gender &amp; Status</label>
                    <div style="display:flex;gap:8px;">
                        <select name="gender" class="form-select">
                            <?php foreach (['female','male','other'] as $g): ?>
                                <option value="<?= $g ?>" <?= ($editTeacher['gender'] ?? '') === $g ? 'selected' : '' ?>><?= ucfirst($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="status" class="form-select">
                            <?php foreach (['active','on_leave','inactive'] as $st): ?>
                                <option value="<?= $st ?>" <?= ($editTeacher['status'] ?? 'active') === $st ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Teacher Portal Password (min 8 chars)</label>
                    <input type="password" name="portal_password" class="form-control" minlength="8" placeholder="<?= $editTeacher ? 'Leave blank to keep existing' : 'Optional login password' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Profile Picture</label>
                    <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="form-group">
                    <label class="form-label">Date of Birth</label>
                    <input type="date" name="dob" class="form-control" value="<?= e($editTeacher['dob'] ?? '') ?>">
                </div>
                <div class="form-group full">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control"><?= e($editTeacher['address'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <?php if ($editTeacher): ?>
                    <a href="<?= e(app_url('/admin/teachers.php')) ?>" class="btn btn-outline">Cancel</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline" data-modal-close="teacherModal">Cancel</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Save Teacher</button>
            </div>
        </form>
    </div>
</div>

<!-- Staff Modal -->
<div class="modal-backdrop" id="staffModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Add Staff Member</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="staffModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_staff">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Designation *</label>
                    <input type="text" name="designation" class="form-control" placeholder="e.g. Accountant" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Department</label>
                    <input type="text" name="department" class="form-control" value="Administration">
                </div>
                <div class="form-group">
                    <label class="form-label">Phone *</label>
                    <input type="text" name="phone" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Joining Date</label>
                    <input type="date" name="joining_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Monthly Salary</label>
                    <input type="number" step="0.01" name="salary" class="form-control" value="0.00">
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active">Active</option>
                        <option value="on_leave">On Leave</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="staffModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Staff</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
