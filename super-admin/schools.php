<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('super_admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_school') {
        $name = trim((string)($_POST['name'] ?? ''));
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $website = trim((string)($_POST['website'] ?? ''));
        $planId = (int)($_POST['plan_id'] ?? 1);
        $subStatus = (string)($_POST['subscription_status'] ?? 'active');
        $expiresAt = trim((string)($_POST['subscription_expires_at'] ?? '')) ?: date('Y-m-d', strtotime('+1 year'));

        $adminName = trim((string)($_POST['admin_name'] ?? ''));
        $adminEmail = strtolower(trim((string)($_POST['admin_email'] ?? '')));
        $adminPassword = (string)($_POST['admin_password'] ?? '');

        if ($name === '' || $code === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirect('/super-admin/schools.php', 'danger', 'Please provide valid school name, unique code, and email.');
        }
        if ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPassword) < 8) {
            redirect('/super-admin/schools.php', 'danger', 'School Admin name, valid email, and password (min 8 chars) are required.');
        }

        try {
            $pdo->beginTransaction();

            $chkCode = $pdo->prepare("SELECT 1 FROM schools WHERE code = ? LIMIT 1");
            $chkCode->execute([$code]);
            if ($chkCode->fetchColumn()) {
                throw new RuntimeException('School code already exists.');
            }
            $chkEmail = $pdo->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
            $chkEmail->execute([$adminEmail]);
            if ($chkEmail->fetchColumn()) {
                throw new RuntimeException('Admin email is already registered.');
            }

            $insSchool = $pdo->prepare(
                "INSERT INTO schools (name, code, email, phone, address, website, plan_id, subscription_status, subscription_expires_at, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $insSchool->execute([$name, $code, $email, $phone, $address, $website, $planId ?: null, $subStatus, $expiresAt]);
            $schoolId = (int)$pdo->lastInsertId();

            // Create initial academic session
            $sessName = date('Y') . '-' . (date('Y') + 1);
            $insSess = $pdo->prepare("INSERT INTO academic_sessions (school_id, name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, 1)");
            $insSess->execute([$schoolId, $sessName, date('Y-04-01'), date('Y-03-31', strtotime('+1 year'))]);
            $sessId = (int)$pdo->lastInsertId();

            // Default school settings
            $insSet = $pdo->prepare(
                "INSERT INTO school_settings (school_id, academic_session_id, currency_symbol, currency_code, date_format, receipt_prefix, admission_prefix, employee_prefix, grading_rules_json, timetable_periods_json)
                 VALUES (?, ?, '$', 'USD', 'M d, Y', ?, ?, ?, ?, ?)"
            );
            $insSet->execute([
                $schoolId,
                $sessId,
                substr($code, 0, 8) . '-RCPT',
                substr($code, 0, 6),
                substr($code, 0, 6) . '-EMP',
                json_encode(default_grading_rules()),
                json_encode(default_timetable_periods()),
            ]);

            // Default fee & expense categories
            $pdo->prepare("INSERT INTO fee_categories (school_id, name, code, is_recurring) VALUES (?, 'Monthly Tuition Fee', 'TUITION', 1), (?, 'Admission Fee', 'ADMISSION', 0), (?, 'Examination Fee', 'EXAM', 0)")->execute([$schoolId, $schoolId, $schoolId]);
            $pdo->prepare("INSERT INTO expense_categories (school_id, name) VALUES (?,'Utilities & Campus'),(?,'Supplies & Maintenance'),(?,'Staff Payroll')")->execute([$schoolId, $schoolId, $schoolId]);

            // Create initial School Admin user
            $roleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'school_admin' LIMIT 1")->fetchColumn();
            $insUser = $pdo->prepare(
                "INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $insUser->execute([
                $schoolId,
                $roleId,
                $adminName,
                $adminEmail,
                strtolower($code) . '_admin',
                password_hash($adminPassword, PASSWORD_BCRYPT),
                $phone,
            ]);

            $pdo->commit();
            redirect('/super-admin/schools.php', 'success', "School '{$name}' and School Admin account created successfully.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/super-admin/schools.php', 'danger', $e->getMessage());
        }
    } elseif ($action === 'update_school') {
        $id = (int)($_POST['school_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $website = trim((string)($_POST['website'] ?? ''));
        $planId = (int)($_POST['plan_id'] ?? 1);
        $subStatus = (string)($_POST['subscription_status'] ?? 'active');
        $expiresAt = trim((string)($_POST['subscription_expires_at'] ?? '')) ?: null;

        if ($id <= 0 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirect('/super-admin/schools.php', 'danger', 'Invalid school details provided.');
        }
        $upd = $pdo->prepare(
            "UPDATE schools SET name = ?, email = ?, phone = ?, address = ?, website = ?, plan_id = ?, subscription_status = ?, subscription_expires_at = ?
             WHERE id = ?"
        );
        $upd->execute([$name, $email, $phone, $address, $website, $planId ?: null, $subStatus, $expiresAt, $id]);
        redirect('/super-admin/schools.php', 'success', 'School details updated.');
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['school_id'] ?? 0);
        $newStatus = (int)($_POST['new_status'] ?? 0) === 1 ? 1 : 0;
        $pdo->prepare("UPDATE schools SET is_active = ? WHERE id = ?")->execute([$newStatus, $id]);
        redirect('/super-admin/schools.php', 'success', $newStatus ? 'School activated.' : 'School deactivated.');
    } elseif ($action === 'delete_school') {
        $id = (int)($_POST['school_id'] ?? 0);
        $pdo->prepare("DELETE FROM schools WHERE id = ?")->execute([$id]);
        redirect('/super-admin/schools.php', 'success', 'School account and all associated tenant records deleted.');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(s.name LIKE ? OR s.code LIKE ? OR s.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($statusFilter === 'active') {
    $where[] = 's.is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 's.is_active = 0';
}
$whereSql = implode(' AND ', $where);

$pager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM schools s WHERE {$whereSql}",
    "SELECT s.*, sp.name AS plan_name,
            (SELECT COUNT(*) FROM students st WHERE st.school_id = s.id AND st.status = 'active') AS student_count,
            (SELECT COUNT(*) FROM teachers te WHERE te.school_id = s.id AND te.status = 'active') AS teacher_count
     FROM schools s
     LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
     WHERE {$whereSql}
     ORDER BY s.created_at DESC",
    $params,
    $page,
    12
);

$plans = $pdo->query("SELECT id, name, price_monthly FROM subscription_plans ORDER BY price_monthly ASC")->fetchAll();
$editId = (int)($_GET['edit'] ?? 0);
$editSchool = null;
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM schools WHERE id = ? LIMIT 1");
    $st->execute([$editId]);
    $editSchool = $st->fetch() ?: null;
}

$pageTitle = 'Manage Schools';
$activeMenu = 'schools';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Schools Directory</h1>
        <p class="page-subtitle">Create, edit, activate, or deactivate tenant school accounts and provision their primary School Admin.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="createSchoolModal">
            <i data-lucide="plus"></i> Add New School
        </button>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field">
        <label class="form-label">Search School</label>
        <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, code, or email...">
    </div>
    <div class="filter-field" style="max-width:200px;">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
            <option value="">All Statuses</option>
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active Only</option>
            <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Filter</button>
    <a href="<?= e(app_url('/super-admin/schools.php')) ?>" class="btn btn-outline">Reset</a>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>School</th>
                    <th>Code</th>
                    <th>Subscription</th>
                    <th>Students / Teachers</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr><td colspan="6" style="text-align:center;padding:32px;color:var(--text-muted);">No matching schools found.</td></tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;"><?= e($row['name']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= e($row['email']) ?> &bull; <?= e($row['phone'] ?: 'No phone') ?></div>
                            </td>
                            <td><code><?= e($row['code']) ?></code></td>
                            <td>
                                <span class="badge badge-primary"><?= e($row['plan_name'] ?? 'None') ?></span>
                                <div style="font-size:11.5px;color:var(--text-muted);margin-top:3px;">
                                    <?= e(ucfirst($row['subscription_status'])) ?> (exp: <?= e($row['subscription_expires_at'] ?: '—') ?>)
                                </div>
                            </td>
                            <td class="tabular-nums"><?= (int)$row['student_count'] ?> students / <?= (int)$row['teacher_count'] ?> teachers</td>
                            <td>
                                <span class="badge <?= (int)$row['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                                    <?= (int)$row['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="?edit=<?= (int)$row['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="school_id" value="<?= (int)$row['id'] ?>">
                                        <input type="hidden" name="new_status" value="<?= (int)$row['is_active'] === 1 ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <?= (int)$row['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_school">
                                        <input type="hidden" name="school_id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete <?= e($row['name']) ?> and all its data permanently?">Delete</button>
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

<?php if ($editSchool): ?>
<div class="modal-backdrop open" id="editSchoolModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Edit School: <?= e($editSchool['name']) ?></span>
            <a href="<?= e(app_url('/super-admin/schools.php')) ?>" class="btn btn-ghost btn-sm">&times;</a>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_school">
                <input type="hidden" name="school_id" value="<?= (int)$editSchool['id'] ?>">
                <div class="form-group full">
                    <label class="form-label">School Name</label>
                    <input type="text" name="name" class="form-control" value="<?= e($editSchool['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Official Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($editSchool['email']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($editSchool['phone']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Subscription Plan</label>
                    <select name="plan_id" class="form-select">
                        <?php foreach ($plans as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (int)$editSchool['plan_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> ($<?= number_format((float)$p['price_monthly'], 2) ?>/mo)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Subscription Status</label>
                    <select name="subscription_status" class="form-select">
                        <?php foreach (['active','trial','suspended','expired'] as $st): ?>
                            <option value="<?= $st ?>" <?= $editSchool['subscription_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Expires At</label>
                    <input type="date" name="subscription_expires_at" class="form-control" value="<?= e($editSchool['subscription_expires_at']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Website</label>
                    <input type="url" name="website" class="form-control" value="<?= e($editSchool['website']) ?>">
                </div>
                <div class="form-group full">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control"><?= e($editSchool['address']) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(app_url('/super-admin/schools.php')) ?>" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="modal-backdrop" id="createSchoolModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <span class="modal-title">Register New School Tenant</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="createSchoolModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_school">
                <div class="form-group">
                    <label class="form-label">School Name</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Summit Valley High" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Unique School Code</label>
                    <input type="text" name="code" class="form-control" placeholder="SUM-003" required>
                </div>
                <div class="form-group">
                    <label class="form-label">School Email</label>
                    <input type="email" name="email" class="form-control" placeholder="info@summitvalley.edu" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" placeholder="+1-555-320-1100">
                </div>
                <div class="form-group">
                    <label class="form-label">Subscription Plan</label>
                    <select name="plan_id" class="form-select">
                        <?php foreach ($plans as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> ($<?= number_format((float)$p['price_monthly'], 2) ?>/mo)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status &amp; Expiry</label>
                    <div style="display:flex;gap:8px;">
                        <select name="subscription_status" class="form-select">
                            <option value="active">Active</option>
                            <option value="trial">Trial</option>
                        </select>
                        <input type="date" name="subscription_expires_at" class="form-control" value="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                    </div>
                </div>
                <div class="form-group full">
                    <label class="form-label">School Address</label>
                    <input type="text" name="address" class="form-control" placeholder="Campus street address, city, state">
                </div>
                <div class="form-group full" style="border-top:1px solid var(--border);padding-top:12px;margin-top:4px;">
                    <strong style="font-size:13px;color:var(--primary);">Initial School Admin Account</strong>
                </div>
                <div class="form-group">
                    <label class="form-label">Admin Full Name</label>
                    <input type="text" name="admin_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Admin Login Email</label>
                    <input type="email" name="admin_email" class="form-control" required>
                </div>
                <div class="form-group full">
                    <label class="form-label">Admin Password (min 8 chars)</label>
                    <input type="password" name="admin_password" class="form-control" minlength="8" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="createSchoolModal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-loading-text="Provisioning...">Create School &amp; Admin</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
