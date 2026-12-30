<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_role(['school_admin', 'super_admin'], true);
header('Content-Type: application/json');
$pdo = db();

if ($user['role_slug'] === 'super_admin') {
    $schools = (int)$pdo->query("SELECT COUNT(*) FROM schools")->fetchColumn();
    $active = (int)$pdo->query("SELECT COUNT(*) FROM schools WHERE is_active = 1")->fetchColumn();
    $students = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
    $revenue = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments")->fetchColumn();
    echo json_encode([
        'ok' => true,
        'role' => 'super_admin',
        'metrics' => compact('schools', 'active', 'students', 'revenue'),
    ]);
    exit;
}

$schoolId = current_school_id();
$students = $pdo->prepare("SELECT COUNT(*) FROM students WHERE school_id = ? AND status = 'active'");
$students->execute([$schoolId]);

$collected = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE school_id = ?");
$collected->execute([$schoolId]);

$pending = $pdo->prepare("SELECT COALESCE(SUM(GREATEST(0, (base_amount+late_fee_amount)-(discount_amount+scholarship_amount)-paid_amount)), 0) FROM student_fees WHERE school_id = ? AND status != 'waived'");
$pending->execute([$schoolId]);

echo json_encode([
    'ok' => true,
    'role' => 'school_admin',
    'school_id' => $schoolId,
    'metrics' => [
        'active_students' => (int)$students->fetchColumn(),
        'collected_fees'  => round((float)$collected->fetchColumn(), 2),
        'pending_fees'    => round((float)$pending->fetchColumn(), 2),
    ],
]);
