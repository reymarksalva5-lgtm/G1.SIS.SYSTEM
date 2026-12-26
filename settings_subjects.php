<?php
/** settings_subjects.php - manage subjects and choose which grade levels take each subject (the curriculum). Admin only. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);
$errors = [];
$gradeLevels = get_grade_levels();

if (is_post()) {
    verify_csrf();
    $action = post_str('action');
    if ($action === 'add') {
        $code = strtoupper(post_str('code')); $name = post_str('name');
        if (!preg_match('/^[A-Z0-9]{2,15}$/', $code)) $errors[] = 'Code must be 2–15 letters/numbers (e.g. MATH).';
        if ($name === '' || mb_strlen($name) > 80) $errors[] = 'Subject name is required.';
        if (!$errors) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM subjects WHERE code = ? OR name = ?');
            $stmt->execute([$code, $name]);
            if ($stmt->fetchColumn() > 0) $errors[] = 'A subject with that code or name already exists.';
        }
        if (!$errors) {
            db()->prepare('INSERT INTO subjects (code, name) VALUES (?,?)')->execute([$code, $name]);
            log_activity('Subject added', $name);
            flash('success', 'Subject added. Tick the grade levels that take it, then save the curriculum.');
            redirect('settings_subjects.php');
        }
    } elseif ($action === 'save_curriculum') {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM grade_level_subjects');
        $ins = $pdo->prepare('INSERT INTO grade_level_subjects (grade_level_id, subject_id) VALUES (?,?)');
        foreach ((array) ($_POST['curriculum'] ?? []) as $pair) {
            if (preg_match('/^(\d+)-(\d+)$/', (string) $pair, $m)) $ins->execute([(int) $m[1], (int) $m[2]]);
        }
        $pdo->exec('UPDATE subjects SET is_active = 0');
        foreach (array_map('intval', (array) ($_POST['active'] ?? [])) as $sid) {
            $pdo->prepare('UPDATE subjects SET is_active = 1 WHERE id = ?')->execute([$sid]);
        }
        $pdo->commit();
        log_activity('Curriculum updated', '');
        flash('success', 'Curriculum saved. For sections that already exist, open the section and press “Sync subjects” to pick up new subjects.');
        redirect('settings_subjects.php');
    }
}
$subjects = db()->query('SELECT * FROM subjects ORDER BY name')->fetchAll();
$map = [];
foreach (db()->query('SELECT grade_level_id, subject_id FROM grade_level_subjects')->fetchAll() as $r) $map[$r['grade_level_id'] . '-' . $r['subject_id']] = true;

$page_title = 'Subjects & curriculum';
$active = 'subjects';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Subjects &amp; curriculum</h2><p>Tick the grade levels that take each subject. New sections copy this curriculum automatically.</p></div></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="card flush"><?= csrf_field() ?><input type="hidden" name="action" value="save_curriculum">
    <div class="table-wrap"><table class="table"><thead><tr><th>Subject</th><th class="center">Active</th>
        <?php foreach ($gradeLevels as $g): ?><th class="center"><?= e(str_replace('Kindergarten', 'K', str_replace('Grade ', 'G', $g['name']))) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($subjects as $s): ?>
        <tr>
    <td class="name">
        <?= e($s['name']) ?>
        <span class="sub"><?= e($s['code']) ?></span>

        <a href="<?= e(url('settings_subject_form.php?id=' . $s['id'])) ?>"
           class="btn btn-sm btn-outline">
            Edit
        </a>
    </td>
            <?php foreach ($gradeLevels as $g): ?><td class="center"><input type="checkbox" name="curriculum[]" value="<?= $g['id'] . '-' . $s['id'] ?>"<?= isset($map[$g['id'] . '-' . $s['id']]) ? ' checked' : '' ?> aria-label="<?= e($s['name'] . ' for ' . $g['name']) ?>"></td><?php endforeach; ?></tr>
    <?php endforeach; ?></tbody></table></div>
    <div class="sticky-save"><span class="muted small">Removing a subject here does not delete grades that were already recorded.</span><button class="btn" type="submit"><?= icon('check') ?> Save curriculum</button></div>
</form>
<form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="card-head"><h3>Add a subject</h3></div>
    <div class="form-grid cols-2"><div class="field"><label for="code">Code</label><input type="text" id="code" name="code" value="<?= value('code') ?>" maxlength="15" required></div>
        <div class="field"><label for="name">Subject name</label><input type="text" id="name" name="name" value="<?= value('name') ?>" maxlength="80" required></div></div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?> Add subject</button></div></form>
<?php require __DIR__ . '/includes_footer.php'; ?>
