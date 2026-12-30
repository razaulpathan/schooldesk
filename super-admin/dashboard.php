<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('super_admin');
$pdo = db();

$totalSchools = (int)$pdo->query("SELECT COUNT(*) FROM schools")->fetchColumn();
$activeSchools = (int)$pdo->query("SELECT COUNT(*) FROM schools WHERE is_active = 1")->fetchColumn();
$totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
$totalTeachers = (int)$pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'active'")->fetchColumn();
$totalPlatformFees = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments")->fetchColumn();
$activePlans = (int)$pdo->query("SELECT COUNT(*) FROM subscription_plans WHERE is_active = 1")->fetchColumn();

$schoolsOverview = $pdo->query(
    "SELECT s.*, sp.name AS plan_name, sp.price_monthly,
            (SELECT COUNT(*) FROM students st WHERE st.school_id = s.id AND st.status = 'active') AS student_count,
            (SELECT COUNT(*) FROM teachers te WHERE te.school_id = s.id AND te.status = 'active') AS teacher_count,
            (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.school_id = s.id) AS fees_collected
     FROM schools s
     LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
     ORDER BY s.created_at DESC
     LIMIT 10"
)->fetchAll();

// Chart 1: Students & Teachers per school
$schoolNames = [];
$schoolStudents = [];
$schoolCollected = [];
foreach ($schoolsOverview as $sc) {
    $schoolNames[] = $sc['name'];
    $schoolStudents[] = (int)$sc['student_count'];
    $schoolCollected[] = round((float)$sc['fees_collected'], 2);
}

// Chart 2: Plan distribution
$planStats = $pdo->query(
    "SELECT COALESCE(sp.name, 'Unassigned') AS plan_name, COUNT(s.id) AS cnt
     FROM schools s
     LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
     GROUP BY sp.id, sp.name"
)->fetchAll();

$pageTitle = 'Platform Analytics';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Platform Overview</h1>
        <p class="page-subtitle">Real-time multi-tenant metrics across all registered schools on SchoolDesk.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url('/super-admin/schools.php')) ?>" class="btn btn-primary">
            <i data-lucide="plus"></i> Register School
        </a>
    </div>
</div>

<div class="grid-4">
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Registered Schools</div>
            <div class="kpi-value"><?= $totalSchools ?></div>
            <div class="kpi-meta"><span style="color:var(--success);font-weight:600;"><?= $activeSchools ?> active</span> &bull; <?= $totalSchools - $activeSchools ?> inactive</div>
        </div>
        <div class="kpi-icon primary"><i data-lucide="building-2"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Platform Students</div>
            <div class="kpi-value"><?= $totalStudents ?></div>
            <div class="kpi-meta">Active enrollments across tenants</div>
        </div>
        <div class="kpi-icon secondary"><i data-lucide="graduation-cap"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Platform Teachers</div>
            <div class="kpi-value"><?= $totalTeachers ?></div>
            <div class="kpi-meta"><?= $activePlans ?> active subscription plans</div>
        </div>
        <div class="kpi-icon info"><i data-lucide="briefcase"></i></div>
    </div>
    <div class="kpi-card">
        <div>
            <div class="kpi-label">Total Fee Volume</div>
            <div class="kpi-value">$<?= number_format($totalPlatformFees, 2) ?></div>
            <div class="kpi-meta">Processed across all schools</div>
        </div>
        <div class="kpi-icon success"><i data-lucide="wallet"></i></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <span class="card-title">Students &amp; Fee Volume by School</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="schoolVolumeChart"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Schools by Subscription Plan</span>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="planDistChart"></canvas></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">Recent School Tenants</span>
        <a href="<?= e(app_url('/super-admin/schools.php')) ?>" class="btn btn-outline btn-sm">Manage All Schools</a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>School</th>
                    <th>Code</th>
                    <th>Plan</th>
                    <th>Students</th>
                    <th>Teachers</th>
                    <th>Fees Collected</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($schoolsOverview)): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px;">No schools registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($schoolsOverview as $sc): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600;"><?= e($sc['name']) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= e($sc['email']) ?></div>
                            </td>
                            <td><code><?= e($sc['code']) ?></code></td>
                            <td><span class="badge badge-primary"><?= e($sc['plan_name'] ?? 'Custom') ?></span></td>
                            <td class="tabular-nums"><?= (int)$sc['student_count'] ?></td>
                            <td class="tabular-nums"><?= (int)$sc['teacher_count'] ?></td>
                            <td class="tabular-nums" style="font-weight:600;">$<?= number_format((float)$sc['fees_collected'], 2) ?></td>
                            <td>
                                <?php if ((int)$sc['is_active'] === 1): ?>
                                    <span class="badge badge-success">Active (<?= e($sc['subscription_status']) ?>)</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Inactive</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const names = <?= json_encode($schoolNames) ?>;
    const students = <?= json_encode($schoolStudents) ?>;
    const collected = <?= json_encode($schoolCollected) ?>;
    const planLabels = <?= json_encode(array_column($planStats, 'plan_name')) ?>;
    const planCounts = <?= json_encode(array_map('intval', array_column($planStats, 'cnt'))) ?>;

    if (document.getElementById('schoolVolumeChart')) {
        new Chart(document.getElementById('schoolVolumeChart'), {
            type: 'bar',
            data: {
                labels: names.length ? names : ['No Schools'],
                datasets: [
                    { label: 'Active Students', data: students.length ? students : [0], backgroundColor: '#635BFF', borderRadius: 6 },
                    { label: 'Fees Collected ($)', data: collected.length ? collected : [0], backgroundColor: '#2563EB', borderRadius: 6 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });
    }

    if (document.getElementById('planDistChart')) {
        new Chart(document.getElementById('planDistChart'), {
            type: 'doughnut',
            data: {
                labels: planLabels.length ? planLabels : ['None'],
                datasets: [{ data: planCounts.length ? planCounts : [0], backgroundColor: ['#635BFF', '#2563EB', '#16A34A', '#D97706'] }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });
    }
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
