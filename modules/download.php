<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_login();
$schoolId = current_school_id();
$pdo = db();

$type = (string)($_GET['type'] ?? '');
$id = (int)($_GET['id'] ?? 0);

$filePath = null;
$downloadName = 'file';
$mimeType = 'application/octet-stream';

if ($type === 'homework') {
    $st = $pdo->prepare(
        "SELECT ha.*, hw.class_id FROM homework_attachments ha
         INNER JOIN homework hw ON hw.id = ha.homework_id
         WHERE ha.id = ? AND ha.school_id = ? LIMIT 1"
    );
    $st->execute([$id, $schoolId]);
    $row = $st->fetch();
    if (!$row) {
        render_forbidden_page('Attachment not found.');
    }
    if ($user['role_slug'] === 'parent') {
        $parent = current_parent_record();
        $chk = $pdo->prepare(
            "SELECT 1 FROM parent_students ps
             INNER JOIN students s ON s.id = ps.student_id
             WHERE ps.parent_id = ? AND ps.school_id = ? AND s.class_id = ? LIMIT 1"
        );
        $chk->execute([(int)($parent['id'] ?? 0), $schoolId, (int)$row['class_id']]);
        if (!$chk->fetchColumn()) {
            render_forbidden_page('Unauthorized attachment access.');
        }
    }
    $filePath = $row['file_path'];
    $downloadName = $row['original_name'];
    $mimeType = $row['mime_type'];
} elseif ($type === 'expense') {
    if ($user['role_slug'] !== 'school_admin') {
        render_forbidden_page('Only School Admin may download expense receipts.');
    }
    $st = $pdo->prepare("SELECT receipt_path, title FROM expenses WHERE id = ? AND school_id = ? LIMIT 1");
    $st->execute([$id, $schoolId]);
    $row = $st->fetch();
    if (!$row || empty($row['receipt_path'])) {
        render_forbidden_page('Expense receipt not found.');
    }
    $filePath = $row['receipt_path'];
    $ext = pathinfo($filePath, PATHINFO_EXTENSION);
    $downloadName = 'expense_receipt_' . $id . '.' . $ext;
} else {
    render_forbidden_page('Invalid download request.');
}

$realBase = realpath(UPLOAD_ROOT);
$realTarget = realpath(APP_ROOT . '/' . ltrim((string)$filePath, '/'));
if (!$realBase || !$realTarget || !str_starts_with($realTarget, $realBase) || !is_file($realTarget)) {
    render_forbidden_page('Requested file does not exist on server.');
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $downloadName) . '"');
header('Content-Length: ' . filesize($realTarget));
readfile($realTarget);
exit;
