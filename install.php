<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('SCHOOLDESK_INSTALL');
    session_start();
}

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

function inst_e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function inst_verify_csrf(): void
{
    $tok = (string)($_POST['csrf_token'] ?? '');
    if ($tok === '' || !hash_equals((string)$_SESSION['install_csrf'], $tok)) {
        die('Invalid CSRF token during installation. Please refresh and try again.');
    }
}

function execute_sql_file(PDO $pdo, string $filePath): void
{
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException('Cannot read SQL file: ' . basename($filePath));
    }
    // Strip single-line SQL comments
    $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        $clean[] = $line;
    }
    $sql = implode("\n", $clean);

    // Split safely on semicolons outside string literals
    $statements = [];
    $buf = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $prev = $i > 0 ? $sql[$i - 1] : '';
        if ($ch === "'" && !$inDouble && $prev !== '\\') {
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
            $inDouble = !$inDouble;
        }
        if ($ch === ';' && !$inSingle && !$inDouble) {
            $stmt = trim($buf);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buf = '';
        } else {
            $buf .= $ch;
        }
    }
    $tail = trim($buf);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

$locked = is_installed();
$step = max(1, min(6, (int)($_GET['step'] ?? ($_SESSION['install_step'] ?? 1))));
$error = '';
$success = '';

// Step 1 checks
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$requiredExts = ['pdo_mysql', 'mbstring', 'json', 'fileinfo', 'openssl', 'gd', 'session'];
$extStatus = [];
$allExtsOk = true;
foreach ($requiredExts as $ext) {
    $loaded = extension_loaded($ext);
    $extStatus[$ext] = $loaded;
    if (!$loaded) {
        $allExtsOk = false;
    }
}
$configWritable = is_writable(APP_ROOT . '/config');
$uploadsWritable = is_writable(APP_ROOT . '/uploads');
$step1Passed = $phpOk && $allExtsOk && $configWritable && $uploadsWritable;

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    inst_verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'step1_continue') {
        if ($step1Passed) {
            $_SESSION['install_step'] = 2;
            header('Location: ' . app_url('/install.php?step=2'));
            exit;
        }
        $error = 'Please satisfy all PHP version, extension, and directory permission requirements before continuing.';
    } elseif ($action === 'step2_save') {
        $host = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
        $port = trim((string)($_POST['db_port'] ?? '3306'));
        $name = trim((string)($_POST['db_name'] ?? ''));
        $user = trim((string)($_POST['db_user'] ?? ''));
        $pass = (string)($_POST['db_pass'] ?? '');
        if ($host === '' || $name === '' || $user === '') {
            $error = 'Hostname, database name, and database username are required.';
        } else {
            $_SESSION['install_db'] = [
                'host' => $host,
                'port' => $port !== '' ? $port : '3306',
                'database' => $name,
                'username' => $user,
                'password' => $pass,
            ];
            $_SESSION['install_step'] = 3;
            header('Location: ' . app_url('/install.php?step=3'));
            exit;
        }
    } elseif ($action === 'step3_test') {
        $dbCfg = $_SESSION['install_db'] ?? null;
        if (!$dbCfg) {
            header('Location: ' . app_url('/install.php?step=2'));
            exit;
        }
        try {
            $testPdo = db_test_connection($dbCfg['host'], $dbCfg['port'], $dbCfg['database'], $dbCfg['username'], $dbCfg['password']);
            $ver = (string)$testPdo->query("SELECT VERSION()")->fetchColumn();
            $_SESSION['install_db_verified'] = $ver;
            $_SESSION['install_step'] = 4;
            header('Location: ' . app_url('/install.php?step=4'));
            exit;
        } catch (Throwable $e) {
            $error = 'Database connection failed: ' . $e->getMessage();
        }
    } elseif ($action === 'step4_migrate') {
        $dbCfg = $_SESSION['install_db'] ?? null;
        if (!$dbCfg || empty($_SESSION['install_db_verified'])) {
            header('Location: ' . app_url('/install.php?step=2'));
            exit;
        }
        try {
            $pdo = db_test_connection($dbCfg['host'], $dbCfg['port'], $dbCfg['database'], $dbCfg['username'], $dbCfg['password']);
            execute_sql_file($pdo, APP_ROOT . '/database/schema.sql');
            execute_sql_file($pdo, APP_ROOT . '/database/defaults.sql');

            $configExport = "<?php\nreturn " . var_export([
                'host'     => $dbCfg['host'],
                'port'     => $dbCfg['port'],
                'database' => $dbCfg['database'],
                'username' => $dbCfg['username'],
                'password' => $dbCfg['password'],
                'charset'  => 'utf8mb4',
            ], true) . ";\n";
            if (file_put_contents(APP_ROOT . '/config/db_config.php', $configExport) === false) {
                throw new RuntimeException('Failed to write config/db_config.php.');
            }
            @chmod(APP_ROOT . '/config/db_config.php', 0640);
            $_SESSION['install_tables_ready'] = true;
            $_SESSION['install_step'] = 5;
            header('Location: ' . app_url('/install.php?step=5'));
            exit;
        } catch (Throwable $e) {
            $error = 'Schema installation error: ' . $e->getMessage();
        }
    } elseif ($action === 'step5_superadmin') {
        $dbCfg = $_SESSION['install_db'] ?? null;
        if (!$dbCfg || empty($_SESSION['install_tables_ready'])) {
            header('Location: ' . app_url('/install.php?step=4'));
            exit;
        }
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $loadDemo = !empty($_POST['load_demo']);

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid full name and email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Password confirmation does not match.';
        } else {
            try {
                $pdo = db_test_connection($dbCfg['host'], $dbCfg['port'], $dbCfg['database'], $dbCfg['username'], $dbCfg['password']);
                if ($loadDemo) {
                    execute_sql_file($pdo, APP_ROOT . '/database/seed.sql');
                }
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $roleId = (int)$pdo->query("SELECT id FROM roles WHERE slug = 'super_admin' LIMIT 1")->fetchColumn();
                if ($roleId <= 0) {
                    throw new RuntimeException('Super Admin role missing from roles table.');
                }
                $exists = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $exists->execute([$email]);
                $uid = $exists->fetchColumn();
                if ($uid) {
                    $upd = $pdo->prepare("UPDATE users SET full_name = ?, username = ?, password_hash = ?, role_id = ?, school_id = NULL, is_active = 1 WHERE id = ?");
                    $upd->execute([$fullName, $username ?: 'superadmin', $hash, $roleId, (int)$uid]);
                } else {
                    $ins = $pdo->prepare("INSERT INTO users (school_id, role_id, full_name, email, username, password_hash, is_active) VALUES (NULL, ?, ?, ?, ?, ?, 1)");
                    $ins->execute([$roleId, $fullName, $email, $username ?: 'superadmin', $hash]);
                }
                $_SESSION['install_admin_email'] = $email;
                $_SESSION['install_step'] = 6;
                header('Location: ' . app_url('/install.php?step=6'));
                exit;
            } catch (Throwable $e) {
                $error = 'Failed to create Super Admin account: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'step6_finish') {
        $lockData = json_encode([
            'installed_at' => gmdate('c'),
            'version'      => APP_VERSION,
            'admin_email'  => $_SESSION['install_admin_email'] ?? '',
        ], JSON_PRETTY_PRINT);
        if (file_put_contents(APP_ROOT . '/config/installed.lock', $lockData) === false) {
            $error = 'Unable to create config/installed.lock. Check folder permissions.';
        } else {
            @chmod(APP_ROOT . '/config/installed.lock', 0640);
            $_SESSION = [];
            session_destroy();
            header('Location: ' . app_url('/login.php'));
            exit;
        }
    }
}

$dbCfg = $_SESSION['install_db'] ?? ['host' => '127.0.0.1', 'port' => '3306', 'database' => 'schooldesk', 'username' => '', 'password' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install Wizard — <?= inst_e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= inst_e(app_url('/assets/css/app.css')) ?>">
</head>
<body class="auth-page">
<div style="width:100%;max-width:740px;">
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;justify-content:center;">
        <img src="<?= inst_e(app_url('/assets/images/default-logo.svg')) ?>" alt="SchoolDesk" style="width:40px;height:40px;border-radius:10px;">
        <div>
            <h1 style="font-size:22px;">SchoolDesk Installation Wizard</h1>
            <p style="font-size:13px;color:var(--text-muted);">Automated MySQL setup for Apache &amp; cPanel shared hosting</p>
        </div>
    </div>

    <?php if ($locked): ?>
        <div class="card">
            <div class="card-body" style="text-align:center;padding:36px;">
                <div class="badge badge-success" style="margin-bottom:12px;">Installation Locked</div>
                <h2 style="margin-bottom:8px;">SchoolDesk is already installed</h2>
                <p style="color:var(--text-muted);margin-bottom:20px;">
                    For security, the installation wizard is locked because <code>config/installed.lock</code> exists.
                    To run a fresh installation, delete <code>config/installed.lock</code> from the server filesystem.
                </p>
                <a href="<?= inst_e(app_url('/login.php')) ?>" class="btn btn-primary">Go to Login</a>
            </div>
        </div>
    <?php else: ?>
        <!-- Stepper -->
        <div style="display:grid;grid-template-columns:repeat(6,1fr);gap:8px;margin-bottom:18px;">
            <?php
            $stepLabels = [1 => 'System', 2 => 'DB Info', 3 => 'Test DB', 4 => 'Tables', 5 => 'Admin', 6 => 'Finish'];
            foreach ($stepLabels as $num => $lbl):
                $bg = $num < $step ? 'var(--success)' : ($num === $step ? 'var(--primary)' : '#CBD5E1');
                $color = $num <= $step ? '#FFFFFF' : 'var(--text-muted)';
            ?>
                <div style="text-align:center;">
                    <div style="height:6px;border-radius:99px;background:<?= $bg ?>;margin-bottom:5px;"></div>
                    <div style="font-size:11.5px;font-weight:700;color:<?= $num <= $step ? 'var(--text)' : 'var(--text-muted)' ?>;"><?= $num ?>. <?= $lbl ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title">Step <?= $step ?> of 6 — <?= inst_e($stepLabels[$step]) ?></span>
                <span class="badge badge-primary">v<?= inst_e(APP_VERSION) ?></span>
            </div>
            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= inst_e($error) ?></div>
                <?php endif; ?>

                <?php if ($step === 1): ?>
                    <p style="color:var(--text-muted);margin-bottom:16px;">Verifying PHP 8+ runtime, required extensions, and directory permissions.</p>
                    <table class="table" style="margin-bottom:18px;">
                        <thead><tr><th>Requirement</th><th>Current</th><th>Status</th></tr></thead>
                        <tbody>
                            <tr>
                                <td>PHP Version (&ge; 8.0.0)</td>
                                <td><?= inst_e(PHP_VERSION) ?></td>
                                <td><span class="badge <?= $phpOk ? 'badge-success' : 'badge-danger' ?>"><?= $phpOk ? 'Pass' : 'Fail' ?></span></td>
                            </tr>
                            <?php foreach ($extStatus as $ext => $ok): ?>
                                <tr>
                                    <td>PHP Extension: <code><?= inst_e($ext) ?></code></td>
                                    <td><?= $ok ? 'Loaded' : 'Missing' ?></td>
                                    <td><span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?>"><?= $ok ? 'Pass' : 'Fail' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td>Writable: <code>/config</code></td>
                                <td><?= $configWritable ? 'Writable' : 'Not Writable' ?></td>
                                <td><span class="badge <?= $configWritable ? 'badge-success' : 'badge-danger' ?>"><?= $configWritable ? 'Pass' : 'Fail' ?></span></td>
                            </tr>
                            <tr>
                                <td>Writable: <code>/uploads</code></td>
                                <td><?= $uploadsWritable ? 'Writable' : 'Not Writable' ?></td>
                                <td><span class="badge <?= $uploadsWritable ? 'badge-success' : 'badge-danger' ?>"><?= $uploadsWritable ? 'Pass' : 'Fail' ?></span></td>
                            </tr>
                        </tbody>
                    </table>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step1_continue">
                        <button type="submit" class="btn btn-primary" <?= $step1Passed ? '' : 'disabled' ?>>Continue to Database Setup &rarr;</button>
                    </form>

                <?php elseif ($step === 2): ?>
                    <p style="color:var(--text-muted);margin-bottom:16px;">Enter your MySQL / MariaDB database credentials (created via cPanel or phpMyAdmin).</p>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step2_save">
                        <div class="form-group">
                            <label class="form-label">Database Hostname</label>
                            <input type="text" name="db_host" class="form-control" value="<?= inst_e($dbCfg['host']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Port</label>
                            <input type="text" name="db_port" class="form-control" value="<?= inst_e($dbCfg['port']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Database Name</label>
                            <input type="text" name="db_name" class="form-control" value="<?= inst_e($dbCfg['database']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Database Username</label>
                            <input type="text" name="db_user" class="form-control" value="<?= inst_e($dbCfg['username']) ?>" required>
                        </div>
                        <div class="form-group full">
                            <label class="form-label">Database Password</label>
                            <input type="password" name="db_pass" class="form-control" value="<?= inst_e($dbCfg['password']) ?>">
                        </div>
                        <div class="form-group full" style="flex-direction:row;justify-content:space-between;">
                            <a href="<?= inst_e(app_url('/install.php?step=1')) ?>" class="btn btn-outline">&larr; Back</a>
                            <button type="submit" class="btn btn-primary">Save &amp; Test Connection &rarr;</button>
                        </div>
                    </form>

                <?php elseif ($step === 3): ?>
                    <p style="color:var(--text-muted);margin-bottom:16px;">Click below to verify that SchoolDesk can connect to <strong><?= inst_e($dbCfg['database']) ?></strong> at <strong><?= inst_e($dbCfg['host']) ?></strong>.</p>
                    <form method="post" style="display:flex;justify-content:space-between;">
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step3_test">
                        <a href="<?= inst_e(app_url('/install.php?step=2')) ?>" class="btn btn-outline">&larr; Edit Credentials</a>
                        <button type="submit" class="btn btn-primary">Test MySQL Connection &rarr;</button>
                    </form>

                <?php elseif ($step === 4): ?>
                    <div class="alert alert-success">Connection successful! MySQL Server Version: <?= inst_e($_SESSION['install_db_verified'] ?? 'Verified') ?></div>
                    <p style="color:var(--text-muted);margin-bottom:18px;">
                        Click below to automatically create all 42 normalized tables from <code>database/schema.sql</code>, insert core roles/permissions/plans, and save <code>config/db_config.php</code>.
                    </p>
                    <form method="post" style="display:flex;justify-content:space-between;" data-loading>
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step4_migrate">
                        <a href="<?= inst_e(app_url('/install.php?step=2')) ?>" class="btn btn-outline">&larr; Back</a>
                        <button type="submit" class="btn btn-primary" data-loading-text="Creating tables...">Create Database Tables &rarr;</button>
                    </form>

                <?php elseif ($step === 5): ?>
                    <div class="alert alert-success">Database tables created and configuration saved!</div>
                    <p style="color:var(--text-muted);margin-bottom:16px;">Create your primary Super Admin account to manage schools, plans, and platform settings.</p>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step5_superadmin">
                        <div class="form-group">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" placeholder="Platform Administrator" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" value="superadmin" required>
                        </div>
                        <div class="form-group full">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="superadmin@yourdomain.com" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Password (min 8 chars)</label>
                            <input type="password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                        </div>
                        <div class="form-group full">
                            <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--text-muted);cursor:pointer;">
                                <input type="checkbox" name="load_demo" value="1">
                                Optional: Import demo sample school dataset (for testing/evaluation only; leave unchecked for production)
                            </label>
                        </div>
                        <div class="form-group full" style="flex-direction:row;justify-content:flex-end;">
                            <button type="submit" class="btn btn-primary">Create Super Admin &amp; Continue &rarr;</button>
                        </div>
                    </form>

                <?php elseif ($step === 6): ?>
                    <div class="alert alert-success">Super Admin account (<strong><?= inst_e($_SESSION['install_admin_email'] ?? '') ?></strong>) is ready!</div>
                    <p style="color:var(--text-muted);margin-bottom:18px;">
                        Click below to lock the installer (<code>config/installed.lock</code>) and redirect to the SchoolDesk login screen.
                    </p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= inst_e($_SESSION['install_csrf']) ?>">
                        <input type="hidden" name="action" value="step6_finish">
                        <button type="submit" class="btn btn-success">Lock Installer &amp; Launch SchoolDesk &rarr;</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
