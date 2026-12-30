<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_role(['school_admin', 'teacher'], true);
$schoolId = current_school_id();
$pdo = db();
header('Content-Type: application/json');

$q = trim((string)($_GET['q'] ?? ''));
$classId = (int)($_GET['class_id'] ?? 0);

$where = ['s.school_id = ?', "s.status = 'active'"];
$params = [$schoolId];

if ($user['role_slug'] === 'teacher') {
    $teacher = current_teacher_record();
    $secs = $teacher ? teacher_assigned_sections((int)$teacher['id'], $schoolId) : [];
    $secIds = array_map(fn($r) => (int)$r['section_id'], $secs);
    if (empty($secIds)) {
        echo json_encode(['ok' => true, 'students' => []]);
        exit;
    }
    $in = implode(',', array_fill(0, count($secIds), '?'));
    $where[] = "s.section_id IN ({$in})";
    $params = array_merge($params, $secIds);
}

if ($classId > 0) {
    $where[] = 's.class_id = ?';
    $params[] = $classId;
}
if ($q !== '') {
    $where[] = '(s.first_name LIKE ? OR s.last_name LIKE ? OR s.admission_no LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like);
}

$sql = "SELECT s.id, s.admission_no, s.first_name, s.last_name, s.class_id, s.section_id, c.name AS class_name, sec.name AS section_name
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
        LEFT JOIN sections sec ON sec.id = s.section_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY s.first_name, s.last_name LIMIT 50";
$st = $pdo->prepare($sql);
$st->execute($params);

echo json_encode(['ok' => true, 'students' => $st->fetchAll()]);
