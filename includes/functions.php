<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function e(mixed $val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_set(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    start_secure_session();
    if (!empty($_SESSION['flash']) && is_array($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function redirect(string $path, ?string $flashType = null, ?string $flashMessage = null): never
{
    if ($flashType !== null && $flashMessage !== null) {
        flash_set($flashType, $flashMessage);
    }
    header('Location: ' . app_url($path));
    exit;
}

function school_settings(?int $schoolId = null): array
{
    static $cache = [];
    $sid = $schoolId ?? current_school_id();
    if ($sid <= 0) {
        return [
            'currency_symbol' => '$',
            'currency_code'   => 'USD',
            'date_format'     => 'M d, Y',
            'receipt_prefix'  => 'RCPT',
            'admission_prefix'=> 'ADM',
            'employee_prefix' => 'EMP',
            'late_fee_per_day'=> 0,
            'grading_rules'   => default_grading_rules(),
            'timetable_periods'=> default_timetable_periods(),
            'academic_session_id' => null,
            'authorized_signatory'=> 'Principal / Accounts Officer',
            'receipt_footer'  => 'Thank you for your payment.',
        ];
    }
    if (isset($cache[$sid])) {
        return $cache[$sid];
    }
    $stmt = db()->prepare(
        "SELECT ss.*, acs.name AS session_name
         FROM school_settings ss
         LEFT JOIN academic_sessions acs ON acs.id = ss.academic_session_id
         WHERE ss.school_id = ? LIMIT 1"
    );
    $stmt->execute([$sid]);
    $row = $stmt->fetch();
    if (!$row) {
        $row = [
            'school_id'       => $sid,
            'currency_symbol' => '$',
            'currency_code'   => 'USD',
            'date_format'     => 'M d, Y',
            'receipt_prefix'  => 'RCPT',
            'receipt_footer'  => 'Official computer-generated receipt.',
            'authorized_signatory' => 'Principal / Accounts Officer',
            'admission_prefix'=> 'ADM',
            'employee_prefix' => 'EMP',
            'late_fee_per_day'=> 0.00,
            'academic_session_id' => null,
            'session_name'    => date('Y') . '-' . (date('Y') + 1),
        ];
    }
    $row['grading_rules'] = !empty($row['grading_rules_json'])
        ? (json_decode((string)$row['grading_rules_json'], true) ?: default_grading_rules())
        : default_grading_rules();
    $row['timetable_periods'] = !empty($row['timetable_periods_json'])
        ? (json_decode((string)$row['timetable_periods_json'], true) ?: default_timetable_periods())
        : default_timetable_periods();

    $cache[$sid] = $row;
    return $row;
}

function default_grading_rules(): array
{
    return [
        ['grade' => 'A+', 'min' => 90, 'max' => 100,   'gpa' => 4.0, 'pass' => true,  'remark' => 'Outstanding'],
        ['grade' => 'A',  'min' => 80, 'max' => 89.99, 'gpa' => 3.7, 'pass' => true,  'remark' => 'Excellent'],
        ['grade' => 'B+', 'min' => 70, 'max' => 79.99, 'gpa' => 3.3, 'pass' => true,  'remark' => 'Very Good'],
        ['grade' => 'B',  'min' => 60, 'max' => 69.99, 'gpa' => 3.0, 'pass' => true,  'remark' => 'Good'],
        ['grade' => 'C',  'min' => 50, 'max' => 59.99, 'gpa' => 2.3, 'pass' => true,  'remark' => 'Satisfactory'],
        ['grade' => 'D',  'min' => 35, 'max' => 49.99, 'gpa' => 1.5, 'pass' => true,  'remark' => 'Needs Improvement'],
        ['grade' => 'F',  'min' => 0,  'max' => 34.99, 'gpa' => 0.0, 'pass' => false, 'remark' => 'Fail'],
    ];
}

function default_timetable_periods(): array
{
    return [
        ['period' => 1, 'start' => '08:30', 'end' => '09:15', 'is_break' => false],
        ['period' => 2, 'start' => '09:15', 'end' => '10:00', 'is_break' => false],
        ['period' => 3, 'start' => '10:00', 'end' => '10:20', 'is_break' => true, 'label' => 'Morning Break'],
        ['period' => 4, 'start' => '10:20', 'end' => '11:05', 'is_break' => false],
        ['period' => 5, 'start' => '11:05', 'end' => '11:50', 'is_break' => false],
        ['period' => 6, 'start' => '11:50', 'end' => '12:35', 'is_break' => false],
    ];
}

function format_money(float|string|int|null $amount, ?int $schoolId = null): string
{
    $settings = school_settings($schoolId);
    $symbol = $settings['currency_symbol'] ?? '$';
    $num = (float)($amount ?? 0);
    $neg = $num < 0 ? '-' : '';
    return $neg . $symbol . number_format(abs($num), 2);
}

function format_date(?string $dateStr, ?int $schoolId = null): string
{
    if (empty($dateStr) || $dateStr === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return e($dateStr);
    }
    $settings = school_settings($schoolId);
    $fmt = $settings['date_format'] ?? 'M d, Y';
    return date($fmt, $ts);
}

function calculate_grade(float $percentage, ?array $rules = null): array
{
    $rules = $rules ?? default_grading_rules();
    foreach ($rules as $rule) {
        $min = (float)($rule['min'] ?? 0);
        $max = (float)($rule['max'] ?? 100);
        if ($percentage >= $min && $percentage <= ($max + 0.001)) {
            return [
                'grade'  => (string)$rule['grade'],
                'gpa'    => (float)($rule['gpa'] ?? 0),
                'pass'   => (bool)($rule['pass'] ?? true),
                'remark' => (string)($rule['remark'] ?? ''),
            ];
        }
    }
    return ['grade' => 'F', 'gpa' => 0.0, 'pass' => false, 'remark' => 'Fail'];
}

function current_academic_session_id(int $schoolId): ?int
{
    $stmt = db()->prepare("SELECT id FROM academic_sessions WHERE school_id = ? AND is_current = 1 LIMIT 1");
    $stmt->execute([$schoolId]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    $fallback = db()->prepare("SELECT id FROM academic_sessions WHERE school_id = ? ORDER BY start_date DESC LIMIT 1");
    $fallback->execute([$schoolId]);
    $fid = $fallback->fetchColumn();
    return $fid !== false ? (int)$fid : null;
}

function generate_admission_no(PDO $pdo, int $schoolId): string
{
    $settings = school_settings($schoolId);
    $prefix = preg_replace('/[^A-Z0-9\-]/i', '', (string)($settings['admission_prefix'] ?? 'ADM')) ?: 'ADM';
    $year = date('Y');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE school_id = ?");
    $stmt->execute([$schoolId]);
    $seq = (int)$stmt->fetchColumn() + 1;
    do {
        $candidate = sprintf('%s-%s-%04d', strtoupper($prefix), $year, $seq);
        $chk = $pdo->prepare("SELECT 1 FROM students WHERE school_id = ? AND admission_no = ? LIMIT 1");
        $chk->execute([$schoolId, $candidate]);
        $exists = (bool)$chk->fetchColumn();
        $seq++;
    } while ($exists);
    return $candidate;
}

function generate_employee_id(PDO $pdo, int $schoolId, string $table = 'teachers'): string
{
    $settings = school_settings($schoolId);
    $prefix = preg_replace('/[^A-Z0-9\-]/i', '', (string)($settings['employee_prefix'] ?? 'EMP')) ?: 'EMP';
    if ($table === 'staff') {
        $prefix .= '-STF';
    }
    $tbl = $table === 'staff' ? 'staff' : 'teachers';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$tbl} WHERE school_id = ?");
    $stmt->execute([$schoolId]);
    $seq = (int)$stmt->fetchColumn() + 1;
    do {
        $candidate = sprintf('%s-%03d', strtoupper($prefix), $seq);
        $chk = $pdo->prepare("SELECT 1 FROM {$tbl} WHERE school_id = ? AND employee_id = ? LIMIT 1");
        $chk->execute([$schoolId, $candidate]);
        $exists = (bool)$chk->fetchColumn();
        $seq++;
    } while ($exists);
    return $candidate;
}

function generate_receipt_number(PDO $pdo, int $schoolId): string
{
    $settings = school_settings($schoolId);
    $prefix = preg_replace('/[^A-Z0-9\-]/i', '', (string)($settings['receipt_prefix'] ?? 'RCPT')) ?: 'RCPT';
    $year = date('Y');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_receipts WHERE school_id = ?");
    $stmt->execute([$schoolId]);
    $seq = (int)$stmt->fetchColumn() + 1;
    do {
        $candidate = sprintf('%s-%s-%04d', strtoupper($prefix), $year, $seq);
        $chk = $pdo->prepare("SELECT 1 FROM payment_receipts WHERE school_id = ? AND receipt_number = ? LIMIT 1");
        $chk->execute([$schoolId, $candidate]);
        $exists = (bool)$chk->fetchColumn();
        $seq++;
    } while ($exists);
    return $candidate;
}

function generate_payment_reference(PDO $pdo, int $schoolId): string
{
    do {
        $candidate = 'PAY-' . strtoupper(bin2hex(random_bytes(4))) . '-' . date('ymd');
        $chk = $pdo->prepare("SELECT 1 FROM payments WHERE school_id = ? AND payment_reference = ? LIMIT 1");
        $chk->execute([$schoolId, $candidate]);
        $exists = (bool)$chk->fetchColumn();
    } while ($exists);
    return $candidate;
}

function handle_secure_upload(array $file, string $subDir, array $allowedMimes, int $maxBytes = MAX_UPLOAD_BYTES): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Invalid upload payload.'];
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed with error code ' . $file['error']];
    }
    if ((int)$file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'File exceeds maximum allowed size of ' . round($maxBytes / 1048576, 1) . ' MB.'];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Invalid temporary upload file.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Unsupported file type: ' . $mime];
    }

    $safeDir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subDir);
    $targetDir = UPLOAD_ROOT . '/' . $safeDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Unable to prepare upload folder.'];
    }

    $ext = $allowedMimes[$mime];
    $safeName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $targetDir . '/' . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded file.'];
    }

    return [
        'ok'            => true,
        'path'          => 'uploads/' . $safeDir . '/' . $safeName,
        'original_name' => basename((string)$file['name']),
        'mime_type'     => $mime,
        'size'          => (int)$file['size'],
    ];
}

function create_notification(PDO $pdo, ?int $schoolId, int $userId, string $type, string $title, string $message, ?string $link = null): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO notifications (school_id, user_id, type, title, message, link, is_read)
         VALUES (?, ?, ?, ?, ?, ?, 0)"
    );
    $stmt->execute([$schoolId, $userId, $type, substr($title, 0, 160), substr($message, 0, 500), $link]);
}

function notify_school_audience(PDO $pdo, int $schoolId, string $audience, ?int $classId, string $type, string $title, string $message, ?string $link = null): void
{
    $userIds = [];
    if ($audience === 'all' || $audience === 'teachers') {
        $q = $pdo->prepare("SELECT u.id FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.school_id = ? AND u.is_active = 1 AND r.slug = 'teacher'");
        $q->execute([$schoolId]);
        $userIds = array_merge($userIds, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($audience === 'all' || $audience === 'parents') {
        $q = $pdo->prepare("SELECT u.id FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.school_id = ? AND u.is_active = 1 AND r.slug = 'parent'");
        $q->execute([$schoolId]);
        $userIds = array_merge($userIds, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($audience === 'class' && $classId) {
        $q = $pdo->prepare(
            "SELECT DISTINCT p.user_id FROM parents p
             INNER JOIN parent_students ps ON ps.parent_id = p.id
             INNER JOIN students s ON s.id = ps.student_id
             WHERE p.school_id = ? AND s.class_id = ? AND p.user_id IS NOT NULL"
        );
        $q->execute([$schoolId, $classId]);
        $userIds = array_merge($userIds, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    $userIds = array_unique(array_map('intval', $userIds));
    foreach ($userIds as $uid) {
        if ($uid > 0) {
            create_notification($pdo, $schoolId, $uid, $type, $title, $message, $link);
        }
    }
}

function unread_notification_count(int $userId): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function recent_notifications(int $userId, int $limit = 8): array
{
    $stmt = db()->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function paginate_query(PDO $pdo, string $countSql, string $dataSql, array $params, int $page, int $perPage = 15): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $dataStmt = $pdo->prepare($dataSql . " LIMIT {$perPage} OFFSET {$offset}");
    $dataStmt->execute($params);
    $rows = $dataStmt->fetchAll();

    return [
        'rows'        => $rows,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
    ];
}

function render_pagination(array $pager, string $baseQuery = ''): string
{
    if ($pager['total_pages'] <= 1) {
        return '';
    }
    $params = $_GET;
    $html = '<div class="pagination-bar"><span class="pagination-info">Showing page ' . (int)$pager['page'] . ' of ' . (int)$pager['total_pages'] . ' (' . (int)$pager['total'] . ' records)</span><div class="pagination-controls">';
    $cur = (int)$pager['page'];
    $tot = (int)$pager['total_pages'];

    $buildUrl = function (int $p) use ($params): string {
        $params['page'] = $p;
        return '?' . http_build_query($params);
    };

    if ($cur > 1) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e($buildUrl($cur - 1)) . '">Previous</a>';
    }
    $start = max(1, $cur - 2);
    $end = min($tot, $cur + 2);
    for ($i = $start; $i <= $end; $i++) {
        $cls = $i === $cur ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline';
        $html .= '<a class="' . $cls . '" href="' . e($buildUrl($i)) . '">' . $i . '</a>';
    }
    if ($cur < $tot) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e($buildUrl($cur + 1)) . '">Next</a>';
    }
    $html .= '</div></div>';
    return $html;
}

function csv_safe_cell(mixed $val): string
{
    $str = (string)($val ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

function send_csv_download(string $filename, array $headers, array $rows): never
{
    $cleanFilename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $cleanFilename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe_cell', $row));
    }
    fclose($out);
    exit;
}

function compute_fee_status(float $base, float $discount, float $scholarship, float $lateFee, float $paid, string $dueDate): string
{
    $net = max(0.0, round(($base + $lateFee) - ($discount + $scholarship), 2));
    $bal = max(0.0, round($net - $paid, 2));
    if ($bal <= 0.009) {
        return 'paid';
    }
    if ($paid > 0.009) {
        return (strtotime($dueDate) < strtotime(date('Y-m-d'))) ? 'overdue' : 'partial';
    }
    return (strtotime($dueDate) < strtotime(date('Y-m-d'))) ? 'overdue' : 'pending';
}

function avatar_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $init = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $init .= strtoupper($p[0]);
        }
    }
    return $init !== '' ? $init : 'SD';
}
