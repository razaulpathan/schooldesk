<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('school_admin');
$schoolId = current_school_id();
$pdo = db();

$tab = (string)($_GET['tab'] ?? 'books');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_book') {
            $title = trim((string)($_POST['title'] ?? ''));
            $author = trim((string)($_POST['author'] ?? ''));
            $isbn = trim((string)($_POST['isbn'] ?? '')) ?: null;
            $cat = trim((string)($_POST['category'] ?? 'General'));
            $pub = trim((string)($_POST['publisher'] ?? '')) ?: null;
            $shelf = trim((string)($_POST['shelf_location'] ?? '')) ?: null;
            $qty = max(1, (int)($_POST['total_quantity'] ?? 1));
            if ($title === '' || $author === '') {
                throw new RuntimeException('Book title and author are required.');
            }
            $pdo->prepare(
                "INSERT INTO books (school_id, title, author, isbn, category, publisher, shelf_location, total_quantity, available_quantity)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, $title, $author, $isbn, $cat, $pub, $shelf, $qty, $qty]);
            redirect('/admin/library.php?tab=books', 'success', 'Book added to library catalog.');
        } elseif ($action === 'issue_book') {
            $bookId = (int)($_POST['book_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $dueDate = trim((string)($_POST['due_date'] ?? date('Y-m-d', strtotime('+14 days'))));
            $remarks = trim((string)($_POST['remarks'] ?? '')) ?: null;

            $pdo->beginTransaction();
            $bStmt = $pdo->prepare("SELECT id, title, available_quantity FROM books WHERE id = ? AND school_id = ? FOR UPDATE");
            $bStmt->execute([$bookId, $schoolId]);
            $book = $bStmt->fetch();
            if (!$book || (int)$book['available_quantity'] < 1) {
                throw new RuntimeException('Selected book is currently unavailable (0 copies left).');
            }
            $chkS = $pdo->prepare("SELECT 1 FROM students WHERE id = ? AND school_id = ? AND status = 'active'");
            $chkS->execute([$studentId, $schoolId]);
            if (!$chkS->fetchColumn()) {
                throw new RuntimeException('Selected student is not active.');
            }
            $pdo->prepare("UPDATE books SET available_quantity = available_quantity - 1 WHERE id = ?")->execute([$bookId]);
            $pdo->prepare(
                "INSERT INTO book_issues (school_id, book_id, student_id, issued_by, issue_date, due_date, status, remarks)
                 VALUES (?, ?, ?, ?, CURDATE(), ?, 'issued', ?)"
            )->execute([$schoolId, $bookId, $studentId, (int)$user['id'], $dueDate, $remarks]);
            $pdo->commit();
            redirect('/admin/library.php?tab=issues', 'success', "Book '{$book['title']}' issued successfully.");
        } elseif ($action === 'return_book') {
            $issueId = (int)($_POST['issue_id'] ?? 0);
            $fineAmt = max(0.0, (float)($_POST['fine_amount'] ?? 0));
            $finePaid = !empty($_POST['fine_paid']) ? 1 : 0;

            $pdo->beginTransaction();
            $biStmt = $pdo->prepare("SELECT * FROM book_issues WHERE id = ? AND school_id = ? FOR UPDATE");
            $biStmt->execute([$issueId, $schoolId]);
            $issue = $biStmt->fetch();
            if (!$issue || $issue['status'] === 'returned') {
                throw new RuntimeException('Issue record not found or already returned.');
            }
            $pdo->prepare("UPDATE book_issues SET status = 'returned', return_date = CURDATE(), fine_amount = ?, fine_paid = ? WHERE id = ?")
                ->execute([$fineAmt, $finePaid, $issueId]);
            $pdo->prepare("UPDATE books SET available_quantity = LEAST(total_quantity, available_quantity + 1) WHERE id = ?")
                ->execute([(int)$issue['book_id']]);
            $pdo->commit();
            redirect('/admin/library.php?tab=issues', 'success', 'Book returned and inventory updated.');
        } elseif ($action === 'delete_book') {
            $pdo->prepare("DELETE FROM books WHERE id = ? AND school_id = ?")->execute([(int)$_POST['id'], $schoolId]);
            redirect('/admin/library.php?tab=books', 'success', 'Book removed from catalog.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirect('/admin/library.php?tab=' . urlencode($tab), 'danger', $e->getMessage());
    }
}

// Automatically flag overdue books
$pdo->prepare("UPDATE book_issues SET status = 'overdue' WHERE school_id = ? AND status = 'issued' AND due_date < CURDATE()")->execute([$schoolId]);

$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$bookWhere = 'school_id = ?';
$bookParams = [$schoolId];
if ($search !== '') {
    $bookWhere .= ' AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR category LIKE ?)';
    $like = '%' . $search . '%';
    array_push($bookParams, $like, $like, $like, $like);
}
$booksPager = paginate_query($pdo, "SELECT COUNT(*) FROM books WHERE {$bookWhere}", "SELECT * FROM books WHERE {$bookWhere} ORDER BY id DESC", $bookParams, $page, 12);

$issuesStmt = $pdo->prepare(
    "SELECT bi.*, b.title AS book_title, b.isbn, s.first_name, s.last_name, s.admission_no
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN students s ON s.id = bi.student_id
     WHERE bi.school_id = ?
     ORDER BY FIELD(bi.status,'overdue','issued','returned'), bi.due_date ASC LIMIT 60"
);
$issuesStmt->execute([$schoolId]);
$issues = $issuesStmt->fetchAll();

$availBooksStmt = $pdo->prepare("SELECT id, title, available_quantity FROM books WHERE school_id = ? AND available_quantity > 0 ORDER BY title");
$availBooksStmt->execute([$schoolId]);
$availBooks = $availBooksStmt->fetchAll();

$stuStmt = $pdo->prepare("SELECT id, admission_no, first_name, last_name FROM students WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$stuStmt->execute([$schoolId]);
$students = $stuStmt->fetchAll();

$pageTitle = 'Library Management';
$activeMenu = 'library';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Library Management</h1>
        <p class="page-subtitle">Manage book inventory, ISBN catalog, student issues, returns, overdue tracking, and fines.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-outline" data-modal-open="issueBookModal"><i data-lucide="book-up"></i> Issue Book</button>
        <button type="button" class="btn btn-primary" data-modal-open="addBookModal"><i data-lucide="plus"></i> Add Book</button>
    </div>
</div>

<div class="tabs">
    <a href="?tab=books" class="tab-link <?= $tab === 'books' ? 'active' : '' ?>">Book Catalog (<?= (int)$booksPager['total'] ?>)</a>
    <a href="?tab=issues" class="tab-link <?= $tab === 'issues' ? 'active' : '' ?>">Issued &amp; Overdue Records</a>
</div>

<?php if ($tab === 'books'): ?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="books">
        <div class="filter-field"><label class="form-label">Search Books</label><input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Title, author, ISBN, category..."></div>
        <button type="submit" class="btn btn-secondary">Search</button>
    </form>
    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Title &amp; Author</th><th>ISBN</th><th>Category</th><th>Shelf</th><th>Available / Total</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($booksPager['rows'] as $b): ?>
                        <tr>
                            <td><strong><?= e($b['title']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($b['author']) ?></div></td>
                            <td><code><?= e($b['isbn'] ?: '—') ?></code></td>
                            <td><span class="badge badge-primary"><?= e($b['category']) ?></span></td>
                            <td><?= e($b['shelf_location'] ?: '—') ?></td>
                            <td class="tabular-nums"><span class="badge <?= (int)$b['available_quantity'] > 0 ? 'badge-success' : 'badge-danger' ?>"><?= (int)$b['available_quantity'] ?> / <?= (int)$b['total_quantity'] ?></span></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_book">
                                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete book from catalog?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($booksPager) ?>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-header"><span class="card-title">Book Issue &amp; Return History</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Book</th><th>Student</th><th>Issued</th><th>Due Date</th><th>Returned</th><th>Fine</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($issues as $iss):
                        $daysOver = ($iss['status'] !== 'returned' && strtotime($iss['due_date']) < strtotime(date('Y-m-d')))
                            ? max(0, (int)floor((time() - strtotime($iss['due_date'])) / 86400)) : 0;
                        $estFine = $iss['status'] === 'returned' ? (float)$iss['fine_amount'] : ($daysOver * 1.00);
                    ?>
                        <tr>
                            <td><strong><?= e($iss['book_title']) ?></strong></td>
                            <td><?= e($iss['first_name'] . ' ' . $iss['last_name']) ?> (<code><?= e($iss['admission_no']) ?></code>)</td>
                            <td><?= e(format_date($iss['issue_date'], $schoolId)) ?></td>
                            <td><?= e(format_date($iss['due_date'], $schoolId)) ?></td>
                            <td><?= e(format_date($iss['return_date'], $schoolId)) ?></td>
                            <td class="tabular-nums"><?= e(format_money($estFine, $schoolId)) ?></td>
                            <td>
                                <span class="badge <?= $iss['status'] === 'returned' ? 'badge-success' : ($iss['status'] === 'overdue' ? 'badge-danger' : 'badge-info') ?>"><?= e($iss['status']) ?></span>
                            </td>
                            <td>
                                <?php if ($iss['status'] !== 'returned'): ?>
                                    <form method="post" style="display:inline-flex;gap:6px;align-items:center;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="return_book">
                                        <input type="hidden" name="issue_id" value="<?= (int)$iss['id'] ?>">
                                        <input type="number" step="0.5" min="0" name="fine_amount" value="<?= number_format($estFine, 2, '.', '') ?>" class="form-control" style="width:82px;padding:4px 7px;">
                                        <input type="hidden" name="fine_paid" value="1">
                                        <button type="submit" class="btn btn-success btn-sm">Return</button>
                                    </form>
                                <?php else: ?>
                                    <span style="font-size:12px;color:var(--text-muted);">Completed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="modal-backdrop" id="addBookModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Add Book to Library</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="addBookModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_book">
                <div class="form-group full"><label class="form-label">Book Title *</label><input type="text" name="title" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Author *</label><input type="text" name="author" class="form-control" required></div>
                <div class="form-group"><label class="form-label">ISBN</label><input type="text" name="isbn" class="form-control"></div>
                <div class="form-group"><label class="form-label">Category</label><input type="text" name="category" class="form-control" value="General"></div>
                <div class="form-group"><label class="form-label">Total Copies *</label><input type="number" min="1" name="total_quantity" class="form-control" value="5" required></div>
                <div class="form-group"><label class="form-label">Publisher</label><input type="text" name="publisher" class="form-control"></div>
                <div class="form-group"><label class="form-label">Shelf Location</label><input type="text" name="shelf_location" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="addBookModal">Cancel</button><button type="submit" class="btn btn-primary">Save Book</button></div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="issueBookModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Issue Book to Student</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="issueBookModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="issue_book">
                <div class="form-group full">
                    <label class="form-label">Select Available Book *</label>
                    <select name="book_id" class="form-select" required>
                        <?php foreach ($availBooks as $ab): ?>
                            <option value="<?= (int)$ab['id'] ?>"><?= e($ab['title']) ?> (<?= (int)$ab['available_quantity'] ?> left)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label">Select Student *</label>
                    <select name="student_id" class="form-select" required>
                        <?php foreach ($students as $st): ?>
                            <option value="<?= (int)$st['id'] ?>"><?= e($st['first_name'] . ' ' . $st['last_name'] . ' (' . $st['admission_no'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label class="form-label">Due Date *</label><input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required></div>
                <div class="form-group"><label class="form-label">Remarks</label><input type="text" name="remarks" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="issueBookModal">Cancel</button><button type="submit" class="btn btn-primary">Issue Book</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
