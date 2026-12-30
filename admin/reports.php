<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$type = (string)($_GET['type'] ?? 'enrollment');
$fromDate = trim((string)($_GET['from_date'] ?? date('Y-m-01')));
$toDate = trim((string)($_GET['to_date'] ?? date('Y-m-d')));
$classId = (int)($_GET['class_id'] ?? 0);
$search = trim((string)($_GET['q'] ?? ''));

$reportMeta = [
    'enrollment'         => 'Student Enrollment Report',
    'daily_attendance'   => 'Daily Attendance Report',
    'monthly_attendance' => 'Monthly Attendance Report',
    'fee_collection'     => 'Fee Collection Report',
    'pending_fees'       => 'Pending & Overdue Fees Report',
    'expenses'           => 'School Expenses Report',
    'exam_results'       => 'Examination Results Report',
    'teachers'           => 'Teacher Records Report',
    'library'            => 'Library Transactions Report',
];
if (!isset($reportMeta[$type])) {
    $type = 'enrollment';
}

$headers = [];
$rows = [];

if ($type === 'enrollment') {
    $headers = ['Adm #', 'Student Name', 'Gender', 'Class', 'Section', 'Admission Date', 'Emergency Phone', 'Status'];
    $sql = "SELECT s.admission_no, CONCAT(s.first_name,' ',s.last_name), s.gender, COALESCE(c.name,'—'), COALESCE(sec.name,'—'), s.admission_date, s.emergency_contact_phone, s.status
            FROM students s LEFT JOIN classes c ON c.id=s.class_id LEFT JOIN sections sec ON sec.id=s.section_id
            WHERE s.school_id = ?";
    $p = [$schoolId];
    if ($classId > 0) { $sql .= " AND s.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.admission_no LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like, $like); }
    $sql .= " ORDER BY c.numeric_level, s.first_name";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'daily_attendance') {
    $headers = ['Date', 'Adm #', 'Student', 'Class', 'Status', 'Remarks'];
    $sql = "SELECT a.attendance_date, s.admission_no, CONCAT(s.first_name,' ',s.last_name), COALESCE(c.name,'—'), UPPER(a.status), COALESCE(a.remarks,'')
            FROM attendance a INNER JOIN students s ON s.id=a.student_id LEFT JOIN classes c ON c.id=a.class_id
            WHERE a.school_id = ? AND a.attendance_date BETWEEN ? AND ?";
    $p = [$schoolId, $fromDate, $toDate];
    if ($classId > 0) { $sql .= " AND a.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like); }
    $sql .= " ORDER BY a.attendance_date DESC, s.first_name";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'monthly_attendance') {
    $headers = ['Adm #', 'Student', 'Class', 'Marked Days', 'Present', 'Late', 'Absent', 'Rate %'];
    $sql = "SELECT s.admission_no, CONCAT(s.first_name,' ',s.last_name), COALESCE(c.name,'—'),
                   COUNT(a.id), SUM(a.status='present'), SUM(a.status='late'), SUM(a.status='absent'),
                   CONCAT(ROUND(IF(COUNT(a.id)>0, (SUM(a.status IN ('present','late'))/COUNT(a.id))*100, 0), 1), '%')
            FROM students s LEFT JOIN classes c ON c.id=s.class_id
            LEFT JOIN attendance a ON a.student_id=s.id AND a.school_id=s.school_id AND a.attendance_date BETWEEN ? AND ?
            WHERE s.school_id = ? AND s.status = 'active'";
    $p = [$fromDate, $toDate, $schoolId];
    if ($classId > 0) { $sql .= " AND s.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like); }
    $sql .= " GROUP BY s.id ORDER BY s.first_name";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'fee_collection') {
    $headers = ['Date', 'Receipt #', 'Student', 'Class', 'Fee Title', 'Method', 'Amount'];
    $sql = "SELECT p.payment_date, COALESCE(pr.receipt_number,'—'), CONCAT(s.first_name,' ',s.last_name), COALESCE(c.name,'—'), sf.title, UPPER(p.payment_method), p.amount
            FROM payments p INNER JOIN students s ON s.id=p.student_id INNER JOIN student_fees sf ON sf.id=p.student_fee_id
            LEFT JOIN classes c ON c.id=s.class_id LEFT JOIN payment_receipts pr ON pr.payment_id=p.id
            WHERE p.school_id = ? AND p.payment_date BETWEEN ? AND ?";
    $p = [$schoolId, $fromDate, $toDate];
    if ($classId > 0) { $sql .= " AND s.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR pr.receipt_number LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like, $like); }
    $sql .= " ORDER BY p.payment_date DESC";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'pending_fees') {
    $headers = ['Adm #', 'Student', 'Class', 'Fee Title', 'Due Date', 'Net Fee', 'Paid', 'Balance', 'Status'];
    $sql = "SELECT s.admission_no, CONCAT(s.first_name,' ',s.last_name), COALESCE(c.name,'—'), sf.title, sf.due_date,
                   (sf.base_amount + sf.late_fee_amount - sf.discount_amount - sf.scholarship_amount),
                   sf.paid_amount,
                   GREATEST(0, (sf.base_amount + sf.late_fee_amount) - (sf.discount_amount + sf.scholarship_amount) - sf.paid_amount),
                   UPPER(sf.status)
            FROM student_fees sf INNER JOIN students s ON s.id=sf.student_id LEFT JOIN classes c ON c.id=s.class_id
            WHERE sf.school_id = ? AND sf.status IN ('pending','partial','overdue')";
    $p = [$schoolId];
    if ($classId > 0) { $sql .= " AND s.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like); }
    $sql .= " ORDER BY sf.due_date ASC";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'expenses') {
    $headers = ['Date', 'Category', 'Title', 'Method', 'Reference', 'Amount'];
    $sql = "SELECT e.expense_date, ec.name, e.title, UPPER(e.payment_method), COALESCE(e.reference_no,'—'), e.amount
            FROM expenses e INNER JOIN expense_categories ec ON ec.id=e.expense_category_id
            WHERE e.school_id = ? AND e.expense_date BETWEEN ? AND ?";
    $p = [$schoolId, $fromDate, $toDate];
    if ($search !== '') { $sql .= " AND (e.title LIKE ? OR ec.name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like); }
    $sql .= " ORDER BY e.expense_date DESC";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'exam_results') {
    $headers = ['Exam', 'Adm #', 'Student', 'Class', 'Subject', 'Obtained', 'Max', 'Grade'];
    $sql = "SELECT ex.name, s.admission_no, CONCAT(s.first_name,' ',s.last_name), COALESCE(c.name,'—'), sub.name,
                   IF(m.is_absent=1,'ABS',m.marks_obtained), es.max_marks, COALESCE(m.grade,'—')
            FROM marks m INNER JOIN examinations ex ON ex.id=m.exam_id INNER JOIN exam_subjects es ON es.id=m.exam_subject_id
            INNER JOIN subjects sub ON sub.id=es.subject_id INNER JOIN students s ON s.id=m.student_id LEFT JOIN classes c ON c.id=s.class_id
            WHERE m.school_id = ?";
    $p = [$schoolId];
    if ($classId > 0) { $sql .= " AND s.class_id = ?"; $p[] = $classId; }
    if ($search !== '') { $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR ex.name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like, $like); }
    $sql .= " ORDER BY ex.start_date DESC, s.first_name, sub.name";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'teachers') {
    $headers = ['Emp ID', 'Name', 'Email', 'Phone', 'Specialization', 'Joined', 'Salary', 'Status'];
    $sql = "SELECT employee_id, CONCAT(first_name,' ',last_name), email, phone, COALESCE(specialization,'—'), joining_date, salary, UPPER(status)
            FROM teachers WHERE school_id = ?";
    $p = [$schoolId];
    if ($search !== '') { $sql .= " AND (first_name LIKE ? OR last_name LIKE ? OR employee_id LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like, $like); }
    $sql .= " ORDER BY first_name";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
} elseif ($type === 'library') {
    $headers = ['Book Title', 'Student', 'Issue Date', 'Due Date', 'Return Date', 'Fine', 'Status'];
    $sql = "SELECT b.title, CONCAT(s.first_name,' ',s.last_name), bi.issue_date, bi.due_date, COALESCE(bi.return_date,'—'), bi.fine_amount, UPPER(bi.status)
            FROM book_issues bi INNER JOIN books b ON b.id=bi.book_id INNER JOIN students s ON s.id=bi.student_id
            WHERE bi.school_id = ?";
    $p = [$schoolId];
    if ($search !== '') { $sql .= " AND (b.title LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?)"; $like = "%{$search}%"; array_push($p, $like, $like, $like); }
    $sql .= " ORDER BY bi.issue_date DESC";
    $st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll(PDO::FETCH_NUM);
}

if (isset($_GET['export'])) {
    if ($_GET['export'] === 'csv') {
        send_csv_download('report_' . $type . '_' . date('Ymd') . '.csv', $headers, $rows);
    } elseif ($_GET['export'] === 'pdf') {
        $pdf = new SimplePdf('L', $reportMeta[$type]);
        $pdf->drawHeader($user['school_name'] ?? 'SchoolDesk', $reportMeta[$type], "Period: {$fromDate} to {$toDate}", count($rows) . ' records');
        $pdf->addTable($headers, $rows);
        $pdf->output('Report_' . $type . '_' . date('Ymd') . '.pdf');
    }
}

$classesStmt = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level");
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();

$pageTitle = 'Reports & Analytics';
$activeMenu = 'reports';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Reports &amp; Analytics Center</h1>
        <p class="page-subtitle">Filter, print, and export school records as CSV or formatted PDF.</p>
    </div>
    <div class="header-actions">
        <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline"><i data-lucide="download"></i> Export CSV</a>
        <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-outline"><i data-lucide="file-text"></i> Export PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Report</button>
    </div>
</div>

<div class="tabs no-print">
    <?php foreach ($reportMeta as $k => $lbl): ?>
        <a href="?type=<?= e($k) ?>&from_date=<?= e($fromDate) ?>&to_date=<?= e($toDate) ?>&class_id=<?= $classId ?>" class="tab-link <?= $type === $k ? 'active' : '' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
</div>

<form method="get" class="filter-bar no-print">
    <input type="hidden" name="type" value="<?= e($type) ?>">
    <div class="filter-field"><label class="form-label">Search</label><input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Keyword..."></div>
    <div class="filter-field">
        <label class="form-label">Class</label>
        <select name="class_id" class="form-select">
            <option value="0">All Classes</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field"><label class="form-label">From Date</label><input type="date" name="from_date" class="form-control" value="<?= e($fromDate) ?>"></div>
    <div class="filter-field"><label class="form-label">To Date</label><input type="date" name="to_date" class="form-control" value="<?= e($toDate) ?>"></div>
    <button type="submit" class="btn btn-secondary">Generate</button>
</form>

<div class="card">
    <div class="card-header">
        <span class="card-title"><?= e($reportMeta[$type]) ?> (<?= count($rows) ?> Records)</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?= count($headers) ?>" style="text-align:center;color:var(--text-muted);padding:28px;">No records match the selected filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr><?php foreach ($row as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
