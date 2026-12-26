<?php
/** attendance_index.php - faculty record attendance for their assigned subjects. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$year = get_current_school_year();
$yearId = (int) ($year['id'] ?? 0);
$teacherId = current_teacher_id();
$attendanceSchema = db()->query(
    'SELECT
        EXISTS(SELECT 1 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "attendance" AND COLUMN_NAME = "subject_id") AS has_subject_column,
        EXISTS(SELECT 1 FROM information_schema.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "attendance"
                 AND INDEX_NAME = "uq_attendance_once" AND NON_UNIQUE = 0) AS has_daily_unique_key,
        EXISTS(SELECT 1 FROM information_schema.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "attendance"
                 AND INDEX_NAME = "uq_attendance_subject_once" AND NON_UNIQUE = 0) AS has_subject_unique_key'
)->fetch();
$subjectAttendanceSchemaReady = !empty($attendanceSchema['has_subject_column'])
    && empty($attendanceSchema['has_daily_unique_key'])
    && !empty($attendanceSchema['has_subject_unique_key']);

$allowedSectionIds = $teacherId ? teacher_section_ids($teacherId, $yearId) : [];
$sections = array_values(array_filter(get_sections($yearId), fn($s) => in_array((int) $s['id'], $allowedSectionIds, true)));
$sectionId = is_post() ? post_int('section_id') : get_int('section_id');
if (!$sectionId && $sections) $sectionId = (int) $sections[0]['id'];
$section = null;
foreach ($sections as $s) if ((int) $s['id'] === $sectionId) $section = $s;

$sectionSubjects = [];
if ($section && $teacherId) {
    $stmt = db()->prepare('SELECT ss.subject_id, sub.name AS subject_name
                           FROM section_subjects ss JOIN subjects sub ON sub.id = ss.subject_id
                           WHERE ss.section_id = ? AND ss.teacher_id = ? ORDER BY sub.name');
    $stmt->execute([$sectionId, $teacherId]);
    $sectionSubjects = $stmt->fetchAll();
}
$subjectId = is_post() ? post_int('subject_id') : get_int('subject_id');
if (!$subjectId && $sectionSubjects) $subjectId = (int) $sectionSubjects[0]['subject_id'];
$subject = null;
foreach ($sectionSubjects as $sectionSubject) {
    if ((int) $sectionSubject['subject_id'] === $subjectId) $subject = $sectionSubject;
}
if (!$subject && !is_post() && $sectionSubjects) {
    $subject = $sectionSubjects[0];
    $subjectId = (int) $subject['subject_id'];
}

$date = is_post() ? post_str('date') : (get_str('date') ?: date('Y-m-d'));
$dateOk = valid_date($date) && $date <= date('Y-m-d');
$statuses = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused'];

$students = [];
if ($section && $subject) {
    $stmt = db()->prepare('SELECT e.id AS enrollment_id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix
                           FROM enrollments e JOIN students s ON s.id = e.student_id WHERE e.section_id = ? AND e.status = "enrolled" ORDER BY s.last_name, s.first_name');
    $stmt->execute([$sectionId]);
    $students = $stmt->fetchAll();
}

$errors = [];
if (!$subjectAttendanceSchemaReady) {
    $errors[] = 'Subject attendance is not enabled in the database. Import database/migration_subject_attendance.sql into cent_sis before recording attendance.';
}
if (is_post()) {
    verify_csrf();
    if (!$section) $errors[] = 'You cannot record attendance for that section.';
    if (!$subject) $errors[] = 'Choose a subject assigned to you in this section.';
    if (!$dateOk) $errors[] = 'Choose a valid date that is not in the future.';
    $status = $_POST['status'] ?? null;
    if (!is_array($status)) {
        $status = [];
        $errors[] = 'Choose a valid attendance status for every student.';
    }
    foreach ($students as $st) {
        $enrollmentId = $st['enrollment_id'];
        $submittedStatus = $status[$enrollmentId] ?? null;
        if (!is_string($submittedStatus) || !isset($statuses[$submittedStatus])) {
            $errors[] = 'Choose a valid attendance status for every student.';
            break;
        }
    }
    if (!$errors) {
        $remarks = (array) ($_POST['remarks'] ?? []);
        $pdo = db();
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO attendance (enrollment_id, subject_id, attendance_date, status, remarks, recorded_by) VALUES (?,?,?,?,?,?)
                               ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), recorded_by = VALUES(recorded_by)');
        $n = 0;
        foreach ($students as $st) {
            $s = $status[$st['enrollment_id']];
            $note = mb_substr(trim((string) ($remarks[$st['enrollment_id']] ?? '')), 0, 150);
            $stmt->execute([$st['enrollment_id'], $subjectId, $date, $s, $note ?: null, current_user()['id']]);
            $n++;
        }
        $pdo->commit();
        log_activity('Attendance recorded', "{$section['grade_name']} {$section['name']} · {$subject['subject_name']} · " . format_date($date) . " ($n students)");
        flash('success', 'Attendance saved for ' . $subject['subject_name'] . ' on ' . format_date($date, 'l, M j, Y') . '.');
        redirect("attendance_index.php?section_id=$sectionId&subject_id=$subjectId&date=$date");
    }
}

$existing = [];
if ($students && $subject && $dateOk && $subjectAttendanceSchemaReady) {
    $ids = array_column($students, 'enrollment_id');
    $stmt = db()->prepare('SELECT enrollment_id, status, remarks FROM attendance WHERE attendance_date = ? AND subject_id = ? AND enrollment_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->execute(array_merge([$date, $subjectId], $ids));
    foreach ($stmt->fetchAll() as $r) $existing[$r['enrollment_id']] = $r;
}

$page_title = 'Attendance';
$active = 'attendance';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Subject attendance</h2><p>Different subjects are saved separately. Saving again for the same subject and date updates only that subject's record.</p></div>
    <a class="btn btn-outline" href="<?= e(url('attendance_summary.php')) ?>">Attendance summary</a></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="card flush">
    <form class="filters" method="get">
        <div class="field"><label for="section_id">Section</label><select id="section_id" name="section_id" data-autosubmit><?php foreach ($sections as $s): ?><option value="<?= $s['id'] ?>"<?= selected($sectionId, $s['id']) ?>><?= e($s['grade_name'] . ' – ' . $s['name']) ?></option><?php endforeach; ?></select></div>
        <?php if ($sectionSubjects): ?><div class="field"><label for="subject_id">Subject</label><select id="subject_id" name="subject_id" data-autosubmit><?php foreach ($sectionSubjects as $sectionSubject): ?><option value="<?= (int) $sectionSubject['subject_id'] ?>"<?= selected($subjectId, $sectionSubject['subject_id']) ?>><?= e($sectionSubject['subject_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="field"><label for="date">Date</label><input type="date" id="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="field" style="flex:0 0 auto"><button class="btn btn-outline" type="submit">Load</button></div>
    </form>
    <?php if (!$section): ?>
        <div class="empty-state">You have no assigned sections this school year.</div>
    <?php elseif (!$subjectAttendanceSchemaReady): ?>
        <div class="empty-state">Subject attendance cannot be recorded until the database migration is applied.</div>
    <?php elseif (!$subject): ?>
        <div class="empty-state">No subjects are assigned to you in this section.</div>
    <?php elseif (!$dateOk): ?><div class="empty-state">Choose a valid date that is not in the future.</div>
    <?php else: ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="section_id" value="<?= $sectionId ?>"><input type="hidden" name="subject_id" value="<?= $subjectId ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="center">#</th><th>Student</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
            <?php foreach ($students as $i => $st): $cur = $existing[$st['enrollment_id']]['status'] ?? 'present'; ?>
                <tr><td class="num"><?= $i + 1 ?></td><td><span class="name"><?= e(person_name($st)) ?></span></td>
                    <td><div class="radio-group" role="radiogroup" aria-label="Attendance for <?= e(person_name($st)) ?>">
                        <?php foreach ($statuses as $k => $label): ?><label><input type="radio" name="status[<?= $st['enrollment_id'] ?>]" value="<?= $k ?>"<?= $cur === $k ? ' checked' : '' ?>><span class="s-<?= $k ?>"><?= $label ?></span></label><?php endforeach; ?></div></td>
                    <td><input type="text" name="remarks[<?= $st['enrollment_id'] ?>]" value="<?= e($existing[$st['enrollment_id']]['remarks'] ?? '') ?>" maxlength="150" aria-label="Remarks" placeholder="Optional"></td></tr>
            <?php endforeach; ?>
            <?php if (!$students): ?><tr><td colspan="4" class="center muted" style="padding:30px">No students in this section.</td></tr><?php endif; ?>
            </tbody></table></div>
        <?php if ($students): ?><div class="sticky-save"><button class="btn btn-outline" type="button" id="markAllPresent">Mark all present</button>
            <button class="btn" type="submit"><?= icon('check') ?> Save attendance</button></div><?php endif; ?>
    </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
