<?php
/** students_index.php - searchable, filterable list of students. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);

// ---- Read filters from the URL ------------------------------------------------
$q        = get_str('q');
$gradeId  = get_int('grade');
$sectionId = get_int('section');
$status   = get_str('status') ?: 'active';          // active | inactive | archived | all

// ---- Build the SQL step by step (every value is a ? placeholder) ----------------
$from = ' FROM students s
          JOIN guardians gd ON gd.id = s.guardian_id
          LEFT JOIN enrollments e ON e.student_id = s.id AND e.school_year_id = ?
          LEFT JOIN grade_levels g ON g.id = e.grade_level_id
          LEFT JOIN sections sec ON sec.id = e.section_id';
$where = ' WHERE 1=1';
$params = [$yearId];

if ($q !== '') {
    $where .= ' AND (s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?
                     OR s.lrn LIKE ? OR s.student_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status !== 'all') {
    $where .= ' AND s.status = ?';
    $params[] = $status;
}
if ($gradeId) {
    $where .= ' AND e.grade_level_id = ?';
    $params[] = $gradeId;
}
if ($sectionId) {
    $where .= ' AND e.section_id = ?';
    $params[] = $sectionId;
}
// Teachers only see students of the sections they handle
$allowed = allowed_section_ids($yearId);
if ($allowed !== null) {
    if (!$allowed) {
        $where .= ' AND 1=0';
    } else {
        $where .= ' AND e.section_id IN (' . implode(',', array_fill(0, count($allowed), '?')) . ')';
        $params = array_merge($params, $allowed);
    }
}

$stmt = db()->prepare('SELECT COUNT(*)' . $from . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
[$offset, $pages, $page] = paginate($total);

$stmt = db()->prepare(
    'SELECT s.*, gd.full_name AS guardian_name, gd.phone AS guardian_phone,
            g.name AS grade_name, sec.name AS section_name, e.status AS enrollment_status'
    . $from . $where . ' ORDER BY s.last_name, s.first_name LIMIT ' . PER_PAGE . ' OFFSET ' . $offset);
$stmt->execute($params);
$students = $stmt->fetchAll();

$gradeLevels = get_grade_levels();
$sections = get_sections($yearId);
$canEdit = user_has_role('admin', 'registrar');

$isArchiveView = $status === 'archived';
$page_title = $isArchiveView ? 'Archives' : 'Students';
$active = $isArchiveView ? 'archives' : 'students';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2><?= $isArchiveView ? 'Archived students' : 'Student records' ?></h2><p><?= $total ?> student<?= $total === 1 ? '' : 's' ?> found<?= $isArchiveView ? ' · archived records are retained and can be restored' : ' · grade &amp; section shown for S.Y. ' . e($year['name'] ?? '—') ?></p></div>
    <?php if ($canEdit && !$isArchiveView): ?><a class="btn" href="<?= e(url('students_form.php')) ?>"><?= icon('plus') ?> New student</a><?php endif; ?>
</div>

<div class="card flush">
    <form class="filters" method="get">
        <div class="field grow"><label for="q">Search</label>
            <div class="has-icon"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, LRN or student no."></div></div>
        <div class="field"><label for="year">School year</label>
            <select id="year" name="year" data-autosubmit>
                <?php foreach (get_school_years() as $y): ?>
                    <option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option>
                <?php endforeach; ?></select></div>
        <div class="field"><label for="grade">Grade level</label>
            <select id="grade" name="grade"><option value="">All grades</option>
                <?php foreach ($gradeLevels as $g): ?><option value="<?= $g['id'] ?>"<?= selected($gradeId, $g['id']) ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="section">Section</label>
            <select id="section" name="section"><option value="">All sections</option>
                <?php foreach ($sections as $sec): ?><option value="<?= $sec['id'] ?>"<?= selected($sectionId, $sec['id']) ?>><?= e($sec['grade_name'] . ' – ' . $sec['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="status">Record status</label>
            <select id="status" name="status">
                <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'archived' => 'Archived', 'all' => 'All'] as $k => $label): ?>
                    <option value="<?= $k ?>"<?= selected($status, $k) ?>><?= $label ?></option><?php endforeach; ?></select></div>
        <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Apply</button></div>
        <?php if ($q || $gradeId || $sectionId || $status !== 'active'): ?>
            <div class="field" style="flex:0 0 auto"><a class="btn btn-outline" href="?year=<?= $yearId ?>">Reset</a></div>
        <?php endif; ?>
    </form>

    <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><th>LRN</th><th>Grade &amp; section</th><th>Guardian</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): ?>
            <tr>
                <td><a class="name" href="<?= e(url('students_view.php?id=' . $s['id'])) ?>"><?= e(person_name($s)) ?></a>
                    <span class="sub"><?= e($s['student_no']) ?> · <?= e($s['sex']) ?>, <?= age_from($s['birth_date']) ?> yrs</span></td>
                <td><?= e($s['lrn'] ?: '—') ?></td>
                <td><?php if ($s['grade_name']): ?><?= e($s['grade_name']) ?><span class="sub"><?= e($s['section_name'] ?: 'No section yet') ?></span>
                    <?php else: ?><span class="muted">Not enrolled</span><?php endif; ?></td>
                <td><?= e($s['guardian_name']) ?><span class="sub"><?= e($s['guardian_phone']) ?></span></td>
                <td><?= badge($s['status']) ?></td>
                <td><div class="actions" style="justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('students_view.php?id=' . $s['id'])) ?>"><?= icon('eye', 15) ?> View</a>
                    <?php if ($canEdit): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e(url('students_form.php?id=' . $s['id'])) ?>"><?= icon('edit', 15) ?> Edit</a>
                        <form method="post" action="<?= e(url('students_status.php')) ?>"><?= csrf_field() ?>
                            <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
                            <?php if ($s['status'] === 'active'): ?>
                                <button class="btn btn-danger btn-sm" name="action" value="archive" data-confirm="Archive <?= e(person_name_natural($s)) ?>? The record is kept but hidden from the active list."><?= icon('archive', 15) ?> Archive</button>
                            <?php else: ?>
                                <button class="btn btn-outline btn-sm" name="action" value="restore">Restore</button>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="6" class="center muted" style="padding:36px">No students match your search.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php render_pagination($page, $pages); ?>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
