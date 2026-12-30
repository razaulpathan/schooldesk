<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_role(['school_admin', 'teacher', 'parent'], true);
$schoolId = current_school_id();
$pdo = db();
header('Content-Type: application/json');

$sectionId = (int)($_GET['section_id'] ?? 0);
$teacherId = (int)($_GET['teacher_id'] ?? 0);

if ($user['role_slug'] === 'teacher') {
    $t = current_teacher_record();
    $teacherId = (int)($t['id'] ?? 0);
    $sectionId = 0;
} elseif ($user['role_slug'] === 'parent') {
    $parent = current_parent_record();
    $children = $parent ? parent_children((int)$parent['id'], $schoolId) : [];
    $allowedSecIds = array_map(fn($c) => (int)$c['section_id'], $children);
    if (!in_array($sectionId, $allowedSecIds, true)) {
        $sectionId = $allowedSecIds[0] ?? 0;
    }
    $teacherId = 0;
}

if ($teacherId > 0) {
    $st = $pdo->prepare(
        "SELECT tt.*, sub.name AS subject_name, c.name AS class_name, sec.name AS section_name
         FROM timetable tt
         LEFT JOIN subjects sub ON sub.id = tt.subject_id
         INNER JOIN classes c ON c.id = tt.class_id
         INNER JOIN sections sec ON sec.id = tt.section_id
         WHERE tt.school_id = ? AND tt.teacher_id = ?
         ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
    );
    $st->execute([$schoolId, $teacherId]);
} else {
    $st = $pdo->prepare(
        "SELECT tt.*, sub.name AS subject_name, CONCAT(t.first_name,' ',t.last_name) AS teacher_name
         FROM timetable tt
         LEFT JOIN subjects sub ON sub.id = tt.subject_id
         LEFT JOIN teachers t ON t.id = tt.teacher_id
         WHERE tt.school_id = ? AND tt.section_id = ?
         ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
    );
    $st->execute([$schoolId, $sectionId]);
}

echo json_encode(['ok' => true, 'slots' => $st->fetchAll()]);
