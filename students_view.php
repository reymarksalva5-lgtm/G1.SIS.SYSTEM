<?php
/** students_view.php - one student's profile, enrollment history, attendance and grades overview. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$id = get_int('id');
$stmt = db()->prepare('SELECT s.*, gd.full_name AS g_name, gd.relationship AS g_rel, gd.phone AS g_phone, gd.email AS g_email, gd.occupation AS g_job
                       FROM students s JOIN guardians gd ON gd.id = s.guardian_id WHERE s.id = ?');
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) {
    flash('error', 'Student not found.');
    redirect('students_index.php');
}

// Enrollment history (newest first) with grade-card numbers
$stmt = db()->prepare(
    'SELECT e.*, sy.name AS year_name, g.name AS grade_name, sec.name AS section_name,
            (SELECT ROUND(AVG(q.fg), 2) FROM (
                SELECT enrollment_id, subject_id, AVG(grade) AS fg FROM grades GROUP BY enrollment_id, subject_id
             ) q WHERE q.enrollment_id = e.id) AS general_average
     FROM enrollments e
     JOIN school_years sy ON sy.id = e.school_year_id
     JOIN grade_levels g ON g.id = e.grade_level_id
     LEFT JOIN sections sec ON sec.id = e.section_id
     WHERE e.student_id = ? ORDER BY sy.start_date DESC');
$stmt->execute([$id]);
$history = $stmt->fetchAll();

// Teachers may only open students from their own sections
if (user_has_role('teacher')) {
    $allowed = false;
    foreach ($history as $h) {
        if ($h['section_id'] && can_access_section((int) $h['section_id'])) { $allowed = true; break; }
    }
    if (!$allowed) {
        http_response_code(403);
        flash('error', 'You can only view students in your own sections.');
        redirect('students_index.php');
    }
}

$current = get_current_school_year();
$currentEnrollment = null;
foreach ($history as $h) {
    if ($current && (int) $h['school_year_id'] === (int) $current['id']) { $currentEnrollment = $h; }
}

// Attendance totals for the current enrollment
$att = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
if ($currentEnrollment) {
    $stmt = db()->prepare('SELECT status, COUNT(*) c FROM attendance WHERE enrollment_id = ? GROUP BY status');
    $stmt->execute([$currentEnrollment['id']]);
    foreach ($stmt->fetchAll() as $row) { $att[$row['status']] = (int) $row['c']; }
}
$attTotal = array_sum($att);
$canEdit = user_has_role('admin', 'registrar');

$page_title = 'Student profile';
$active = 'students';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <a class="btn btn-outline" href="<?= e(url('students_index.php')) ?>"><?= icon('back') ?> All students</a>
    <?php if ($canEdit): ?>
    <div class="actions">
        <a class="btn btn-outline" href="<?= e(url('students_form.php?id=' . $s['id'])) ?>"><?= icon('edit') ?> Edit</a>
        <?php if (!$currentEnrollment && $s['status'] === 'active'): ?>
            <a class="btn" href="<?= e(url('enrollment_form.php?student_id=' . $s['id'])) ?>"><?= icon('enrollment') ?> Enroll</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="profile-head">
        <div class="profile-avatar"><?= e(initials($s['first_name'] . ' ' . $s['last_name'])) ?></div>
        <div><h2><?= e(person_name_natural($s)) ?></h2>
            <p class="muted" style="margin:0"><?= e($s['student_no']) ?> · <?= badge($s['status']) ?>
            <?php if ($currentEnrollment): ?> · <?= e($currentEnrollment['grade_name']) ?><?= $currentEnrollment['section_name'] ? ' – ' . e($currentEnrollment['section_name']) : '' ?><?php endif; ?></p></div>
    </div>
</div>

<div class="grid-2" style="margin-bottom:22px">
    <div class="card"><div class="card-head"><h3>Personal information</h3></div>
        <dl class="dl">
            <div><dt>LRN</dt><dd><?= e($s['lrn'] ?: '—') ?></dd></div>
            <div><dt>Sex</dt><dd><?= e($s['sex']) ?></dd></div>
            <div><dt>Birth date</dt><dd><?= e(format_date($s['birth_date'])) ?> (<?= age_from($s['birth_date']) ?> yrs)</dd></div>
            <div><dt>Place of birth</dt><dd><?= e($s['birth_place'] ?: '—') ?></dd></div>
            <div style="grid-column:1/-1"><dt>Address</dt><dd><?= e($s['address']) ?></dd></div>
        </dl></div>
    <div class="card"><div class="card-head"><h3>Parent / guardian</h3></div>
        <dl class="dl">
            <div><dt>Name</dt><dd><?= e($s['g_name']) ?></dd></div>
            <div><dt>Relationship</dt><dd><?= e($s['g_rel']) ?></dd></div>
            <div><dt>Phone</dt><dd><?= e($s['g_phone']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($s['g_email'] ?: '—') ?></dd></div>
            <div><dt>Occupation</dt><dd><?= e($s['g_job'] ?: '—') ?></dd></div>
        </dl></div>
</div>

<?php if ($currentEnrollment): ?>
<div class="card"><div class="card-head"><h3>Attendance sessions · S.Y. <?= e($current['name']) ?></h3>
        <a class="btn btn-outline btn-sm" href="<?= e(url('attendance_history.php?enrollment_id=' . $currentEnrollment['id'])) ?>">Full history</a></div>
    <div class="mini-stats">
        <div class="mini"><b><?= $att['present'] ?></b><small>Present</small></div>
        <div class="mini"><b><?= $att['absent'] ?></b><small>Absent</small></div>
        <div class="mini"><b><?= $att['late'] ?></b><small>Late</small></div>
        <div class="mini"><b><?= $att['excused'] ?></b><small>Excused</small></div>
        <div class="mini"><b><?= $attTotal ? round(($att['present'] + $att['late']) / $attTotal * 100) . '%' : '—' ?></b><small>Attendance rate</small></div>
    </div></div>
<?php endif; ?>

<div class="card flush"><div class="card-head"><h3>Enrollment &amp; academic history</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>School year</th><th>Grade</th><th>Section</th><th>Status</th><th class="center">General average</th><th class="text-right">Report card</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr><td class="name"><?= e($h['year_name']) ?></td><td><?= e($h['grade_name']) ?></td><td><?= e($h['section_name'] ?: '—') ?></td>
                <td><?= badge($h['status']) ?></td>
                <td class="center"><?= $h['general_average'] !== null ? e(number_format((float) $h['general_average'], 2)) : '—' ?></td>
                <td class="text-right"><a class="btn btn-outline btn-sm" href="<?= e(url('grades_report_card.php?enrollment_id=' . $h['id'])) ?>">View</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="6" class="muted center" style="padding:28px">Not enrolled in any school year yet.</td></tr><?php endif; ?>
        </tbody></table></div></div>
<?php require __DIR__ . '/includes_footer.php'; ?>
