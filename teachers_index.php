<?php
/** teachers_index.php - list teachers. Admin can add/edit/deactivate; registrar can only view. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);
$canEdit = user_has_role('admin');

if (is_post()) {
    require_role(['admin']);
    verify_csrf();
    $tid = post_int('teacher_id');
    $newStatus = post_str('action') === 'activate' ? 'active' : 'inactive';
    $stmt = db()->prepare('SELECT * FROM teachers WHERE id = ?');
    $stmt->execute([$tid]);
    $t = $stmt->fetch();
    if ($t) {
        db()->prepare('UPDATE teachers SET status = ? WHERE id = ?')->execute([$newStatus, $tid]);
        if ($t['user_id']) {   // keep the login account in step
            db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $t['user_id']]);
        }
        log_activity('Teacher ' . ($newStatus === 'active' ? 'activated' : 'deactivated'), $t['last_name'] . ', ' . $t['first_name']);
        flash('success', 'Teacher ' . ($newStatus === 'active' ? 'activated.' : 'deactivated.'));
    }
    redirect('teachers_index.php');
}

$q = get_str('q');
$status = get_str('status') ?: 'active';
$year = get_current_school_year();
$sql = 'SELECT t.*, u.username,
               (SELECT CONCAT(g.name, " – ", s.name) FROM sections s JOIN grade_levels g ON g.id = s.grade_level_id
                 WHERE s.adviser_teacher_id = t.id AND s.school_year_id = ? LIMIT 1) AS advisory,
               (SELECT COUNT(*) FROM section_subjects ss JOIN sections s ON s.id = ss.section_id
                 WHERE ss.teacher_id = t.id AND s.school_year_id = ?) AS subject_load
        FROM teachers t LEFT JOIN users u ON u.id = t.user_id WHERE 1=1';
$params = [$year['id'] ?? 0, $year['id'] ?? 0];
if ($q !== '') {
    $sql .= ' AND (t.first_name LIKE ? OR t.last_name LIKE ? OR t.employee_no LIKE ? OR t.email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== 'all') { $sql .= ' AND t.status = ?'; $params[] = $status; }
$stmt = db()->prepare($sql . ' ORDER BY t.last_name, t.first_name');
$stmt->execute($params);
$teachers = $stmt->fetchAll();

$page_title = 'Teachers';
$active = 'teachers';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Teachers</h2><p><?= count($teachers) ?> teacher(s) · load shown for S.Y. <?= e($year['name'] ?? '—') ?></p></div>
    <?php if ($canEdit): ?><div class="actions"><a class="btn btn-outline" href="<?= e(url('teachers_requests.php')) ?>"><?= icon('inbox') ?> Account requests</a><a class="btn" href="<?= e(url('teachers_form.php')) ?>"><?= icon('plus') ?> Add teacher</a></div><?php endif; ?></div>
<div class="card flush">
    <form class="filters" method="get">
        <div class="field grow"><label for="q">Search</label><div class="has-icon"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, employee no. or email"></div></div>
        <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit>
            <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>"<?= selected($status, $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Search</button></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Teacher</th><th>Employee no.</th><th>Advisory class</th><th class="center">Subjects</th><th>Login</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($teachers as $t): ?>
            <tr><td><a class="name" href="<?= e(url('teachers_view.php?id=' . $t['id'])) ?>"><?= e(person_name($t)) ?></a><span class="sub"><?= e($t['email'] ?: '') ?></span></td>
                <td><?= e($t['employee_no']) ?></td><td><?= $t['advisory'] ? e($t['advisory']) : '<span class="muted">—</span>' ?></td>
                <td class="center"><?= (int) $t['subject_load'] ?></td><td><?= $t['username'] ? e($t['username']) : '<span class="muted">No account</span>' ?></td>
                <td><?= badge($t['status']) ?></td>
                <td><div class="actions" style="justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('teachers_view.php?id=' . $t['id'])) ?>"><?= icon('eye', 15) ?> View</a>
                    <?php if ($canEdit): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e(url('teachers_form.php?id=' . $t['id'])) ?>"><?= icon('edit', 15) ?> Edit</a>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="teacher_id" value="<?= $t['id'] ?>">
                            <?php if ($t['status'] === 'active'): ?><button class="btn btn-danger btn-sm" name="action" value="deactivate" data-confirm="Deactivate this teacher? Their login will also be disabled.">Deactivate</button>
                            <?php else: ?><button class="btn btn-outline btn-sm" name="action" value="activate">Activate</button><?php endif; ?></form>
                    <?php endif; ?></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$teachers): ?><tr><td colspan="7" class="center muted" style="padding:36px">No teachers found.</td></tr><?php endif; ?>
        </tbody></table></div>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
