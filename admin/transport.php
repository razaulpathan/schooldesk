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
        if ($action === 'save_vehicle') {
            $vNum = strtoupper(trim((string)($_POST['vehicle_number'] ?? '')));
            $model = trim((string)($_POST['vehicle_model'] ?? ''));
            $cap = max(1, (int)($_POST['capacity'] ?? 30));
            $dName = trim((string)($_POST['driver_name'] ?? ''));
            $dPhone = trim((string)($_POST['driver_phone'] ?? ''));
            $dLic = trim((string)($_POST['driver_license'] ?? ''));
            $helper = trim((string)($_POST['helper_name'] ?? ''));
            if ($vNum === '' || $dName === '' || $dPhone === '') {
                throw new RuntimeException('Vehicle number, driver name, and driver phone are required.');
            }
            $pdo->prepare(
                "INSERT INTO transport_vehicles (school_id, vehicle_number, vehicle_model, capacity, driver_name, driver_phone, driver_license, helper_name, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')"
            )->execute([$schoolId, $vNum, $model, $cap, $dName, $dPhone, $dLic, $helper]);
            redirect('/admin/transport.php', 'success', 'Vehicle added to fleet.');
        } elseif ($action === 'save_route') {
            $name = trim((string)($_POST['route_name'] ?? ''));
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0) ?: null;
            $start = trim((string)($_POST['start_point'] ?? ''));
            $end = trim((string)($_POST['end_point'] ?? ''));
            $stops = trim((string)($_POST['stops_summary'] ?? ''));
            $fee = max(0.0, (float)($_POST['monthly_fee'] ?? 0));
            $pickup = trim((string)($_POST['pickup_time'] ?? '')) ?: null;
            $drop = trim((string)($_POST['drop_time'] ?? '')) ?: null;
            if ($name === '' || $start === '' || $end === '') {
                throw new RuntimeException('Route name, start point, and end point are required.');
            }
            $pdo->prepare(
                "INSERT INTO transport_routes (school_id, vehicle_id, route_name, start_point, end_point, stops_summary, monthly_fee, pickup_time, drop_time)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$schoolId, $vehicleId, $name, $start, $end, $stops, $fee, $pickup, $drop]);
            redirect('/admin/transport.php', 'success', 'Transport route created.');
        } elseif ($action === 'assign_student') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $routeId = (int)($_POST['route_id'] ?? 0);
            $stop = trim((string)($_POST['pickup_stop'] ?? ''));
            $startDate = trim((string)($_POST['start_date'] ?? date('Y-m-d')));
            if ($studentId <= 0 || $routeId <= 0) {
                throw new RuntimeException('Select both student and transport route.');
            }
            $pdo->prepare(
                "INSERT INTO student_transport (school_id, student_id, route_id, pickup_stop, start_date, status)
                 VALUES (?, ?, ?, ?, ?, 'active')
                 ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), pickup_stop = VALUES(pickup_stop), start_date = VALUES(start_date), status = 'active'"
            )->execute([$schoolId, $studentId, $routeId, $stop, $startDate]);
            redirect('/admin/transport.php', 'success', 'Student transport assignment saved.');
        } elseif ($action === 'remove_assignment') {
            $pdo->prepare("DELETE FROM student_transport WHERE id = ? AND school_id = ?")->execute([(int)$_POST['id'], $schoolId]);
            redirect('/admin/transport.php', 'success', 'Student removed from transport route.');
        }
    } catch (Throwable $e) {
        redirect('/admin/transport.php', 'danger', $e->getMessage());
    }
}

$vehiclesStmt = $pdo->prepare("SELECT * FROM transport_vehicles WHERE school_id = ? ORDER BY vehicle_number");
$vehiclesStmt->execute([$schoolId]);
$vehicles = $vehiclesStmt->fetchAll();

$routesStmt = $pdo->prepare(
    "SELECT tr.*, tv.vehicle_number, tv.driver_name,
            (SELECT COUNT(*) FROM student_transport st WHERE st.route_id = tr.id AND st.status = 'active') AS assigned_count
     FROM transport_routes tr
     LEFT JOIN transport_vehicles tv ON tv.id = tr.vehicle_id
     WHERE tr.school_id = ? ORDER BY tr.route_name"
);
$routesStmt->execute([$schoolId]);
$routes = $routesStmt->fetchAll();

$assignmentsStmt = $pdo->prepare(
    "SELECT st.*, s.first_name, s.last_name, s.admission_no, tr.route_name, tr.monthly_fee, tv.vehicle_number
     FROM student_transport st
     INNER JOIN students s ON s.id = st.student_id
     INNER JOIN transport_routes tr ON tr.id = st.route_id
     LEFT JOIN transport_vehicles tv ON tv.id = tr.vehicle_id
     WHERE st.school_id = ? ORDER BY tr.route_name, s.first_name"
);
$assignmentsStmt->execute([$schoolId]);
$assignments = $assignmentsStmt->fetchAll();

$stuStmt = $pdo->prepare("SELECT id, admission_no, first_name, last_name FROM students WHERE school_id = ? AND status = 'active' ORDER BY first_name");
$stuStmt->execute([$schoolId]);
$students = $stuStmt->fetchAll();

$pageTitle = 'Transport Management';
$activeMenu = 'transport';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header-row">
    <div>
        <h1 class="page-title">Transport &amp; Fleet Management</h1>
        <p class="page-subtitle">Manage vehicles, driver credentials, school bus routes, monthly fees, and student stops.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-outline" data-modal-open="vehicleModal"><i data-lucide="truck"></i> Add Vehicle</button>
        <button type="button" class="btn btn-outline" data-modal-open="routeModal"><i data-lucide="map-pin"></i> Add Route</button>
        <button type="button" class="btn btn-primary" data-modal-open="assignTransModal"><i data-lucide="user-plus"></i> Assign Student</button>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><span class="card-title">Fleet Vehicles (<?= count($vehicles) ?>)</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Vehicle #</th><th>Model / Cap</th><th>Driver</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($vehicles as $v): ?>
                        <tr>
                            <td><code><?= e($v['vehicle_number']) ?></code></td>
                            <td><?= e($v['vehicle_model'] ?: 'Bus') ?><div style="font-size:12px;color:var(--text-muted);">Capacity: <?= (int)$v['capacity'] ?> seats</div></td>
                            <td><strong><?= e($v['driver_name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($v['driver_phone']) ?></div></td>
                            <td><span class="badge badge-success"><?= e($v['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Bus Routes (<?= count($routes) ?>)</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Route</th><th>Vehicle</th><th>Monthly Fee</th><th>Riders</th></tr></thead>
                <tbody>
                    <?php foreach ($routes as $rt): ?>
                        <tr>
                            <td><strong><?= e($rt['route_name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($rt['start_point'] . ' → ' . $rt['end_point']) ?></div></td>
                            <td><?= e($rt['vehicle_number'] ?: 'Unassigned') ?></td>
                            <td class="tabular-nums" style="font-weight:600;"><?= e(format_money($rt['monthly_fee'], $schoolId)) ?></td>
                            <td><span class="badge badge-primary"><?= (int)$rt['assigned_count'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">Student Transport Assignments</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Student</th><th>Route</th><th>Vehicle</th><th>Pickup Stop</th><th>Monthly Fee</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($assignments as $as): ?>
                    <tr>
                        <td><strong><?= e($as['first_name'] . ' ' . $as['last_name']) ?></strong> (<code><?= e($as['admission_no']) ?></code>)</td>
                        <td><?= e($as['route_name']) ?></td>
                        <td><code><?= e($as['vehicle_number'] ?: '—') ?></code></td>
                        <td><?= e($as['pickup_stop'] ?: '—') ?></td>
                        <td class="tabular-nums"><?= e(format_money($as['monthly_fee'], $schoolId)) ?></td>
                        <td>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove_assignment">
                                <input type="hidden" name="id" value="<?= (int)$as['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="vehicleModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Add Vehicle</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="vehicleModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_vehicle">
                <div class="form-group"><label class="form-label">Vehicle Reg. Number *</label><input type="text" name="vehicle_number" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Vehicle Model</label><input type="text" name="vehicle_model" class="form-control"></div>
                <div class="form-group"><label class="form-label">Seating Capacity</label><input type="number" name="capacity" class="form-control" value="35"></div>
                <div class="form-group"><label class="form-label">Driver Name *</label><input type="text" name="driver_name" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Driver Phone *</label><input type="text" name="driver_phone" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Driver License</label><input type="text" name="driver_license" class="form-control"></div>
                <div class="form-group full"><label class="form-label">Bus Attendant / Helper</label><input type="text" name="helper_name" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="vehicleModal">Cancel</button><button type="submit" class="btn btn-primary">Save Vehicle</button></div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="routeModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Create Bus Route</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="routeModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_route">
                <div class="form-group"><label class="form-label">Route Name *</label><input type="text" name="route_name" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Vehicle</label><select name="vehicle_id" class="form-select"><option value="">-- Optional --</option><?php foreach ($vehicles as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['vehicle_number']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label">Start Point *</label><input type="text" name="start_point" class="form-control" required></div>
                <div class="form-group"><label class="form-label">End Point *</label><input type="text" name="end_point" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Monthly Fee</label><input type="number" step="0.01" name="monthly_fee" class="form-control" value="80.00"></div>
                <div class="form-group"><label class="form-label">Pickup / Drop Time</label><div style="display:flex;gap:6px;"><input type="time" name="pickup_time" class="form-control"><input type="time" name="drop_time" class="form-control"></div></div>
                <div class="form-group full"><label class="form-label">Stops Summary</label><input type="text" name="stops_summary" class="form-control" placeholder="Stop A -> Stop B -> Campus"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="routeModal">Cancel</button><button type="submit" class="btn btn-primary">Save Route</button></div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="assignTransModal">
    <div class="modal-dialog">
        <div class="modal-header"><span class="modal-title">Assign Student to Transport</span><button type="button" class="btn btn-ghost btn-sm" data-modal-close="assignTransModal">&times;</button></div>
        <form method="post">
            <div class="modal-body form-grid">
                <?= csrf_field() ?><input type="hidden" name="action" value="assign_student">
                <div class="form-group full"><label class="form-label">Student *</label><select name="student_id" class="form-select" required><?php foreach ($students as $st): ?><option value="<?= (int)$st['id'] ?>"><?= e($st['first_name'] . ' ' . $st['last_name'] . ' (' . $st['admission_no'] . ')') ?></option><?php endforeach; ?></select></div>
                <div class="form-group full"><label class="form-label">Route *</label><select name="route_id" class="form-select" required><?php foreach ($routes as $rt): ?><option value="<?= (int)$rt['id'] ?>"><?= e($rt['route_name']) ?> (<?= e(format_money($rt['monthly_fee'], $schoolId)) ?>/mo)</option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label">Pickup Stop</label><input type="text" name="pickup_stop" class="form-control"></div>
                <div class="form-group"><label class="form-label">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline" data-modal-close="assignTransModal">Cancel</button><button type="submit" class="btn btn-primary">Assign Transport</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
