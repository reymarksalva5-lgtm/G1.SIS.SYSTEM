<?php
/** students_grades.php - view the signed-in student's enrollment and grade history. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['student']);

$stmt = db()->prepare(
    'SELECT id
     FROM students
     WHERE user_id = ?
     LIMIT 1'
);
$stmt->execute([current_user()['id']]);
$student = $stmt->fetch();
if (!$student) {
    http_response_code(403);
    $page_title = 'Grades';
    $active = 'student_grades';
    require __DIR__ . '/includes_header.php';
    ?>
    <div class="alert alert-error" role="alert">This account is not linked to a student record. Please contact the school administrator for help.</div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

$stmt = db()->prepare(
    'SELECT e.id, e.grade_level_id, e.status, e.enrolled_on,
            sy.name AS year_name, sy.start_date,
            gl.name AS grade_name, sec.name AS section_name
     FROM enrollments e
     JOIN school_years sy ON sy.id = e.school_year_id
     JOIN grade_levels gl ON gl.id = e.grade_level_id
     LEFT JOIN sections sec ON sec.id = e.section_id
     WHERE e.student_id = ?
     ORDER BY sy.start_date DESC, e.id DESC'
);
$stmt->execute([$student['id']]);
$enrollments = $stmt->fetchAll();

$gradesByEnrollment = [];
$subjectsByEnrollment = [];
$attendanceByEnrollment = [];
foreach ($enrollments as $enrollment) {
    $enrollmentId = (int) $enrollment['id'];
    $stmt = db()->prepare(
        'SELECT DISTINCT sub.id, sub.code, sub.name
         FROM subjects sub
         WHERE sub.id IN (SELECT subject_id FROM grade_level_subjects WHERE grade_level_id = ?)
            OR sub.id IN (SELECT subject_id FROM grades WHERE enrollment_id = ?)
         ORDER BY sub.name'
    );
    $stmt->execute([$enrollment['grade_level_id'], $enrollmentId]);
    $subjectsByEnrollment[$enrollmentId] = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT subject_id, quarter, grade FROM grades WHERE enrollment_id = ? ORDER BY subject_id, quarter');
    $stmt->execute([$enrollmentId]);
    foreach ($stmt->fetchAll() as $grade) {
        $gradesByEnrollment[$enrollmentId][$grade['subject_id']][(int) $grade['quarter']] = (float) $grade['grade'];
    }

    $stmt = db()->prepare(
        'SELECT a.subject_id, COALESCE(sub.name, "Daily attendance (not subject-specific)") AS subject_name,
                a.status, COUNT(*) AS total
         FROM attendance a
         LEFT JOIN subjects sub ON sub.id = a.subject_id
         WHERE a.enrollment_id = ?
         GROUP BY a.subject_id, sub.name, a.status
         ORDER BY sub.name'
    );
    $stmt->execute([$enrollmentId]);
    $attendanceByEnrollment[$enrollmentId] = [];
    foreach ($stmt->fetchAll() as $attendanceCount) {
        $subjectKey = $attendanceCount['subject_id'] === null
            ? 'daily'
            : 'subject-' . (int) $attendanceCount['subject_id'];
        if (!isset($attendanceByEnrollment[$enrollmentId][$subjectKey])) {
            $attendanceByEnrollment[$enrollmentId][$subjectKey] = [
                'subject_name' => $attendanceCount['subject_name'],
                'statuses' => array_fill_keys(['present', 'absent', 'late', 'excused'], 0),
            ];
        }
        $attendanceByEnrollment[$enrollmentId][$subjectKey]['statuses'][$attendanceCount['status']] = (int) $attendanceCount['total'];
    }
}

$page_title = 'Grades';
$active = 'student_grades';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Enrollment and grades</h2><p>Your enrollment history, quarterly grades, and attendance summaries.</p></div>
</div>
<?php if (!$enrollments): ?>
    <div class="card empty-state"><h3>No enrollment records yet</h3><p>Your enrollment and grades will appear here after the school registers you.</p></div>
<?php endif; ?>
<?php foreach ($enrollments as $enrollment): ?>
    <?php
    $enrollmentId = (int) $enrollment['id'];
    $subjects = $subjectsByEnrollment[$enrollmentId] ?? [];
    $grades = $gradesByEnrollment[$enrollmentId] ?? [];
    $attendanceSubjects = $attendanceByEnrollment[$enrollmentId] ?? [];
    $finals = [];
    $complete = true;
    foreach ($subjects as $subject) {
        $quarterGrades = $grades[$subject['id']] ?? [];
        $finals[$subject['id']] = average($quarterGrades);
        if (count($quarterGrades) < 4) $complete = false;
    }
    $generalAverage = average(array_filter($finals, fn($grade) => $grade !== null));
    ?>
    <article class="card student-year-card">
        <div class="card-head">
            <div><h3>S.Y. <?= e($enrollment['year_name']) ?> · <?= e($enrollment['grade_name']) ?><?= $enrollment['section_name'] ? ' – ' . e($enrollment['section_name']) : '' ?></h3>
                <span class="muted small">Enrolled <?= e(format_date($enrollment['enrolled_on'])) ?></span></div>
            <?= badge($enrollment['status']) ?>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Subject</th><th class="center">Q1</th><th class="center">Q2</th><th class="center">Q3</th><th class="center">Q4</th><th class="center"><?= $complete ? 'Final' : 'Average' ?></th><th>Remarks</th></tr></thead>
            <tbody>
            <?php foreach ($subjects as $subject): $quarterGrades = $grades[$subject['id']] ?? []; $final = $finals[$subject['id']]; ?>
                <tr><td><?= e($subject['name']) ?></td>
                    <?php for ($quarter = 1; $quarter <= 4; $quarter++): ?>
                        <td class="num"><?= isset($quarterGrades[$quarter]) ? e(rtrim(rtrim(number_format($quarterGrades[$quarter], 2), '0'), '.')) : '—' ?></td>
                    <?php endfor; ?>
                    <td class="num"><?= $final !== null ? number_format($final, 2) : '—' ?></td>
                    <td class="small"><?= $final === null ? 'Not yet graded' : e(grade_descriptor($final)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($subjects): ?>
                <tr><td><strong>General average</strong></td><td colspan="4"></td><td class="num"><strong><?= $generalAverage !== null ? number_format($generalAverage, 2) : '—' ?></strong></td><td class="small"><?= e(grade_descriptor($generalAverage)) ?></td></tr>
            <?php else: ?>
                <tr><td colspan="7" class="center muted">No subjects are set up for this enrollment yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table></div>
        <?php if (!$complete && $subjects): ?><p class="muted small" style="margin:10px 0 0">Averages are provisional until all available quarter grades are recorded.</p><?php endif; ?>
        <div class="student-attendance-summary">
            <strong>Attendance sessions by subject</strong>
            <?php if ($attendanceSubjects): ?>
                <?php foreach ($attendanceSubjects as $attendanceSubject): $counts = $attendanceSubject['statuses']; $subjectTotal = array_sum($counts); ?>
                    <div class="student-attendance-subject">
                        <strong><?= e($attendanceSubject['subject_name']) ?></strong>
                        <?php foreach ($counts as $attendanceStatus => $count): ?><span><?= e(ucfirst($attendanceStatus)) ?>: <?= (int) $count ?></span><?php endforeach; ?>
                        <span>Rate: <?= $subjectTotal ? round(($counts['present'] + $counts['late']) / $subjectTotal * 100) . '%' : '—' ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <span>No attendance records yet.</span>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
