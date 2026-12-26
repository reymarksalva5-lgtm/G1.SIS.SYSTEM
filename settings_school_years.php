<?php
/** settings_school_years.php - add school years and choose the current one. Admin only. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = post_str('action');
    if ($action === 'add') {
        $name = post_str('name'); $start = post_str('start_date'); $end = post_str('end_date');
        if (!preg_match('/^\d{4}-\d{4}$/', $name)) $errors[] = 'Name must look like 2027-2028.';
        elseif ((int) substr($name, 5) !== (int) substr($name, 0, 4) + 1) $errors[] = 'The second year must follow the first (e.g. 2027-2028).';
        if (!valid_date($start) || !valid_date($end)) $errors[] = 'Enter valid start and end dates.';
        elseif ($end <= $start) $errors[] = 'The end date must be after the start date.';
        if (!$errors) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM school_years WHERE name = ?');
            $stmt->execute([$name]);
            if ($stmt->fetchColumn() > 0) $errors[] = 'That school year already exists.';
        }
        if (!$errors) {
            db()->prepare('INSERT INTO school_years (name, start_date, end_date) VALUES (?,?,?)')->execute([$name, $start, $end]);
            log_activity('School year added', $name);
            flash('success', "School year $name added.");
            redirect('settings_school_years.php');
        }
    } elseif ($action === 'set_current') {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->exec('UPDATE school_years SET is_current = 0');
        $pdo->prepare('UPDATE school_years SET is_current = 1 WHERE id = ?')->execute([post_int('year_id')]);
        $pdo->commit();
        log_activity('Current school year changed', '');
        flash('success', 'Current school year updated.');
        redirect('settings_school_years.php');
    }
}
$years = db()->query('SELECT sy.*, (SELECT COUNT(*) FROM enrollments e WHERE e.school_year_id = sy.id) AS enrollments,
                      (SELECT COUNT(*) FROM sections s WHERE s.school_year_id = sy.id) AS sections FROM school_years sy ORDER BY start_date DESC')->fetchAll();

$page_title = 'School years';
$active = 'years';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>School years</h2><p>The <strong>current</strong> school year is used by default for enrollment, grades and attendance.</p></div></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="grid-2">
<div class="card flush"><div class="table-wrap"><table class="table"><thead><tr><th>School year</th><th>Dates</th><th class="center">Sections</th><th class="center">Enrollments</th><th></th></tr></thead><tbody>
<?php foreach ($years as $y): ?>
    <tr><td class="name"><?= e($y['name']) ?> <?= $y['is_current'] ? '<span class="badge badge-green">Current</span>' : '' ?></td>
        <td class="small"><?= e(format_date($y['start_date'])) ?> – <?= e(format_date($y['end_date'])) ?></td><td class="center"><?= (int) $y['sections'] ?></td><td class="center"><?= (int) $y['enrollments'] ?></td>
        <td class="text-right"><?php if (!$y['is_current']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_current"><input type="hidden" name="year_id" value="<?= $y['id'] ?>">
            <button class="btn btn-outline btn-sm" data-confirm="Make <?= e($y['name']) ?> the current school year?">Set as current</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="card-head"><h3>Add school year</h3></div>
    <div class="form-grid cols-2">
        <div class="field wide"><label for="name">Name</label><input type="text" id="name" name="name" value="<?= value('name') ?>" placeholder="2027-2028" required></div>
        <div class="field"><label for="start_date">Start date</label><input type="date" id="start_date" name="start_date" value="<?= value('start_date') ?>" required></div>
        <div class="field"><label for="end_date">End date</label><input type="date" id="end_date" name="end_date" value="<?= value('end_date') ?>" required></div></div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?> Add</button></div></form>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
