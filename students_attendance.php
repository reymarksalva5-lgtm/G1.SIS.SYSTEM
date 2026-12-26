<?php
/** students_attendance.php - subject attendance history for the signed-in student. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['student']);

$stmt = db()->prepare('SELECT id, first_name FROM students WHERE user_id = ? LIMIT 1');
$stmt->execute([current_user()['id']]);
$student = $stmt->fetch();

$page_title = 'Attendance';
$active = 'student_attendance';
if (!$student) {
    http_response_code(403);
    require __DIR__ . '/includes_header.php';
    ?>
    <div class="alert alert-error" role="alert">This account is not linked to a student record. Please contact the school administrator for help.</div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

$today = date('Y-m-d');
$stmt = db()->prepare(
    'SELECT a.attendance_date, a.status, a.remarks, a.subject_id,
            sub.name AS subject_name, sy.name AS year_name,
            COALESCE(NULLIF(CONCAT_WS(" ", NULLIF(t.first_name, ""), NULLIF(t.middle_name, ""), NULLIF(t.last_name, "")), ""),
                     u.full_name, "Not recorded") AS submitted_by
     FROM attendance a
     JOIN enrollments e ON e.id = a.enrollment_id
     JOIN school_years sy ON sy.id = e.school_year_id
     LEFT JOIN subjects sub ON sub.id = a.subject_id
     LEFT JOIN users u ON u.id = a.recorded_by
     LEFT JOIN teachers t ON t.user_id = u.id
     WHERE e.student_id = ? AND a.attendance_date = ?
     ORDER BY a.attendance_date DESC, a.id DESC'
);
$stmt->execute([$student['id'], $today]);
$todayAttendance = $stmt->fetchAll();

$stmt = db()->prepare(
    'SELECT a.*, sy.name AS year_name, sub.name AS subject_name,
            COALESCE(NULLIF(CONCAT_WS(" ", NULLIF(t.first_name, ""), NULLIF(t.middle_name, ""), NULLIF(t.last_name, "")), ""),
                     u.full_name, "Not recorded") AS submitted_by
     FROM attendance a
     JOIN enrollments e ON e.id = a.enrollment_id
     JOIN school_years sy ON sy.id = e.school_year_id
     LEFT JOIN subjects sub ON sub.id = a.subject_id
     LEFT JOIN users u ON u.id = a.recorded_by
     LEFT JOIN teachers t ON t.user_id = u.id
     WHERE e.student_id = ?
     ORDER BY sub.name, sy.start_date DESC, a.attendance_date DESC, a.id DESC'
);
$stmt->execute([$student['id']]);
$recordsBySubject = [];
foreach ($stmt->fetchAll() as $record) {
    $subjectKey = $record['subject_id'] === null
        ? 'daily'
        : 'subject-' . (int) $record['subject_id'];
    if (!isset($recordsBySubject[$subjectKey])) {
        $recordsBySubject[$subjectKey] = [
            'subject_name' => $record['subject_name'] ?: 'Daily attendance (not subject-specific)',
            'records' => [],
        ];
    }
    $recordsBySubject[$subjectKey]['records'][] = $record;
}

require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Attendance</h2><p>View today's attendance and your attendance history.</p></div>
    <a class="btn btn-outline" href="<?= e(url('students_portal.php')) ?>"><?= icon('back') ?> Student portal</a>
</div>

<?php $clockNow = time(); ?>
<section class="card flush" aria-labelledby="today-attendance-title">
    <div class="card-head">
        <div><h3 id="today-attendance-title">Today's subject attendance</h3>
            <p class="muted small">Live school clock: <time id="studentAttendanceClock" class="student-attendance-clock" data-server-time="<?= $clockNow ?>" data-refresh-at="<?= strtotime('tomorrow') ?>" data-time-zone="<?= e(date_default_timezone_get()) ?>" datetime="<?= e(date(DATE_ATOM, $clockNow)) ?>"><?= e(date('l, F j, Y g:i:s A', $clockNow)) ?></time></p>
            <p class="muted small">Today's entries are saved as teachers submit them and remain in attendance history after the day rolls over.</p>
        </div>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Subject</th><th>Status</th><th>Teacher who submitted</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($todayAttendance as $record): ?>
            <tr><td><?= e($record['subject_name'] ?: 'Daily attendance (not subject-specific)') ?></td><td><?= badge($record['status']) ?></td><td><?= e($record['submitted_by']) ?></td><td><?= e($record['remarks'] ?: '—') ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$todayAttendance): ?><tr><td colspan="4" class="center muted" style="padding:30px">No attendance has been submitted today.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<div class="page-head" style="margin-top:24px">
    <div><h2>Attendance history</h2><p>Attendance is grouped by subject and includes the date, status, and submitting teacher.</p></div>
</div>
<?php if (!$recordsBySubject): ?>
    <div class="card empty-state"><p>No attendance records yet.</p></div>
<?php else: ?>
    <?php foreach ($recordsBySubject as $subject): ?>
        <section class="card flush">
            <div class="card-head"><h3><?= e($subject['subject_name']) ?></h3></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Day and date</th><th>School year</th><th>Status</th><th>Teacher who submitted</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($subject['records'] as $record): ?>
                    <tr>
                        <td><?= e(format_date($record['attendance_date'], 'l, F j, Y')) ?></td>
                        <td><?= e($record['year_name']) ?></td>
                        <td><?= badge($record['status']) ?></td>
                        <td><?= e($record['submitted_by']) ?></td>
                        <td><?= e($record['remarks'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
