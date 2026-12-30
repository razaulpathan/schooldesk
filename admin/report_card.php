<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/modules/SimplePdf.php';

$user = require_role(['school_admin', 'parent']);
$schoolId = current_school_id();
$pdo = db();

$examId = (int)($_GET['exam_id'] ?? 0);
$studentId = (int)($_GET['student_id'] ?? 0);

if ($user['role_slug'] === 'parent') {
    $parent = current_parent_record();
    $chk = $pdo->prepare("SELECT 1 FROM parent_students WHERE parent_id = ? AND student_id = ? AND school_id = ?");
    $chk->execute([(int)($parent['id'] ?? 0), $studentId, $schoolId]);
    if (!$chk->fetchColumn()) {
        render_forbidden_page('You may only view report cards for your linked children.');
    }
}

$stuStmt = $pdo->prepare(
    "SELECT s.*, c.name AS class_name, sec.name AS section_name, acs.name AS session_name,
            sch.name AS school_name, sch.address AS school_address, sch.phone AS school_phone, sch.logo_path AS school_logo
     FROM students s
     INNER JOIN schools sch ON sch.id = s.school_id
     LEFT JOIN classes c ON c.id = s.class_id
     LEFT JOIN sections sec ON sec.id = s.section_id
     LEFT JOIN academic_sessions acs ON acs.id = s.academic_session_id
     WHERE s.id = ? AND s.school_id = ? LIMIT 1"
);
$stuStmt->execute([$studentId, $schoolId]);
$student = $stuStmt->fetch();

$exStmt = $pdo->prepare("SELECT * FROM examinations WHERE id = ? AND school_id = ? LIMIT 1");
$exStmt->execute([$examId, $schoolId]);
$exam = $exStmt->fetch();

if (!$student || !$exam) {
    render_forbidden_page('Report card record not found.');
}

$mStmt = $pdo->prepare(
    "SELECT sub.name AS subject_name, sub.code, es.max_marks, es.passing_marks, m.marks_obtained, m.is_absent, m.grade, m.remarks
     FROM marks m
     INNER JOIN exam_subjects es ON es.id = m.exam_subject_id
     INNER JOIN subjects sub ON sub.id = es.subject_id
     WHERE m.exam_id = ? AND m.student_id = ? AND m.school_id = ?
     ORDER BY sub.name ASC"
);
$mStmt->execute([$examId, $studentId, $schoolId]);
$marks = $mStmt->fetchAll();

$settings = school_settings($schoolId);
$totalObtained = 0.0;
$totalMax = 0.0;
$failedAny = false;
foreach ($marks as $m) {
    $totalMax += (float)$m['max_marks'];
    if ((int)$m['is_absent'] === 1 || (float)$m['marks_obtained'] < (float)$m['passing_marks']) {
        $failedAny = true;
    }
    if ((int)$m['is_absent'] === 0) {
        $totalObtained += (float)$m['marks_obtained'];
    }
}
$pct = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 2) : 0.0;
$overallGrade = calculate_grade($pct, $settings['grading_rules']);
$passed = !$failedAny && $overallGrade['pass'] && !empty($marks);

if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $pdf = new SimplePdf('P', 'Report Card - ' . $student['admission_no']);
    $pdf->drawHeader(
        $student['school_name'],
        (string)($student['school_address'] ?? ''),
        'ACADEMIC PROGRESS REPORT CARD — ' . strtoupper($exam['name']),
        'Adm #: ' . $student['admission_no']
    );
    $pdf->addSectionTitle('Student Information');
    $pdf->addKeyValues([
        'Student Name'    => $student['first_name'] . ' ' . $student['last_name'],
        'Admission No'    => $student['admission_no'],
        'Class / Section' => ($student['class_name'] ?? '—') . ($student['section_name'] ? ' - ' . $student['section_name'] : ''),
        'Academic Session'=> $student['session_name'] ?: date('Y'),
        'Examination'     => $exam['name'],
        'Result Status'   => $passed ? 'PASS' : 'FAIL',
    ], 2);

    $rows = [];
    foreach ($marks as $m) {
        $rows[] = [
            $m['subject_name'] . ' (' . $m['code'] . ')',
            (string)(float)$m['max_marks'],
            (string)(float)$m['passing_marks'],
            (int)$m['is_absent'] ? 'ABSENT' : (string)(float)$m['marks_obtained'],
            $m['grade'] ?: '—',
            $m['remarks'] ?: '—',
        ];
    }
    $pdf->addSectionTitle('Subject-Wise Performance');
    $pdf->addTable(['Subject', 'Max', 'Pass', 'Obtained', 'Grade', 'Remarks'], $rows, [2.2, 0.7, 0.7, 0.9, 0.7, 1.8], ['L', 'R', 'R', 'R', 'C', 'L']);

    $pdf->addSectionTitle('Overall Summary');
    $pdf->addKeyValues([
        'Total Marks' => $totalObtained . ' / ' . $totalMax,
        'Percentage'  => $pct . '%',
        'Final Grade' => $overallGrade['grade'] . ' (' . $overallGrade['remark'] . ')',
        'Final Status'=> $passed ? 'PROMOTED / PASS' : 'NEEDS IMPROVEMENT / FAIL',
    ], 2);

    $pdf->addSignatureBox('Official academic transcript issued by ' . $student['school_name'], (string)($settings['authorized_signatory'] ?? 'Principal'));
    $pdf->output('ReportCard_' . $student['admission_no'] . '_' . $examId . '.pdf');
}

$pageTitle = 'Report Card — ' . $student['first_name'] . ' ' . $student['last_name'];
$activeMenu = 'exams';
require dirname(__DIR__) . '/includes/header.php';
$logo = !empty($student['school_logo']) ? app_url('/' . $student['school_logo']) : app_url('/assets/images/default-logo.svg');
$backUrl = $user['role_slug'] === 'parent' ? '/parent/exams.php?student_id=' . $studentId : '/admin/exams.php?tab=results&exam_id=' . $examId;
?>
<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Student Report Card</h1>
        <p class="page-subtitle"><?= e($exam['name']) ?> &bull; <?= e($student['first_name'] . ' ' . $student['last_name']) ?></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(app_url($backUrl)) ?>" class="btn btn-outline">&larr; Back</a>
        <a href="?exam_id=<?= $examId ?>&student_id=<?= $studentId ?>&download=pdf" class="btn btn-outline"><i data-lucide="download"></i> Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><i data-lucide="printer"></i> Print Report Card</button>
    </div>
</div>

<div class="document-sheet">
    <div style="display:flex;justify-content:space-between;align-items:center;padding-bottom:18px;border-bottom:2px solid var(--border);margin-bottom:18px;">
        <div style="display:flex;align-items:center;gap:12px;">
            <img src="<?= e($logo) ?>" alt="Logo" style="width:50px;height:50px;border-radius:11px;">
            <div>
                <h2 style="font-size:20px;"><?= e($student['school_name']) ?></h2>
                <div style="font-size:12.5px;color:var(--text-muted);"><?= e($student['school_address']) ?></div>
            </div>
        </div>
        <div style="text-align:right;">
            <div class="badge badge-primary"><?= e($exam['name']) ?></div>
            <div style="font-size:12px;color:var(--text-muted);margin-top:4px;">Session: <?= e($student['session_name'] ?: 'Current') ?></div>
        </div>
    </div>

    <div class="form-grid" style="background:#F8FAFC;padding:14px 16px;border-radius:10px;border:1px solid var(--border);margin-bottom:20px;">
        <div><strong>Student Name:</strong> <?= e($student['first_name'] . ' ' . $student['last_name']) ?></div>
        <div><strong>Admission #:</strong> <code><?= e($student['admission_no']) ?></code></div>
        <div><strong>Class &amp; Section:</strong> <?= e(($student['class_name'] ?? '—') . ($student['section_name'] ? ' - ' . $student['section_name'] : '')) ?></div>
        <div><strong>Overall Result:</strong> <span class="badge <?= $passed ? 'badge-success' : 'badge-danger' ?>"><?= $passed ? 'PASS' : 'FAIL' ?></span></div>
    </div>

    <table class="table" style="margin-bottom:22px;">
        <thead><tr><th>Subject</th><th>Max Marks</th><th>Passing</th><th>Obtained</th><th>Grade</th><th>Remarks</th></tr></thead>
        <tbody>
            <?php foreach ($marks as $m): ?>
                <tr>
                    <td style="font-weight:600;"><?= e($m['subject_name']) ?> <span style="color:var(--text-muted);font-size:12px;">(<?= e($m['code']) ?>)</span></td>
                    <td class="tabular-nums"><?= (float)$m['max_marks'] ?></td>
                    <td class="tabular-nums"><?= (float)$m['passing_marks'] ?></td>
                    <td class="tabular-nums" style="font-weight:700;"><?= (int)$m['is_absent'] ? 'Absent' : (float)$m['marks_obtained'] ?></td>
                    <td><span class="badge badge-primary"><?= e($m['grade'] ?: '—') ?></span></td>
                    <td><?= e($m['remarks'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="grid-3" style="margin-bottom:24px;">
        <div style="padding:14px;border:1px solid var(--border);border-radius:10px;text-align:center;">
            <div style="font-size:12px;color:var(--text-muted);">Total Score</div>
            <div style="font-size:20px;font-weight:700;" class="tabular-nums"><?= $totalObtained ?> / <?= $totalMax ?></div>
        </div>
        <div style="padding:14px;border:1px solid var(--border);border-radius:10px;text-align:center;">
            <div style="font-size:12px;color:var(--text-muted);">Percentage</div>
            <div style="font-size:20px;font-weight:700;" class="tabular-nums"><?= $pct ?>%</div>
        </div>
        <div style="padding:14px;border:1px solid var(--border);border-radius:10px;text-align:center;">
            <div style="font-size:12px;color:var(--text-muted);">Overall Grade</div>
            <div style="font-size:20px;font-weight:700;color:var(--primary);"><?= e($overallGrade['grade']) ?> <span style="font-size:12px;color:var(--text-muted);">(<?= e($overallGrade['remark']) ?>)</span></div>
        </div>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:flex-end;padding-top:24px;border-top:1px dashed var(--border);">
        <div style="font-size:12px;color:var(--text-muted);">Issued on <?= date('M d, Y') ?></div>
        <div style="border-top:1px solid var(--text);padding-top:6px;min-width:190px;text-align:center;font-weight:700;font-size:12.5px;">
            <?= e($settings['authorized_signatory'] ?? 'Principal') ?>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
