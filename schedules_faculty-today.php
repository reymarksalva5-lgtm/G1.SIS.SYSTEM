<?php
/** schedules_faculty-today.php - list sections the signed-in teacher meets today. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$todayName = date('l');
$year = get_current_school_year();
$teacherId = current_teacher_id();
$sections = [];
if ($year && $teacherId) {
    $stmt = db()->prepare(
        'SELECT DISTINCT sec.id, sec.name AS section_name, gl.name AS grade_name
         FROM schedules s
         JOIN section_subjects ss ON ss.id = s.section_subject_id
         JOIN sections sec ON sec.id = ss.section_id
         JOIN grade_levels gl ON gl.id = sec.grade_level_id
         WHERE sec.school_year_id = ? AND ss.teacher_id = ? AND s.day_of_week = ?
         ORDER BY gl.level_order, sec.name'
    );
    $stmt->execute([$year['id'], $teacherId, $todayName]);
    $sections = $stmt->fetchAll();
}

$page_title = "Today's sections";
$active = 'faculty_schedules';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Sections to meet today</h2><p><?= e($todayName . ', ' . date('F j, Y')) ?><?= $year ? ' · School year ' . e($year['name']) : '' ?></p></div>
    <a class="btn btn-outline" href="<?= e(url('dashboard.php')) ?>"><?= icon('back') ?> Dashboard</a>
</div>
<?php if ($sections): ?>
    <section class="card">
        <div class="card-head"><h3>Today's sections</h3><span class="muted small"><?= count($sections) ?> section<?= count($sections) === 1 ? '' : 's' ?></span></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Grade and section</th></tr></thead>
            <tbody>
            <?php foreach ($sections as $section): ?>
                <tr><td class="name"><?= e($section['grade_name'] . ' – ' . $section['section_name']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php else: ?>
    <div class="card empty-state"><h2>No sections scheduled today</h2><p>You have no scheduled classes for <?= e(strtolower($todayName)) ?>.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
