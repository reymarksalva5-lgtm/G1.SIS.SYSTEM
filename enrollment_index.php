<?php
/** enrollment_index.php - enrollment records for one school year, with filters. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$q = get_str('q');
$gradeId = get_int('grade');
$sectionId = get_int('section');
$status = get_str('status');

$from = ' FROM enrollments e
          JOIN students s ON s.id = e.student_id
          JOIN grade_levels g ON g.id = e.grade_level_id
          LEFT JOIN sections sec ON sec.id = e.section_id';
$where = ' WHERE e.school_year_id = ?';
$params = [$yearId];
if ($q !== '') {
    $where .= ' AND (s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ? OR s.student_no LIKE ? OR s.lrn LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($gradeId)   { $where .= ' AND e.grade_level_id = ?'; $params[] = $gradeId; }
if ($sectionId) { $where .= ' AND e.section_id = ?';     $params[] = $sectionId; }
if ($status === 'nosection') {
    $where .= ' AND e.section_id IS NULL AND e.status = "enrolled"';
} elseif ($status !== '') {
    $where .= ' AND e.status = ?';
    $params[] = $status;
}

$stmt = db()->prepare('SELECT COUNT(*)' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
[$offset, $pages, $page] = paginate($total);

$stmt = db()->prepare('SELECT e.*, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix, g.name AS grade_name, sec.name AS section_name'
    . $from . $where . ' ORDER BY g.level_order, sec.name, s.last_name, s.first_name LIMIT ' . PER_PAGE . ' OFFSET ' . $offset);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$statuses = ['enrolled', 'promoted', 'retained', 'completed', 'dropped', 'transferred'];
$page_title = 'Enrollment';
$active = 'enrollment';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Enrollment records</h2><p><?= $total ?> record<?= $total === 1 ? '' : 's' ?> for S.Y. <?= e($year['name'] ?? '—') ?></p></div>
    <div class="actions">
        <a class="btn btn-outline" href="<?= e(url('enrollment_promote.php')) ?>"><?= icon('promote') ?> Promotion</a>
        <a class="btn" href="<?= e(url('enrollment_form.php?year=' . $yearId)) ?>"><?= icon('plus') ?> Enroll student</a>
    </div>
</div>
<div class="card flush">
    <form class="filters" method="get">
        <div class="field grow"><label for="q">Search</label>
            <div class="has-icon"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, LRN or student no."></div></div>
        <div class="field"><label for="year">School year</label>
            <select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="grade">Grade level</label>
            <select id="grade" name="grade"><option value="">All</option><?php foreach (get_grade_levels() as $gl): ?><option value="<?= $gl['id'] ?>"<?= selected($gradeId, $gl['id']) ?>><?= e($gl['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section">Section</label>
            <select id="section" name="section"><option value="">All</option><?php foreach (get_sections($yearId) as $sec): ?><option value="<?= $sec['id'] ?>"<?= selected($sectionId, $sec['id']) ?>><?= e($sec['grade_name'] . ' – ' . $sec['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="status">Status</label>
            <select id="status" name="status"><option value="">All</option><option value="nosection"<?= selected($status, 'nosection') ?>>Enrolled, no section</option>
                <?php foreach ($statuses as $st): ?><option value="<?= $st ?>"<?= selected($status, $st) ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Apply</button></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><th>Grade</th><th>Section</th><th>Status</th><th>Enrolled on</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><a class="name" href="<?= e(url('students_view.php?id=' . $r['student_id'])) ?>"><?= e(person_name($r)) ?></a><span class="sub"><?= e($r['student_no']) ?></span></td>
                <td><?= e($r['grade_name']) ?></td>
                <td><?= $r['section_name'] ? e($r['section_name']) : '<span class="muted">Unassigned</span>' ?></td>
                <td><?= badge($r['status']) ?></td><td><?= e(format_date($r['enrolled_on'])) ?></td>
                <td><div class="actions" style="justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('enrollment_form.php?id=' . $r['id'])) ?>"><?= icon('edit', 15) ?> Manage</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('grades_report_card.php?enrollment_id=' . $r['id'])) ?>">Report card</a></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="center muted" style="padding:36px">No enrollment records found.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php render_pagination($page, $pages); ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
