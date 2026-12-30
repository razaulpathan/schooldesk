<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

// KPI Queries (100% live MySQL)
$st = $pdo->prepare("SELECT COUNT(*) FROM students WHERE school_id = ? AND status = 'active'");
$st->execute([$schoolId]);
$totalStudents = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM teachers WHERE school_id = ? AND status = 'active'");
$st->execute([$schoolId]);
$totalTeachers = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE school_id = ?");
$st->execute([$schoolId]);
$totalClasses = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE school_id = ?");
$st->execute([$schoolId]);
$totalCollectedFees = (float)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT COALESCE(SUM(GREATEST(0, (base_amount + late_fee_amount) - (discount_amount + scholarship_amount) - paid_amount)), 0)
     FROM student_fees WHERE school_id = ? AND status != 'waived'"
);
$st->execute([$schoolId]);
$pendingFees = (float)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT COUNT(*) AS marked,
            SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present_cnt
     FROM attendance WHERE school_id = ? AND attendance_date = CURDATE()"
);
$st->execute([$schoolId]);
$attToday = $st->fetch();
$todayMarked = (int)($attToday['marked'] ?? 0);
$todayPresent = (int)($attToday['present_cnt'] ?? 0);
$todayAttRate = $todayMarked > 0 ? round(($todayPresent / $todayMarked) * 100, 1) : 0.0;

// Recent Admissions
$st = $pdo->prepare(
    "SELECT s.id, s.admission_no, s.first_name, s.last_name, s.admission_date, s.photo_path,
            c.name AS class_name, sec.name AS section_name
     FROM students s
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     WHERE s.school_id = ? AND s.status = 'active'
     ORDER BY s.admission_date DESC, s.id DESC LIMIT 5"
);
$st->execute([$schoolId]);
$recentAdmissions = $st->fetchAll();

// Recent Payments
$st = $pdo->prepare(
    "SELECT p.id, p.amount, p.payment_method, p.payment_date, pr.receipt_number,
            s.first_name, s.last_name, s.admission_no
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     LEFT JOIN payment_receipts pr ON pr.payment_id = p.id
     WHERE p.school_id = ?
     ORDER BY p.payment_date DESC, p.id DESC LIMIT 5"
);
$st->execute([$schoolId]);
$recentPayments = $st->fetchAll();

// Upcoming Events
$st = $pdo->prepare(
    "SELECT id, title, category, event_date, target_audience
     FROM announcements
     WHERE school_id = ? AND event_date IS NOT NULL AND event_date >= CURDATE()
     ORDER BY event_date ASC LIMIT 5"
);
$st->execute([$schoolId]);
$upcomingEvents = $st->fetchAll();

// Latest Announcements
$st = $pdo->prepare(
    "SELECT id, title, content, category, target_audience, published_at, is_pinned
     FROM announcements
     WHERE school_id = ?
     ORDER BY is_pinned DESC, published_at DESC LIMIT 5"
);
$st->execute([$schoolId]);
$latestAnnouncements = $st->fetchAll();

// Chart 1: Monthly Fee Collection (last 6 months)
$monthlyFeeMap = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $monthlyFeeMap[$ym] = ['label' => date('M Y', strtotime($ym . '-01')), 'amount' => 0.0];
}
$st = $pdo->prepare(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE school_id = ? AND payment_date >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
     GROUP BY ym ORDER BY ym ASC"
);
$st->execute([$schoolId]);
foreach ($st->fetchAll() as $row) {
    if (isset($monthlyFeeMap[$row['ym']])) {
        $monthlyFeeMap[$row['ym']]['amount'] = round((float)$row['total'], 2);
    }
}

// Chart 2: Student Attendance Statistics (last 7 days with data or last 7 days)
$st = $pdo->prepare(
    "SELECT attendance_date,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_cnt,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_cnt,
            SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS leave_cnt
     FROM attendance
     WHERE school_id = ? AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY attendance_date
     ORDER BY attendance_date ASC
     LIMIT 7"
);
$st->execute([$schoolId]);
$attChartRows = $st->fetchAll();

// Chart 3: Admission Statistics by Class
$st = $pdo->prepare(
    "SELECT c.name AS class_name, COUNT(s.id) AS cnt
     FROM classes c
     LEFT JOIN students s ON s.class_id = c.id AND s.school_id = c.school_id AND s.status = 'active'
     WHERE c.school_id = ?
     GROUP BY c.id, c.name
     ORDER BY c.numeric_level ASC, c.name ASC"
);
$st->execute([$schoolId]);
$admClassRows = $st->fetchAll();

// Chart 4: Fee Payment Status Breakdown
$st = $pdo->prepare(
    "SELECT status, COUNT(*) AS cnt
     FROM student_fees
     WHERE school_id = ? AND status != 'waived'
     GROUP BY status"
);
$st->execute([$schoolId]);
$feeStatusMap = ['paid' => 0, 'partial' => 0, 'pending' => 0, 'overdue' => 0];
foreach ($st->fetchAll() as $row) {
    if (isset($feeStatusMap[$row['status']])) {
        $feeStatusMap[$row['status']] = (int)$row['cnt'];
    }
}

$pageTitle = 'School Admin Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title"><?= e($user['school_name'] ?? 'School') ?> Dashboard</h1>
        <p class="page-subtitle">Live academic, attendance, and financial snapshot from your school database.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/admin/students.php')) ?>" class="btn btn-outline"><i data-lucide="user-plus"></i> Add Student</a>
        <a href="<?= e(app_url('/admin/attendance.php')) ?>" class="btn btn-outline"><i data-lucide="calendar-check"></i> Mark Attendance</a>
        <a href="<?= e(app_url('/admin/fees.php')) ?>" class="btn btn-primary"><i data-lucide="wallet"></i> Collect Fee</a>
    </div>
</div>

<!-- 6 KPI Cards in responsive 3x2 / 4+2 grid -->
<div class="grid-3">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Students</div>
            <div class="kpi-value"><?= $totalStudents ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/students.php')) ?>">View student directory &rarr;</a></div>
        </div>
        <div class="kpi-icon primary"><i data-lucide="graduation-cap"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Teachers</div>
            <div class="kpi-value"><?= $totalTeachers ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/teachers.php')) ?>">Manage faculty &amp; staff &rarr;</a></div>
        </div>
        <div class="kpi-icon secondary"><i data-lucide="briefcase"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Classes</div>
            <div class="kpi-value"><?= $totalClasses ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/classes.php')) ?>">Sections &amp; subjects &rarr;</a></div>
        </div>
        <div class="kpi-icon info"><i data-lucide="layers"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Collected Fees</div>
            <div class="kpi-value"><?= e(format_money($totalCollectedFees, $schoolId)) ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/fees.php')) ?>">View receipts ledger &rarr;</a></div>
        </div>
        <div class="kpi-icon success"><i data-lucide="check-circle-2"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Pending Fees</div>
            <div class="kpi-value" style="color:var(--danger);"><?= e(format_money($pendingFees, $schoolId)) ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/fees.php?tab=invoices')) ?>">Track pending &amp; overdue &rarr;</a></div>
        </div>
        <div class="kpi-icon danger"><i data-lucide="alert-circle"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Today's Attendance</div>
            <div class="kpi-value"><?= $todayAttRate ?>%</div>
            <div class="kpi-meta"><?= $todayPresent ?> present/late of <?= $todayMarked ?> marked today</div>
        </div>
        <div class="kpi-icon warning"><i data-lucide="calendar-check"></i></div>
    </div>
</div>

<!-- 4 Interactive Charts -->
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <span class="card-title">Monthly Fee Collection</span>
            <span class="badge badge-success">Last 6 Months</span>
        </div>
        <div class="card-body"><div class="chart-box"><canvas id="monthlyFeeChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Student Attendance Statistics</span>
            <span class="badge badge-info">Recent Days</span>
        </div>
        <div class="card-body"><div class="chart-box"><canvas id="attendanceChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Enrollment by Class</span>
            <span class="badge badge-primary">Active Students</span>
        </div>
        <div class="card-body"><div class="chart-box"><canvas id="admissionChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Fee Payment Status</span>
            <span class="badge badge-muted">Invoices Breakdown</span>
        </div>
        <div class="card-body"><div class="chart-box"><canvas id="feeStatusChart"></canvas></div></div>
    </div>
</div>

<!-- Activity & Feeds -->
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <span class="card-title">Recent Admissions</span>
            <a href="<?= e(app_url('/admin/students.php')) ?>" class="btn btn-outline btn-sm">All Students</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Student</th><th>Admission #</th><th>Class</th><th>Date</th></tr></thead>
                <tbody>
                    <?php if (empty($recentAdmissions)): ?>
                        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No admissions recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentAdmissions as $stRow): ?>
                            <tr>
                                <td>
                                    <a href="<?= e(app_url('/admin/student_profile.php?id=' . (int)$stRow['id'])) ?>" style="font-weight:600;">
                                        <?= e($stRow['first_name'] . ' ' . $stRow['last_name']) ?>
                                    </a>
                                </td>
                                <td><code><?= e($stRow['admission_no']) ?></code></td>
                                <td><?= e(($stRow['class_name'] ?? '—') . ($stRow['section_name'] ? ' - ' . $stRow['section_name'] : '')) ?></td>
                                <td><?= e(format_date($stRow['admission_date'], $schoolId)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Recent Payments</span>
            <a href="<?= e(app_url('/admin/fees.php')) ?>" class="btn btn-outline btn-sm">Fees Ledger</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Student</th><th>Receipt #</th><th>Method</th><th>Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($recentPayments)): ?>
                        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No fee payments yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentPayments as $pay): ?>
                            <tr>
                                <td><?= e($pay['first_name'] . ' ' . $pay['last_name']) ?></td>
                                <td>
                                    <?php if (!empty($pay['receipt_number'])): ?>
                                        <a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$pay['id'])) ?>"><code><?= e($pay['receipt_number']) ?></code></a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-muted"><?= e(str_replace('_', ' ', $pay['payment_method'])) ?></span></td>
                                <td class="tabular-nums" style="font-weight:700;color:var(--success);"><?= e(format_money($pay['amount'], $schoolId)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Upcoming Events</span>
            <a href="<?= e(app_url('/admin/announcements.php')) ?>" class="btn btn-outline btn-sm">Manage</a>
        </div>
        <div class="card-body">
            <?php if (empty($upcomingEvents)): ?>
                <div style="text-align:center;color:var(--text-muted);padding:20px;">No upcoming events scheduled.</div>
            <?php else: ?>
                <div style="display:grid;gap:12px;">
                    <?php foreach ($upcomingEvents as $ev): ?>
                        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                            <div>
                                <div style="font-weight:600;"><?= e($ev['title']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);">Audience: <?= e(ucfirst($ev['target_audience'])) ?></div>
                            </div>
                            <span class="badge badge-primary"><?= e(format_date($ev['event_date'], $schoolId)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Latest Announcements</span>
            <a href="<?= e(app_url('/admin/announcements.php')) ?>" class="btn btn-outline btn-sm">Notice Board</a>
        </div>
        <div class="card-body">
            <?php if (empty($latestAnnouncements)): ?>
                <div style="text-align:center;color:var(--text-muted);padding:20px;">No announcements published yet.</div>
            <?php else: ?>
                <div style="display:grid;gap:12px;">
                    <?php foreach ($latestAnnouncements as $ann): ?>
                        <div style="padding-bottom:10px;border-bottom:1px solid var(--surface-alt);">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                                <strong style="font-size:13.5px;"><?= e($ann['title']) ?></strong>
                                <span class="badge badge-info"><?= e($ann['category']) ?></span>
                            </div>
                            <p style="font-size:12.5px;color:var(--text-muted);margin-top:4px;"><?= e(mb_strimwidth($ann['content'], 0, 120, '...')) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const feeLabels = <?= json_encode(array_column($monthlyFeeMap, 'label')) ?>;
    const feeTotals = <?= json_encode(array_column($monthlyFeeMap, 'amount')) ?>;

    new Chart(document.getElementById('monthlyFeeChart'), {
        type: 'bar',
        data: {
            labels: feeLabels,
            datasets: [{ label: 'Collected Fees', data: feeTotals, backgroundColor: '#635BFF', borderRadius: 6 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    const attLabels = <?= json_encode(array_map(fn($r) => date('M d', strtotime($r['attendance_date'])), $attChartRows)) ?>;
    const attPresent = <?= json_encode(array_map(fn($r) => (int)$r['present_cnt'], $attChartRows)) ?>;
    const attAbsent = <?= json_encode(array_map(fn($r) => (int)$r['absent_cnt'], $attChartRows)) ?>;
    const attLate = <?= json_encode(array_map(fn($r) => (int)$r['late_cnt'], $attChartRows)) ?>;

    new Chart(document.getElementById('attendanceChart'), {
        type: 'bar',
        data: {
            labels: attLabels.length ? attLabels : ['No Data'],
            datasets: [
                { label: 'Present', data: attPresent.length ? attPresent : [0], backgroundColor: '#16A34A', borderRadius: 4 },
                { label: 'Late', data: attLate.length ? attLate : [0], backgroundColor: '#D97706', borderRadius: 4 },
                { label: 'Absent', data: attAbsent.length ? attAbsent : [0], backgroundColor: '#DC2626', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } },
            plugins: { legend: { position: 'bottom' } }
        }
    });

    const clsLabels = <?= json_encode(array_column($admClassRows, 'class_name')) ?>;
    const clsCounts = <?= json_encode(array_map(fn($r) => (int)$r['cnt'], $admClassRows)) ?>;

    new Chart(document.getElementById('admissionChart'), {
        type: 'line',
        data: {
            labels: clsLabels.length ? clsLabels : ['No Classes'],
            datasets: [{
                label: 'Students',
                data: clsCounts.length ? clsCounts : [0],
                borderColor: '#2563EB',
                backgroundColor: 'rgba(37, 99, 235, 0.12)',
                fill: true,
                tension: 0.35
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('feeStatusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Paid', 'Partial', 'Pending', 'Overdue'],
            datasets: [{
                data: [
                    <?= (int)$feeStatusMap['paid'] ?>,
                    <?= (int)$feeStatusMap['partial'] ?>,
                    <?= (int)$feeStatusMap['pending'] ?>,
                    <?= (int)$feeStatusMap['overdue'] ?>
                ],
                backgroundColor: ['#16A34A', '#2563EB', '#D97706', '#DC2626']
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
