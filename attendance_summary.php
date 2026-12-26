<?php
/** attendance_summary.php - monthly attendance totals per student for a section. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$allowed = allowed_section_ids($yearId);
$sections = array_values(array_filter(get_sections($yearId), fn($s) => $allowed === null || in_array((int) $s['id'], $allowed, true)));
$sectionId = get_int('section_id') ?: (int) ($sections[0]['id'] ?? 0);
if ($sectionId && !can_access_section($sectionId)) { flash('error', 'You cannot view that section.'); redirect('attendance_summary.php'); }
$canRecordAttendance = false;
$teacherId = user_has_role('teacher') ? current_teacher_id() : null;
if ($teacherId && $sectionId) {
    $stmt = db()->prepare('SELECT COUNT(*) FROM section_subjects WHERE section_id = ? AND teacher_id = ?');
    $stmt->execute([$sectionId, $teacherId]);
    $canRecordAttendance = (int) $stmt->fetchColumn() > 0;
}

$month = get_str('month');                       // YYYY-MM, or '' for the whole school year
if ($month !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = '';
$rows = [];
if ($sectionId) {
    $sql = 'SELECT e.id AS enrollment_id, s.first_name, s.middle_name, s.last_name, s.suffix,
                   SUM(a.status = "present") AS present, SUM(a.status = "absent") AS absent, SUM(a.status = "late") AS late, SUM(a.status = "excused") AS excused, COUNT(a.id) AS total
            FROM enrollments e JOIN students s ON s.id = e.student_id
            LEFT JOIN attendance a ON a.enrollment_id = e.id' . ($month ? ' AND DATE_FORMAT(a.attendance_date, "%Y-%m") = ?' : '') . '
            WHERE e.section_id = ? AND e.status = "enrolled" GROUP BY e.id, s.id ORDER BY s.last_name, s.first_name';
    $stmt = db()->prepare($sql);
    $stmt->execute($month ? [$month, $sectionId] : [$sectionId]);
    $rows = $stmt->fetchAll();
}
$totals = array_fill_keys(['present', 'absent', 'late', 'excused', 'total'], 0);
foreach ($rows as $r) foreach ($totals as $k => $_) $totals[$k] += (int) $r[$k];

$page_title = 'Attendance summary';
$active = 'attendance';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Attendance summary</h2><p>Counts are attendance sessions, including older daily records; attendance rate counts present and late as attended.</p></div>
    <div class="actions"><?php if ($canRecordAttendance): ?><a class="btn" href="<?= e(url('attendance_index.php?section_id=' . $sectionId)) ?>"><?= icon('attendance') ?> Record attendance</a><?php endif; ?>
        <button class="btn btn-outline no-print" type="button" data-print><?= icon('print') ?> Print</button></div></div>
<div class="card flush">
    <form class="filters no-print" method="get">
        <div class="field"><label for="year">School year</label><select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section_id">Section</label><select id="section_id" name="section_id" data-autosubmit><?php foreach ($sections as $s): ?><option value="<?= $s['id'] ?>"<?= selected($sectionId, $s['id']) ?>><?= e($s['grade_name'] . ' – ' . $s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="month">Month</label><input type="month" id="month" name="month" value="<?= e($month) ?>"></div>
        <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Apply</button></div>
        <?php if ($month): ?><div class="field" style="flex:0 0 auto"><a class="btn btn-outline" href="?year=<?= $yearId ?>&section_id=<?= $sectionId ?>">Whole year</a></div><?php endif; ?>
    </form>
    <?php if (!$sections): ?><div class="empty-state">No sections available.</div><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><th class="center">Present</th><th class="center">Absent</th><th class="center">Late</th><th class="center">Excused</th><th class="center">Sessions</th><th style="min-width:150px">Attendance rate</th><th class="no-print"></th></tr></thead><tbody>
        <?php foreach ($rows as $r): $rate = $r['total'] ? round(($r['present'] + $r['late']) / $r['total'] * 100) : null; ?>
            <tr><td class="name"><?= e(person_name($r)) ?></td><td class="num"><?= (int) $r['present'] ?></td><td class="num <?= $r['absent'] >= 3 ? 'fail' : '' ?>"><?= (int) $r['absent'] ?></td>
                <td class="num"><?= (int) $r['late'] ?></td><td class="num"><?= (int) $r['excused'] ?></td><td class="num"><?= (int) $r['total'] ?></td>
                <td><?php if ($rate !== null): ?><div style="display:flex;gap:8px;align-items:center"><div class="meter" style="flex:1"><i style="width:<?= $rate ?>%"></i></div><span class="small"><?= $rate ?>%</span></div><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                <td class="no-print text-right"><a class="btn btn-outline btn-sm" href="<?= e(url('attendance_history.php?enrollment_id=' . $r['enrollment_id'])) ?>">History</a></td></tr>
        <?php endforeach; ?>
        <?php if ($rows): ?><tr style="background:#F3F6F2"><td class="name">Section total</td><td class="num"><?= $totals['present'] ?></td><td class="num"><?= $totals['absent'] ?></td><td class="num"><?= $totals['late'] ?></td><td class="num"><?= $totals['excused'] ?></td><td class="num"><?= $totals['total'] ?></td>
            <td><strong><?= $totals['total'] ? round(($totals['present'] + $totals['late']) / $totals['total'] * 100) . '%' : '—' ?></strong></td><td class="no-print"></td></tr>
        <?php else: ?><tr><td colspan="8" class="center muted" style="padding:30px">No students in this section.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
