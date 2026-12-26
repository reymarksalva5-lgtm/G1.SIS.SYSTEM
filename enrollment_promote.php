<?php
/**
 * enrollment_promote.php - move students from one school year to the next.
 *  Promote  -> old enrollment becomes "promoted", a new enrollment in the NEXT grade is created
 *             (Grade 6 pupils become "completed" instead).
 *  Retain   -> old enrollment becomes "retained", a new enrollment in the SAME grade is created.
 * Students who already have an enrollment in the target year are never touched (no duplicates).
 */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$years = get_school_years();                 // newest first
$current = get_current_school_year();

// Default: from = the school year before the current one, to = current
$toId = (int) (get_int('to') ?: ($current['id'] ?? 0));
$fromId = get_int('from');
if (!$fromId) {
    foreach ($years as $y) { if ((int) $y['id'] !== $toId && $y['start_date'] < ($current['start_date'] ?? '9999')) { $fromId = (int) $y['id']; break; } }
}
$gradeFilter = get_int('grade');
$yearById = array_column($years, null, 'id');
$validYears = isset($yearById[$fromId], $yearById[$toId]) && $fromId !== $toId && $yearById[$toId]['start_date'] > $yearById[$fromId]['start_date'];

if (is_post()) {
    verify_csrf();
    $fromId = post_int('from'); $toId = post_int('to');
    $validYears = isset($yearById[$fromId], $yearById[$toId]) && $fromId !== $toId && $yearById[$toId]['start_date'] > $yearById[$fromId]['start_date'];
    $selected = $_POST['enrollment_ids'] ?? [];
    $outcomes = $_POST['outcome'] ?? [];

    if (!$validYears) {
        flash('error', 'The target school year must come after the source school year.');
    } elseif (!is_array($selected) || !$selected) {
        flash('error', 'Select at least one student.');
    } else {
        $pdo = db();
        $promoted = $retained = $completed = $skipped = 0;
        try {
            $pdo->beginTransaction();
            foreach ($selected as $enrId) {
                $enrId = (int) $enrId;
                $outcome = ($outcomes[$enrId] ?? 'promote') === 'retain' ? 'retain' : 'promote';
                $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE id = ? AND school_year_id = ? AND status = "enrolled" FOR UPDATE');
                $stmt->execute([$enrId, $fromId]);
                $old = $stmt->fetch();
                if (!$old) { $skipped++; continue; }

                $stmt = $pdo->prepare('SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND school_year_id = ?');
                $stmt->execute([$old['student_id'], $toId]);
                if ($stmt->fetchColumn() > 0) { $skipped++; continue; }      // already enrolled in target year

                if ($outcome === 'retain') {
                    $newGrade = (int) $old['grade_level_id'];
                    $oldStatus = 'retained';
                } else {
                    $next = get_next_grade_level((int) $old['grade_level_id']);
                    if (!$next) {                                            // Grade 6 graduates
                        $pdo->prepare('UPDATE enrollments SET status = "completed" WHERE id = ?')->execute([$enrId]);
                        $completed++;
                        continue;
                    }
                    $newGrade = (int) $next['id'];
                    $oldStatus = 'promoted';
                }
                $pdo->prepare('UPDATE enrollments SET status = ? WHERE id = ?')->execute([$oldStatus, $enrId]);
                $pdo->prepare('INSERT INTO enrollments (student_id, school_year_id, grade_level_id, status, enrolled_on, remarks, created_by)
                               VALUES (?,?,?, "enrolled", CURDATE(), ?, ?)')
                    ->execute([$old['student_id'], $toId, $newGrade, $oldStatus === 'promoted' ? 'Promoted' : 'Retained', current_user()['id']]);
                $oldStatus === 'promoted' ? $promoted++ : $retained++;
            }
            $pdo->commit();
            log_activity('Promotion processed', "$promoted promoted, $retained retained, $completed completed ({$yearById[$fromId]['name']} → {$yearById[$toId]['name']})");
            flash('success', "Done: $promoted promoted, $retained retained, $completed completed (graduated)" . ($skipped ? ", $skipped skipped." : '.')
                . ' Assign sections to the new enrollments in Sections.');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Promotion failed. Nothing was changed.');
        }
    }
    redirect('enrollment_promote.php?from=' . $fromId . '&to=' . $toId);
}

$rows = [];
if ($validYears) {
    $sql = 'SELECT e.id, e.grade_level_id, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix, g.name AS grade_name, g.level_order, sec.name AS section_name,
                   (SELECT ROUND(AVG(q.fg), 2) FROM (SELECT enrollment_id, subject_id, AVG(grade) fg FROM grades GROUP BY enrollment_id, subject_id) q WHERE q.enrollment_id = e.id) AS general_average
            FROM enrollments e JOIN students s ON s.id = e.student_id JOIN grade_levels g ON g.id = e.grade_level_id
            LEFT JOIN sections sec ON sec.id = e.section_id
            WHERE e.school_year_id = ? AND e.status = "enrolled"
              AND NOT EXISTS (SELECT 1 FROM enrollments n WHERE n.student_id = e.student_id AND n.school_year_id = ?)';
    $params = [$fromId, $toId];
    if ($gradeFilter) { $sql .= ' AND e.grade_level_id = ?'; $params[] = $gradeFilter; }
    $stmt = db()->prepare($sql . ' ORDER BY g.level_order, sec.name, s.last_name, s.first_name');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$page_title = 'Promotion';
$active = 'promotion';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Grade promotion</h2><p>Carry students over to the next school year. Pupils with a general average below <?= PASSING_GRADE ?> are suggested for retention.</p></div></div>
<div class="card flush">
    <form class="filters" method="get">
        <div class="field"><label for="from">From school year</label><select id="from" name="from"><?php foreach ($years as $y): ?><option value="<?= $y['id'] ?>"<?= selected($fromId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="to">To school year</label><select id="to" name="to"><?php foreach ($years as $y): ?><option value="<?= $y['id'] ?>"<?= selected($toId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="grade">Grade level</label><select id="grade" name="grade"><option value="">All grades</option><?php foreach (get_grade_levels() as $gl): ?><option value="<?= $gl['id'] ?>"<?= selected($gradeFilter, $gl['id']) ?>><?= e($gl['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Show students</button></div>
    </form>

    <?php if (!$validYears): ?>
        <div class="empty-state">Choose a source school year and a <strong>later</strong> target school year.</div>
    <?php elseif (!$rows): ?>
        <div class="empty-state">Nobody is waiting to be promoted from <?= e($yearById[$fromId]['name']) ?> to <?= e($yearById[$toId]['name']) ?>.</div>
    <?php else: ?>
    <form method="post"><?= csrf_field() ?>
        <input type="hidden" name="from" value="<?= $fromId ?>"><input type="hidden" name="to" value="<?= $toId ?>">
        <div class="table-wrap"><table class="table">
            <thead><tr><th><input type="checkbox" data-check-all="enrollment_ids[]" aria-label="Select all" checked></th><th>Student</th><th>Current grade</th><th class="center">General avg.</th><th>Outcome</th><th>Next level</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r):
                $fails = $r['general_average'] !== null && (float) $r['general_average'] < PASSING_GRADE;
                $next = get_next_grade_level((int) $r['grade_level_id']); ?>
                <tr><td><input type="checkbox" name="enrollment_ids[]" value="<?= $r['id'] ?>" checked aria-label="Select <?= e(person_name($r)) ?>"></td>
                    <td><span class="name"><?= e(person_name($r)) ?></span><span class="sub"><?= e($r['student_no']) ?></span></td>
                    <td><?= e($r['grade_name']) ?><span class="sub"><?= e($r['section_name'] ?: 'No section') ?></span></td>
                    <td class="center<?= $fails ? ' fail' : '' ?>"><?= $r['general_average'] !== null ? e(number_format((float) $r['general_average'], 2)) : '—' ?></td>
                    <td><select name="outcome[<?= $r['id'] ?>]" aria-label="Outcome">
                        <option value="promote"<?= $fails ? '' : ' selected' ?>><?= $next ? 'Promote' : 'Graduate (complete)' ?></option>
                        <option value="retain"<?= $fails ? ' selected' : '' ?>>Retain</option></select></td>
                    <td class="muted"><?= e($next['name'] ?? 'Completed elementary') ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <div class="sticky-save"><span class="muted"><?= count($rows) ?> student(s) eligible</span>
            <button class="btn" type="submit" data-confirm="Process the selected students? This updates their enrollment records."><?= icon('promote') ?> Process promotion</button></div>
    </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
