<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
$user = require_role('super_admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_plan') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9\-]/', '-', trim((string)($_POST['slug'] ?? ''))));
        $monthly = (float)($_POST['price_monthly'] ?? 0);
        $yearly = (float)($_POST['price_yearly'] ?? 0);
        $maxStudents = max(1, (int)($_POST['max_students'] ?? 250));
        $maxTeachers = max(1, (int)($_POST['max_teachers'] ?? 25));
        $isActive = !empty($_POST['is_active']) ? 1 : 0;
        $featuresText = trim((string)($_POST['features_text'] ?? 'All core modules'));
        $featuresJson = json_encode(['summary' => $featuresText]);

        if ($name === '' || $slug === '') {
            redirect('/super-admin/plans.php', 'danger', 'Plan name and slug are required.');
        }

        if ($id > 0) {
            $pdo->prepare(
                "UPDATE subscription_plans SET name = ?, slug = ?, price_monthly = ?, price_yearly = ?, max_students = ?, max_teachers = ?, features_json = ?, is_active = ? WHERE id = ?"
            )->execute([$name, $slug, $monthly, $yearly, $maxStudents, $maxTeachers, $featuresJson, $isActive, $id]);
            redirect('/super-admin/plans.php', 'success', 'Subscription plan updated.');
        } else {
            $pdo->prepare(
                "INSERT INTO subscription_plans (name, slug, price_monthly, price_yearly, max_students, max_teachers, features_json, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$name, $slug, $monthly, $yearly, $maxStudents, $maxTeachers, $featuresJson, $isActive]);
            redirect('/super-admin/plans.php', 'success', 'New subscription plan created.');
        }
    } elseif ($action === 'delete_plan') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$id]);
        redirect('/super-admin/plans.php', 'success', 'Subscription plan removed.');
    }
}

$plans = $pdo->query(
    "SELECT sp.*, (SELECT COUNT(*) FROM schools s WHERE s.plan_id = sp.id) AS subscriber_count
     FROM subscription_plans sp ORDER BY sp.price_monthly ASC"
)->fetchAll();

$pageTitle = 'Subscription Plans';
$activeMenu = 'plans';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Subscription Plans</h1>
        <p class="page-subtitle">Configure pricing tiers, student/teacher quotas, and plan availability for schools.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" data-modal-open="planModal"><i data-lucide="plus"></i> New Plan</button>
    </div>
</div>

<div class="grid-3">
    <?php foreach ($plans as $plan):
        $feat = json_decode((string)$plan['features_json'], true) ?: [];
        $summary = $feat['summary'] ?? (isset($feat['modules']) ? implode(', ', $feat['modules']) : 'Standard SaaS access');
    ?>
        <div class="card">
            <div class="card-header">
                <span class="card-title"><?= e($plan['name']) ?></span>
                <span class="badge <?= (int)$plan['is_active'] === 1 ? 'badge-success' : 'badge-muted' ?>"><?= (int)$plan['is_active'] === 1 ? 'Active' : 'Disabled' ?></span>
            </div>
            <div class="card-body">
                <div style="font-size:28px;font-weight:700;color:var(--primary);margin-bottom:4px;" class="tabular-nums">
                    $<?= number_format((float)$plan['price_monthly'], 2) ?><span style="font-size:13px;color:var(--text-muted);font-weight:500;">/mo</span>
                </div>
                <div style="font-size:12.5px;color:var(--text-muted);margin-bottom:14px;">$<?= number_format((float)$plan['price_yearly'], 2) ?>/year &bull; <?= (int)$plan['subscriber_count'] ?> schools subscribed</div>
                <div style="display:grid;gap:7px;font-size:13px;margin-bottom:16px;">
                    <div><strong>Max Students:</strong> <?= number_format((int)$plan['max_students']) ?></div>
                    <div><strong>Max Teachers:</strong> <?= number_format((int)$plan['max_teachers']) ?></div>
                    <div style="color:var(--text-muted);font-size:12.5px;"><?= e($summary) ?></div>
                </div>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-outline btn-sm" onclick='editPlan(<?= json_encode($plan) ?>, <?= json_encode($summary) ?>)'>Edit</button>
                    <form method="post" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_plan">
                        <input type="hidden" name="id" value="<?= (int)$plan['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Delete plan <?= e($plan['name']) ?>?">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="modal-backdrop" id="planModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <span class="modal-title" id="planModalTitle">Subscription Plan</span>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="planModal">&times;</button>
        </div>
        <form method="post" data-loading>
            <div class="modal-body form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_plan">
                <input type="hidden" name="id" id="plan_id" value="0">
                <div class="form-group">
                    <label class="form-label">Plan Name</label>
                    <input type="text" name="name" id="plan_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Slug</label>
                    <input type="text" name="slug" id="plan_slug" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Monthly Price ($)</label>
                    <input type="number" step="0.01" name="price_monthly" id="plan_monthly" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Yearly Price ($)</label>
                    <input type="number" step="0.01" name="price_yearly" id="plan_yearly" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Max Students</label>
                    <input type="number" name="max_students" id="plan_students" class="form-control" value="500" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Max Teachers</label>
                    <input type="number" name="max_teachers" id="plan_teachers" class="form-control" value="50" required>
                </div>
                <div class="form-group full">
                    <label class="form-label">Features Summary</label>
                    <input type="text" name="features_text" id="plan_features" class="form-control" value="All core modules, parent portal & PDF reports">
                </div>
                <div class="form-group full">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="is_active" id="plan_active" value="1" checked>
                        <span>Plan is active and available for assignment</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close="planModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Plan</button>
            </div>
        </form>
    </div>
</div>
<script>
function editPlan(plan, summary) {
    document.getElementById('plan_id').value = plan.id;
    document.getElementById('plan_name').value = plan.name;
    document.getElementById('plan_slug').value = plan.slug;
    document.getElementById('plan_monthly').value = plan.price_monthly;
    document.getElementById('plan_yearly').value = plan.price_yearly;
    document.getElementById('plan_students').value = plan.max_students;
    document.getElementById('plan_teachers').value = plan.max_teachers;
    document.getElementById('plan_features').value = summary;
    document.getElementById('plan_active').checked = parseInt(plan.is_active, 10) === 1;
    openModal('planModal');
}
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
