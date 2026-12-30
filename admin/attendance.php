<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'mark');
$classId = (int)($_GET['class_id'] ?? 0);
$sectionId = (int)($_GET['section_id'] ?? 0);
$attDate = trim((string)($_GET['date'] ?? date('Y-m-d')));
$month = trim((string)($_GET['month'] ?? date('Y-m')));
$fromDate = trim((string)($_GET['from_date'] ?? date('Y-m-01')));
$toDate = trim((string)($_GET['to_date'] ?? date('Y-m-d')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_student_attendance') {
        $postDate = trim((string)($_POST['attendance_date'] ?? date('Y-m-d')));
        $postClass = (int)($_POST['class_id'] ?? 0);
        $postSection = (int)($_POST['section_id'] ?? 0) ?: null;
        $statuses = $_POST['status'] ?? [];
        $remarksMap = $_POST['remarks'] ?? [];
        $sessionId = current_academic_session_id($schoolId);

        if ($postClass <= 0 || empty($statuses)) {
            redirect('/admin/attendance.php', 'danger', 'Please select a class and students to mark attendance.');
        }

        try {
            $pdo->beginTransaction();
            $chkExist = $pdo->prepare("SELECT id, status FROM attendance WHERE school_id = ? AND student_id = ? AND attendance_date = ? LIMIT 1");
            $ins = $pdo->prepare(
                "INSERT INTO attendance (school_id, academic_session_id, student_id, class_id, section_id, attendance_date, status, remarks, marked_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $upd = $pdo->prepare(
                "UPDATE attendance SET status = ?, remarks = ?, updated_by = ? WHERE id = ? AND school_id = ?"
            );
            $chkStu = $pdo->prepare("SELECT id, first_name, last_name FROM students WHERE id = ? AND school_id = ? LIMIT 1");

            $saved = 0;
            foreach ($statuses as $stuIdRaw => $status) {
                $stuId = (int)$stuIdRaw;
                if (!in_array($status, ['present', 'absent', 'late', 'leave'], true)) {
                    continue;
                }
                $chkStu->execute([$stuId, $schoolId]);
                $stuRow = $chkStu->fetch();
                if (!$stuRow) {
                    continue;
                }
                $rem = trim((string)($remarksMap[$stuId] ?? '')) ?: null;

                $chkExist->execute([$schoolId, $stuId, $postDate]);
                $exist = $chkExist->fetch();
                if ($exist) {
                    if (!has_permission('attendance.edit')) {
                        throw new RuntimeException('Duplicate attendance prevented: you do not have permission to edit already-marked attendance.');
                    }
                    $upd->execute([$status, $rem, (int)$user['id'], (int)$exist['id'], $schoolId]);
                } else {
                    $ins->execute([$schoolId, $sessionId, $stuId, $postClass, $postSection, $postDate, $status, $rem, (int)$user['id']]);
                    if (in_array($status, ['absent', 'late'], true)) {
                        $pUsers = $pdo->prepare(
                            "SELECT DISTINCT p.user_id FROM parent_students ps
                             INNER JOIN parents p ON p.id = ps.parent_id
                             WHERE ps.student_id = ? AND ps.school_id = ? AND p.user_id IS NOT NULL"
                        );
                        $pUsers->execute([$stuId, $schoolId]);
                        foreach ($pUsers->fetchAll(PDO::FETCH_COLUMN) as $pUid) {
                            create_notification(
                                $pdo,
                                $schoolId,
                                (int)$pUid,
                                'attendance',
                                'Attendance Update: ' . $stuRow['first_name'],
                                "{$stuRow['first_name']} {$stuRow['last_name']} was marked " . strtoupper($status) . " on {$postDate}.",
                                '/parent/attendance.php?student_id=' . $stuId
                            );
                        }
                    }
                }
                $saved++;
            }
            $pdo->commit();
            redirect("/admin/attendance.php?tab=mark&class_id={$postClass}&section_id=" . (int)$postSection . "&date=" . urlencode($postDate), 'success', "Attendance saved for {$saved} student(s).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/admin/attendance.php', 'danger', $e->getMessage());
        }
    } elseif ($action === 'save_teacher_attendance') {
        $postDate = trim((string)($_POST['attendance_date'] ?? date('Y-m-d')));
        $statuses = $_POST['t_status'] ?? [];
        $checkIns = $_POST['check_in'] ?? [];
        $checkOuts = $_POST['check_out'] ?? [];
        $remarksMap = $_POST['t_remarks'] ?? [];

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "INSERT INTO teacher_attendance (school_id, teacher_id, attendance_date, status, check_in_time, check_out_time, remarks, marked_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), check_in_time = VALUES(check_in_time), check_out_time = VALUES(check_out_time), remarks = VALUES(remarks)"
            );
            $cnt = 0;
            foreach ($statuses as $tidRaw => $status) {
                $tid = (int)$tidRaw;
                if (!in_array($status, ['present', 'absent', 'late', 'leave'], true)) {
                    continue;
                }
                $inT = trim((string)($checkIns[$tid] ?? '')) ?: null;
                $outT = trim((string)($checkOuts[$tid] ?? '')) ?: null;
                $rem = trim((string)($remarksMap[$tid] ?? '')) ?: null;
                $stmt->execute([$schoolId, $tid, $postDate, $status, $inT, $outT, $rem, (int)$user['id']]);
                $cnt++;
            }
            $pdo->commit();
            redirect('/admin/attendance.php?tab=teachers&date=' . urlencode($postDate), 'success', "Teacher attendance saved ({$cnt} records).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            redirect('/admin/attendance.php?tab=teachers', 'danger', $e->getMessage());
        }
    }
}

$classesStmt = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level, name");
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();
if ($classId === 0 && !empty($classes)) {
    $classId = (int)$classes[0]['id'];
}

$sectionsStmt = $pdo->prepare("SELECT id, class_id, name FROM sections WHERE school_id = ? AND class_id = ? ORDER BY name");
$sectionsStmt->execute([$schoolId, $classId]);
$sections = $sectionsStmt->fetchAll();

// Export History CSV or PDF
if (isset($_GET['export']) && in_array($_GET['export'], ['csv', 'pdf'], true)) {
    $repWhere = ['s.school_id = ?', "s.status = 'active'"];
    $repParams = [$fromDate, $toDate, $schoolId];
    if ($classId > 0) {
        $repWhere[] = 's.class_id = ?';
        $repParams[] = $classId;
    }
    if ($sectionId > 0) {
        $repWhere[] = 's.section_id = ?';
        $repParams[] = $sectionId;
    }
    $repSql = "SELECT s.admission_no, CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                      COALESCE(c.name, '-') AS class_name, COALESCE(sec.name, '-') AS section_name,
                      COUNT(a.id) AS total_days,
                      SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_days,
                      SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late_days,
                      SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
                      SUM(CASE WHEN a.status = 'leave' THEN 1 ELSE 0 END) AS leave_days
               FROM students s
               LEFT JOIN classes c ON c.id = s.class_id
               LEFT JOIN sections sec ON sec.id = s.section_id
               LEFT JOIN attendance a ON a.student_id = s.id AND a.school_id = s.school_id AND a.attendance_date BETWEEN ? AND ?
               WHERE " . implode(' AND ', $repWhere) . "
               GROUP BY s.id ORDER BY s.first_name, s.last_name";
    $rStmt = $pdo->prepare($repSql);
    $rStmt->execute($repParams);
    $repRows = $rStmt->fetchAll();

    $exportData = [];
    foreach ($repRows as $rr) {
        $tot = (int)$rr['total_days'];
        $pct = $tot > 0 ? round((((int)$rr['present_days'] + (int)$rr['late_days']) / $tot) * 100, 1) . '%' : '0%';
        $exportData[] = [
            $rr['admission_no'],
            $rr['student_name'],
            $rr['class_name'] . ' ' . $rr['section_name'],
            (string)$tot,
            (string)(int)$rr['present_days'],
            (string)(int)$rr['late_days'],
            (string)(int)$rr['absent_days'],
            (string)(int)$rr['leave_days'],
            $pct,
        ];
    }
    if ($_GET['export'] === 'csv') {
        send_csv_download('attendance_report_' . $fromDate . '_to_' . $toDate . '.csv', ['Adm No', 'Student', 'Class', 'Marked Days', 'Present', 'Late', 'Absent', 'Leave', 'Attendance %'], $exportData);
    } else {
        $pdf = new SimplePdf('L', 'Attendance Report');
        $pdf->drawHeader($user['school_name'] ?? 'SchoolDesk', 'Attendance Summary Report', "Period: {$fromDate} to {$toDate}", 'Generated ' . date('Y-m-d'));
        $pdf->addTable(['Adm #', 'Student Name', 'Class', 'Marked', 'Present', 'Late', 'Absent', 'Leave', 'Rate'], $exportData, [1.3, 2.2, 1.3, 0.8, 0.8, 0.7, 0.8, 0.7, 0.9], ['L', 'L', 'L', 'R', 'R', 'R', 'R', 'R', 'R']);
        $pdf->output('Attendance_Report_' . date('Ymd') . '.pdf');
    }
}

$pageTitle = 'Attendance Management';
$activeMenu = 'attendance';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Attendance System</h1>
        <p class="page-subtitle">Daily bulk marking, duplicate protection, history percentages, monthly calendar, and teacher attendance.</p>
    </div>
    <div class="header-actions no-print">
        <a href="?tab=history&class_id=<?= $classId ?>&section_id=<?= $sectionId ?>&from_date=<?= e($fromDate) ?>&to_date=<?= e($toDate) ?>&export=csv" class="btn btn-outline"><i data-lucide="download"></i> Export CSV</a>
        <a href="?tab=history&class_id=<?= $classId ?>&section_id=<?= $sectionId ?>&from_date=<?= e($fromDate) ?>&to_date=<?= e($toDate) ?>&export=pdf" class="btn btn-outline"><i data-lucide="file-text"></i> Export PDF</a>
    </div>
</div>

<div class="tabs no-print">
    <a href="?tab=mark&class_id=<?= $classId ?>&section_id=<?= $sectionId ?>&date=<?= e($attDate) ?>" class="tab-link <?= $tab === 'mark' ? 'active' : '' ?>">Daily Marking</a>
    <a href="?tab=history&class_id=<?= $classId ?>&section_id=<?= $sectionId ?>" class="tab-link <?= $tab === 'history' ? 'active' : '' ?>">History &amp; Percentage</a>
    <a href="?tab=calendar&class_id=<?= $classId ?>&section_id=<?= $sectionId ?>&month=<?= e($month) ?>" class="tab-link <?= $tab === 'calendar' ? 'active' : '' ?>">Monthly Calendar</a>
    <a href="?tab=teachers&date=<?= e($attDate) ?>" class="tab-link <?= $tab === 'teachers' ? 'active' : '' ?>">Teacher Attendance</a>
</div>

<?php if ($tab === 'mark'):
    $stSql = "SELECT s.id, s.admission_no, s.roll_number, s.first_name, s.last_name,
                     a.status AS existing_status, a.remarks AS existing_remarks
              FROM students s
              LEFT JOIN attendance a ON a.student_id = s.id AND a.school_id = s.school_id AND a.attendance_date = ?
              WHERE s.school_id = ? AND s.status = 'active' AND s.class_id = ?";
    $stParams = [$attDate, $schoolId, $classId];
    if ($sectionId > 0) {
        $stSql .= " AND s.section_id = ?";
        $stParams[] = $sectionId;
    }
    $stSql .= " ORDER BY s.roll_number, s.first_name";
    $stStmt = $pdo->prepare($stSql);
    $stStmt->execute($stParams);
    $studentsForMark = $stStmt->fetchAll();
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="mark">
        <div class="filter-field">
            <label class="form-label">Class</label>
            <select name="class_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Section</label>
            <select name="section_id" class="form-select" onchange="this.form.submit()">
                <option value="0">All Sections</option>
                <?php foreach ($sections as $sec): ?>
                    <option value="<?= (int)$sec['id'] ?>" <?= $sectionId === (int)$sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?= e($attDate) ?>" onchange="this.form.submit()">
        </div>
        <button type="submit" class="btn btn-secondary">Load Students</button>
    </form>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Mark Attendance — <?= e(format_date($attDate, $schoolId)) ?> (<?= count($studentsForMark) ?> Students)</span>
            <div style="display:flex;gap:8px;">
                <button type="button" class="btn btn-outline btn-sm" onclick="bulkMark('present')">Mark All Present</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="bulkMark('absent')">Mark All Absent</button>
            </div>
        </div>
        <form method="post" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_student_attendance">
            <input type="hidden" name="class_id" value="<?= $classId ?>">
            <input type="hidden" name="section_id" value="<?= $sectionId ?>">
            <input type="hidden" name="attendance_date" value="<?= e($attDate) ?>">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Adm #</th><th>Student</th><th>Status</th><th>Remarks</th></tr></thead>
                    <tbody>
                        <?php if (empty($studentsForMark)): ?>
                            <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No active students in this class/section.</td></tr>
                        <?php else: ?>
                            <?php foreach ($studentsForMark as $st):
                                $curSt = $st['existing_status'] ?: 'present';
                            ?>
                                <tr>
                                    <td><code><?= e($st['admission_no']) ?></code></td>
                                    <td>
                                        <strong><?= e($st['first_name'] . ' ' . $st['last_name']) ?></strong>
                                        <?php if ($st['existing_status']): ?>
                                            <span class="badge badge-info" style="margin-left:6px;">Marked</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <select name="status[<?= (int)$st['id'] ?>]" class="form-select att-select" style="max-width:150px;">
                                            <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'leave' => 'Leave'] as $k => $lbl): ?>
                                                <option value="<?= $k ?>" <?= $curSt === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="remarks[<?= (int)$st['id'] ?>]" class="form-control" value="<?= e($st['existing_remarks'] ?? '') ?>" placeholder="Optional note...">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($studentsForMark)): ?>
                <div style="padding:16px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
                    <button type="submit" class="btn btn-primary" data-loading-text="Saving Attendance...">Save Attendance</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
    <script>
    function bulkMark(val) {
        document.querySelectorAll('.att-select').forEach((sel) => sel.value = val);
    }
    </script>

<?php elseif ($tab === 'history'):
    $hWhere = ['s.school_id = ?', "s.status = 'active'"];
    $hParams = [$fromDate, $toDate, $schoolId];
    if ($classId > 0) {
        $hWhere[] = 's.class_id = ?';
        $hParams[] = $classId;
    }
    if ($sectionId > 0) {
        $hWhere[] = 's.section_id = ?';
        $hParams[] = $sectionId;
    }
    $hStmt = $pdo->prepare(
        "SELECT s.id, s.admission_no, s.first_name, s.last_name, c.name AS class_name, sec.name AS section_name,
                COUNT(a.id) AS total_days,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_days,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late_days,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
                SUM(CASE WHEN a.status = 'leave' THEN 1 ELSE 0 END) AS leave_days
         FROM students s
         LEFT JOIN classes c ON c.id = s.class_id
         LEFT JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN attendance a ON a.student_id = s.id AND a.school_id = s.school_id AND a.attendance_date BETWEEN ? AND ?
         WHERE " . implode(' AND ', $hWhere) . "
         GROUP BY s.id ORDER BY s.first_name, s.last_name"
    );
    $hStmt->execute($hParams);
    $historyRows = $hStmt->fetchAll();
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="history">
        <div class="filter-field">
            <label class="form-label">Class</label>
            <select name="class_id" class="form-select">
                <option value="0">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">From Date</label>
            <input type="date" name="from_date" class="form-control" value="<?= e($fromDate) ?>">
        </div>
        <div class="filter-field">
            <label class="form-label">To Date</label>
            <input type="date" name="to_date" class="form-control" value="<?= e($toDate) ?>">
        </div>
        <button type="submit" class="btn btn-secondary">Filter Report</button>
    </form>

    <div class="card">
        <div class="card-header"><span class="card-title">Student-Wise Attendance Summary (<?= e($fromDate) ?> to <?= e($toDate) ?>)</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Adm #</th><th>Student</th><th>Class</th><th>Marked</th><th>Present</th><th>Late</th><th>Absent</th><th>Leave</th><th>Percentage</th></tr></thead>
                <tbody>
                    <?php foreach ($historyRows as $hr):
                        $tot = (int)$hr['total_days'];
                        $pct = $tot > 0 ? round((((int)$hr['present_days'] + (int)$hr['late_days']) / $tot) * 100, 1) : 0.0;
                    ?>
                        <tr>
                            <td><code><?= e($hr['admission_no']) ?></code></td>
                            <td style="font-weight:600;"><?= e($hr['first_name'] . ' ' . $hr['last_name']) ?></td>
                            <td><?= e(($hr['class_name'] ?? '—') . ($hr['section_name'] ? ' - ' . $hr['section_name'] : '')) ?></td>
                            <td class="tabular-nums"><?= $tot ?></td>
                            <td class="tabular-nums" style="color:var(--success);font-weight:600;"><?= (int)$hr['present_days'] ?></td>
                            <td class="tabular-nums" style="color:var(--warning);"><?= (int)$hr['late_days'] ?></td>
                            <td class="tabular-nums" style="color:var(--danger);"><?= (int)$hr['absent_days'] ?></td>
                            <td class="tabular-nums"><?= (int)$hr['leave_days'] ?></td>
                            <td><span class="badge <?= $pct >= 75 ? 'badge-success' : 'badge-danger' ?>"><?= $pct ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'calendar'):
    $monthStart = $month . '-01';
    $daysInMonth = (int)date('t', strtotime($monthStart));
    $monthEnd = $month . '-' . str_pad((string)$daysInMonth, 2, '0', STR_PAD_LEFT);

    $calStuStmt = $pdo->prepare("SELECT id, admission_no, first_name, last_name FROM students WHERE school_id = ? AND status = 'active' AND class_id = ? ORDER BY first_name");
    $calStuStmt->execute([$schoolId, $classId]);
    $calStudents = $calStuStmt->fetchAll();

    $calAttStmt = $pdo->prepare(
        "SELECT student_id, DAY(attendance_date) AS dom, status
         FROM attendance WHERE school_id = ? AND class_id = ? AND attendance_date BETWEEN ? AND ?"
    );
    $calAttStmt->execute([$schoolId, $classId, $monthStart, $monthEnd]);
    $calMap = [];
    foreach ($calAttStmt->fetchAll() as $ca) {
        $calMap[(int)$ca['student_id']][(int)$ca['dom']] = $ca['status'];
    }
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="calendar">
        <div class="filter-field">
            <label class="form-label">Class</label>
            <select name="class_id" class="form-select" onchange="this.form.submit()">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Month</label>
            <input type="month" name="month" class="form-control" value="<?= e($month) ?>" onchange="this.form.submit()">
        </div>
        <button type="submit" class="btn btn-secondary">View Calendar</button>
    </form>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Monthly Attendance Calendar — <?= e(date('F Y', strtotime($monthStart))) ?></span>
            <div style="font-size:12px;color:var(--text-muted);">P = Present &bull; A = Absent &bull; L = Late &bull; V = Leave</div>
        </div>
        <div class="table-wrap">
            <table class="table" style="font-size:12px;">
                <thead>
                    <tr>
                        <th style="min-width:160px;">Student</th>
                        <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                            <th style="text-align:center;padding:8px 5px;"><?= $d ?></th>
                        <?php endfor; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($calStudents as $cs): ?>
                        <tr>
                            <td style="font-weight:600;white-space:nowrap;"><?= e($cs['first_name'] . ' ' . $cs['last_name']) ?></td>
                            <?php for ($d = 1; $d <= $daysInMonth; $d++):
                                $st = $calMap[(int)$cs['id']][$d] ?? '';
                                $code = match ($st) {
                                    'present' => ['P', '#16A34A'],
                                    'absent'  => ['A', '#DC2626'],
                                    'late'    => ['L', '#D97706'],
                                    'leave'   => ['V', '#0284C7'],
                                    default   => ['·', '#CBD5E1'],
                                };
                            ?>
                                <td style="text-align:center;padding:6px 4px;font-weight:700;color:<?= $code[1] ?>;"><?= $code[0] ?></td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'teachers'):
    $tStmt = $pdo->prepare(
        "SELECT t.id, t.employee_id, t.first_name, t.last_name, ta.status AS existing_status, ta.check_in_time, ta.check_out_time, ta.remarks
         FROM teachers t
         LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.school_id = t.school_id AND ta.attendance_date = ?
         WHERE t.school_id = ? AND t.status = 'active' ORDER BY t.first_name"
    );
    $tStmt->execute([$attDate, $schoolId]);
    $teacherRows = $tStmt->fetchAll();
?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="teachers">
        <div class="filter-field" style="max-width:240px;">
            <label class="form-label">Attendance Date</label>
            <input type="date" name="date" class="form-control" value="<?= e($attDate) ?>" onchange="this.form.submit()">
        </div>
        <button type="submit" class="btn btn-secondary">Load Date</button>
    </form>

    <div class="card">
        <div class="card-header"><span class="card-title">Teacher Daily Attendance — <?= e(format_date($attDate, $schoolId)) ?></span></div>
        <form method="post" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_teacher_attendance">
            <input type="hidden" name="attendance_date" value="<?= e($attDate) ?>">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Emp ID</th><th>Teacher</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Remarks</th></tr></thead>
                    <tbody>
                        <?php foreach ($teacherRows as $tr): ?>
                            <tr>
                                <td><code><?= e($tr['employee_id']) ?></code></td>
                                <td style="font-weight:600;"><?= e($tr['first_name'] . ' ' . $tr['last_name']) ?></td>
                                <td>
                                    <select name="t_status[<?= (int)$tr['id'] ?>]" class="form-select">
                                        <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'leave' => 'Leave'] as $k => $lbl): ?>
                                            <option value="<?= $k ?>" <?= ($tr['existing_status'] ?: 'present') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="time" name="check_in[<?= (int)$tr['id'] ?>]" class="form-control" value="<?= e($tr['check_in_time'] ?? '08:15') ?>"></td>
                                <td><input type="time" name="check_out[<?= (int)$tr['id'] ?>]" class="form-control" value="<?= e($tr['check_out_time'] ?? '') ?>"></td>
                                <td><input type="text" name="t_remarks[<?= (int)$tr['id'] ?>]" class="form-control" value="<?= e($tr['remarks'] ?? '') ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="padding:16px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">Save Teacher Attendance</button>
            </div>
        </form>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
