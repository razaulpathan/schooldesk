<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT s.*, c.name AS class_name, sec.name AS section_name, acs.name AS session_name
     FROM students s
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     LEFT JOIN academic_sessions acs ON acs.id = s.academic_session_id
     WHERE s.id = ? AND s.school_id = ? LIMIT 1"
);
$stmt->execute([$id, $schoolId]);
$student = $stmt->fetch();
if (!$student) {
    redirect('/admin/students.php', 'danger', 'Student record not found.');
}

// Parents
$pStmt = $pdo->prepare(
    "SELECT p.*, ps.relationship FROM parent_students ps
     INNER JOIN parents p ON p.id = ps.parent_id
     WHERE ps.student_id = ? AND ps.school_id = ?"
);
$pStmt->execute([$id, $schoolId]);
$parents = $pStmt->fetchAll();

// Attendance Summary
$aStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_days,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_days,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
            SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS leave_days
     FROM attendance WHERE student_id = ? AND school_id = ?"
);
$aStmt->execute([$id, $schoolId]);
$att = $aStmt->fetch();
$attTotal = (int)($att['total_days'] ?? 0);
$attPct = $attTotal > 0 ? round((((int)$att['present_days'] + (int)$att['late_days']) / $attTotal) * 100, 1) : 0.0;

// Financial Summary & Fee Items
$fStmt = $pdo->prepare(
    "SELECT sf.*, fc.name AS category_name,
            GREATEST(0, (sf.base_amount + sf.late_fee_amount) - (sf.discount_amount + sf.scholarship_amount) - sf.paid_amount) AS balance
     FROM student_fees sf
     INNER JOIN fee_categories fc ON fc.id = sf.fee_category_id
     WHERE sf.student_id = ? AND sf.school_id = ?
     ORDER BY sf.due_date DESC"
);
$fStmt->execute([$id, $schoolId]);
$fees = $fStmt->fetchAll();
$totalBilled = 0.0;
$totalPaid = 0.0;
$totalBalance = 0.0;
foreach ($fees as $f) {
    $totalBilled += ((float)$f['base_amount'] + (float)$f['late_fee_amount'] - (float)$f['discount_amount'] - (float)$f['scholarship_amount']);
    $totalPaid += (float)$f['paid_amount'];
    $totalBalance += (float)$f['balance'];
}

// Payments History
$payStmt = $pdo->prepare(
    "SELECT p.*, pr.receipt_number, sf.title AS fee_title
     FROM payments p
     INNER JOIN student_fees sf ON sf.id = p.student_fee_id
     LEFT JOIN payment_receipts pr ON pr.payment_id = p.id
     WHERE p.student_id = ? AND p.school_id = ?
     ORDER BY p.payment_date DESC, p.id DESC"
);
$payStmt->execute([$id, $schoolId]);
$payments = $payStmt->fetchAll();

// Exam Marks
$mStmt = $pdo->prepare(
    "SELECT m.*, ex.name AS exam_name, sub.name AS subject_name, es.max_marks, es.passing_marks
     FROM marks m
     INNER JOIN examinations ex ON ex.id = m.exam_id
     INNER JOIN exam_subjects es ON es.id = m.exam_subject_id
     INNER JOIN subjects sub ON sub.id = es.subject_id
     WHERE m.student_id = ? AND m.school_id = ?
     ORDER BY ex.start_date DESC, sub.name ASC"
);
$mStmt->execute([$id, $schoolId]);
$marks = $mStmt->fetchAll();

// Transport & Library
$trStmt = $pdo->prepare(
    "SELECT st.*, tr.route_name, tr.monthly_fee, tv.vehicle_number, tv.driver_name, tv.driver_phone
     FROM student_transport st
     INNER JOIN transport_routes tr ON tr.id = st.route_id
     LEFT JOIN transport_vehicles tv ON tv.id = tr.vehicle_id
     WHERE st.student_id = ? AND st.school_id = ? LIMIT 1"
);
$trStmt->execute([$id, $schoolId]);
$transport = $trStmt->fetch();

$libStmt = $pdo->prepare(
    "SELECT bi.*, b.title AS book_title, b.isbn
     FROM book_issues bi INNER JOIN books b ON b.id = bi.book_id
     WHERE bi.student_id = ? AND bi.school_id = ? ORDER BY bi.issue_date DESC LIMIT 10"
);
$libStmt->execute([$id, $schoolId]);
$bookIssues = $libStmt->fetchAll();

$pageTitle = 'Student Profile — ' . $student['first_name'] . ' ' . $student['last_name'];
$activeMenu = 'students';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div style="display:flex;align-items:center;gap:14px;">
        <span class="avatar-circle" style="width:56px;height:56px;font-size:18px;">
            <?php if (!empty($student['photo_path'])): ?>
                <img src="<?= e(app_url('/' . $student['photo_path'])) ?>" alt="">
            <?php else: ?>
                <?= e(avatar_initials($student['first_name'] . ' ' . $student['last_name'])) ?>
            <?php endif; ?>
        </span>
        <div>
            <h1 class="page-title"><?= e($student['first_name'] . ' ' . $student['last_name']) ?></h1>
            <p class="page-subtitle">
                Admission #: <code><?= e($student['admission_no']) ?></code> &bull;
                <?= e(($student['class_name'] ?? 'Unassigned') . ($student['section_name'] ? ' - ' . $student['section_name'] : '')) ?> &bull;
                <span class="badge badge-success"><?= e($student['status']) ?></span>
            </p>
        </div>
    </div>
    <div class="header-actions no-print">
        <a href="<?= e(app_url('/admin/student_id_card.php?id=' . $id)) ?>" class="btn btn-outline"><i data-lucide="id-card"></i> ID Card</a>
        <a href="<?= e(app_url('/admin/students.php?edit=' . $id)) ?>" class="btn btn-outline"><i data-lucide="edit"></i> Edit</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Profile</button>
    </div>
</div>

<div class="grid-4">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Attendance Rate</div>
            <div class="kpi-value"><?= $attPct ?>%</div>
            <div class="kpi-meta"><?= (int)$att['present_days'] ?> present / <?= $attTotal ?> days</div>
        </div>
        <div class="kpi-icon info"><i data-lucide="calendar-check"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Net Billed Fees</div>
            <div class="kpi-value"><?= e(format_money($totalBilled, $schoolId)) ?></div>
            <div class="kpi-meta"><?= count($fees) ?> fee assignments</div>
        </div>
        <div class="kpi-icon primary"><i data-lucide="file-text"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Paid</div>
            <div class="kpi-value" style="color:var(--success);"><?= e(format_money($totalPaid, $schoolId)) ?></div>
            <div class="kpi-meta"><?= count($payments) ?> payment transactions</div>
        </div>
        <div class="kpi-icon success"><i data-lucide="check-circle"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Remaining Balance</div>
            <div class="kpi-value" style="color:<?= $totalBalance > 0 ? 'var(--danger)' : 'var(--success)' ?>;"><?= e(format_money($totalBalance, $schoolId)) ?></div>
            <div class="kpi-meta"><a href="<?= e(app_url('/admin/fees.php?student_id=' . $id)) ?>">Collect fee &rarr;</a></div>
        </div>
        <div class="kpi-icon <?= $totalBalance > 0 ? 'danger' : 'success' ?>"><i data-lucide="wallet"></i></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Personal &amp; Academic Details</span></div>
        <div class="card-body">
            <table class="table">
                <tbody>
                    <tr><th>Full Name</th><td><?= e($student['first_name'] . ' ' . $student['last_name']) ?></td></tr>
                    <tr><th>Date of Birth</th><td><?= e(format_date($student['dob'], $schoolId)) ?></td></tr>
                    <tr><th>Gender / Blood Group</th><td><?= e(ucfirst($student['gender'])) ?> &bull; <?= e($student['blood_group'] ?: '—') ?></td></tr>
                    <tr><th>Roll Number</th><td><?= e($student['roll_number'] ?: '—') ?></td></tr>
                    <tr><th>Academic Session</th><td><?= e($student['session_name'] ?: '—') ?></td></tr>
                    <tr><th>Admission Date</th><td><?= e(format_date($student['admission_date'], $schoolId)) ?></td></tr>
                    <tr><th>Previous School</th><td><?= e(($student['previous_school'] ?: '—') . ($student['previous_class'] ? ' (' . $student['previous_class'] . ')' : '')) ?></td></tr>
                    <tr><th>Emergency Contact</th><td><?= e(($student['emergency_contact_name'] ?: 'Guardian') . ' — ' . $student['emergency_contact_phone']) ?></td></tr>
                    <tr><th>Address</th><td><?= e($student['address']) ?></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Parent &amp; Transport Details</span></div>
        <div class="card-body">
            <h4 style="font-size:13px;color:var(--text-muted);margin-bottom:8px;">Linked Parents / Guardians</h4>
            <?php if (empty($parents)): ?>
                <p style="color:var(--text-muted);margin-bottom:16px;">No linked parent record yet.</p>
            <?php else: ?>
                <?php foreach ($parents as $par): ?>
                    <div style="padding:10px 12px;border:1px solid var(--border);border-radius:9px;margin-bottom:10px;">
                        <div style="font-weight:700;"><?= e($par['guardian_name']) ?> <span class="badge badge-primary"><?= e($par['relationship']) ?></span></div>
                        <div style="font-size:12.5px;color:var(--text-muted);margin-top:3px;"><?= e($par['email']) ?> &bull; <?= e($par['phone']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <h4 style="font-size:13px;color:var(--text-muted);margin:14px 0 8px;">School Transport</h4>
            <?php if ($transport): ?>
                <div style="padding:10px 12px;border:1px solid var(--border);border-radius:9px;">
                    <div style="font-weight:700;"><?= e($transport['route_name']) ?></div>
                    <div style="font-size:12.5px;color:var(--text-muted);">Stop: <?= e($transport['pickup_stop'] ?: 'Main') ?> &bull; Vehicle: <?= e($transport['vehicle_number']) ?> &bull; Driver: <?= e($transport['driver_name']) ?></div>
                </div>
            <?php else: ?>
                <p style="color:var(--text-muted);">Not enrolled in school transport.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Financial Ledger &amp; Fee Assignments</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Fee Title</th><th>Category</th><th>Due Date</th><th>Base</th><th>Discount/Schol.</th><th>Late Fee</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead>
            <tbody>
                <?php if (empty($fees)): ?>
                    <tr><td colspan="9" style="text-align:center;color:var(--text-muted);padding:20px;">No fee records assigned.</td></tr>
                <?php else: ?>
                    <?php foreach ($fees as $f): ?>
                        <tr>
                            <td style="font-weight:600;"><?= e($f['title']) ?></td>
                            <td><?= e($f['category_name']) ?></td>
                            <td><?= e(format_date($f['due_date'], $schoolId)) ?></td>
                            <td class="tabular-nums"><?= e(format_money($f['base_amount'], $schoolId)) ?></td>
                            <td class="tabular-nums"><?= e(format_money((float)$f['discount_amount'] + (float)$f['scholarship_amount'], $schoolId)) ?></td>
                            <td class="tabular-nums"><?= e(format_money($f['late_fee_amount'], $schoolId)) ?></td>
                            <td class="tabular-nums" style="color:var(--success);"><?= e(format_money($f['paid_amount'], $schoolId)) ?></td>
                            <td class="tabular-nums" style="font-weight:700;"><?= e(format_money($f['balance'], $schoolId)) ?></td>
                            <td><span class="badge badge-<?= $f['status'] === 'paid' ? 'success' : ($f['status'] === 'overdue' ? 'danger' : 'warning') ?>"><?= e($f['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Payment History &amp; Receipts</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Receipt #</th><th>Method</th><th>Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px;">No payments yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?= e(format_date($p['payment_date'], $schoolId)) ?></td>
                                <td><a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$p['id'])) ?>"><code><?= e($p['receipt_number'] ?? 'View') ?></code></a></td>
                                <td><?= e(strtoupper(str_replace('_', ' ', $p['payment_method']))) ?></td>
                                <td class="tabular-nums" style="font-weight:700;color:var(--success);"><?= e(format_money($p['amount'], $schoolId)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Examination Results</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Exam</th><th>Subject</th><th>Score</th><th>Grade</th></tr></thead>
                <tbody>
                    <?php if (empty($marks)): ?>
                        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px;">No exam marks entered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($marks as $m): ?>
                            <tr>
                                <td><a href="<?= e(app_url('/admin/report_card.php?exam_id=' . (int)$m['exam_id'] . '&student_id=' . $id)) ?>"><?= e($m['exam_name']) ?></a></td>
                                <td><?= e($m['subject_name']) ?></td>
                                <td class="tabular-nums"><?= (int)$m['is_absent'] ? 'Absent' : e($m['marks_obtained'] . ' / ' . $m['max_marks']) ?></td>
                                <td><span class="badge badge-primary"><?= e($m['grade'] ?: '—') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
