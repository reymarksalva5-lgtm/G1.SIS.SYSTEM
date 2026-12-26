<?php
/** sections_form.php - create or edit a section. The grade level's subjects are copied to a new section automatically. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$id = get_int('id');
$section = null;
if ($id) {
    $stmt = db()->prepare('SELECT * FROM sections WHERE id = ?');
    $stmt->execute([$id]);
    $section = $stmt->fetch();
    if (!$section) { flash('error', 'Section not found.'); redirect('sections_index.php'); }
}
$isEdit = $section !== null;
$years = get_school_years();
$gradeLevels = get_grade_levels();
$teachers = get_active_teachers();
$errors = [];

if (is_post()) {
    verify_csrf();
    $yearId  = $isEdit ? (int) $section['school_year_id'] : post_int('school_year_id');
    $gradeId = $isEdit ? (int) $section['grade_level_id'] : post_int('grade_level_id');
    $name = post_str('name');
    $adviser = post_int('adviser_teacher_id');
    $capacity = post_int('capacity');

    if (!$yearId || !$gradeId) $errors[] = 'Choose a school year and grade level.';
    if ($name === '' || mb_strlen($name) > 50) $errors[] = 'Section name is required (max 50 characters).';
    if ($capacity < 1 || $capacity > 60) $errors[] = 'Capacity must be between 1 and 60.';
    if ($isEdit && $capacity < section_student_count($id)) $errors[] = 'Capacity cannot be lower than the number of students already in the section.';

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM sections WHERE school_year_id = ? AND grade_level_id = ? AND name = ? AND id <> ?');
        $stmt->execute([$yearId, $gradeId, $name, $id]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'This grade level already has a section with that name in the school year.';
    }
    if (!$errors && $adviser) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM sections WHERE school_year_id = ? AND adviser_teacher_id = ? AND id <> ?');
        $stmt->execute([$yearId, $adviser, $id]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That teacher is already the adviser of another section this school year.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $pdo->prepare('UPDATE sections SET name=?, adviser_teacher_id=?, capacity=? WHERE id=?')->execute([$name, $adviser ?: null, $capacity, $id]);
                $newId = $id;
            } else {
                $pdo->prepare('INSERT INTO sections (school_year_id, grade_level_id, name, adviser_teacher_id, capacity) VALUES (?,?,?,?,?)')
                    ->execute([$yearId, $gradeId, $name, $adviser ?: null, $capacity]);
                $newId = (int) $pdo->lastInsertId();
                add_curriculum_to_section($newId, $gradeId);
            }
            $pdo->commit();
            log_activity($isEdit ? 'Section updated' : 'Section created', $name);
            flash('success', $isEdit ? 'Section updated.' : 'Section created. Subjects were added from the grade level curriculum.');
            redirect('sections_view.php?id=' . $newId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = DEBUG_MODE ? $ex->getMessage() : 'Could not save the section.';
        }
    }
}

$page_title = $isEdit ? 'Edit section' : 'New section';
$active = 'sections';
require __DIR__ . '/includes_header.php';
$val = fn(string $k, $def = '') => is_post() ? ($_POST[$k] ?? $def) : ($section[$k] ?? ($_GET[$k] ?? $def));
?>
<div class="page-head"><div><h2><?= $isEdit ? 'Edit section' : 'Create a section' ?></h2></div><a class="btn btn-outline" href="<?= e(url('sections_index.php')) ?>"><?= icon('back') ?> Back</a></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="card" novalidate><?= csrf_field() ?>
    <div class="form-grid cols-2">
        <div class="field"><label for="school_year_id">School year</label>
            <select id="school_year_id" name="school_year_id"<?= $isEdit ? ' disabled' : '' ?>><?php foreach ($years as $y): ?><option value="<?= $y['id'] ?>"<?= selected($val('school_year_id', $val('year', get_current_school_year()['id'] ?? '')), $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="grade_level_id">Grade level</label>
            <select id="grade_level_id" name="grade_level_id"<?= $isEdit ? ' disabled' : '' ?>><option value="">Select…</option><?php foreach ($gradeLevels as $g): ?><option value="<?= $g['id'] ?>"<?= selected($val('grade_level_id'), $g['id']) ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="name">Section name <span class="req">*</span></label><input type="text" id="name" name="name" value="<?= e($val('name')) ?>" required maxlength="50" placeholder="e.g. Rizal"></div>
        <div class="field"><label for="capacity">Capacity <span class="req">*</span></label><input type="number" id="capacity" name="capacity" value="<?= e($val('capacity', 40)) ?>" min="1" max="60" required></div>
        <div class="field wide"><label for="adviser_teacher_id">Adviser</label>
            <select id="adviser_teacher_id" name="adviser_teacher_id"><option value="">No adviser yet</option><?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>"<?= selected($val('adviser_teacher_id'), $t['id']) ?>><?= e($t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select>
            <span class="hint">The adviser records daily attendance for this section.</span></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Save section</button><a class="btn btn-outline" href="<?= e(url('sections_index.php')) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/includes_footer.php'; ?>
