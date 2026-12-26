<?php
/** schedules_faculty.php - view schedules published to the current teacher's advisory sections. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$teacherId = current_teacher_id();
$year = get_current_school_year();
$publishedSections = $teacherId && $year
    ? get_published_advisory_sections($teacherId, (int) $year['id'])
    : [];
$sectionId = get_int('section_id');
$schedule = $teacherId && $year && $sectionId
    ? get_published_advisory_schedule($teacherId, (int) $year['id'], $sectionId)
    : null;
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$schedulesByDay = array_fill_keys($days, []);
if ($schedule) {
    foreach ($schedule['schedules'] as $entry) {
        $schedulesByDay[$entry['day_of_week']][] = $entry;
    }
}

$page_title = 'My Schedules';
$active = 'faculty_schedules';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Advisory schedules</h2><p>Schedules shared by the administrator for your advisory sections.</p></div>
</div>

<?php if (!$teacherId): ?>
    <div class="alert alert-info">Your login is not linked to a teacher record yet. Please ask the administrator to link it in <strong>Teachers</strong>.</div>
<?php elseif (!$year): ?>
    <div class="alert alert-info">There is no current school year.</div>
<?php elseif ($sectionId && !$schedule): ?>
    <div class="alert alert-error" role="alert">That schedule has not been shared with your account.</div>
<?php elseif (!$publishedSections): ?>
    <div class="empty-state">No schedules have been shared for your advisory sections yet.</div>
<?php else: ?>
    <div class="card flush">
        <div class="card-head"><h3>Shared with you · S.Y. <?= e($year['name']) ?></h3></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Grade / section</th><th>Shared on</th><th class="text-right">Schedule</th></tr></thead>
                <tbody>
                <?php foreach ($publishedSections as $section): ?>
                    <tr>
                        <td class="name"><?= e($section['grade_name'] . ' – ' . $section['section_name']) ?></td>
                        <td><?= e(date('M j, Y g:i A', strtotime($section['published_at']))) ?></td>
                        <td><div class="actions" style="justify-content:flex-end">
                            <a class="btn btn-outline btn-sm" href="<?= e(url('schedules_faculty.php?section_id=' . (int) $section['id'])) ?>">View</a>
                            <a class="btn btn-sm" href="<?= e(url('schedules_faculty-pdf.php?section_id=' . (int) $section['id'])) ?>">Download PDF</a>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($schedule): ?>
        <div class="card flush">
            <div class="card-head">
                <h3><?= e($schedule['grade_name'] . ' – ' . $schedule['section_name']) ?> · <?= e($schedule['school_year_name']) ?></h3>
                <a class="btn btn-sm" href="<?= e(url('schedules_faculty-pdf.php?section_id=' . (int) $schedule['id'])) ?>">Download PDF</a>
            </div>
            <p class="muted" style="padding:0 22px">Shared by the administrator on <?= e(date('M j, Y g:i A', strtotime($schedule['published_at']))) ?>.</p>
            <div class="weekly-days">
                <?php foreach ($days as $day): ?>
                    <section class="weekly-day" aria-labelledby="faculty-day-<?= strtolower($day) ?>">
                        <div class="weekly-day-header"><h4 id="faculty-day-<?= strtolower($day) ?>"><?= e($day) ?></h4></div>
                        <?php if ($schedulesByDay[$day]): ?>
                            <div class="table-wrap">
                                <table class="table">
                                    <thead><tr><th>Time</th><th>Subject</th><th>Teacher</th><th>Room</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($schedulesByDay[$day] as $entry): ?>
                                        <tr>
                                            <td class="small nowrap"><?= e(date('g:i A', strtotime($entry['start_time'])) . ' – ' . date('g:i A', strtotime($entry['end_time']))) ?></td>
                                            <td class="name"><?= e($entry['subject_name']) ?></td>
                                            <td><?= e($entry['teacher_name'] ?: 'Not assigned') ?></td>
                                            <td><?= e($entry['room'] ?: '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="weekly-day-empty">No schedules for this day.</p>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
