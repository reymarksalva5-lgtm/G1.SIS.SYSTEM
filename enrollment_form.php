<?php
/**
 * enrollment_form.php
 *   ?student_id= / ?year=   -> enroll a student for a school year (create)
 *   ?id=                    -> manage an existing enrollment (change section, status, remarks)
 */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$id = get_int('id');
$enrollment = null;
if ($id) {
    $stmt = db()->prepare('SELECT e.*, s.first_name, s.middle_name, s.last_name, s.suffix, s.student_no, sy.name AS year_name
                           FROM enrollments e JOIN students s ON s.id = e.student_id JOIN school_years sy ON sy.id = e.school_year_id WHERE e.id = ?');
    $stmt->execute([$id]);
    $enrollment = $stmt->fetch();
    if (!$enrollment) {
        flash('error', 'Enrollment record not found.');
        redirect('enrollment_index.php');
    }
}
$isEdit = $enrollment !== null;

// School year for this form
if ($isEdit) {
    $yearId = (int) $enrollment['school_year_id'];
} else {
    $yearId = is_post() ? post_int('school_year_id') : (int) (get_selected_school_year()['id'] ?? 0);
}
$stmt = db()->prepare('SELECT * FROM school_years WHERE id = ?');
$stmt->execute([$yearId]);
$year = $stmt->fetch();

$gradeLevels = get_grade_levels();
$sections = get_sections($yearId);
$errors = [];

// Students who can still be enrolled in this year (active and not enrolled yet)
$candidates = [];
if (!$isEdit && $year) {
    $stmt = db()->prepare('SELECT s.id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix FROM students s
                           WHERE s.status = "active" AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = s.id AND e.school_year_id = ?)
                           ORDER BY s.last_name, s.first_name');
    $stmt->execute([$yearId]);
    $candidates = $stmt->fetchAll();
}

if (is_post()) {
    verify_csrf();
    $studentId = $isEdit ? (int) $enrollment['student_id'] : post_int('student_id');
    $gradeId   = post_int('grade_level_id');
    $sectionId = post_int('section_id');
    $statusVal = $isEdit ? post_str('status') : 'enrolled';
    $enrolledOn = post_str('enrolled_on');
    $remarks   = post_str('remarks');

    if (!$year) $errors[] = 'Choose a valid school year.';
    if (!$studentId) $errors[] = 'Choose a student.';
    if (!$gradeId) $errors[] = 'Choose a grade level.';
    if (!valid_date($enrolledOn)) $errors[] = 'Enter a valid enrollment date.';
    if (!in_array($statusVal, ['enrolled', 'promoted', 'retained', 'completed', 'dropped', 'transferred'], true)) $errors[] = 'Invalid status.';
    if (mb_strlen($remarks) > 255) $errors[] = 'Remarks are too long.';

    if (!$errors && !$isEdit) {
        $stmt = db()->prepare('SELECT status FROM students WHERE id = ?');
        $stmt->execute([$studentId]);
        if ($stmt->fetchColumn() !== 'active') $errors[] = 'Only active students can be enrolled.';
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND school_year_id = ?');
        $stmt->execute([$studentId, $yearId]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'This student is already enrolled for that school year.';
    }
    if (!$errors && $isEdit && $gradeId !== (int) $enrollment['grade_level_id']) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM grades WHERE enrollment_id = ?');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'Grades are already recorded, so the grade level can no longer be changed.';
    }
    if (!$errors && $sectionId) {
        $stmt = db()->prepare('SELECT grade_level_id, capacity FROM sections WHERE id = ? AND school_year_id = ?');
        $stmt->execute([$sectionId, $yearId]);
        $sec = $stmt->fetch();
        if (!$sec || (int) $sec['grade_level_id'] !== $gradeId) {
            $errors[] = 'The section must belong to the chosen grade level and school year.';
        } elseif ($statusVal === 'enrolled' && (!$isEdit || (int) $enrollment['section_id'] !== $sectionId)
                  && section_student_count($sectionId) >= $sec['capacity']) {
            $errors[] = 'That section is already full (capacity ' . $sec['capacity'] . ').';
        }
    }

    if (!$errors) {
        try {
            if ($isEdit) {
                db()->prepare('UPDATE enrollments SET grade_level_id=?, section_id=?, status=?, enrolled_on=?, remarks=? WHERE id=?')
                    ->execute([$gradeId, $sectionId ?: null, $statusVal, $enrolledOn, $remarks ?: null, $id]);
                log_activity('Enrollment updated', person_name($enrollment) . ' → ' . $statusVal);
                flash('success', 'Enrollment updated.');
            } else {
                db()->prepare('INSERT INTO enrollments (student_id, school_year_id, grade_level_id, section_id, status, enrolled_on, remarks, created_by)
                               VALUES (?,?,?,?, "enrolled", ?, ?, ?)')
                    ->execute([$studentId, $yearId, $gradeId, $sectionId ?: null, $enrolledOn, $remarks ?: null, current_user()['id']]);
                log_activity('Student enrolled', 'Student #' . $studentId . ' for S.Y. ' . $year['name']);
                flash('success', 'Student enrolled for S.Y. ' . $year['name'] . '.');
            }
            redirect('enrollment_index.php?year=' . $yearId);
        } catch (PDOException $ex) {
            $errors[] = $ex->getCode() === '23000' ? 'Duplicate enrollment blocked: this student already has a record for that year.'
                                                    : (DEBUG_MODE ? $ex->getMessage() : 'Could not save. Please try again.');
        }
    }
}

$page_title = $isEdit ? 'Manage enrollment' : 'Enroll student';
$active = 'enrollment';
require __DIR__ . '/includes_header.php';
$f = fn(string $k, $default = '') => is_post() ? ($_POST[$k] ?? $default) : ($isEdit ? ($enrollment[$k] ?? $default) : ($_GET[$k] ?? $default));
?>
<div class="page-head">
    <div><h2><?= $isEdit ? 'Manage enrollment' : 'Enroll a student' ?></h2>
        <p><?= $isEdit ? e(person_name_natural($enrollment)) . ' · S.Y. ' . e($enrollment['year_name']) : 'Choose a school year, then the student.' ?></p></div>
    <a class="btn btn-outline" href="<?= e(url('enrollment_index.php')) ?>"><?= icon('back') ?> Back</a>
</div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if (!$isEdit): ?>
<form method="get" class="card" style="padding:16px 22px">
    <div class="filters" style="padding:0;border:0;background:none">
        <div class="field"><label for="yearPick">School year</label>
            <select id="yearPick" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <span class="muted small" style="align-self:center"><?= count($candidates) ?> student(s) not yet enrolled in this school year</span>
    </div>
</form>
<?php endif; ?>

<form method="post" class="card" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="school_year_id" value="<?= $yearId ?>">
    <div class="form-grid cols-2">
        <?php if (!$isEdit): ?>
        <div class="field wide"><label for="student_id">Student <span class="req">*</span></label>
            <select id="student_id" name="student_id" required><option value="">Select a student…</option>
                <?php foreach ($candidates as $c): ?><option value="<?= $c['id'] ?>"<?= selected($f('student_id'), $c['id']) ?>><?= e(person_name($c) . '  (' . $c['student_no'] . ')') ?></option><?php endforeach; ?></select>
            <?php if (!$candidates): ?><span class="hint">Everyone is already enrolled, or no active students exist. <a href="<?= e(url('students_form.php')) ?>">Register a new student</a>.</span><?php endif; ?></div>
        <?php endif; ?>
        <div class="field"><label for="grade_level_id">Grade level <span class="req">*</span></label>
            <select id="grade_level_id" name="grade_level_id" required><option value="">Select…</option>
                <?php foreach ($gradeLevels as $gl): ?><option value="<?= $gl['id'] ?>"<?= selected($f('grade_level_id'), $gl['id']) ?>><?= e($gl['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section_id">Section</label>
            <select id="section_id" name="section_id"><option value="">Assign later</option>
                <?php foreach ($sections as $sec): ?><option value="<?= $sec['id'] ?>"<?= selected($f('section_id'), $sec['id']) ?>><?= e($sec['grade_name'] . ' – ' . $sec['name'] . ' (' . $sec['student_count'] . '/' . $sec['capacity'] . ')') ?></option><?php endforeach; ?></select>
            <span class="hint">The section must match the grade level.</span></div>
        <div class="field"><label for="enrolled_on">Enrollment date <span class="req">*</span></label><input type="date" id="enrolled_on" name="enrolled_on" value="<?= e($f('enrolled_on', date('Y-m-d'))) ?>" required></div>
        <?php if ($isEdit): ?>
        <div class="field"><label for="status">Enrollment status</label>
            <select id="status" name="status"><?php foreach (['enrolled', 'promoted', 'retained', 'completed', 'dropped', 'transferred'] as $st): ?><option value="<?= $st ?>"<?= selected($f('status'), $st) ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="field wide"><label for="remarks">Remarks</label><input type="text" id="remarks" name="remarks" value="<?= e($f('remarks')) ?>" maxlength="255"></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> <?= $isEdit ? 'Save changes' : 'Enroll student' ?></button>
        <a class="btn btn-outline" href="<?= e(url('enrollment_index.php')) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/includes_footer.php'; ?>
