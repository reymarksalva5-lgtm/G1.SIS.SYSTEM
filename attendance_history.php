<?php
/** attendance_history.php?enrollment_id= - every attendance record of one student for one school year. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$enrId = get_int('enrollment_id');
$stmt = db()->prepare('SELECT e.*, s.first_name, s.middle_name, s.last_name, s.suffix, s.student_no, sy.name AS year_name, g.name AS grade_name, sec.name AS section_name
                       FROM enrollments e JOIN students s ON s.id = e.student_id JOIN school_years sy ON sy.id = e.school_year_id
                       JOIN grade_levels g ON g.id = e.grade_level_id LEFT JOIN sections sec ON sec.id = e.section_id WHERE e.id = ?');
$stmt->execute([$enrId]);
$e = $stmt->fetch();
if (!$e || (user_has_role('teacher') && !($e['section_id'] && can_access_section((int) $e['section_id'])))) {
    flash('error', 'Attendance record not available.');
    redirect('attendance_summary.php');
}
$stmt = db()->prepare('SELECT a.*,
                              COALESCE(sub.name, "Daily attendance (not subject-specific)") AS subject_name,
                              COALESCE(NULLIF(CONCAT_WS(" ", NULLIF(t.first_name, ""), NULLIF(t.middle_name, ""), NULLIF(t.last_name, "")), ""),
                                       u.full_name, "Not recorded") AS submitted_by
                       FROM attendance a LEFT JOIN subjects sub ON sub.id = a.subject_id
                       LEFT JOIN users u ON u.id = a.recorded_by
                       LEFT JOIN teachers t ON t.user_id = u.id
                       WHERE a.enrollment_id = ? ORDER BY sub.name, a.attendance_date DESC, a.id DESC');
$stmt->execute([$enrId]);
$records = $stmt->fetchAll();
$recordsBySubject = [];
$count = array_fill_keys(['present', 'absent', 'late', 'excused'], 0);
foreach ($records as $r) {
    $subjectKey = $r['subject_id'] === null ? 'daily' : 'subject-' . (int) $r['subject_id'];
    if (!isset($recordsBySubject[$subjectKey])) {
        $recordsBySubject[$subjectKey] = ['subject_name' => $r['subject_name'], 'records' => []];
    }
    $recordsBySubject[$subjectKey]['records'][] = $r;
    $count[$r['status']]++;
}

$page_title = 'Attendance history';
$active = 'attendance';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2><?= e(person_name_natural($e)) ?></h2><p><?= e($e['grade_name'] . ($e['section_name'] ? ' – ' . $e['section_name'] : '')) ?> · S.Y. <?= e($e['year_name']) ?></p></div>
    <a class="btn btn-outline" href="<?= e(url('students_view.php?id=' . $e['student_id'])) ?>"><?= icon('back') ?> Student profile</a></div>
<div class="card"><div class="mini-stats">
    <?php foreach ($count as $k => $n): ?><div class="mini"><b><?= $n ?></b><small><?= ucfirst($k) ?></small></div><?php endforeach; ?>
    <div class="mini"><b><?= $records ? round(($count['present'] + $count['late']) / count($records) * 100) . '%' : '—' ?></b><small>Attendance rate</small></div></div></div>
<?php foreach ($recordsBySubject as $subject): ?>
<div class="card flush"><div class="card-head"><h3><?= e($subject['subject_name']) ?></h3></div><div class="table-wrap"><table class="table"><thead><tr><th>Day and date</th><th>Status</th><th>Teacher who submitted</th><th>Remarks</th></tr></thead><tbody>
<?php foreach ($subject['records'] as $r): ?><tr><td><?= e(format_date($r['attendance_date'], 'l, F j, Y')) ?></td><td><?= badge($r['status']) ?></td><td><?= e($r['submitted_by']) ?></td><td><?= e($r['remarks'] ?: '') ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endforeach; ?>
<?php if (!$records): ?><div class="card empty-state">No attendance recorded yet.</div><?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
