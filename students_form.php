<?php
/** students_form.php - add a new student (and guardian), or edit an existing one (?id=). */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$id = get_int('id');
$student = null;
$guardian = null;
if ($id) {
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $student = $stmt->fetch();
    if (!$student) {
        flash('error', 'Student not found.');
        redirect('students_index.php');
    }
    $stmt = db()->prepare('SELECT * FROM guardians WHERE id = ?');
    $stmt->execute([$student['guardian_id']]);
    $guardian = $stmt->fetch();
}
$isEdit = $student !== null;
$currentYear = get_current_school_year();
$gradeLevels = get_grade_levels();
$sections = $currentYear ? get_sections((int) $currentYear['id']) : [];
$errors = [];

if (is_post()) {
    verify_csrf();

    // ---- Collect ------------------------------------------------------------
    $d = [];
    foreach (['first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'birth_date', 'birth_place', 'lrn', 'address',
              'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'guardian_occupation'] as $f) {
        $d[$f] = post_str($f);
    }
    $enrollNow = !$isEdit && isset($_POST['enroll_now']);
    $gradeId = post_int('grade_level_id');
    $sectionId = post_int('section_id');

    // ---- Validate ----------------------------------------------------------------
    if (!valid_name($d['first_name'])) $errors[] = 'First name is required (letters only).';
    if ($d['middle_name'] !== '' && !valid_name($d['middle_name'])) $errors[] = 'Middle name contains invalid characters.';
    if (!valid_name($d['last_name'])) $errors[] = 'Last name is required (letters only).';
    if (mb_strlen($d['suffix']) > 10) $errors[] = 'Suffix is too long.';
    if (!in_array($d['sex'], ['Male', 'Female'], true)) $errors[] = 'Please choose the sex.';
    if (!valid_date($d['birth_date'])) {
        $errors[] = 'Please enter a valid birth date.';
    } elseif ($d['birth_date'] > date('Y-m-d') || age_from($d['birth_date']) > 20) {
        $errors[] = 'The birth date is not realistic for an elementary pupil.';
    }
    if ($d['lrn'] !== '') {
        if (!valid_lrn($d['lrn'])) {
            $errors[] = 'LRN must be exactly 12 digits.';
        } else {
            $stmt = db()->prepare('SELECT id FROM students WHERE lrn = ? AND id <> ?');
            $stmt->execute([$d['lrn'], $id]);
            if ($stmt->fetch()) $errors[] = 'Another student already has this LRN.';
        }
    }
    if ($d['address'] === '') $errors[] = 'Home address is required.';
    if (mb_strlen($d['guardian_name']) < 2) $errors[] = 'Guardian name is required.';
    if ($d['guardian_relationship'] === '') $errors[] = 'Guardian relationship is required.';
    if (!valid_phone($d['guardian_phone'])) $errors[] = 'Enter a valid guardian phone number.';
    if ($d['guardian_email'] !== '' && !filter_var($d['guardian_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Guardian email is not valid.';

    // Duplicate check: same name + birth date
    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM students WHERE first_name = ? AND last_name = ? AND birth_date = ? AND id <> ?');
        $stmt->execute([$d['first_name'], $d['last_name'], $d['birth_date'], $id]);
        if ($stmt->fetch()) $errors[] = 'A student with the same name and birth date already exists.';
    }

    $statusValue = $isEdit ? post_str('status') : 'active';
    if ($isEdit && !in_array($statusValue, ['active', 'inactive', 'archived'], true)) $errors[] = 'Invalid record status.';

    if ($enrollNow) {
        if (!$currentYear) {
            $errors[] = 'There is no current school year to enroll into.';
        } elseif (!$gradeId) {
            $errors[] = 'Choose a grade level to enroll the student.';
        } elseif ($sectionId) {
            $stmt = db()->prepare('SELECT grade_level_id, capacity FROM sections WHERE id = ? AND school_year_id = ?');
            $stmt->execute([$sectionId, $currentYear['id']]);
            $sec = $stmt->fetch();
            if (!$sec || (int) $sec['grade_level_id'] !== $gradeId) {
                $errors[] = 'The chosen section does not belong to that grade level.';
            } elseif (section_student_count($sectionId) >= $sec['capacity']) {
                $errors[] = 'That section is already full.';
            }
        }
    }

    // ---- Save (all-or-nothing transaction) -------------------------------------------------
    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $birthPlace = $d['birth_place'] ?: null;
            $lrn = $d['lrn'] ?: null;
            $middle = $d['middle_name'] ?: null;
            $suffix = $d['suffix'] ?: null;

            if ($isEdit) {
                $pdo->prepare('UPDATE guardians SET full_name=?, relationship=?, phone=?, email=?, occupation=? WHERE id=?')
                    ->execute([$d['guardian_name'], $d['guardian_relationship'], $d['guardian_phone'], $d['guardian_email'] ?: null, $d['guardian_occupation'] ?: null, $student['guardian_id']]);
                $pdo->prepare('UPDATE students SET first_name=?, middle_name=?, last_name=?, suffix=?, sex=?, birth_date=?, birth_place=?, lrn=?, address=?, status=? WHERE id=?')
                    ->execute([$d['first_name'], $middle, $d['last_name'], $suffix, $d['sex'], $d['birth_date'], $birthPlace, $lrn, $d['address'], $statusValue, $id]);
                $savedId = $id;
                $message = 'Student record updated.';
            } else {
                $pdo->prepare('INSERT INTO guardians (full_name, relationship, phone, email, occupation) VALUES (?,?,?,?,?)')
                    ->execute([$d['guardian_name'], $d['guardian_relationship'], $d['guardian_phone'], $d['guardian_email'] ?: null, $d['guardian_occupation'] ?: null]);
                $guardianId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO students (student_no, lrn, first_name, middle_name, last_name, suffix, sex, birth_date, birth_place, address, guardian_id)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([generate_student_no(), $lrn, $d['first_name'], $middle, $d['last_name'], $suffix, $d['sex'], $d['birth_date'], $birthPlace, $d['address'], $guardianId]);
                $savedId = (int) $pdo->lastInsertId();
                $message = 'Student registered.';

                if ($enrollNow) {
                    $pdo->prepare('INSERT INTO enrollments (student_id, school_year_id, grade_level_id, section_id, status, enrolled_on, created_by)
                                   VALUES (?,?,?,?, "enrolled", CURDATE(), ?)')
                        ->execute([$savedId, $currentYear['id'], $gradeId, $sectionId ?: null, current_user()['id']]);
                    $message .= ' Enrolled for S.Y. ' . $currentYear['name'] . '.';
                }
            }
            $pdo->commit();
            log_activity($isEdit ? 'Student updated' : 'Student registered', $d['last_name'] . ', ' . $d['first_name']);
            flash('success', $message);
            redirect('students_view.php?id=' . $savedId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not save the record. Please try again.';
        }
    }
}

$page_title = $isEdit ? 'Edit student' : 'New student';
$active = 'students';
require __DIR__ . '/includes_header.php';

// For field values: student fields live in $student, guardian fields in $guardian
$g = $guardian ? ['guardian_name' => $guardian['full_name'], 'guardian_relationship' => $guardian['relationship'], 'guardian_phone' => $guardian['phone'],
                  'guardian_email' => $guardian['email'], 'guardian_occupation' => $guardian['occupation']] : [];
?>
<div class="page-head">
    <div><h2><?= $isEdit ? 'Edit ' . e(person_name_natural($student)) : 'Register a new student' ?></h2>
    <p><?= $isEdit ? 'Student no. ' . e($student['student_no']) : 'A student number is generated automatically.' ?></p></div>
    <a class="btn btn-outline" href="<?= e(url($isEdit ? 'students_view.php?id=' . $id : 'students_index.php')) ?>"><?= icon('back') ?> Cancel</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert"><strong>Please fix the following:</strong>
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="card" novalidate>
    <?= csrf_field() ?>
    <div class="form-section"><h3>Student information</h3></div>
    <div class="form-grid">
        <div class="field"><label for="first_name">First name <span class="req">*</span></label><input type="text" id="first_name" name="first_name" value="<?= value('first_name', $student) ?>" required maxlength="60"></div>
        <div class="field"><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= value('middle_name', $student) ?>" maxlength="60"></div>
        <div class="field"><label for="last_name">Last name <span class="req">*</span></label><input type="text" id="last_name" name="last_name" value="<?= value('last_name', $student) ?>" required maxlength="60"></div>
        <div class="field"><label for="suffix">Suffix</label><input type="text" id="suffix" name="suffix" value="<?= value('suffix', $student) ?>" maxlength="10" placeholder="Jr., III"></div>
        <div class="field"><label for="sex">Sex <span class="req">*</span></label>
            <select id="sex" name="sex" required><option value="">Select…</option>
                <?php foreach (['Male', 'Female'] as $opt): ?><option<?= selected(is_post() ? ($_POST['sex'] ?? '') : ($student['sex'] ?? ''), $opt) ?>><?= $opt ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="birth_date">Birth date <span class="req">*</span></label><input type="date" id="birth_date" name="birth_date" value="<?= value('birth_date', $student) ?>" max="<?= date('Y-m-d') ?>" required></div>
        <div class="field"><label for="birth_place">Place of birth</label><input type="text" id="birth_place" name="birth_place" value="<?= value('birth_place', $student) ?>" maxlength="120"></div>
        <div class="field"><label for="lrn">LRN</label><input type="text" id="lrn" name="lrn" value="<?= value('lrn', $student) ?>" inputmode="numeric" maxlength="12" pattern="\d{12}"><span class="hint">12-digit Learner Reference Number (optional)</span></div>
        <?php if ($isEdit): ?>
        <div class="field"><label for="status">Record status</label>
            <select id="status" name="status">
                <?php foreach (['active', 'inactive', 'archived'] as $opt): ?><option value="<?= $opt ?>"<?= selected(is_post() ? ($_POST['status'] ?? '') : $student['status'], $opt) ?>><?= ucfirst($opt) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="field wide"><label for="address">Home address <span class="req">*</span></label><textarea id="address" name="address" rows="2" required maxlength="255"><?= value('address', $student) ?></textarea></div>
    </div>

    <div class="form-section"><h3>Parent / guardian</h3></div>
    <div class="form-grid">
        <div class="field"><label for="guardian_name">Full name <span class="req">*</span></label><input type="text" id="guardian_name" name="guardian_name" value="<?= value('guardian_name', $g) ?>" required maxlength="120"></div>
        <div class="field"><label for="guardian_relationship">Relationship <span class="req">*</span></label>
            <input type="text" id="guardian_relationship" name="guardian_relationship" value="<?= value('guardian_relationship', $g) ?>" list="relationships" required maxlength="40">
            <datalist id="relationships"><option>Mother</option><option>Father</option><option>Grandmother</option><option>Grandfather</option><option>Aunt</option><option>Uncle</option><option>Legal guardian</option></datalist></div>
        <div class="field"><label for="guardian_phone">Phone number <span class="req">*</span></label><input type="tel" id="guardian_phone" name="guardian_phone" value="<?= value('guardian_phone', $g) ?>" required maxlength="30" placeholder="09xx xxx xxxx"></div>
        <div class="field"><label for="guardian_email">Email</label><input type="email" id="guardian_email" name="guardian_email" value="<?= value('guardian_email', $g) ?>" maxlength="120"></div>
        <div class="field"><label for="guardian_occupation">Occupation</label><input type="text" id="guardian_occupation" name="guardian_occupation" value="<?= value('guardian_occupation', $g) ?>" maxlength="80"></div>
    </div>

    <?php if (!$isEdit): ?>
    <div class="form-section"><h3>Enrollment <span class="muted small">(optional, can be done later)</span></h3></div>
    <label class="check"><input type="checkbox" name="enroll_now" id="enroll_now" value="1"<?= isset($_POST['enroll_now']) ? ' checked' : '' ?>>
        Enroll now for S.Y. <?= e($currentYear['name'] ?? '—') ?></label>
    <div class="form-grid cols-2" style="margin-top:14px">
        <div class="field"><label for="grade_level_id">Grade level</label>
            <select id="grade_level_id" name="grade_level_id"><option value="">Select…</option>
                <?php foreach ($gradeLevels as $gl): ?><option value="<?= $gl['id'] ?>"<?= selected($_POST['grade_level_id'] ?? '', $gl['id']) ?>><?= e($gl['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section_id">Section</label>
            <select id="section_id" name="section_id"><option value="">Assign later</option>
                <?php foreach ($sections as $sec): ?><option value="<?= $sec['id'] ?>"<?= selected($_POST['section_id'] ?? '', $sec['id']) ?>><?= e($sec['grade_name'] . ' – ' . $sec['name'] . ' (' . $sec['student_count'] . '/' . $sec['capacity'] . ')') ?></option><?php endforeach; ?></select></div>
    </div>
    <?php endif; ?>

    <div class="form-actions">
        <button class="btn" type="submit"><?= icon('check') ?> <?= $isEdit ? 'Save changes' : 'Register student' ?></button>
        <a class="btn btn-outline" href="<?= e(url('students_index.php')) ?>">Cancel</a>
    </div>
</form>
<?php require __DIR__ . '/includes_footer.php'; ?>
