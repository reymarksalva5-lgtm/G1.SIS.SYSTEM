<?php
/**
 * grades_index.php - enter quarterly grades for ONE section + subject + quarter.
 * Teachers only see subjects assigned to them. Admin can edit everything. Registrar can view.
 */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$teacherId = current_teacher_id();
$isTeacher = user_has_role('teacher');

// All section/subject pairs this user may work with
$sql = 'SELECT ss.id, ss.section_id, ss.subject_id, sec.name AS section_name, g.name AS grade_name, g.level_order, sub.name AS subject_name
        FROM section_subjects ss JOIN sections sec ON sec.id = ss.section_id JOIN grade_levels g ON g.id = sec.grade_level_id
        JOIN subjects sub ON sub.id = ss.subject_id WHERE sec.school_year_id = ?';
$params = [$yearId];
if ($isTeacher) { $sql .= ' AND ss.teacher_id = ?'; $params[] = (int) $teacherId; }
$stmt = db()->prepare($sql . ' ORDER BY g.level_order, sec.name, sub.name');
$stmt->execute($params);
$pairs = $stmt->fetchAll();

$sectionId = get_int('section_id');
$subjectId = get_int('subject_id');
$quarter = min(4, max(1, get_int('quarter') ?: 1));
if (is_post()) {
    $sectionId = post_int('section_id'); $subjectId = post_int('subject_id'); $quarter = min(4, max(1, post_int('quarter')));
}

// Sections that appear in $pairs
$sectionChoices = [];
foreach ($pairs as $p) $sectionChoices[$p['section_id']] = $p['grade_name'] . ' – ' . $p['section_name'];
if (!$sectionId && $sectionChoices) $sectionId = (int) array_key_first($sectionChoices);
$subjectChoices = [];
foreach ($pairs as $p) if ((int) $p['section_id'] === $sectionId) $subjectChoices[$p['subject_id']] = $p['subject_name'];
if (!isset($subjectChoices[$subjectId])) $subjectId = (int) (array_key_first($subjectChoices) ?? 0);

$canEdit = user_has_role('admin') || ($isTeacher && $sectionId && $subjectId);
$selected = null;
foreach ($pairs as $p) if ((int) $p['section_id'] === $sectionId && (int) $p['subject_id'] === $subjectId) $selected = $p;

// Students in the section
$students = [];
if ($selected) {
    $stmt = db()->prepare('SELECT e.id AS enrollment_id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix
                           FROM enrollments e JOIN students s ON s.id = e.student_id
                           WHERE e.section_id = ? AND e.status = "enrolled" ORDER BY s.last_name, s.first_name');
    $stmt->execute([$sectionId]);
    $students = $stmt->fetchAll();
}

$errors = [];
if (is_post()) {
    verify_csrf();
    if (!$selected || !$canEdit) {
        $errors[] = 'You are not allowed to record grades for this subject.';
    } else {
        $input = (array) ($_POST['grade'] ?? []);
        $clean = [];
        foreach ($students as $st) {
            $raw = trim((string) ($input[$st['enrollment_id']] ?? ''));
            if ($raw === '') { $clean[$st['enrollment_id']] = null; continue; }
            if (!is_numeric($raw) || $raw < 0 || $raw > 100) {
                $errors[] = person_name($st) . ': grade must be a number from 0 to 100.';
            } else {
                $clean[$st['enrollment_id']] = round((float) $raw, 2);
            }
        }
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            $save = $pdo->prepare('INSERT INTO grades (enrollment_id, subject_id, quarter, grade, recorded_by) VALUES (?,?,?,?,?)
                                   ON DUPLICATE KEY UPDATE grade = VALUES(grade), recorded_by = VALUES(recorded_by)');
            $del = $pdo->prepare('DELETE FROM grades WHERE enrollment_id = ? AND subject_id = ? AND quarter = ?');
            $count = 0;
            foreach ($clean as $enrId => $grade) {
                if ($grade === null) { $del->execute([$enrId, $subjectId, $quarter]); continue; }
                $save->execute([$enrId, $subjectId, $quarter, $grade, current_user()['id']]);
                $count++;
            }
            $pdo->commit();
            log_activity('Grades saved', "{$selected['grade_name']} {$selected['section_name']} · {$selected['subject_name']} · Q$quarter ($count)");
            flash('success', "Quarter $quarter grades saved for {$selected['subject_name']} ($count student" . ($count === 1 ? '' : 's') . ').');
            redirect("grades_index.php?year=$yearId&section_id=$sectionId&subject_id=$subjectId&quarter=$quarter");
        }
    }
}

// Existing grades: [enrollment][quarter] => grade
$existing = [];
if ($students) {
    $ids = array_column($students, 'enrollment_id');
    $stmt = db()->prepare('SELECT enrollment_id, quarter, grade FROM grades WHERE subject_id = ? AND enrollment_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->execute(array_merge([$subjectId], $ids));
    foreach ($stmt->fetchAll() as $r) $existing[$r['enrollment_id']][$r['quarter']] = $r['grade'];
}

$page_title = 'Grades';
$active = 'grades';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Record grades</h2><p>Quarterly grades per subject · S.Y. <?= e($year['name'] ?? '—') ?>. Passing grade is <?= PASSING_GRADE ?>.</p></div></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Nothing was saved:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="card flush">
    <form class="filters" method="get">
        <div class="field"><label for="year">School year</label><select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section_id">Section</label><select id="section_id" name="section_id" data-autosubmit><?php foreach ($sectionChoices as $sid => $label): ?><option value="<?= $sid ?>"<?= selected($sectionId, $sid) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="subject_id">Subject</label><select id="subject_id" name="subject_id" data-autosubmit><?php foreach ($subjectChoices as $sid => $label): ?><option value="<?= $sid ?>"<?= selected($subjectId, $sid) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="quarter">Quarter</label><select id="quarter" name="quarter" data-autosubmit><?php for ($q = 1; $q <= 4; $q++): ?><option value="<?= $q ?>"<?= selected($quarter, $q) ?>>Quarter <?= $q ?></option><?php endfor; ?></select></div>
    </form>

    <?php if (!$selected): ?>
        <div class="empty-state"><?= $isTeacher ? 'No subjects are assigned to you for this school year yet. Please ask the administrator or registrar.' : 'No sections with subjects found for this school year.' ?></div>
    <?php else: ?>
    <form method="post"><?= csrf_field() ?>
        <input type="hidden" name="section_id" value="<?= $sectionId ?>"><input type="hidden" name="subject_id" value="<?= $subjectId ?>"><input type="hidden" name="quarter" value="<?= $quarter ?>">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="center">#</th><th>Student</th><?php for ($q = 1; $q <= 4; $q++): ?><th class="center<?= $q === $quarter ? '" style="background:#DFF1E6' : '' ?>">Q<?= $q ?></th><?php endfor; ?><th class="center">Average</th><th>Descriptor</th></tr></thead>
            <tbody>
            <?php foreach ($students as $i => $st): $row = $existing[$st['enrollment_id']] ?? []; $avg = average($row); ?>
                <tr><td class="num"><?= $i + 1 ?></td><td><span class="name"><?= e(person_name($st)) ?></span><span class="sub"><?= e($st['student_no']) ?></span></td>
                <?php for ($q = 1; $q <= 4; $q++): ?>
                    <td class="num"><?php if ($q === $quarter): ?>
                        <input type="number" name="grade[<?= $st['enrollment_id'] ?>]" min="0" max="100" step="0.01" inputmode="decimal" aria-label="Grade for <?= e(person_name($st)) ?>"
                               value="<?= e(is_post() ? ($_POST['grade'][$st['enrollment_id']] ?? '') : (isset($row[$q]) ? rtrim(rtrim($row[$q], '0'), '.') : '')) ?>"<?= $canEdit ? '' : ' disabled' ?>>
                        <?php else: ?><span class="<?= isset($row[$q]) && $row[$q] < PASSING_GRADE ? 'fail' : '' ?>"><?= isset($row[$q]) ? e(rtrim(rtrim($row[$q], '0'), '.')) : '—' ?></span><?php endif; ?></td>
                <?php endfor; ?>
                <td class="num"><strong class="<?= $avg !== null && $avg < PASSING_GRADE ? 'fail' : '' ?>"><?= $avg !== null ? number_format($avg, 2) : '—' ?></strong></td><td class="small"><?= e(grade_descriptor($avg)) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$students): ?><tr><td colspan="8" class="center muted" style="padding:30px">No students are enrolled in this section yet.</td></tr><?php endif; ?>
            </tbody></table></div>
        <?php if ($students && $canEdit): ?><div class="sticky-save"><span class="muted small">Leave a box empty to clear that grade.</span><button class="btn" type="submit"><?= icon('check') ?> Save Quarter <?= $quarter ?> grades</button></div>
        <?php elseif ($students): ?><div class="sticky-save"><span class="muted small">View only for your role.</span></div><?php endif; ?>
    </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
