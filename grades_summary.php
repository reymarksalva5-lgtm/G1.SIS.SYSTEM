<?php
/** grades_summary.php - class academic performance: every student's average per subject plus general average. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$allowed = allowed_section_ids($yearId);
$sections = array_values(array_filter(get_sections($yearId), fn($s) => $allowed === null || in_array((int) $s['id'], $allowed, true)));
$sectionId = get_int('section_id');
if (!$sectionId && $sections) $sectionId = (int) $sections[0]['id'];
if ($sectionId && !can_access_section($sectionId)) { flash('error', 'You cannot view that section.'); redirect('grades_summary.php'); }

$subjects = []; $students = []; $grid = [];
if ($sectionId) {
    $stmt = db()->prepare('SELECT sub.id, sub.code, sub.name FROM section_subjects ss JOIN subjects sub ON sub.id = ss.subject_id WHERE ss.section_id = ? ORDER BY sub.name');
    $stmt->execute([$sectionId]);
    $subjects = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT e.id AS enrollment_id, s.first_name, s.middle_name, s.last_name, s.suffix, s.student_no FROM enrollments e JOIN students s ON s.id = e.student_id
                           WHERE e.section_id = ? AND e.status = "enrolled" ORDER BY s.last_name, s.first_name');
    $stmt->execute([$sectionId]);
    $students = $stmt->fetchAll();
    if ($students) {
        $ids = array_column($students, 'enrollment_id');
        $stmt = db()->prepare('SELECT enrollment_id, subject_id, AVG(grade) AS avg_grade FROM grades WHERE enrollment_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY enrollment_id, subject_id');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $r) $grid[$r['enrollment_id']][$r['subject_id']] = round((float) $r['avg_grade'], 2);
    }
}
$page_title = 'Class summary';
$active = 'summary';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Class academic summary</h2><p>Average of the quarters recorded so far, per subject.</p></div>
    <button class="btn btn-outline no-print" type="button" data-print><?= icon('print') ?> Print</button></div>
<div class="card flush">
    <form class="filters no-print" method="get">
        <div class="field"><label for="year">School year</label><select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section_id">Section</label><select id="section_id" name="section_id" data-autosubmit><?php foreach ($sections as $s): ?><option value="<?= $s['id'] ?>"<?= selected($sectionId, $s['id']) ?>><?= e($s['grade_name'] . ' – ' . $s['name']) ?></option><?php endforeach; ?></select></div>
    </form>
    <?php if (!$sections): ?><div class="empty-state">No sections available.</div><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><?php foreach ($subjects as $sub): ?><th class="center" title="<?= e($sub['name']) ?>"><?= e($sub['code']) ?></th><?php endforeach; ?><th class="center">General avg.</th><th>Result</th><th class="no-print"></th></tr></thead>
        <tbody>
        <?php $colTotals = []; foreach ($students as $st): $row = $grid[$st['enrollment_id']] ?? []; $gen = average(array_values($row)); ?>
            <tr><td><span class="name"><?= e(person_name($st)) ?></span></td>
                <?php foreach ($subjects as $sub): $g = $row[$sub['id']] ?? null; if ($g !== null) $colTotals[$sub['id']][] = $g; ?>
                    <td class="num <?= $g !== null && $g < PASSING_GRADE ? 'fail' : '' ?>"><?= $g !== null ? number_format($g, 2) : '—' ?></td><?php endforeach; ?>
                <td class="num"><strong class="<?= $gen !== null && $gen < PASSING_GRADE ? 'fail' : '' ?>"><?= $gen !== null ? number_format($gen, 2) : '—' ?></strong></td>
                <td class="small"><?= e(grade_descriptor($gen)) ?></td>
                <td class="no-print text-right"><a class="btn btn-outline btn-sm" href="<?= e(url('grades_report_card.php?enrollment_id=' . $st['enrollment_id'])) ?>">Report card</a></td></tr>
        <?php endforeach; ?>
        <?php if ($students): ?><tr style="background:#F3F6F2"><td class="name">Class average</td>
            <?php foreach ($subjects as $sub): $a = average($colTotals[$sub['id']] ?? []); ?><td class="num"><strong><?= $a !== null ? number_format($a, 2) : '—' ?></strong></td><?php endforeach; ?>
            <td colspan="3"></td></tr>
        <?php else: ?><tr><td colspan="<?= count($subjects) + 4 ?>" class="center muted" style="padding:30px">No students in this section.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
