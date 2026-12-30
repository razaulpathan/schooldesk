<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('SCHOOLDESK_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_base_url() === '' ? '/' : app_base_url() . '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    // Enforce inactivity timeout
    $timeoutMinutes = 120;
    try {
        if (is_installed()) {
            $stmt = db()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'session_timeout_minutes' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val !== false && (int)$val >= 10) {
                $timeoutMinutes = (int)$val;
            }
        }
    } catch (Throwable $e) {
        // Ignore during early install
    }

    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > ($timeoutMinutes * 60)) {
        $_SESSION = [];
        session_destroy();
        session_start();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Your session expired due to inactivity. Please log in again.'];
    }
    $_SESSION['last_activity'] = time();
}

function csrf_token(): string
{
    start_secure_session();
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(bool $jsonResponse = false): void
{
    start_secure_session();
    $submitted = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($submitted) || $submitted === '' || !hash_equals((string)$_SESSION['csrf_token'], $submitted)) {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Invalid or expired security token (CSRF). Please reload and try again.']);
            exit;
        }
        http_response_code(403);
        die('Security verification failed (invalid CSRF token). Please go back, refresh the page, and try again.');
    }
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function check_login_rate_limit(string $identifier): array
{
    $pdo = db();
    $ip = client_ip();
    $cleanId = strtolower(trim($identifier));

    $stmtAcc = $pdo->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE success = 0
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
           AND identifier = ?"
    );
    $stmtAcc->execute([$cleanId]);
    $accFails = (int)$stmtAcc->fetchColumn();

    $stmtIp = $pdo->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE success = 0
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
           AND ip_address = ?"
    );
    $stmtIp->execute([$ip]);
    $ipFails = (int)$stmtIp->fetchColumn();

    if ($accFails >= 5 || $ipFails >= 25) {
        return ['allowed' => false, 'remaining' => 0, 'message' => 'Too many failed login attempts. Please wait 15 minutes before trying again.'];
    }
    return ['allowed' => true, 'remaining' => 5 - $accFails, 'message' => ''];
}

function record_login_attempt(string $identifier, bool $success): void
{
    $pdo = db();
    $ip = client_ip();
    $cleanId = strtolower(trim($identifier));
    $stmt = $pdo->prepare("INSERT INTO login_attempts (identifier, ip_address, attempted_at, success) VALUES (?, ?, NOW(), ?)");
    $stmt->execute([$cleanId, $ip, $success ? 1 : 0]);
    if ($success) {
        $del = $pdo->prepare("DELETE FROM login_attempts WHERE identifier = ? AND success = 0");
        $del->execute([$cleanId]);
    }
}

function current_user(bool $refresh = false): ?array
{
    static $cached = false;
    if ($cached !== false && !$refresh) {
        return $cached;
    }
    start_secure_session();
    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }
    $stmt = db()->prepare(
        "SELECT u.*, r.slug AS role_slug, r.name AS role_name,
                s.name AS school_name, s.code AS school_code, s.is_active AS school_is_active,
                s.subscription_status, s.logo_path AS school_logo, s.address AS school_address,
                s.phone AS school_phone, s.email AS school_email
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN schools s ON s.id = u.school_id
         WHERE u.id = ? LIMIT 1"
    );
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int)$user['is_active'] !== 1) {
        unset($_SESSION['user_id']);
        $cached = null;
        return null;
    }
    if ($user['role_slug'] !== 'super_admin' && ((int)$user['school_is_active'] !== 1 || $user['subscription_status'] === 'suspended')) {
        unset($_SESSION['user_id']);
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Your school account is currently inactive or suspended. Contact platform support.'];
        $cached = null;
        return null;
    }

    // Load role permissions
    $permStmt = db()->prepare(
        "SELECT p.slug FROM permissions p
         INNER JOIN role_permissions rp ON rp.permission_id = p.id
         WHERE rp.role_id = ?"
    );
    $permStmt->execute([(int)$user['role_id']]);
    $user['permissions'] = $permStmt->fetchAll(PDO::FETCH_COLUMN);

    $cached = $user;
    return $cached;
}

function attempt_login(string $identifier, string $password): array
{
    $cleanId = strtolower(trim($identifier));
    $rate = check_login_rate_limit($cleanId);
    if (!$rate['allowed']) {
        return ['ok' => false, 'error' => $rate['message']];
    }

    $stmt = db()->prepare(
        "SELECT u.*, r.slug AS role_slug, s.is_active AS school_is_active, s.subscription_status
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN schools s ON s.id = u.school_id
         WHERE (LOWER(u.email) = ? OR LOWER(u.username) = ?)
         LIMIT 1"
    );
    $stmt->execute([$cleanId, $cleanId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        record_login_attempt($cleanId, false);
        return ['ok' => false, 'error' => 'Invalid email/username or password.'];
    }

    if ((int)$user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Your user account has been deactivated.'];
    }

    if ($user['role_slug'] !== 'super_admin' && ((int)$user['school_is_active'] !== 1 || $user['subscription_status'] === 'suspended')) {
        return ['ok' => false, 'error' => 'This school account is deactivated or suspended. Please contact Super Admin.'];
    }

    record_login_attempt($cleanId, true);
    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['role_slug'] = $user['role_slug'];
    $_SESSION['school_id'] = $user['school_id'] !== null ? (int)$user['school_id'] : null;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['last_activity'] = time();

    db()->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([(int)$user['id']]);
    current_user(true);

    return ['ok' => true, 'role' => $user['role_slug']];
}

function role_home_url(string $roleSlug): string
{
    return match ($roleSlug) {
        'super_admin'  => app_url('/super-admin/dashboard.php'),
        'school_admin' => app_url('/admin/dashboard.php'),
        'teacher'      => app_url('/teacher/dashboard.php'),
        'parent'       => app_url('/parent/dashboard.php'),
        default        => app_url('/login.php'),
    };
}

function require_login(bool $isApi = false): array
{
    if (!is_installed()) {
        if ($isApi) {
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Application not installed']);
            exit;
        }
        header('Location: ' . app_url('/install.php'));
        exit;
    }

    $user = current_user();
    if (!$user) {
        if ($isApi) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Authentication required']);
            exit;
        }
        header('Location: ' . app_url('/login.php'));
        exit;
    }
    return $user;
}

function render_forbidden_page(string $message = 'You do not have permission to access this resource.'): void
{
    http_response_code(403);
    $user = current_user();
    $home = $user ? role_home_url($user['role_slug']) : app_url('/login.php');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">';
    echo '<title>403 Access Denied — SchoolDesk</title>';
    echo '<link rel="stylesheet" href="' . htmlspecialchars(app_url('/assets/css/app.css'), ENT_QUOTES, 'UTF-8') . '">';
    echo '</head><body class="auth-page"><div class="auth-card" style="max-width:460px;text-align:center;">';
    echo '<div style="width:56px;height:56px;margin:0 auto 1rem;border-radius:14px;background:rgba(220,38,38,0.12);color:#DC2626;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;">403</div>';
    echo '<h1 style="font-size:1.35rem;margin-bottom:.5rem;">Access Denied</h1>';
    echo '<p style="color:#64748B;margin-bottom:1.5rem;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary">Return to Your Dashboard</a>';
    echo '</div></body></html>';
    exit;
}

function require_role(array|string $allowedRoles, bool $isApi = false): array
{
    $user = require_login($isApi);
    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];
    if (!in_array($user['role_slug'], $roles, true)) {
        if ($isApi) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Forbidden: insufficient role privileges']);
            exit;
        }
        render_forbidden_page('Your role (' . $user['role_name'] . ') is not authorized to view this page.');
    }
    return $user;
}

function has_permission(string $permSlug): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($permSlug, $user['permissions'] ?? [], true);
}

function current_school_id(): int
{
    $user = require_login();
    if ($user['role_slug'] === 'super_admin') {
        return 0;
    }
    if (empty($user['school_id'])) {
        render_forbidden_page('No school is assigned to your account.');
    }
    return (int)$user['school_id'];
}

function current_teacher_record(): ?array
{
    static $teacher = false;
    if ($teacher !== false) {
        return $teacher;
    }
    $user = current_user();
    if (!$user || $user['role_slug'] !== 'teacher') {
        $teacher = null;
        return null;
    }
    $stmt = db()->prepare("SELECT * FROM teachers WHERE user_id = ? AND school_id = ? LIMIT 1");
    $stmt->execute([(int)$user['id'], (int)$user['school_id']]);
    $teacher = $stmt->fetch() ?: null;
    return $teacher;
}

function current_parent_record(): ?array
{
    static $parent = false;
    if ($parent !== false) {
        return $parent;
    }
    $user = current_user();
    if (!$user || $user['role_slug'] !== 'parent') {
        $parent = null;
        return null;
    }
    $stmt = db()->prepare("SELECT * FROM parents WHERE user_id = ? AND school_id = ? LIMIT 1");
    $stmt->execute([(int)$user['id'], (int)$user['school_id']]);
    $parent = $stmt->fetch() ?: null;
    return $parent;
}

function parent_children(int $parentId, int $schoolId): array
{
    $stmt = db()->prepare(
        "SELECT s.*, c.name AS class_name, sec.name AS section_name, ps.relationship
         FROM parent_students ps
         INNER JOIN students s ON s.id = ps.student_id
         LEFT JOIN classes c ON c.id = s.class_id
         LEFT JOIN sections sec ON sec.id = s.section_id
         WHERE ps.parent_id = ? AND ps.school_id = ? AND s.school_id = ?
         ORDER BY s.first_name, s.last_name"
    );
    $stmt->execute([$parentId, $schoolId, $schoolId]);
    return $stmt->fetchAll();
}

function teacher_assigned_sections(int $teacherId, int $schoolId): array
{
    $stmt = db()->prepare(
        "SELECT DISTINCT sec.id AS section_id, sec.name AS section_name, sec.class_id,
                c.name AS class_name, c.numeric_level,
                CASE WHEN sec.class_teacher_id = ? THEN 1 ELSE 0 END AS is_class_teacher
         FROM sections sec
         INNER JOIN classes c ON c.id = sec.class_id
         LEFT JOIN class_subjects cs ON cs.section_id = sec.id AND cs.teacher_id = ? AND cs.school_id = ?
         LEFT JOIN timetable tt ON tt.section_id = sec.id AND tt.teacher_id = ? AND tt.school_id = ?
         WHERE sec.school_id = ?
           AND (sec.class_teacher_id = ? OR cs.id IS NOT NULL OR tt.id IS NOT NULL)
         ORDER BY c.numeric_level, c.name, sec.name"
    );
    $stmt->execute([$teacherId, $teacherId, $schoolId, $teacherId, $schoolId, $schoolId, $teacherId]);
    return $stmt->fetchAll();
}

function logout_user(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}
