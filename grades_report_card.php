<?php
/** grades_report_card.php?enrollment_id= - printable report card for one student in one school year. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$enrId = get_int('enrollment_id');
$stmt = db()->prepare('SELECT e.*, s.student_no, s.lrn, s.first_name, s.middle_name, s.last_name, s.suffix, s.sex, s.birth_date,
                              sy.name AS year_name, g.name AS grade_name, sec.name AS section_name,
                              CONCAT(t.first_name, " ", t.last_name) AS adviser_name
                       FROM enrollments e JOIN students s ON s.id = e.student_id JOIN school_years sy ON sy.id = e.school_year_id
                       JOIN grade_levels g ON g.id = e.grade_level_id LEFT JOIN sections sec ON sec.id = e.section_id
                       LEFT JOIN teachers t ON t.id = sec.adviser_teacher_id WHERE e.id = ?');
$stmt->execute([$enrId]);
$r = $stmt->fetch();
if (!$r) { flash('error', 'Report card not found.'); redirect('students_index.php'); }
if (user_has_role('teacher') && !($r['section_id'] && can_access_section((int) $r['section_id']))) {
    flash('error', 'You can only open report cards of your own sections.');
    redirect('dashboard.php');
}

// Subjects: the grade level's curriculum plus any subject that already has a grade
$stmt = db()->prepare('SELECT DISTINCT sub.id, sub.name FROM subjects sub
                       WHERE sub.id IN (SELECT subject_id FROM grade_level_subjects WHERE grade_level_id = ?)
                          OR sub.id IN (SELECT subject_id FROM grades WHERE enrollment_id = ?) ORDER BY sub.name');
$stmt->execute([$r['grade_level_id'], $enrId]);
$subjects = $stmt->fetchAll();

$grades = [];
$stmt = db()->prepare('SELECT subject_id, quarter, grade FROM grades WHERE enrollment_id = ?');
$stmt->execute([$enrId]);
foreach ($stmt->fetchAll() as $g) $grades[$g['subject_id']][$g['quarter']] = (float) $g['grade'];

$att = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
$stmt = db()->prepare('SELECT status, COUNT(*) c FROM attendance WHERE enrollment_id = ? GROUP BY status');
$stmt->execute([$enrId]);
foreach ($stmt->fetchAll() as $a) $att[$a['status']] = (int) $a['c'];

$finals = []; $complete = true;
foreach ($subjects as $sub) {
    $q = $grades[$sub['id']] ?? [];
    $finals[$sub['id']] = average($q);
    if (count($q) < 4) $complete = false;
}
$general = average(array_filter($finals, fn($v) => $v !== null));

$page_title = 'Report card';
$active = 'students';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head no-print"><a class="btn btn-outline" href="<?= e(url('students_view.php?id=' . $r['student_id'])) ?>"><?= icon('back') ?> Student profile</a>
    <button class="btn" type="button" data-print><?= icon('print') ?> Print report card</button></div>

<article class="report">
    <div class="report-head">
        <img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="">
        <h2><?= e(SCHOOL_NAME) ?></h2><p><?= e(SCHOOL_ADDRESS) ?></p>
        <div class="doc-title">Report on Learning Progress and Achievement</div>
    </div>
    <dl class="dl">
        <div><dt>Learner</dt><dd><?= e(person_name_natural($r)) ?></dd></div>
        <div><dt>LRN / Student no.</dt><dd><?= e(($r['lrn'] ?: '—') . ' / ' . $r['student_no']) ?></dd></div>
        <div><dt>Grade &amp; section</dt><dd><?= e($r['grade_name'] . ($r['section_name'] ? ' – ' . $r['section_name'] : '')) ?></dd></div>
        <div><dt>School year</dt><dd><?= e($r['year_name']) ?></dd></div>
        <div><dt>Sex / Age</dt><dd><?= e($r['sex']) ?> / <?= age_from($r['birth_date']) ?></dd></div>
        <div><dt>Enrollment status</dt><dd><?= e(ucfirst($r['status'])) ?></dd></div>
    </dl>

    <table class="table">
        <thead><tr><th>Subject</th><th class="center">Q1</th><th class="center">Q2</th><th class="center">Q3</th><th class="center">Q4</th><th class="center"><?= $complete ? 'Final' : 'Average' ?></th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($subjects as $sub): $q = $grades[$sub['id']] ?? []; $f = $finals[$sub['id']]; ?>
            <tr><td><?= e($sub['name']) ?></td>
                <?php for ($i = 1; $i <= 4; $i++): ?><td class="num <?= isset($q[$i]) && $q[$i] < PASSING_GRADE ? 'fail' : '' ?>"><?= isset($q[$i]) ? e(rtrim(rtrim(number_format($q[$i], 2), '0'), '.')) : '' ?></td><?php endfor; ?>
                <td class="num"><strong class="<?= $f !== null && $f < PASSING_GRADE ? 'fail' : '' ?>"><?= $f !== null ? number_format($f, 2) : '' ?></strong></td>
                <td class="small"><?= $f === null ? '' : ($f >= PASSING_GRADE ? 'Passed' : 'Failed') ?></td></tr>
        <?php endforeach; ?>
            <tr style="background:#EEF4EF"><td><strong>General average</strong></td><td colspan="4"></td>
                <td class="num"><strong class="<?= $general !== null && $general < PASSING_GRADE ? 'fail' : '' ?>"><?= $general !== null ? number_format($general, 2) : '—' ?></strong></td>
                <td class="small"><?= e(grade_descriptor($general)) ?></td></tr>
        </tbody>
    </table>
    <?php if (!$complete): ?><p class="muted small" style="margin-top:8px">Not all quarters are recorded yet; averages are provisional.</p><?php endif; ?>

    <h3 style="margin-top:22px">Attendance sessions</h3>
    <table class="table"><thead><tr><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Attendance rate</th></tr></thead>
        <tbody><tr><td class="num"><?= $att['present'] ?></td><td class="num"><?= $att['absent'] ?></td><td class="num"><?= $att['late'] ?></td><td class="num"><?= $att['excused'] ?></td>
            <td class="num"><?= array_sum($att) ? round(($att['present'] + $att['late']) / array_sum($att) * 100) . '%' : '—' ?></td></tr></tbody></table>

    <p class="small muted" style="margin-top:16px">Grading scale: 90–100 Outstanding · 85–89 Very Satisfactory · 80–84 Satisfactory · 75–79 Fairly Satisfactory · below 75 Did Not Meet Expectations. Passing grade: <?= PASSING_GRADE ?>.</p>
    <div class="report-foot"><div><?= e($r['adviser_name'] ?: '') ?>&nbsp;<br><span class="muted">Class adviser</span></div><div>School principal<br><span class="muted">Signature over printed name</span></div></div>
</article>
<?php require __DIR__ . '/includes_footer.php'; ?>
