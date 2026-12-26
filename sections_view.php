<?php
/** sections_view.php - class list, student assignments, and subject teachers. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$id = get_int('id');
$stmt = db()->prepare('SELECT s.*, g.name AS grade_name, sy.name AS year_name, CONCAT(t.first_name, " ", t.last_name) AS adviser_name
                       FROM sections s JOIN grade_levels g ON g.id = s.grade_level_id JOIN school_years sy ON sy.id = s.school_year_id
                       LEFT JOIN teachers t ON t.id = s.adviser_teacher_id WHERE s.id = ?');
$stmt->execute([$id]);
$section = $stmt->fetch();
if (!$section || !can_access_section($id)) {
    flash('error', 'Section not found or not accessible.');
    redirect('sections_index.php');
}
$canManage = user_has_role('admin', 'registrar');

if (is_post()) {
    require_role(['admin', 'registrar']);
    verify_csrf();
    $action = post_str('action');

    if ($action === 'assign_students') {
        $ids = array_map('intval', (array) ($_POST['enrollment_ids'] ?? []));
        $free = (int) $section['capacity'] - section_student_count($id);
        if (!$ids) {
            flash('error', 'Select at least one student to add.');
        } elseif (count($ids) > $free) {
            flash('error', "Only $free seat(s) left in this section. Nothing was added.");
        } else {
            $stmt = db()->prepare('UPDATE enrollments SET section_id = ? WHERE id = ? AND school_year_id = ? AND grade_level_id = ? AND status = "enrolled" AND section_id IS NULL');
            $added = 0;
            foreach ($ids as $eid) {
                $stmt->execute([$id, $eid, $section['school_year_id'], $section['grade_level_id']]);
                $added += $stmt->rowCount();
            }
            log_activity('Students assigned', "$added student(s) added to {$section['grade_name']} - {$section['name']}");
            flash('success', "$added student(s) added to the section.");
        }
    } elseif ($action === 'remove_student') {
        db()->prepare('UPDATE enrollments SET section_id = NULL WHERE id = ? AND section_id = ?')->execute([post_int('enrollment_id'), $id]);
        flash('success', 'Student removed from the section (enrollment kept).');
    } elseif ($action === 'move_student') {
        $result = move_enrollment_to_section(post_int('enrollment_id'), $id, post_int('target_section_id'));
        if (isset($result['error'])) {
            flash('error', $result['error']);
        } else {
            log_activity('Student moved between sections', $result['student_name'] . ' moved from ' . $result['source_section_name'] . ' to ' . $result['target_section_name']);
            flash('success', $result['student_name'] . ' moved to ' . $result['target_section_name'] . '.');
        }
    } elseif ($action === 'save_teachers') {
        $teacherIds = $_POST['teacher'] ?? [];
        $valid = array_column(get_active_teachers(), 'id');
        $stmt = db()->prepare('UPDATE section_subjects SET teacher_id = ? WHERE id = ? AND section_id = ?');
        foreach ((array) $teacherIds as $rowId => $teacherId) {
            $teacherId = (int) $teacherId;
            $stmt->execute([in_array($teacherId, array_map('intval', $valid), true) ? $teacherId : null, (int) $rowId, $id]);
        }
        log_activity('Subject teachers updated', $section['grade_name'] . ' - ' . $section['name']);
        flash('success', 'Subject teachers saved.');
    } elseif ($action === 'sync_subjects') {
        add_curriculum_to_section($id, (int) $section['grade_level_id']);
        flash('success', 'Missing subjects were added from the curriculum.');
    }
    redirect('sections_view.php?id=' . $id);
}

// Class list
$stmt = db()->prepare('SELECT e.id AS enrollment_id, s.id AS student_id, s.student_no, s.lrn, s.first_name, s.middle_name, s.last_name, s.suffix, s.sex
                       FROM enrollments e JOIN students s ON s.id = e.student_id
                       WHERE e.section_id = ? AND e.status = "enrolled" ORDER BY s.sex DESC, s.last_name, s.first_name');
$stmt->execute([$id]);
$classList = $stmt->fetchAll();

// Subject-teacher table
$stmt = db()->prepare('SELECT ss.id, sub.name AS subject_name, ss.teacher_id FROM section_subjects ss JOIN subjects sub ON sub.id = ss.subject_id WHERE ss.section_id = ? ORDER BY sub.name');
$stmt->execute([$id]);
$subjectRows = $stmt->fetchAll();
$teachers = get_active_teachers();

// Students waiting for a section in the same grade/year
$waiting = [];
$moveTargets = [];
if ($canManage) {
    $stmt = db()->prepare('SELECT e.id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix FROM enrollments e JOIN students s ON s.id = e.student_id
                           WHERE e.school_year_id = ? AND e.grade_level_id = ? AND e.status = "enrolled" AND e.section_id IS NULL ORDER BY s.last_name, s.first_name');
    $stmt->execute([$section['school_year_id'], $section['grade_level_id']]);
    $waiting = $stmt->fetchAll();
    $moveTargets = array_values(array_filter(get_sections((int) $section['school_year_id']), fn($candidate) =>
        (int) $candidate['id'] !== $id
        && (int) $candidate['grade_level_id'] === (int) $section['grade_level_id']
        && (int) $candidate['student_count'] < (int) $candidate['capacity']
    ));
}
$free = (int) $section['capacity'] - count($classList);

$page_title = $section['grade_name'] . ' – ' . $section['name'];
$active = 'sections';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2><?= e($section['grade_name'] . ' – ' . $section['name']) ?></h2>
        <p>S.Y. <?= e($section['year_name']) ?> · Adviser: <?= e($section['adviser_name'] ?: 'not assigned') ?> · <?= count($classList) ?>/<?= (int) $section['capacity'] ?> students</p></div>
    <div class="actions">
        <a class="btn btn-outline" href="<?= e(url('sections_index.php?year=' . $section['school_year_id'])) ?>"><?= icon('back') ?> All sections</a>
        <?php if ($canManage): ?><a class="btn btn-outline" href="<?= e(url('sections_form.php?id=' . $id)) ?>"><?= icon('edit') ?> Edit</a><?php endif; ?>
        <?php if (user_has_role('teacher')): ?><a class="btn" href="<?= e(url('attendance_index.php?section_id=' . $id)) ?>"><?= icon('attendance') ?> Record subject attendance</a>
        <?php elseif ($canManage): ?><a class="btn" href="<?= e(url('attendance_summary.php?section_id=' . $id)) ?>"><?= icon('attendance') ?> Attendance summary</a><?php endif; ?>
        <a class="btn btn-outline" href="<?= e(url('grades_summary.php?section_id=' . $id)) ?>">Class summary</a>
    </div>
</div>

<div class="card flush">
    <div class="card-head"><h3>Class list</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th class="center">#</th><th>Student</th><th>LRN</th><th>Sex</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($classList as $i => $c): ?>
            <tr><td class="num"><?= $i + 1 ?></td>
                <td><a class="name" href="<?= e(url('students_view.php?id=' . $c['student_id'])) ?>"><?= e(person_name($c)) ?></a><span class="sub"><?= e($c['student_no']) ?></span></td>
                <td><?= e($c['lrn'] ?: '—') ?></td><td><?= e($c['sex']) ?></td>
                <td><div class="actions" style="justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('grades_report_card.php?enrollment_id=' . $c['enrollment_id'])) ?>">Report card</a>
                    <?php if ($canManage && $moveTargets): ?><form method="post" class="actions" style="align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="move_student"><input type="hidden" name="enrollment_id" value="<?= $c['enrollment_id'] ?>">
                        <select name="target_section_id" aria-label="Move <?= e(person_name($c)) ?> to another section" required><option value="">Move to…</option>
                            <?php foreach ($moveTargets as $target): ?><option value="<?= $target['id'] ?>"><?= e($target['name']) ?> (<?= (int) $target['student_count'] ?>/<?= (int) $target['capacity'] ?>)</option><?php endforeach; ?>
                        </select><button class="btn btn-outline btn-sm" data-confirm="Move this student to the selected section?">Move</button></form><?php endif; ?>
                    <?php if ($canManage): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove_student"><input type="hidden" name="enrollment_id" value="<?= $c['enrollment_id'] ?>">
                        <button class="btn btn-danger btn-sm" data-confirm="Remove this student from the section?">Remove</button></form><?php endif; ?></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$classList): ?><tr><td colspan="5" class="center muted" style="padding:30px">No students in this section yet.</td></tr><?php endif; ?>
        </tbody></table></div>
</div>

<?php if ($canManage): ?>
<div class="grid-2">
    <div class="card flush">
        <div class="card-head"><h3>Add students <span class="muted small">(<?= $free ?> seat<?= $free === 1 ? '' : 's' ?> left)</span></h3></div>
        <?php if ($waiting): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="assign_students">
            <div class="table-wrap" style="max-height:340px;overflow:auto"><table class="table">
                <thead><tr><th><input type="checkbox" data-check-all="enrollment_ids[]" aria-label="Select all"></th><th>Enrolled in <?= e($section['grade_name']) ?>, no section yet</th></tr></thead>
                <tbody><?php foreach ($waiting as $w): ?><tr><td><input type="checkbox" name="enrollment_ids[]" value="<?= $w['id'] ?>" aria-label="Select <?= e(person_name($w)) ?>"></td><td><?= e(person_name($w)) ?> <span class="muted small">· <?= e($w['student_no']) ?></span></td></tr><?php endforeach; ?></tbody></table></div>
            <div class="sticky-save"><span class="muted small"><?= count($waiting) ?> waiting</span><button class="btn" type="submit"><?= icon('plus') ?> Add selected</button></div>
        </form>
        <?php else: ?><p class="muted" style="padding:0 22px 22px">Every enrolled <?= e($section['grade_name']) ?> student already has a section.</p><?php endif; ?>
    </div>
<?php else: ?><div class="grid-2"><?php endif; ?>
    <div class="card flush">
        <div class="card-head"><h3>Subjects &amp; teachers</h3>
            <?php if ($canManage): ?><form method="post"><?= csrf_field() ?><button class="btn btn-outline btn-sm" name="action" value="sync_subjects" title="Add subjects of the grade level that are missing here">Sync subjects</button></form><?php endif; ?></div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_teachers">
            <div class="table-wrap"><table class="table"><thead><tr><th>Subject</th><th>Teacher</th></tr></thead><tbody>
            <?php foreach ($subjectRows as $r): ?>
                <tr><td class="name"><?= e($r['subject_name']) ?></td>
                    <td><?php if ($canManage): ?><select name="teacher[<?= $r['id'] ?>]" aria-label="Teacher for <?= e($r['subject_name']) ?>"><option value="">— Unassigned —</option>
                        <?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>"<?= selected($r['teacher_id'], $t['id']) ?>><?= e($t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select>
                        <?php else: foreach ($teachers as $t) { if ((int) $t['id'] === (int) $r['teacher_id']) echo e($t['last_name'] . ', ' . $t['first_name']); } if (!$r['teacher_id']) echo '<span class="muted">Unassigned</span>'; endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$subjectRows): ?><tr><td colspan="2" class="muted center" style="padding:24px">No subjects yet. Use “Sync subjects”.</td></tr><?php endif; ?>
            </tbody></table></div>
            <?php if ($canManage && $subjectRows): ?><div class="sticky-save"><span></span><button class="btn" type="submit"><?= icon('check') ?> Save teachers</button></div><?php endif; ?>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
