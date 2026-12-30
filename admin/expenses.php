<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_category') {
            $name = trim((string)($_POST['name'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            if ($name === '') {
                throw new RuntimeException('Category name is required.');
            }
            $pdo->prepare("INSERT INTO expense_categories (school_id, name, description) VALUES (?, ?, ?)")->execute([$schoolId, $name, $desc]);
            redirect('/admin/expenses.php', 'success', 'Expense category added.');
        } elseif ($action === 'save_expense') {
            $catId = (int)($_POST['expense_category_id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $amount = max(0.01, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['expense_date'] ?? date('Y-m-d')));
            $method = (string)($_POST['payment_method'] ?? 'bank_transfer');
            $ref = trim((string)($_POST['reference_no'] ?? '')) ?: null;
            $desc = trim((string)($_POST['description'] ?? '')) ?: null;

            if ($catId <= 0 || $title === '' || $amount <= 0) {
                throw new RuntimeException('Category, title, and positive amount are required.');
            }
            $receiptPath = null;
            if (!empty($_FILES['receipt']) && $_FILES['receipt']['error'] !== UPLOAD_ERR_NO_FILE) {
                $up = handle_secure_upload($_FILES['receipt'], 'expenses', DOC_MIME_TYPES);
                if (!$up['ok']) {
                    throw new RuntimeException($up['error']);
                }
                $receiptPath = $up['path'];
            }
            $pdo->prepare(
                "INSERT INTO expenses (school_id, expense_category_id, title, amount, expense_date, payment_method, reference_no, description, receipt_path, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, $catId, $title, $amount, $date, $method, $ref, $desc, $receiptPath, (int)$user['id']]);
            redirect('/admin/expenses.php', 'success', 'Expense recorded.');
        } elseif ($action === 'delete_expense') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM expenses WHERE id = ? AND school_id = ?")->execute([$id, $schoolId]);
            redirect('/admin/expenses.php', 'success', 'Expense deleted.');
        }
    } catch (Throwable $e) {
        redirect('/admin/expenses.php', 'danger', $e->getMessage());
    }
}

$fromDate = trim((string)($_GET['from_date'] ?? date('Y-m-01', strtotime('-5 months'))));
$toDate = trim((string)($_GET['to_date'] ?? date('Y-m-d')));
$catFilter = (int)($_GET['category_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ['e.school_id = ?', 'e.expense_date BETWEEN ? AND ?'];
$params = [$schoolId, $fromDate, $toDate];
if ($catFilter > 0) {
    $where[] = 'e.expense_category_id = ?';
    $params[] = $catFilter;
}
$whereSql = implode(' AND ', $where);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expQ = $pdo->prepare(
        "SELECT e.expense_date, ec.name AS category, e.title, e.payment_method, e.reference_no, e.amount, e.description
         FROM expenses e INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
         WHERE {$whereSql} ORDER BY e.expense_date DESC"
    );
    $expQ->execute($params);
    send_csv_download('expenses_' . $fromDate . '_to_' . $toDate . '.csv', ['Date', 'Category', 'Title', 'Method', 'Reference', 'Amount', 'Description'], $expQ->fetchAll(PDO::FETCH_NUM));
}

$pager = paginate_query(
    $pdo,
    "SELECT COUNT(*) FROM expenses e WHERE {$whereSql}",
    "SELECT e.*, ec.name AS category_name FROM expenses e INNER JOIN expense_categories ec ON ec.id = e.expense_category_id WHERE {$whereSql} ORDER BY e.expense_date DESC, e.id DESC",
    $params,
    $page,
    12
);

$incStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE school_id = ? AND payment_date BETWEEN ? AND ?");
$incStmt->execute([$schoolId, $fromDate, $toDate]);
$totalIncome = (float)$incStmt->fetchColumn();

$expStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses e WHERE {$whereSql}");
$expStmt->execute($params);
$totalExpenses = (float)$expStmt->fetchColumn();
$netBalance = $totalIncome - $totalExpenses;

$catsStmt = $pdo->prepare("SELECT * FROM expense_categories WHERE school_id = ? ORDER BY name");
$catsStmt->execute([$schoolId]);
$categories = $catsStmt->fetchAll();

// Monthly Income vs Expense chart
$monthsMap = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $monthsMap[$ym] = ['label' => date('M Y', strtotime($ym . '-01')), 'income' => 0.0, 'expense' => 0.0];
}
$mInc = $pdo->prepare("SELECT DATE_FORMAT(payment_date,'%Y-%m') AS ym, SUM(amount) AS tot FROM payments WHERE school_id = ? GROUP BY ym");
$mInc->execute([$schoolId]);
foreach ($mInc->fetchAll() as $r) {
    if (isset($monthsMap[$r['ym']])) $monthsMap[$r['ym']]['income'] = round((float)$r['tot'], 2);
}
$mExp = $pdo->prepare("SELECT DATE_FORMAT(expense_date,'%Y-%m') AS ym, SUM(amount) AS tot FROM expenses WHERE school_id = ? GROUP BY ym");
$mExp->execute([$schoolId]);
foreach ($mExp->fetchAll() as $r) {
    if (isset($monthsMap[$r['ym']])) $monthsMap[$r['ym']]['expense'] = round((float)$r['tot'], 2);
}

$pageTitle = 'Expense Management';
$activeMenu = 'expenses';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">School Expenses &amp; Cashflow</h1>
        <p class="page-subtitle">Record expenses with bills, categorize spending, and compare Total Income vs Expenses.</p>
    </div>
    <div class="header-actions">
        <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline"><i data-lucide="download"></i> Export CSV</a>
        <button type="button" class="btn btn-outline" data-modal-open="expCatModal"><i data-lucide="folder-plus"></i> Category</button>
        <button type="button" class="btn btn-primary" data-modal-open="expenseModal"><i data-lucide="plus"></i> Record Expense</button>
    </div>
</div>

<div class="grid-3">
    <div class="kpi-card"><div><div class="kpi-label">Total Fee Income (Range)</div><div class="kpi-value" style="color:var(--success);"><?= e(format_money($totalIncome, $schoolId)) ?></div></div><div class="kpi-icon success"><i data-lucide="trending-up"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Total Expenses (Range)</div><div class="kpi-value" style="color:var(--danger);"><?= e(format_money($totalExpenses, $schoolId)) ?></div></div><div class="kpi-icon danger"><i data-lucide="trending-down"></i></div></div>
    <div class="kpi-card"><div><div class="kpi-label">Net Surplus / Deficit</div><div class="kpi-value" style="color:<?= $netBalance >= 0 ? 'var(--primary)' : 'var(--danger)' ?>;"><?= e(format_money($netBalance, $schoolId)) ?></div></div><div class="kpi-icon primary"><i data-lucide="scale"></i></div></div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Monthly Income vs Expenses</span></div>
    <div class="card-body"><div class="chart-box" style="height:230px;"><canvas id="incExpChart"></canvas></div></div>
</div>

<form method="get" class="filter-bar">
    <div class="filter-field"><label class="form-label">From Date</label><input type="date" name="from_date" class="form-control" value="<?= e($fromDate) ?>"></div>
    <div class="filter-field"><label class="form-label">To Date</label><input type="date" name="to_date" class="form-control" value="<?= e($toDate) ?>"></div>
    <div class="filter-field">
        <label class="form-label">Category</label>
        <select name="category_id" class="form-select">
            <option value="0">All Categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary">Filter</button>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Method / Ref</th><th>Amount</th><th>Bill</th><th>Action</th></tr></thead>
            <tbody>
                <?php if (empty($pager['rows'])): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:24px;">No expenses recorded in this period.</td></tr>
                <?php else: ?>
                    <?php foreach ($pager['rows'] as $row): ?>
                        <tr>
                            <td><?= e(format_date($row['expense_date'], $schoolId)) ?></td>
                            <td><strong><?= e($row['title']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($row['description'] ?? '') ?></div></td>
                            <td><span class="badge badge-muted"><?= e($row['category_name']) ?></span></td>
                            <td><?= e(strtoupper(str_replace('_', ' ', $row['payment_method']))) ?> <?= $row['reference_no'] ? '(' . e($row['reference_no']) . ')' : '' ?></td>
                            <td class="tabular-nums" style="font-weight:700;color:var(--danger);"><?= e(format_money($row['amount'], $schoolId)) ?></td>
                            <td>
                                <?php if (!empty($row['receipt_path'])): ?>
                                    <a href="<?= e(app_url('/modules/download.php?type=expense&id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-sm">Download</a>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_expense">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete expense?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= render_pagination($pager) ?>
</div>

<div class="modal-backdrop" id="expenseModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Record School Expense</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="expenseModal">&times;</button></div>
        <form method="post" enctype="multipart/form-data" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_expense">
                <div class="form-group full"><label class="form-label">Expense Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="form-group">
                    <label class="form-label">Category *</label>
                    <select name="expense_category_id" class="form-select" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label class="form-label">Amount *</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Expense Date *</label><input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="form-group">
                    <label class="form-label">Payment Method</label>
                    <select name="payment_method" class="form-select">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                        <option value="card">Card</option>
                    </select>
                </div>
                <div class="form-group"><label class="form-label">Reference No</label><input type="text" name="reference_no" class="form-control"></div>
                <div class="form-group"><label class="form-label">Upload Bill / Receipt</label><input type="file" name="receipt" class="form-control"></div>
                <div class="form-group full"><label class="form-label">Description</label><textarea name="description" class="form-control"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="expenseModal">Cancel</button><button type="submit" class="btn btn-primary">Save Expense</button></div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="expCatModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Add Expense Category</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="expCatModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_category">
                <div class="form-group full"><label class="form-label">Category Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="form-group full"><label class="form-label">Description</label><input type="text" name="description" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="expCatModal">Cancel</button><button type="submit" class="btn btn-primary">Add Category</button></div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    new Chart(document.getElementById('incExpChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($monthsMap, 'label')) ?>,
            datasets: [
                { label: 'Income', data: <?= json_encode(array_column($monthsMap, 'income')) ?>, backgroundColor: '#16A34A', borderRadius: 5 },
                { label: 'Expenses', data: <?= json_encode(array_column($monthsMap, 'expense')) ?>, backgroundColor: '#DC2626', borderRadius: 5 }
            ]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
