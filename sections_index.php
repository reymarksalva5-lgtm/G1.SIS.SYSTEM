<?php
/** sections_index.php - sections per school year (teachers only see their own). Delete is allowed only for empty sections. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher']);
$canManage = user_has_role('admin', 'registrar');

if (is_post()) {
    require_role(['admin', 'registrar']);
    verify_csrf();
    $sectionId = post_int('section_id');
    $stmt = db()->prepare('SELECT s.name, (SELECT COUNT(*) FROM enrollments e WHERE e.section_id = s.id) AS used FROM sections s WHERE s.id = ?');
    $stmt->execute([$sectionId]);
    $sec = $stmt->fetch();
    if (!$sec) {
        flash('error', 'Section not found.');
    } elseif ($sec['used'] > 0) {
        flash('error', 'This section still has students. Move them to another section first.');
    } else {
        db()->prepare('DELETE FROM sections WHERE id = ?')->execute([$sectionId]);
        log_activity('Section deleted', $sec['name']);
        flash('success', 'Section deleted.');
    }
    redirect('sections_index.php?year=' . get_int('year'));
}

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$gradeId = get_int('grade');
$sections = $yearId ? get_sections($yearId, $gradeId ?: null) : [];
$allowed = allowed_section_ids($yearId);
if ($allowed !== null) {
    $sections = array_values(array_filter($sections, fn($s) => in_array((int) $s['id'], $allowed, true)));
}

$page_title = 'Sections';
$active = 'sections';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Grade levels &amp; sections</h2><p>S.Y. <?= e($year['name'] ?? '—') ?> · <?= count($sections) ?> section(s)</p></div>
    <?php if ($canManage): ?><div class="actions"><a class="btn btn-outline" href="<?= e(url('sections_move-student.php?year=' . $yearId)) ?>"><?= icon('students') ?> Move student</a>
        <a class="btn" href="<?= e(url('sections_form.php?year=' . $yearId)) ?>"><?= icon('plus') ?> New section</a></div><?php endif; ?></div>
<div class="card flush">
    <form class="filters" method="get">
        <div class="field"><label for="year">School year</label><select id="year" name="year" data-autosubmit><?php foreach (get_school_years() as $y): ?><option value="<?= $y['id'] ?>"<?= selected($yearId, $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="grade">Grade level</label><select id="grade" name="grade" data-autosubmit><option value="">All grades</option><?php foreach (get_grade_levels() as $g): ?><option value="<?= $g['id'] ?>"<?= selected($gradeId, $g['id']) ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Grade</th><th>Section</th><th>Adviser</th><th style="min-width:160px">Enrolled / capacity</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($sections as $s): $pct = min(100, round($s['student_count'] / max(1, $s['capacity']) * 100)); ?>
            <tr><td><?= e($s['grade_name']) ?></td>
                <td><a class="name" href="<?= e(url('sections_view.php?id=' . $s['id'])) ?>"><?= e($s['name']) ?></a></td>
                <td><?= $s['adviser_name'] ? e($s['adviser_name']) : '<span class="muted">Not assigned</span>' ?></td>
                <td><div style="display:flex;gap:10px;align-items:center"><div class="meter" style="flex:1"><i style="width:<?= $pct ?>%"></i></div><span class="small nowrap"><?= (int) $s['student_count'] ?>/<?= (int) $s['capacity'] ?></span></div></td>
                <td><div class="actions" style="justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('sections_view.php?id=' . $s['id'])) ?>"><?= icon('eye', 15) ?> Open</a>
                    <?php if ($canManage): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e(url('sections_form.php?id=' . $s['id'])) ?>"><?= icon('edit', 15) ?> Edit</a>
                        <form method="post" action="?year=<?= $yearId ?>"><?= csrf_field() ?><input type="hidden" name="section_id" value="<?= $s['id'] ?>">
                            <button class="btn btn-danger btn-sm" data-confirm="Delete section <?= e($s['name']) ?>? This only works for empty sections.">Delete</button></form>
                    <?php endif; ?></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$sections): ?><tr><td colspan="5" class="center muted" style="padding:36px">No sections found.<?= $canManage ? ' Create the first one with “New section”.' : '' ?></td></tr><?php endif; ?>
        </tbody></table></div>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
