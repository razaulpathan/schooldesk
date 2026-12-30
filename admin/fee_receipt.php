<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role(['school_admin', 'parent']);
$schoolId = current_school_id();
$pdo = db();
$paymentId = (int)($_GET['payment_id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT p.*, pr.receipt_number, pr.total_fee_snapshot, pr.discount_snapshot, pr.paid_snapshot, pr.balance_snapshot, pr.issued_at,
            s.id AS student_id, s.admission_no, s.first_name, s.last_name,
            c.name AS class_name, sec.name AS section_name,
            sf.title AS fee_title, sf.base_amount, sf.late_fee_amount, sf.discount_amount, sf.scholarship_amount,
            sch.name AS school_name, sch.address AS school_address, sch.phone AS school_phone, sch.email AS school_email, sch.logo_path AS school_logo
     FROM payments p
     INNER JOIN payment_receipts pr ON pr.payment_id = p.id
     INNER JOIN students s ON s.id = p.student_id
     INNER JOIN student_fees sf ON sf.id = p.student_fee_id
     INNER JOIN schools sch ON sch.id = p.school_id
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     WHERE p.id = ? AND p.school_id = ? LIMIT 1"
);
$stmt->execute([$paymentId, $schoolId]);
$rcpt = $stmt->fetch();
if (!$rcpt) {
    render_forbidden_page('Fee receipt not found.');
}

// Parent isolation check
if ($user['role_slug'] === 'parent') {
    $parent = current_parent_record();
    $chk = $pdo->prepare("SELECT 1 FROM parent_students WHERE parent_id = ? AND student_id = ? AND school_id = ?");
    $chk->execute([(int)($parent['id'] ?? 0), (int)$rcpt['student_id'], $schoolId]);
    if (!$chk->fetchColumn()) {
        render_forbidden_page('You may only view receipts for your linked children.');
    }
}

$settings = school_settings($schoolId);

if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $pdf = new SimplePdf('P', 'Fee Receipt ' . $rcpt['receipt_number']);
    $pdf->drawHeader(
        $rcpt['school_name'],
        (string)($rcpt['school_address'] ?? '') . ' | ' . (string)($rcpt['school_phone'] ?? ''),
        'OFFICIAL FEE PAYMENT RECEIPT',
        'Receipt #: ' . $rcpt['receipt_number']
    );
    $pdf->addSectionTitle('Student & Receipt Information');
    $pdf->addKeyValues([
        'Receipt Number'  => $rcpt['receipt_number'],
        'Payment Date'    => format_date($rcpt['payment_date'], $schoolId),
        'Student Name'    => $rcpt['first_name'] . ' ' . $rcpt['last_name'],
        'Admission No'    => $rcpt['admission_no'],
        'Class / Section' => ($rcpt['class_name'] ?? '—') . ($rcpt['section_name'] ? ' - ' . $rcpt['section_name'] : ''),
        'Payment Method'  => strtoupper(str_replace('_', ' ', $rcpt['payment_method'])),
        'Payment Ref'     => $rcpt['payment_reference'],
        'Transaction Ref' => $rcpt['transaction_ref'] ?: 'N/A',
    ], 2);

    $pdf->addSectionTitle('Fee Breakdown');
    $pdf->addTable(
        ['Description', 'Amount'],
        [
            [$rcpt['fee_title'] . ' (Base + Late Charges)', format_money($rcpt['total_fee_snapshot'], $schoolId)],
            ['Discounts & Scholarships', '-' . format_money($rcpt['discount_snapshot'], $schoolId)],
            ['Amount Paid This Receipt', format_money($rcpt['paid_snapshot'], $schoolId)],
            ['Remaining Balance After Payment', format_money($rcpt['balance_snapshot'], $schoolId)],
        ],
        [3.6, 1.4],
        ['L', 'R']
    );

    $pdf->addSignatureBox(
        (string)($settings['receipt_footer'] ?? 'Computer generated receipt.'),
        (string)($settings['authorized_signatory'] ?? 'Authorized Signatory')
    );
    $pdf->output('Receipt_' . $rcpt['receipt_number'] . '.pdf');
}

$pageTitle = 'Fee Receipt — ' . $rcpt['receipt_number'];
$activeMenu = 'fees';
require dirname(__DIR__) . '/includes/header.php';
$logo = !empty($rcpt['school_logo']) ? app_url('/' . $rcpt['school_logo']) : app_url('/assets/images/default-logo.svg');
$backUrl = $user['role_slug'] === 'parent' ? '/parent/fees.php' : '/admin/fees.php?tab=payments';
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Official Fee Receipt</h1>
        <p class="page-subtitle">Receipt #<code><?= e($rcpt['receipt_number']) ?></code></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url($backUrl)) ?>" class="btn btn-outline">&larr; Back</a>
        <a href="?payment_id=<?= $paymentId ?>&download=pdf" class="btn btn-outline"><i data-lucide="download"></i> Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Receipt</button>
    </div>
</div>

<div class="document-sheet">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding-bottom:20px;border-bottom:2px solid var(--border);">
        <div style="display:flex;align-items:center;gap:14px;">
            <img src="<?= e($logo) ?>" alt="School Logo" style="width:54px;height:54px;border-radius:12px;object-fit:cover;">
            <div>
                <h2 style="font-size:20px;"><?= e($rcpt['school_name']) ?></h2>
                <div style="font-size:12.5px;color:var(--text-muted);"><?= e($rcpt['school_address']) ?></div>
                <div style="font-size:12.5px;color:var(--text-muted);"><?= e($rcpt['school_phone']) ?> &bull; <?= e($rcpt['school_email']) ?></div>
            </div>
        </div>
        <div style="text-align:right;">
            <span class="badge badge-primary" style="font-size:12px;margin-bottom:6px;">OFFICIAL RECEIPT</span>
            <div style="font-weight:700;font-size:15px;"><code><?= e($rcpt['receipt_number']) ?></code></div>
            <div style="font-size:12px;color:var(--text-muted);">Date: <?= e(format_date($rcpt['payment_date'], $schoolId)) ?></div>
        </div>
    </div>

    <div class="form-grid" style="margin:20px 0;padding:16px;background:#F8FAFC;border-radius:10px;border:1px solid var(--border);">
        <div><strong>Student Name:</strong> <?= e($rcpt['first_name'] . ' ' . $rcpt['last_name']) ?></div>
        <div><strong>Admission Number:</strong> <code><?= e($rcpt['admission_no']) ?></code></div>
        <div><strong>Class &amp; Section:</strong> <?= e(($rcpt['class_name'] ?? '—') . ($rcpt['section_name'] ? ' - ' . $rcpt['section_name'] : '')) ?></div>
        <div><strong>Payment Method:</strong> <?= e(strtoupper(str_replace('_', ' ', $rcpt['payment_method']))) ?> <?= $rcpt['transaction_ref'] ? '(' . e($rcpt['transaction_ref']) . ')' : '' ?></div>
    </div>

    <table class="table" style="margin-bottom:24px;">
        <thead><tr><th>Fee Particulars</th><th style="text-align:right;">Amount</th></tr></thead>
        <tbody>
            <tr>
                <td><?= e($rcpt['fee_title']) ?> (Base + Late Charges)</td>
                <td style="text-align:right;" class="tabular-nums"><?= e(format_money($rcpt['total_fee_snapshot'], $schoolId)) ?></td>
            </tr>
            <tr>
                <td>Discounts &amp; Scholarships Applied</td>
                <td style="text-align:right;color:var(--primary);" class="tabular-nums">-<?= e(format_money($rcpt['discount_snapshot'], $schoolId)) ?></td>
            </tr>
            <tr>
                <td style="font-weight:700;color:var(--success);">Paid Amount (This Receipt)</td>
                <td style="text-align:right;font-weight:700;font-size:16px;color:var(--success);" class="tabular-nums"><?= e(format_money($rcpt['paid_snapshot'], $schoolId)) ?></td>
            </tr>
            <tr>
                <td style="font-weight:700;">Remaining Balance</td>
                <td style="text-align:right;font-weight:700;" class="tabular-nums"><?= e(format_money($rcpt['balance_snapshot'], $schoolId)) ?></td>
            </tr>
        </tbody>
    </table>

    <div style="display:flex;justify-content:space-between;align-items:flex-end;padding-top:28px;border-top:1px dashed var(--border);">
        <div style="font-size:12px;color:var(--text-muted);max-width:60%;"><?= e($settings['receipt_footer'] ?? '') ?></div>
        <div style="text-align:center;min-width:190px;">
            <div style="border-top:1px solid var(--text);padding-top:6px;font-weight:700;font-size:12.5px;">
                <?= e($settings['authorized_signatory'] ?? 'Authorized Signatory') ?>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
