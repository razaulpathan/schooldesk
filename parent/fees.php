<?php
declare(strict_types=1);

require_once __DIR__ . '/_context.php';

$invoices = [];
$payments = [];
if ($activeChild) {
    $cid = (int)$activeChild['id'];
    $fSt = $pdo->prepare(
        "SELECT sf.*, fc.name AS category_name,
                GREATEST(0, (sf.base_amount + sf.late_fee_amount) - (sf.discount_amount + sf.scholarship_amount) - sf.paid_amount) AS balance
         FROM student_fees sf INNER JOIN fee_categories fc ON fc.id = sf.fee_category_id
         WHERE sf.student_id = ? AND sf.school_id = ? ORDER BY sf.due_date DESC"
    );
    $fSt->execute([$cid, $schoolId]);
    $invoices = $fSt->fetchAll();

    $pSt = $pdo->prepare(
        "SELECT p.*, pr.receipt_number, sf.title AS fee_title
         FROM payments p INNER JOIN student_fees sf ON sf.id = p.student_fee_id
         LEFT JOIN payment_receipts pr ON pr.payment_id = p.id
         WHERE p.student_id = ? AND p.school_id = ? ORDER BY p.payment_date DESC"
    );
    $pSt->execute([$cid, $schoolId]);
    $payments = $pSt->fetchAll();
}

$pageTitle = 'Fees & Receipts';
$activeMenu = 'fees';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row"><div><h1 class="page-title">Fees &amp; Official Receipts</h1><p class="page-subtitle">Check pending fee balances, payment history, and download PDF receipts.</p></div></div>
<?php render_child_switcher($children, $activeChild); ?>

<?php if ($activeChild): ?>
<div class="card">
    <div class="card-header"><span class="card-title">Fee Invoices</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Fee</th><th>Due Date</th><th>Total</th><th>Discount</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($invoices as $inv): ?>
                    <tr>
                        <td><strong><?= e($inv['title']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($inv['category_name']) ?></div></td>
                        <td><?= e(format_date($inv['due_date'], $schoolId)) ?></td>
                        <td class="tabular-nums"><?= e(format_money((float)$inv['base_amount'] + (float)$inv['late_fee_amount'], $schoolId)) ?></td>
                        <td class="tabular-nums"><?= e(format_money((float)$inv['discount_amount'] + (float)$inv['scholarship_amount'], $schoolId)) ?></td>
                        <td class="tabular-nums" style="color:var(--success);"><?= e(format_money($inv['paid_amount'], $schoolId)) ?></td>
                        <td class="tabular-nums" style="font-weight:700;"><?= e(format_money($inv['balance'], $schoolId)) ?></td>
                        <td><span class="badge badge-<?= $inv['status'] === 'paid' ? 'success' : ($inv['status'] === 'overdue' ? 'danger' : 'warning') ?>"><?= e($inv['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Payment History &amp; Receipts</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Date</th><th>Receipt #</th><th>Fee</th><th>Method</th><th>Amount</th><th>Download</th></tr></thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?= e(format_date($p['payment_date'], $schoolId)) ?></td>
                        <td><code><?= e($p['receipt_number'] ?? '—') ?></code></td>
                        <td><?= e($p['fee_title']) ?></td>
                        <td><?= e(strtoupper(str_replace('_', ' ', $p['payment_method']))) ?></td>
                        <td class="tabular-nums" style="font-weight:700;color:var(--success);"><?= e(format_money($p['amount'], $schoolId)) ?></td>
                        <td>
                            <a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$p['id'])) ?>" class="btn btn-outline btn-sm">View</a>
                            <a href="<?= e(app_url('/admin/fee_receipt.php?payment_id=' . (int)$p['id'] . '&download=pdf')) ?>" class="btn btn-primary btn-sm">PDF Receipt</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
