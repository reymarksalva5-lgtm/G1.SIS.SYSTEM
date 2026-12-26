<?php
/** sections_move-student.php - shortcut for moving an enrolled student between sections. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$sections = $yearId ? get_sections($yearId) : [];
$sourceSectionId = is_post() ? post_int('source_section_id') : get_int('source_section_id');
$sourceSection = null;
foreach ($sections as $section) {
    if ((int) $section['id'] === $sourceSectionId) {
        $sourceSection = $section;
        break;
    }
}

$students = [];
$moveTargets = [];
if ($sourceSection) {
    $stmt = db()->prepare(
        'SELECT e.id AS enrollment_id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix
         FROM enrollments e JOIN students s ON s.id = e.student_id
         WHERE e.section_id = ? AND e.school_year_id = ? AND e.grade_level_id = ? AND e.status = "enrolled"
         ORDER BY s.last_name, s.first_name'
    );
    $stmt->execute([$sourceSectionId, $sourceSection['school_year_id'], $sourceSection['grade_level_id']]);
    $students = $stmt->fetchAll();
    $moveTargets = array_values(array_filter($sections, fn($candidate) =>
        (int) $candidate['id'] !== $sourceSectionId
        && (int) $candidate['grade_level_id'] === (int) $sourceSection['grade_level_id']
        && (int) $candidate['student_count'] < (int) $candidate['capacity']
    ));
}

if (is_post()) {
    verify_csrf();
    $result = move_enrollment_to_section(post_int('enrollment_id'), $sourceSectionId, post_int('target_section_id'));
    if (isset($result['error'])) {
        flash('error', $result['error']);
    } else {
        log_activity('Student moved between sections', $result['student_name'] . ' moved from ' . $result['source_section_name'] . ' to ' . $result['target_section_name']);
        flash('success', $result['student_name'] . ' moved to ' . $result['target_section_name'] . '.');
    }
    redirect('sections_move-student.php?year=' . $yearId . '&source_section_id=' . $sourceSectionId);
}

$page_title = 'Move student';
$active = 'sections';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Move student</h2><p>Move an enrolled student to another section in the same grade and school year.</p></div>
    <a class="btn btn-outline" href="<?= e(url('sections_index.php?year=' . $yearId)) ?>"><?= icon('back') ?> Sections</a>
</div>
<div class="card">
    <form method="get" class="form-grid cols-2">
        <div class="field"><label for="year">School year</label>
            <select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $schoolYear): ?><option value="<?= $schoolYear['id'] ?>"<?= selected($yearId, $schoolYear['id']) ?>><?= e($schoolYear['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="source_section_id">Current section</label>
            <select id="source_section_id" name="source_section_id" data-autosubmit><option value="">Choose a section…</option>
                <?php foreach ($sections as $section): ?><option value="<?= $section['id'] ?>"<?= selected($sourceSectionId, $section['id']) ?>><?= e($section['grade_name'] . ' – ' . $section['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-actions wide"><button class="btn" type="submit">Show students</button></div>
    </form>
</div>

<?php if ($sourceSection): ?>
    <div class="card">
        <div class="card-head"><h3>Move from <?= e($sourceSection['grade_name'] . ' – ' . $sourceSection['name']) ?></h3></div>
        <?php if (!$students): ?>
            <p class="muted">There are no enrolled students in this section.</p>
        <?php elseif (!$moveTargets): ?>
            <p class="muted">There are no other sections in this grade with available seats.</p>
        <?php else: ?>
            <form method="post" action="<?= e(url('sections_move-student.php?year=' . $yearId)) ?>" class="form-grid cols-2">
                <?= csrf_field() ?>
                <input type="hidden" name="source_section_id" value="<?= $sourceSectionId ?>">
                <div class="field"><label for="enrollment_id">Student</label>
                    <select id="enrollment_id" name="enrollment_id" required><option value="">Choose a student…</option>
                        <?php foreach ($students as $student): ?><option value="<?= $student['enrollment_id'] ?>"><?= e(person_name($student) . ' (' . $student['student_no'] . ')') ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="target_section_id">Destination section</label>
                    <select id="target_section_id" name="target_section_id" required><option value="">Choose a destination…</option>
                        <?php foreach ($moveTargets as $target): ?><option value="<?= $target['id'] ?>"><?= e($target['grade_name'] . ' – ' . $target['name'] . ' (' . $target['student_count'] . '/' . $target['capacity'] . ')') ?></option><?php endforeach; ?></select></div>
                <div class="form-actions wide"><button class="btn" type="submit" data-confirm="Move this student to the selected section?"><?= icon('check') ?> Move student</button></div>
            </form>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card empty-state"><h2>Select a section</h2><p>Choose the student’s current section to see the students and available destinations.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
