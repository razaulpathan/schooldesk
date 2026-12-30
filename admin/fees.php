<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'invoices');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_category') {
            $name = trim((string)($_POST['name'] ?? ''));
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $desc = trim((string)($_POST['description'] ?? ''));
            $rec = !empty($_POST['is_recurring']) ? 1 : 0;
            if ($name === '' || $code === '') {
                throw new RuntimeException('Category name and code are required.');
            }
            $pdo->prepare("INSERT INTO fee_categories (school_id, name, code, description, is_recurring) VALUES (?, ?, ?, ?, ?)")
                ->execute([$schoolId, $name, $code, $desc, $rec]);
            redirect('/admin/fees.php?tab=structures', 'success', 'Fee category created.');
        } elseif ($action === 'save_structure') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $catId = (int)($_POST['fee_category_id'] ?? 0);
            $amount = (float)($_POST['amount'] ?? 0);
            $freq = (string)($_POST['frequency'] ?? 'monthly');
            $dueDay = max(1, min(28, (int)($_POST['due_day'] ?? 10)));
            $sessionId = current_academic_session_id($schoolId);
            if ($classId <= 0 || $catId <= 0 || $amount <= 0) {
                throw new RuntimeException('Class, fee category, and positive amount are required.');
            }
            $pdo->prepare(
                "INSERT INTO fee_structures (school_id, academic_session_id, class_id, fee_category_id, amount, frequency, due_day)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), frequency = VALUES(frequency), due_day = VALUES(due_day)"
            )->execute([$schoolId, $sessionId, $classId, $catId, $amount, $freq, $dueDay]);
            redirect('/admin/fees.php?tab=structures', 'success', 'Class fee structure saved.');
        } elseif ($action === 'assign_student_fee') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $catId = (int)($_POST['fee_category_id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $dueDate = trim((string)($_POST['due_date'] ?? date('Y-m-d')));
            $base = max(0.0, (float)($_POST['base_amount'] ?? 0));
            $discount = max(0.0, (float)($_POST['discount_amount'] ?? 0));
            $scholarship = max(0.0, (float)($_POST['scholarship_amount'] ?? 0));
            $lateFee = max(0.0, (float)($_POST['late_fee_amount'] ?? 0));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $sessionId = current_academic_session_id($schoolId);

            if ($studentId <= 0 || $catId <= 0 || $title === '' || $base <= 0) {
                throw new RuntimeException('Student, category, title, and positive base amount are required.');
            }
            $chkS = $pdo->prepare("SELECT 1 FROM students WHERE id = ? AND school_id = ?");
            $chkS->execute([$studentId, $schoolId]);
            if (!$chkS->fetchColumn()) {
                throw new RuntimeException('Invalid student selected.');
            }
            $status = compute_fee_status($base, $discount, $scholarship, $lateFee, 0.0, $dueDate);
            $pdo->prepare(
                "INSERT INTO student_fees (school_id, academic_session_id, student_id, fee_category_id, title, billing_month, due_date, base_amount, discount_amount, scholarship_amount, late_fee_amount, paid_amount, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)"
            )->execute([$schoolId, $sessionId, $studentId, $catId, $title, substr($dueDate, 0, 7), $dueDate, $base, $discount, $scholarship, $lateFee, $status, $notes]);
            redirect('/admin/fees.php?tab=invoices', 'success', 'Fee assigned to student.');
        } elseif ($action === 'generate_monthly_fees') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $billingMonth = trim((string)($_POST['billing_month'] ?? date('Y-m')));
            $dueDate = trim((string)($_POST['due_date'] ?? ($billingMonth . '-10')));
            $sessionId = current_academic_session_id($schoolId);

            $pdo->beginTransaction();
            $stSql = "SELECT id, class_id FROM students WHERE school_id = ? AND status = 'active'";
            $stParams = [$schoolId];
            if ($classId > 0) {
                $stSql .= " AND class_id = ?";
                $stParams[] = $classId;
            }
            $stuStmt = $pdo->prepare($stSql);
            $stuStmt->execute($stParams);
            $students = $stuStmt->fetchAll();

            $fsStmt = $pdo->prepare(
                "SELECT fs.*, fc.name AS cat_name FROM fee_structures fs
                 INNER JOIN fee_categories fc ON fc.id = fs.fee_category_id
                 WHERE fs.school_id = ? AND fs.class_id = ? AND fs.frequency = 'monthly'"
            );
            $chkDup = $pdo->prepare(
                "SELECT 1 FROM student_fees WHERE school_id = ? AND student_id = ? AND fee_category_id = ? AND billing_month = ? LIMIT 1"
            );
            $insFee = $pdo->prepare(
                "INSERT INTO student_fees (school_id, academic_session_id, student_id, fee_category_id, fee_structure_id, title, billing_month, due_date, base_amount, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $created = 0;
            foreach ($students as $stu) {
                if (empty($stu['class_id'])) {
                    continue;
                }
                $fsStmt->execute([$schoolId, (int)$stu['class_id']]);
                foreach ($fsStmt->fetchAll() as $fs) {
                    $chkDup->execute([$schoolId, (int)$stu['id'], (int)$fs['fee_category_id'], $billingMonth]);
                    if ($chkDup->fetchColumn()) {
                        continue;
                    }
                    $title = $fs['cat_name'] . ' (' . date('M Y', strtotime($billingMonth . '-01')) . ')';
                    $status = compute_fee_status((float)$fs['amount'], 0, 0, 0, 0, $dueDate);
                    $insFee->execute([
                        $schoolId, $sessionId, (int)$stu['id'], (int)$fs['fee_category_id'], (int)$fs['id'],
                        $title, $billingMonth, $dueDate, (float)$fs['amount'], $status,
                    ]);
                    $created++;
                }
            }
            $pdo->commit();
            redirect('/admin/fees.php?tab=invoices', 'success', "Generated {$created} monthly fee invoice(s) for {$billingMonth}.");
        } elseif ($action === 'adjust_fee') {
            $sfId = (int)($_POST['student_fee_id'] ?? 0);
            $discount = max(0.0, (float)($_POST['discount_amount'] ?? 0));
            $scholarship = max(0.0, (float)($_POST['scholarship_amount'] ?? 0));
            $lateFee = max(0.0, (float)($_POST['late_fee_amount'] ?? 0));

            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM student_fees WHERE id = ? AND school_id = ? FOR UPDATE");
            $st->execute([$sfId, $schoolId]);
            $row = $st->fetch();
            if (!$row) {
                throw new RuntimeException('Fee invoice not found.');
            }
            $newStatus = compute_fee_status((float)$row['base_amount'], $discount, $scholarship, $lateFee, (float)$row['paid_amount'], $row['due_date']);
            $pdo->prepare("UPDATE student_fees SET discount_amount = ?, scholarship_amount = ?, late_fee_amount = ?, status = ? WHERE id = ? AND school_id = ?")
                ->execute([$discount, $scholarship, $lateFee, $newStatus, $sfId, $schoolId]);
            $pdo->commit();
            redirect('/admin/fees.php?tab=invoices', 'success', 'Discounts/late charges updated.');
        } elseif ($action === 'collect_payment') {
            $sfId = (int)($_POST['student_fee_id'] ?? 0);
            $amount = round((float)($_POST['amount'] ?? 0), 2);
            $method = (string)($_POST['payment_method'] ?? 'cash');
            $payDate = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $txRef = trim((string)($_POST['transaction_ref'] ?? '')) ?: null;
            $notes = trim((string)($_POST['notes'] ?? '')) ?: null;
            $idempotencyRef = trim((string)($_POST['payment_reference'] ?? ''));

            if (!in_array($method, ['cash', 'upi', 'bank_transfer', 'cheque'], true)) {
                throw new RuntimeException('Invalid payment method.');
            }
            if ($amount <= 0) {
                throw new RuntimeException('Payment amount must be greater than zero.');
            }

            $pdo->beginTransaction();
            $st = $pdo->prepare(
                "SELECT sf.*, s.first_name, s.last_name FROM student_fees sf
                 INNER JOIN students s ON s.id = sf.student_id
                 WHERE sf.id = ? AND sf.school_id = ? FOR UPDATE"
            );
            $st->execute([$sfId, $schoolId]);
            $sf = $st->fetch();
            if (!$sf) {
                throw new RuntimeException('Fee record not found.');
            }

            $totalFee = (float)$sf['base_amount'] + (float)$sf['late_fee_amount'];
            $totalDiscount = (float)$sf['discount_amount'] + (float)$sf['scholarship_amount'];
            $alreadyPaid = (float)$sf['paid_amount'];
            $remaining = max(0.0, round($totalFee - $totalDiscount - $alreadyPaid, 2));

            if ($remaining <= 0) {
                throw new RuntimeException('This fee invoice is already settled in full.');
            }
            if ($amount > $remaining + 0.001) {
                throw new RuntimeException('Payment amount (' . format_money($amount, $schoolId) . ') exceeds remaining balance (' . format_money($remaining, $schoolId) . ').');
            }

            if ($idempotencyRef === '') {
                $idempotencyRef = generate_payment_reference($pdo, $schoolId);
            } else {
                $dup = $pdo->prepare("SELECT 1 FROM payments WHERE school_id = ? AND payment_reference = ? LIMIT 1");
                $dup->execute([$schoolId, $idempotencyRef]);
                if ($dup->fetchColumn()) {
                    throw new RuntimeException('Duplicate payment reference detected. This payment was already recorded.');
                }
            }

            $newPaid = round($alreadyPaid + $amount, 2);
            $newBalance = max(0.0, round($totalFee - $totalDiscount - $newPaid, 2));
            $newStatus = compute_fee_status((float)$sf['base_amount'], (float)$sf['discount_amount'], (float)$sf['scholarship_amount'], (float)$sf['late_fee_amount'], $newPaid, $sf['due_date']);

            $pdo->prepare("UPDATE student_fees SET paid_amount = ?, status = ? WHERE id = ? AND school_id = ?")
                ->execute([$newPaid, $newStatus, $sfId, $schoolId]);

            $pdo->prepare(
                "INSERT INTO payments (school_id, student_id, student_fee_id, payment_reference, amount, payment_method, payment_date, transaction_ref, notes, collected_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, (int)$sf['student_id'], $sfId, $idempotencyRef, $amount, $method, $payDate, $txRef, $notes, (int)$user['id']]);
            $paymentId = (int)$pdo->lastInsertId();

            $receiptNo = generate_receipt_number($pdo, $schoolId);
            $pdo->prepare(
                "INSERT INTO payment_receipts (school_id, payment_id, receipt_number, student_id, total_fee_snapshot, discount_snapshot, paid_snapshot, balance_snapshot, issued_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, $paymentId, $receiptNo, (int)$sf['student_id'], $totalFee, $totalDiscount, $amount, $newBalance, (int)$user['id']]);

            // Notify parent(s)
            $pUsers = $pdo->prepare(
                "SELECT DISTINCT p.user_id FROM parent_students ps
                 INNER JOIN parents p ON p.id = ps.parent_id
                 WHERE ps.student_id = ? AND ps.school_id = ? AND p.user_id IS NOT NULL"
            );
            $pUsers->execute([(int)$sf['student_id'], $schoolId]);
            foreach ($pUsers->fetchAll(PDO::FETCH_COLUMN) as $pUid) {
                create_notification(
                    $pdo,
                    $schoolId,
                    (int)$pUid,
                    'payment',
                    'Fee Payment Confirmed',
                    "Payment of " . format_money($amount, $schoolId) . " received for {$sf['first_name']}. Receipt: {$receiptNo}.",
                    '/admin/fee_receipt.php?payment_id=' . $paymentId
                );
            }

            $pdo->commit();
            redirect('/admin/fee_receipt.php?payment_id=' . $paymentId, 'success', "Payment recorded! Receipt {$receiptNo} generated.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/fees.php?tab=' . urlencode($tab), 'danger', $e->getMessage());
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$studentFilter = (int)($_GET['student_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ['sf.school_id = ?'];
$params = [$schoolId];
if ($search !== '') {
    $where[] = '(s.first_name LIKE ? OR s.last_name LIKE ? OR s.admission_no LIKE ? OR sf.title LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($statusFilter !== '') {
    $where[] = 'sf.status = ?';
    $params[] = $statusFilter;
}
if ($studentFilter > 0) {
    $where[] = 'sf.student_id = ?';
    $params[] = $studentFilter;
}
$whereSql = implode(' AND ', $where);

$invoicePager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM student_fees sf INNER JOIN students s ON s.id = sf.student_id WHERE {$whereSql}",
    "SELECT sf.*, s.first_name, s.last_name, s.admission_no, c.name AS class_name, fc.name AS category_name,
            GREATEST(0, (sf.base_amount + sf.late_fee_amount) - (sf.discount_amount + sf.scholarship_amount) - sf.paid_amount) AS balance
     FROM student_fees sf
     INNER JOIN students s ON s.id = sf.student_id
     LEFT JOIN classes c ON c.id = s.class_id
     INNER JOIN fee_categories fc ON fc.id = sf.fee_category_id
     WHERE {$whereSql}
     ORDER BY FIELD(sf.status, 'overdue','pending','partial','paid','waived'), sf.due_date DESC",
    $params,
    $page,
    12
);

$paymentPager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM payments p WHERE p.school_id = ?",
    "SELECT p.*, pr.receipt_number, s.first_name, s.last_name, s.admission_no, sf.title AS fee_title, u.full_name AS collector_name
     FROM payments p
     INNER JOIN students s ON s.id = p.student_id
     INNER JOIN student_fees sf ON sf.id = p.student_fee_id
     LEFT JOIN payment_receipts pr ON pr.payment_id = p.id
     LEFT JOIN users u ON u.id = p.collected_by
     WHERE p.school_id = ?
     ORDER BY p.payment_date DESC, p.id DESC",
    [$schoolId],
    $page,
    15
);

$categoriesStmt = $pdo->prepare("SELECT * FROM fee_categories WHERE school_id = ? ORDER BY name");
$categoriesStmt->execute([$schoolId]);
$categories = $categoriesStmt->fetchAll();

$structuresStmt = $pdo->prepare(
    "SELECT fs.*, c.name AS class_name, fc.name AS category_name
     FROM fee_structures fs
     INNER JOIN classes c ON c.id = fs.class_id
     INNER JOIN fee_categories fc ON fc.id = fs.fee_category_id
     WHERE fs.school_id = ? ORDER BY c.numeric_level, fc.name"
);
$structuresStmt->execute([$schoolId]);
$structures = $structuresStmt->fetchAll();

$classesStmt = $pdo->prepare("SELECT id, name FROM classes WHERE school_id = ? ORDER BY numeric_level");
$classesStmt->execute([$schoolId]);
$classes = $classesStmt->fetchAll();

$studentsStmt = $pdo->prepare("SELECT id, admission_no, first_name, last_name FROM students WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$studentsStmt->execute([$schoolId]);
$students = $studentsStmt->fetchAll();

$summaryStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(base_amount + late_fee_amount - discount_amount - scholarship_amount), 0) AS total_billed,
            COALESCE(SUM(paid_amount), 0) AS total_paid,
            COALESCE(SUM(GREATEST(0, (base_amount + late_fee_amount) - (discount_amount + scholarship_amount) - paid_amount)), 0) AS total_pending,
            COALESCE(SUM(CASE WHEN status = 'overdue' THEN GREATEST(0, (base_amount + late_fee_amount) - (discount_amount + scholarship_amount) - paid_amount) ELSE 0 END), 0) AS total_overdue
     FROM student_fees WHERE school_id = ? AND status != 'waived'"
);
$summaryStmt->execute([$schoolId]);
$summary = $summaryStmt->fetch();

$pageTitle = 'Fees & Billing Management';
$activeMenu = 'fees';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Fees, Billing &amp; Receipts</h1>
        <p class="page-subtitle">Fee categories, class structures, monthly generation, immutable payment ledger, and PDF receipts.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-outline" data-modal-open="generateFeeModal"><i data-lucide="calendar-plus"></i> Generate Monthly Fees</button>
        <button type="button" class="btn btn-primary" data-modal-open="assignFeeModal"><i data-lucide="plus"></i> Assign Fee</button>
    </div>
</div>

<div class="grid-4">
    <div class="kpi-card"><div><div class="kpi-label">Net Billed</div><div class="kpi-value"><?= e(format_money($summary['total_billed'], $schoolId)) ?></div></div><div class="kpi-icon primary"><i data-lucide="file-text"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Collected</div><div class="kpi-value" style="color:var(--success);"><?= e(format_money($summary['total_paid'], $schoolId)) ?></div></div><div class="kpi-icon success"><i data-lucide="check-circle"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Remaining Balance</div><div class="kpi-value" style="color:var(--warning);"><?= e(format_money($summary['total_pending'], $schoolId)) ?></div></div><div class="kpi-icon warning"><i data-lucide="clock"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Overdue Amount</div><div class="kpi-value" style="color:var(--danger);"><?= e(format_money($summary['total_overdue'], $schoolId)) ?></div></div><div class="kpi-icon danger"><i data-lucide="alert-triangle"></i></div></div>
</div>

<div class="tabs">
    <a href="?tab=invoices" class="tab-link <?= $tab === 'invoices' ? 'active' : '' ?>">Student Fee Invoices</a>
    <a href="?tab=payments" class="tab-link <?= $tab === 'payments' ? 'active' : '' ?>">Payment History (Immutable)</a>
    <a href="?tab=structures" class="tab-link <?= $tab === 'structures' ? 'active' : '' ?>">Categories &amp; Class Structures</a>
</div>

<?php if ($tab === 'invoices'): ?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="invoices">
        <div class="filter-field">
            <label class="form-label">Search Student or Fee</label>
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, admission #, fee title...">
        </div>
        <div class="filter-field" style="max-width:190px;">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">All</option>
                <?php foreach (['overdue','pending','partial','paid'] as $st): ?>
                    <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary">Filter</button>
        <a href="<?= e(app_url('/admin/fees.php')) ?>" class="btn btn-outline">Reset</a>
    </form>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Student</th><th>Fee Description</th><th>Due Date</th><th>Total Fees</th><th>Discount</th><th>Paid</th><th>Balance</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($invoicePager['rows'])): ?>
                        <tr><td colspan="9" style="text-align:center;padding:28px;color:var(--text-muted);">No fee invoices match your filter.</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoicePager['rows'] as $row):
                            $totFee = (float)$row['base_amount'] + (float)$row['late_fee_amount'];
                            $disc = (float)$row['discount_amount'] + (float)$row['scholarship_amount'];
                            $bal = (float)$row['balance'];
                        ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700;"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></div>
                                    <div style="font-size:12px;color:var(--text-muted);"><code><?= e($row['admission_no']) ?></code> &bull; <?= e($row['class_name'] ?: '—') ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:600;"><?= e($row['title']) ?></div>
                                    <div style="font-size:12px;color:var(--text-muted);"><?= e($row['category_name']) ?></div>
                                </td>
                                <td><?= e(format_date($row['due_date'], $schoolId)) ?></td>
                                <td class="tabular-nums"><?= e(format_money($totFee, $schoolId)) ?></td>
                                <td class="tabular-nums"><?= e(format_money($disc, $schoolId)) ?></td>
                                <td class="tabular-nums" style="color:var(--success);"><?= e(format_money($row['paid_amount'], $schoolId)) ?></td>
                                <td class="tabular-nums" style="font-weight:700;"><?= e(format_money($bal, $schoolId)) ?></td>
                                <td>
                                    <?php $bc = match ($row['status']) { 'paid' => 'badge-success', 'overdue' => 'badge-danger', 'partial' => 'badge-info', default => 'badge-warning' }; ?>
                                    <span class="badge <?= $bc ?>"><?= e($row['status']) ?></span>
                                </td>
                                <td>
                                    <div class="table-actions">
                                        <?php if ($bal > 0): ?>
                                            <button type="button" class="btn btn-primary btn-sm"
                                                    onclick='openPayModal(<?= (int)$row['id'] ?>, <?= json_encode($row['first_name'] . ' ' . $row['last_name']) ?>, <?= json_encode($row['title']) ?>, <?= $bal ?>)'>
                                                Collect
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-outline btn-sm"
                                                onclick='openAdjustModal(<?= (int)$row['id'] ?>, <?= (float)$row['discount_amount'] ?>, <?= (float)$row['scholarship_amount'] ?>, <?= (float)$row['late_fee_amount'] ?>)'>
                                            Adjust
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($invoicePager) ?>
    </div>

<?php elseif ($tab === 'payments'): ?>
    <div class="card">
        <div class="card-header"><span class="card-title">Immutable Payment Ledger</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Receipt #</th><th>Payment Ref</th><th>Student</th><th>Fee</th><th>Method</th><th>Amount</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($paymentPager['rows'] as $pr): ?>
                        <tr>
                            <td><?= e(format_date($pr['payment_date'], $schoolId)) ?></td>
                            <td><code><?= e($pr['receipt_number'] ?? '—') ?></code></td>
                            <td><code style="font-size:11.5px;"><?= e($pr['payment_reference']) ?></code></td>
                            <td><?= e($pr['first_name'] . ' ' . $pr['last_name']) ?> (<?= e($pr['admission_no']) ?>)</td>
                            <td><?= e($pr['fee_title']) ?></td>
                            <td><span class="badge badge-muted"><?= e(strtoupper(str_replace('_', ' ', $pr['payment_method']))) ?></span></td>
                            <td class="tabular-nums" style="font-weight:700;color:var(--success);"><?= e(format_money($pr['amount'], $schoolId)) ?></td>
                            <td>
                                <a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$pr['id'])) ?>" class="btn btn-outline btn-sm">Receipt</a>
                                <a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$pr['id'] . '&download=pdf')) ?>" class="btn btn-outline btn-sm">PDF</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($paymentPager) ?>
    </div>

<?php elseif ($tab === 'structures'): ?>
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><span class="card-title">Create Fee Category</span></div>
            <form method="post" class="card-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_category">
                <div class="form-group">
                    <label class="form-label">Category Name *</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Lab Fee" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Code *</label>
                    <input type="text" name="code" class="form-control" placeholder="LAB" required>
                </div>
                <div class="form-group full">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" class="form-control">
                </div>
                <div class="form-group full">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="is_recurring" value="1" checked>
                        <span>Recurring monthly category</span>
                    </label>
                </div>
                <div class="form-group full"><button type="submit" class="btn btn-primary">Save Category</button></div>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><span class="card-title">Class-Wise Fee Structure</span></div>
            <form method="post" class="card-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_structure">
                <div class="form-group">
                    <label class="form-label">Class *</label>
                    <select name="class_id" class="form-select" required>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Fee Category *</label>
                    <select name="fee_category_id" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Amount *</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Frequency</label>
                    <select name="frequency" class="form-select">
                        <option value="monthly">Monthly</option>
                        <option value="one_time">One-Time</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="annual">Annual</option>
                    </select>
                </div>
                <div class="form-group full"><button type="submit" class="btn btn-primary">Save Structure</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Configured Fee Structures</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Class</th><th>Fee Category</th><th>Amount</th><th>Frequency</th><th>Due Day</th></tr></thead>
                <tbody>
                    <?php foreach ($structures as $fs): ?>
                        <tr>
                            <td style="font-weight:700;"><?= e($fs['class_name']) ?></td>
                            <td><?= e($fs['category_name']) ?></td>
                            <td class="tabular-nums" style="font-weight:600;"><?= e(format_money($fs['amount'], $schoolId)) ?></td>
                            <td><span class="badge badge-primary"><?= e($fs['frequency']) ?></span></td>
                            <td>Day <?= (int)$fs['due_day'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Collect Payment Modal -->
<div class="modal-backdrop" id="payModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Record Fee Payment</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="payModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="collect_payment">
                <input type="hidden" name="student_fee_id" id="pay_sf_id">
                <input type="hidden" name="payment_reference" id="pay_idemp_ref">
                <div class="form-group full">
                    <div id="pay_summary" style="padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:9px;font-size:13px;"></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Amount *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" id="pay_amount" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Method *</label>
                    <select name="payment_method" class="form-select">
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Date *</label>
                    <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Transaction / Cheque / UPI Ref</label>
                    <input type="text" name="transaction_ref" class="form-control" placeholder="e.g. UPI-884120">
                </div>
                <div class="form-group full">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional receipt note">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="payModal">Cancel</button>
                <button type="submit" class="btn btn-success" data-loading-text="Processing...">Confirm Payment &amp; Issue Receipt</button>
            </div>
        </form>
    </div>
</div>

<!-- Adjust Discount/Late Fee Modal -->
<div class="modal-backdrop" id="adjustModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Adjust Discount, Scholarship &amp; Late Charges</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="adjustModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="adjust_fee">
                <input type="hidden" name="student_fee_id" id="adj_sf_id">
                <div class="form-group">
                    <label class="form-label">Discount Amount</label>
                    <input type="number" step="0.01" min="0" name="discount_amount" id="adj_discount" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Scholarship Amount</label>
                    <input type="number" step="0.01" min="0" name="scholarship_amount" id="adj_scholarship" class="form-control">
                </div>
                <div class="form-group full">
                    <label class="form-label">Late Payment Charge</label>
                    <input type="number" step="0.01" min="0" name="late_fee_amount" id="adj_late" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="adjustModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Adjustments</button>
            </div>
        </form>
    </div>
</div>

<!-- Assign Individual Fee Modal -->
<div class="modal-backdrop" id="assignFeeModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Assign Fee to Student</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="assignFeeModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_student_fee">
                <div class="form-group full">
                    <label class="form-label">Student *</label>
                    <select name="student_id" class="form-select" required>
                        <?php foreach ($students as $st): ?>
                            <option value="<?= (int)$st['id'] ?>"><?= e($st['first_name'] . ' ' . $st['last_name'] . ' (' . $st['admission_no'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Fee Category *</label>
                    <select name="fee_category_id" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Due Date *</label>
                    <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+10 days')) ?>" required>
                </div>
                <div class="form-group full">
                    <label class="form-label">Invoice Title *</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Tuition Fee - January" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Base Amount *</label>
                    <input type="number" step="0.01" min="0.01" name="base_amount" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Discount</label>
                    <input type="number" step="0.01" min="0" name="discount_amount" class="form-control" value="0.00">
                </div>
                <div class="form-group">
                    <label class="form-label">Scholarship</label>
                    <input type="number" step="0.01" min="0" name="scholarship_amount" class="form-control" value="0.00">
                </div>
                <div class="form-group">
                    <label class="form-label">Late Fee</label>
                    <input type="number" step="0.01" min="0" name="late_fee_amount" class="form-control" value="0.00">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="assignFeeModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Assign Fee</button>
            </div>
        </form>
    </div>
</div>

<!-- Generate Monthly Fees Modal -->
<div class="modal-backdrop" id="generateFeeModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title">Generate Monthly Fees from Structures</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="generateFeeModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_monthly_fees">
                <div class="form-group full">
                    <label class="form-label">Target Class</label>
                    <select name="class_id" class="form-select">
                        <option value="0">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Billing Month *</label>
                    <input type="month" name="billing_month" class="form-control" value="<?= date('Y-m') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Due Date *</label>
                    <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-10') ?>" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="generateFeeModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Generate Invoices</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPayModal(sfId, studentName, title, balance) {
    document.getElementById('pay_sf_id').value = sfId;
    document.getElementById('pay_amount').value = balance.toFixed(2);
    document.getElementById('pay_amount').max = balance.toFixed(2);
    document.getElementById('pay_idemp_ref').value = 'PAY-' + Date.now() + '-' + Math.floor(Math.random() * 9000 + 1000);
    document.getElementById('pay_summary').innerHTML = '<strong>Student:</strong> ' + studentName + '<br><strong>Fee:</strong> ' + title + '<br><strong>Remaining Balance:</strong> ' + balance.toFixed(2);
    openModal('payModal');
}
function openAdjustModal(sfId, disc, schol, late) {
    document.getElementById('adj_sf_id').value = sfId;
    document.getElementById('adj_discount').value = disc.toFixed(2);
    document.getElementById('adj_scholarship').value = schol.toFixed(2);
    document.getElementById('adj_late').value = late.toFixed(2);
    openModal('adjustModal');
}
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
