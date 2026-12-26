<?php
/** students_schedules.php - view the signed-in student's current weekly schedule. */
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

$currentYear = get_current_school_year();
$currentEnrollment = null;
if ($student && $currentYear) {
    $stmt = db()->prepare(
        'SELECT e.section_id, gl.name AS grade_name, sec.name AS section_name, sy.name AS year_name
         FROM enrollments e
         JOIN school_years sy ON sy.id = e.school_year_id
         JOIN grade_levels gl ON gl.id = e.grade_level_id
         LEFT JOIN sections sec ON sec.id = e.section_id
         WHERE e.student_id = ? AND sy.id = ?
         ORDER BY e.id DESC
         LIMIT 1'
    );
    $stmt->execute([$student['id'], $currentYear['id']]);
    $currentEnrollment = $stmt->fetch();
}

$scheduleDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$schedulesByDay = array_fill_keys($scheduleDays, []);
$hasSchedule = false;
if ($currentEnrollment && $currentEnrollment['section_id']) {
    $stmt = db()->prepare(
        'SELECT s.day_of_week, s.start_time, s.end_time, s.room, sub.name AS subject_name,
                CONCAT(t.first_name, " ", t.last_name) AS teacher_name
         FROM schedules s
         JOIN section_subjects ss ON ss.id = s.section_subject_id
         JOIN subjects sub ON sub.id = ss.subject_id
         LEFT JOIN teachers t ON t.id = ss.teacher_id
         WHERE ss.section_id = ?
         ORDER BY FIELD(s.day_of_week, "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"),
                  s.start_time, sub.name'
    );
    $stmt->execute([$currentEnrollment['section_id']]);
    foreach ($stmt->fetchAll() as $schedule) {
        $schedulesByDay[$schedule['day_of_week']][] = $schedule;
        $hasSchedule = true;
    }
}

$page_title = 'Schedules';
$active = 'student_schedules';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Weekly schedule</h2><p><?= e($currentEnrollment ? $currentEnrollment['grade_name'] . ' · ' . ($currentEnrollment['section_name'] ?: 'Section not assigned') . ' · ' . $currentEnrollment['year_name'] : 'Your current class schedule.') ?></p></div>
    <?php if ($hasSchedule): ?><a class="btn btn-outline btn-sm" href="<?= e(url('students_schedule-pdf.php')) ?>">Download PDF</a><?php endif; ?>
</div>

<?php if (!$student): ?>
    <div class="card empty-state"><h3>Student record unavailable</h3><p>This account is not linked to a student record. Please contact the school administrator for help.</p></div>
<?php elseif (!$currentYear || !$currentEnrollment): ?>
    <div class="card empty-state"><h3>No current schedule</h3><p>Your schedule will appear here when you have an enrollment for the current school year.</p></div>
<?php elseif (!$currentEnrollment['section_id']): ?>
    <div class="card empty-state"><h3>No section assigned yet</h3><p>Your class schedule will appear here after you are assigned to a section.</p></div>
<?php elseif (!$hasSchedule): ?>
    <div class="card empty-state"><h3>No schedule available yet</h3><p>Your section's weekly schedule has not been added yet.</p></div>
<?php else: ?>
    <div class="weekly-days">
        <?php foreach ($scheduleDays as $day): if (!$schedulesByDay[$day]) continue; ?>
            <section class="weekly-day" aria-labelledby="student-schedule-<?= e(strtolower($day)) ?>">
                <header class="weekly-day-header"><h4 id="student-schedule-<?= e(strtolower($day)) ?>"><?= e($day) ?></h4></header>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Time</th><th>Subject</th><th>Teacher</th><th>Room</th></tr></thead>
                    <tbody>
                    <?php foreach ($schedulesByDay[$day] as $schedule): ?>
                        <tr>
                            <td class="nowrap"><?= e(date('g:i A', strtotime($schedule['start_time']))) ?>–<?= e(date('g:i A', strtotime($schedule['end_time']))) ?></td>
                            <td><?= e($schedule['subject_name']) ?></td>
                            <td><?= e($schedule['teacher_name'] ?: 'Not assigned') ?></td>
                            <td><?= e($schedule['room'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
