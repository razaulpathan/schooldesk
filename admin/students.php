<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_student' || $action === 'update_student') {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $gender = (string)($_POST['gender'] ?? 'male');
        $dob = trim((string)($_POST['dob'] ?? ''));
        $bloodGroup = trim((string)($_POST['blood_group'] ?? ''));
        $email = trim((string)($_POST['email'] ?? '')) ?: null;
        $phone = trim((string)($_POST['phone'] ?? '')) ?: null;
        $emergName = trim((string)($_POST['emergency_contact_name'] ?? ''));
        $emergPhone = trim((string)($_POST['emergency_contact_phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $prevSchool = trim((string)($_POST['previous_school'] ?? ''));
        $prevClass = trim((string)($_POST['previous_class'] ?? ''));
        $admDate = trim((string)($_POST['admission_date'] ?? '')) ?: date('Y-m-d');
        $classId = (int)($_POST['class_id'] ?? 0) ?: null;
        $sectionId = (int)($_POST['section_id'] ?? 0) ?: null;
        $rollNumber = trim((string)($_POST['roll_number'] ?? '')) ?: null;
        $notes = trim((string)($_POST['notes'] ?? '')) ?: null;
        $parentId = (int)($_POST['parent_id'] ?? 0);

        if ($firstName === '' || $lastName === '' || $dob === '' || $emergPhone === '' || $address === '') {
            redirect('/admin/students.php', 'danger', 'First name, last name, DOB, emergency phone, and address are required.');
        }

        // Handle photo upload
        $photoPath = null;
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = handle_secure_upload($_FILES['photo'], 'students', IMAGE_MIME_TYPES);
            if (!$up['ok']) {
                redirect('/admin/students.php', 'danger', $up['error']);
            }
            $photoPath = $up['path'];
        }

        try {
            $pdo->beginTransaction();

            // Verify class/section belong to this school
            if ($classId) {
                $chkC = $pdo->prepare("SELECT 1 FROM classes WHERE id = ? AND school_id = ?");
                $chkC->execute([$classId, $schoolId]);
                if (!$chkC->fetchColumn()) {
                    throw new RuntimeException('Selected class does not belong to your school.');
                }
            }
            if ($sectionId) {
                $chkS = $pdo->prepare("SELECT 1 FROM sections WHERE id = ? AND school_id = ?");
                $chkS->execute([$sectionId, $schoolId]);
                if (!$chkS->fetchColumn()) {
                    throw new RuntimeException('Selected section does not belong to your school.');
                }
            }

            if ($action === 'create_student') {
                $admNo = generate_admission_no($pdo, $schoolId);
                $sessionId = current_academic_session_id($schoolId);

                $ins = $pdo->prepare(
                    "INSERT INTO students (school_id, admission_no, roll_number, first_name, last_name, gender, dob, blood_group, email, phone,
                                           emergency_contact_name, emergency_contact_phone, address, previous_school, previous_class, admission_date,
                                           class_id, section_id, academic_session_id, photo_path, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)"
                );
                $ins->execute([
                    $schoolId, $admNo, $rollNumber, $firstName, $lastName, $gender, $dob, $bloodGroup,
                    $email, $phone, $emergName, $emergPhone, $address, $prevSchool, $prevClass, $admDate,
                    $classId, $sectionId, $sessionId, $photoPath, $notes,
                ]);
                $newId = (int)$pdo->lastInsertId();

                // Link existing parent OR create new parent inline if provided
                if ($parentId > 0) {
                    $chkP = $pdo->prepare("SELECT 1 FROM parents WHERE id = ? AND school_id = ?");
                    $chkP->execute([$parentId, $schoolId]);
                    if ($chkP->fetchColumn()) {
                        $pdo->prepare("INSERT IGNORE INTO parent_students (school_id, parent_id, student_id, relationship, is_primary) VALUES (?, ?, ?, 'Guardian', 1)")
                            ->execute([$schoolId, $parentId, $newId]);
                    }
                } elseif (!empty($_POST['new_parent_name']) && !empty($_POST['new_parent_email'])) {
                    $pName = trim((string)$_POST['new_parent_name']);
                    $pEmail = strtolower(trim((string)$_POST['new_parent_email']));
                    $pPhone = trim((string)($_POST['new_parent_phone'] ?? $emergPhone));
                    $pPass = (string)($_POST['new_parent_password'] ?? '');
                    $pUserId = null;

                    if (filter_var($pEmail, FILTER_VALIDATE_EMAIL) && strlen($pPass) >= 8) {
                        $uChk = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                        $uChk->execute([$pEmail]);
                        if (!$uChk->fetchColumn()) {
                            $pRoleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'parent' LIMIT 1")->fetchColumn();
                            $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                                ->execute([$schoolId, $pRoleId, $pName, $pEmail, $pEmail, password_hash($pPass, PASSWORD_BCRYPT), $pPhone]);
                            $pUserId = (int)$pdo->lastInsertId();
                        }
                    }
                    $pdo->prepare("INSERT INTO parents (school_id, user_id, guardian_name, email, phone, address) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$schoolId, $pUserId, $pName, $pEmail, $pPhone, $address]);
                    $newParentId = (int)$pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO parent_students (school_id, parent_id, student_id, relationship, is_primary) VALUES (?, ?, ?, 'Guardian', 1)")
                        ->execute([$schoolId, $newParentId, $newId]);
                }

                $pdo->commit();
                redirect('/admin/students.php', 'success', "Student {$firstName} {$lastName} admitted (#{$admNo}).");
            } else {
                $existingStmt = $pdo->prepare("SELECT photo_path FROM students WHERE id = ? AND school_id = ? LIMIT 1");
                $existingStmt->execute([$studentId, $schoolId]);
                $existing = $existingStmt->fetch();
                if (!$existing) {
                    throw new RuntimeException('Student record not found.');
                }
                $finalPhoto = $photoPath ?? $existing['photo_path'];
                $status = (string)($_POST['status'] ?? 'active');

                $upd = $pdo->prepare(
                    "UPDATE students SET roll_number = ?, first_name = ?, last_name = ?, gender = ?, dob = ?, blood_group = ?,
                                         email = ?, phone = ?, emergency_contact_name = ?, emergency_contact_phone = ?, address = ?,
                                         previous_school = ?, previous_class = ?, admission_date = ?, class_id = ?, section_id = ?,
                                         photo_path = ?, status = ?, notes = ?
                     WHERE id = ? AND school_id = ?"
                );
                $upd->execute([
                    $rollNumber, $firstName, $lastName, $gender, $dob, $bloodGroup,
                    $email, $phone, $emergName, $emergPhone, $address,
                    $prevSchool, $prevClass, $admDate, $classId, $sectionId,
                    $finalPhoto, $status, $notes, $studentId, $schoolId,
                ]);
                if ($parentId > 0) {
                    $chkP = $pdo->prepare("SELECT 1 FROM parents WHERE id = ? AND school_id = ?");
                    $chkP->execute([$parentId, $schoolId]);
                    if ($chkP->fetchColumn()) {
                        $pdo->prepare("INSERT IGNORE INTO parent_students (school_id, parent_id, student_id, relationship, is_primary) VALUES (?, ?, ?, 'Guardian', 1)")
                            ->execute([$schoolId, $parentId, $studentId]);
                    }
                }
                $pdo->commit();
                redirect('/admin/students.php', 'success', "Student profile updated.");
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/admin/students.php', 'danger', $e->getMessage());
        }
    } elseif ($action === 'archive_student') {
        $id = (int)($_POST['student_id'] ?? 0);
        $pdo->prepare("UPDATE students SET status = 'archived' WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/students.php', 'success', 'Student record archived.');
    } elseif ($action === 'restore_student') {
        $id = (int)($_POST['student_id'] ?? 0);
        $pdo->prepare("UPDATE students SET status = 'active' WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/students.php', 'success', 'Student record restored to active.');
    } elseif ($action === 'delete_student') {
        $id = (int)($_POST['student_id'] ?? 0);
        $pdo->prepare("DELETE FROM students WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
        redirect('/admin/students.php', 'success', 'Student record permanently deleted.');
    }
}

// Filters & Export
$search = trim((string)($_GET['q'] ?? ''));
$classFilter = (int)($_GET['class_id'] ?? 0);
$sectionFilter = (int)($_GET['section_id'] ?? 0);
$statusFilter = trim((string)($_GET['status'] ?? 'active'));
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ['s.school_id = ?'];
$params = [$schoolId];
if ($search !== '') {
    $where[] = '(s.first_name LIKE ? OR s.last_name LIKE ? OR s.admission_no LIKE ? OR s.phone LIKE ? OR s.emergency_contact_phone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($classFilter > 0) {
    $where[] = 's.class_id = ?';
    $params[] = $classFilter;
}
if ($sectionFilter > 0) {
    $where[] = 's.section_id = ?';
    $params[] = $sectionFilter;
}
if ($statusFilter !== '' && $statusFilter !== 'all') {
    $where[] = 's.status = ?';
    $params[] = $statusFilter;
}
$whereSql = implode(' AND ', $where);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expStmt = $pdo->prepare(
        "SELECT s.admission_no, s.first_name, s.last_name, s.gender, s.dob, c.name AS class_name, sec.name AS section_name,
                s.admission_date, s.emergency_contact_name, s.emergency_contact_phone, s.address, s.status
         FROM students s
         LEFT JOIN classes c ON c.id = s.class_id
         LEFT JOIN sections sec ON sec.id = s.section_id
         WHERE {$whereSql}
         ORDER BY s.admission_no ASC"
    );
    $expStmt->execute($params);
    send_csv_download(
        'students_export_' . date('Ymd') . '.csv',
        ['Admission No', 'First Name', 'Last Name', 'Gender', 'DOB', 'Class', 'Section', 'Admission Date', 'Guardian', 'Emergency Phone', 'Address', 'Status'],
        $expStmt->fetchAll(PDO::FETCH_NUM)
    );
}

$pager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM students s WHERE {$whereSql}",
    "SELECT s.*, c.name AS class_name, sec.name AS section_name,
            (SELECT GROUP_CONCAT(p.guardian_name SEPARATOR ', ') FROM parent_students ps INNER JOIN parents p ON p.id = ps.parent_id WHERE ps.student_id = s.id) AS parent_names
     FROM students s
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     WHERE {$whereSql}
     ORDER BY s.id DESC",
    $params,
    $page,
    12
);

$classes = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level, name");
$classes->execute([$schoolId]);
$classesList = $classes->fetchAll();

$sections = $pdo->prepare("SELECT sec.id, sec.class_id, sec.name, c.name AS class_name FROM sections sec INNER JOIN classes c ON c.id = sec.class_id WHERE sec.school_id = ? ORDER BY c.numeric_level, sec.name");
$sections->execute([$schoolId]);
$sectionsList = $sections->fetchAll();

$parentsStmt = $pdo->prepare("SELECT id, guardian_name, phone, email FROM parents WHERE school_id = ? ORDER BY guardian_name");
$parentsStmt->execute([$schoolId]);
$parentsList = $parentsStmt->fetchAll();

$editStudent = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $st = $pdo->prepare(
        "SELECT s.*, (SELECT parent_id FROM parent_students WHERE student_id = s.id LIMIT 1) AS linked_parent_id
         FROM students s WHERE s.id = ? AND s.school_id = ? LIMIT 1"
    );
    $st->execute([$editId, $schoolId]);
    $editStudent = $st->fetch() ?: null;
}

$pageTitle = 'Student Management';
$activeMenu = 'students';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Students Directory</h1>
        <p class="page-subtitle">Manage admissions, class &amp; section assignments, ID cards, parent links, and records.</p>
    </div>
    <div class="header-actions">
        <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline">
            <i data-lucide="download"></i> Export CSV
        </a>
        <button type="button" class="btn btn-primary" data-modal-open="addStudentModal">
            <i data-lucide="user-plus"></i> Admit Student
        </button>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, admission #, phone...">
    </div>
    <div class="filter-field">
        <label class="form-label">Class</label>
        <select name="class_id" class="form-select">
            <option value="0">All Classes</option>
            <?php foreach ($classesList as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $classFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label class="form-label">Section</label>
        <select name="section_id" class="form-select">
            <option value="0">All Sections</option>
            <?php foreach ($sectionsList as $sec): ?>
                <option value="<?= (int)$sec['id'] ?>" <?= $sectionFilter === (int)$sec['id'] ? 'selected' : '' ?>><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field" style="max-width:170px;">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="archived" <?= $statusFilter === 'archived' ? 'selected' : '' ?>>Archived</option>
            <option value="graduated" <?= $statusFilter === 'graduated' ? 'selected' : '' ?>>Graduated</option>
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All</option>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Apply</button>
    <a href="<?= e(app_url('/admin/students.php')) ?>" class="btn btn-outline">Reset</a>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Admission #</th>
                    <th>Class / Section</th>
                    <th>Parent / Guardian</th>
                    <th>Emergency Contact</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i data-lucide="graduation-cap"></i></div>
                                <h3>No students found</h3>
                                <p>Try adjusting your search filters or admit a new student.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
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
                                        <a href="<?= e(app_url('/admin/student_profile.php?id=' . (int)$row['id'])) ?>" style="font-weight:700;color:var(--text);">
                                            <?= e($row['first_name'] . ' ' . $row['last_name']) ?>
                                        </a>
                                        <div style="font-size:12px;color:var(--text-muted);"><?= e(ucfirst($row['gender'])) ?> &bull; DOB: <?= e(format_date($row['dob'], $schoolId)) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><code><?= e($row['admission_no']) ?></code></td>
                            <td><?= e(($row['class_name'] ?? 'Unassigned') . ($row['section_name'] ? ' - ' . $row['section_name'] : '')) ?></td>
                            <td><?= e($row['parent_names'] ?: ($row['emergency_contact_name'] ?: '—')) ?></td>
                            <td><?= e($row['emergency_contact_phone']) ?></td>
                            <td>
                                <?php
                                $bClass = match ($row['status']) {
                                    'active' => 'badge-success',
                                    'archived' => 'badge-muted',
                                    'graduated' => 'badge-primary',
                                    default => 'badge-warning',
                                };
                                ?>
                                <span class="badge <?= $bClass ?>"><?= e($row['status']) ?></span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(app_url('/admin/student_profile.php?id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-sm">Profile</a>
                                    <a href="<?= e(app_url('/admin/student_id_card.php?id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-sm">ID Card</a>
                                    <a href="?edit=<?= (int)$row['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <?php if ($row['status'] === 'active'): ?>
                                        <form method="post" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="archive_student">
                                            <input type="hidden" name="student_id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Archive student <?= e($row['first_name']) ?>?">Archive</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_student">
                                            <input type="hidden" name="student_id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_student">
                                        <input type="hidden" name="student_id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Permanently delete student record? This removes attendance, marks, and fees.">Delete</button>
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

<!-- Add Student Modal -->
<div class="modal-backdrop" id="addStudentModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <span class="modal-title">Admit New Student</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="addStudentModal">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_student">
                <div class="form-group">
                    <label class="form-label">First Name *</label>
                    <input type="text" name="first_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Last Name *</label>
                    <input type="text" name="last_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Date of Birth *</label>
                    <input type="date" name="dob" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Gender *</label>
                    <select name="gender" class="form-select">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Class</label>
                    <select name="class_id" class="form-select">
                        <option value="">-- Select Class --</option>
                        <?php foreach ($classesList as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Section</label>
                    <select name="section_id" class="form-select">
                        <option value="">-- Select Section --</option>
                        <?php foreach ($sectionsList as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Admission Date *</label>
                    <input type="date" name="admission_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Roll Number / Blood Group</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" name="roll_number" class="form-control" placeholder="Roll #">
                        <input type="text" name="blood_group" class="form-control" placeholder="Blood (e.g. O+)" style="max-width:120px;">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Student Contact Number</label>
                    <input type="text" name="phone" class="form-control" placeholder="+1-555-...">
                </div>
                <div class="form-group">
                    <label class="form-label">Student Email</label>
                    <input type="email" name="email" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Emergency Contact Name</label>
                    <input type="text" name="emergency_contact_name" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Emergency Contact Phone *</label>
                    <input type="text" name="emergency_contact_phone" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Previous School</label>
                    <input type="text" name="previous_school" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Previous Class</label>
                    <input type="text" name="previous_class" class="form-control">
                </div>
                <div class="form-group full">
                    <label class="form-label">Residential Address *</label>
                    <textarea name="address" class="form-control" required></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Profile Photo (JPG/PNG/WEBP, max 5MB)</label>
                    <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="form-group">
                    <label class="form-label">Link Existing Parent Account</label>
                    <select name="parent_id" class="form-select">
                        <option value="0">-- None / Create New Below --</option>
                        <?php foreach ($parentsList as $par): ?>
                            <option value="<?= (int)$par['id'] ?>"><?= e($par['guardian_name'] . ' (' . $par['phone'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full" style="border-top:1px solid var(--border);padding-top:10px;">
                    <strong style="font-size:12.5px;color:var(--primary);">Or Quick-Create Parent Profile &amp; Portal Login (Optional)</strong>
                </div>
                <div class="form-group">
                    <label class="form-label">Parent / Guardian Name</label>
                    <input type="text" name="new_parent_name" class="form-control" placeholder="Leave blank if linking above">
                </div>
                <div class="form-group">
                    <label class="form-label">Parent Email (Login ID)</label>
                    <input type="email" name="new_parent_email" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Parent Phone</label>
                    <input type="text" name="new_parent_phone" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Parent Portal Password (min 8 chars)</label>
                    <input type="password" name="new_parent_password" class="form-control" minlength="8">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="addStudentModal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-loading-text="Admitting...">Save Student Admission</button>
            </div>
        </form>
    </div>
</div>

<?php if ($editStudent): ?>
<div class="modal-backdrop open" id="editStudentModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <span class="modal-title">Edit Student: <?= e($editStudent['first_name'] . ' ' . $editStudent['last_name']) ?> (<?= e($editStudent['admission_no']) ?>)</span>
            <a href="<?= e(app_url('/admin/students.php')) ?>" class="btn btn-ghost btn-sm">&times;</a>
        </div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_student">
                <input type="hidden" name="student_id" value="<?= (int)$editStudent['id'] ?>">
                <div class="form-group">
                    <label class="form-label">First Name *</label>
                    <input type="text" name="first_name" class="form-control" value="<?= e($editStudent['first_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Last Name *</label>
                    <input type="text" name="last_name" class="form-control" value="<?= e($editStudent['last_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Date of Birth *</label>
                    <input type="date" name="dob" class="form-control" value="<?= e($editStudent['dob']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                        <?php foreach (['male','female','other'] as $g): ?>
                            <option value="<?= $g ?>" <?= $editStudent['gender'] === $g ? 'selected' : '' ?>><?= ucfirst($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Class</label>
                    <select name="class_id" class="form-select">
                        <option value="">-- Select Class --</option>
                        <?php foreach ($classesList as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)$editStudent['class_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Section</label>
                    <select name="section_id" class="form-select">
                        <option value="">-- Select Section --</option>
                        <?php foreach ($sectionsList as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>" <?= (int)$editStudent['section_id'] === (int)$sec['id'] ? 'selected' : '' ?>><?= e($sec['class_name'] . ' - ' . $sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Admission Date</label>
                    <input type="date" name="admission_date" class="form-control" value="<?= e($editStudent['admission_date']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['active','archived','graduated','transferred'] as $st): ?>
                            <option value="<?= $st ?>" <?= $editStudent['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Roll Number</label>
                    <input type="text" name="roll_number" class="form-control" value="<?= e($editStudent['roll_number']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Blood Group</label>
                    <input type="text" name="blood_group" class="form-control" value="<?= e($editStudent['blood_group']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Emergency Contact Name</label>
                    <input type="text" name="emergency_contact_name" class="form-control" value="<?= e($editStudent['emergency_contact_name']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Emergency Contact Phone *</label>
                    <input type="text" name="emergency_contact_phone" class="form-control" value="<?= e($editStudent['emergency_contact_phone']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($editStudent['phone']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($editStudent['email']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Previous School</label>
                    <input type="text" name="previous_school" class="form-control" value="<?= e($editStudent['previous_school']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Previous Class</label>
                    <input type="text" name="previous_class" class="form-control" value="<?= e($editStudent['previous_class']) ?>">
                </div>
                <div class="form-group full">
                    <label class="form-label">Address *</label>
                    <textarea name="address" class="form-control" required><?= e($editStudent['address']) ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Update Profile Photo</label>
                    <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="form-group">
                    <label class="form-label">Linked Parent</label>
                    <select name="parent_id" class="form-select">
                        <option value="0">-- Keep Existing --</option>
                        <?php foreach ($parentsList as $par): ?>
                            <option value="<?= (int)$par['id'] ?>" <?= (int)$editStudent['linked_parent_id'] === (int)$par['id'] ? 'selected' : '' ?>><?= e($par['guardian_name'] . ' (' . $par['phone'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control"><?= e($editStudent['notes']) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(app_url('/admin/students.php')) ?>" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">Update Student</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
