
<?php
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

$id = get_int('id');
$stmt = db()->prepare('SELECT * FROM subjects WHERE id = ?');
$stmt->execute([$id]);
$subject = $stmt->fetch();

if (!$subject) {
    flash('error', 'Subject not found.');
    redirect('settings_subjects.php');
}

$errors = [];

if (is_post()) {
    verify_csrf();
    $action = post_str('action');

    // UPDATE SUBJECT
    if ($action === 'update') {
        $code = strtoupper(post_str('code'));
        $name = post_str('name');

        if (!preg_match('/^[A-Z0-9]{2,15}$/', $code)) {
            $errors[] = 'Invalid subject code.';
        }

        if ($name === '' || mb_strlen($name) > 80) {
            $errors[] = 'Subject name is required.';
        }

        if (!$errors) {
            $check = db()->prepare(
                'SELECT COUNT(*) FROM subjects
                 WHERE (code = ? OR name = ?) AND id != ?'
            );
            $check->execute([$code, $name, $id]);

            if ($check->fetchColumn() > 0) {
                $errors[] = 'Subject code or name already exists.';
            }
        }

        if (!$errors) {
            db()->prepare(
                'UPDATE subjects SET code = ?, name = ?
                 WHERE id = ?'
            )->execute([$code, $name, $id]);

            log_activity('Subject updated', $name);
            flash('success', 'Subject updated successfully.');
            redirect('settings_subjects.php');
        }
    }

    // DELETE SUBJECT
    elseif ($action === 'delete') {
        $check = db()->prepare(
            'SELECT COUNT(*) FROM grades WHERE subject_id = ?'
        );
        $check->execute([$id]);

        if ($check->fetchColumn() > 0) {
            $errors[] =
                'Cannot delete this subject because student grades are recorded. Deactivate it instead.';
        } else {
            try {
                db()->prepare(
                    'DELETE FROM subjects WHERE id = ?'
                )->execute([$id]);

                log_activity('Subject deleted', $subject['name']);
                flash('success', 'Subject deleted successfully.');
                redirect('settings_subjects.php');

            } catch (PDOException $e) {
                $errors[] = 'Unable to delete this subject. Check its existing records.';
            }
        }
    }
}

$page_title = 'Edit Subject';
$active = 'subjects';
require __DIR__ . '/includes_header.php';
?>

<div class="page-head">
    <div>
        <h2>Edit Subject</h2>
        <p>Manage subject information.</p>
    </div>
</div>

<?php if ($errors): ?>
<div class="alert alert-error">
    <ul>
        <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">

    <div class="form-grid cols-2">
        <div class="field">
            <label>Subject Code</label>
            <input type="text" name="code"
                maxlength="15" required
                value="<?= value('code', $subject) ?>">
        </div>

        <div class="field">
            <label>Subject Name</label>
            <input type="text" name="name"
                maxlength="80" required
                value="<?= value('name', $subject) ?>">
        </div>
    </div>

    <div class="form-actions">
        <a class="btn btn-outline"
            href="<?= e(url('settings_subjects.php')) ?>">
            Cancel
        </a>

        <button class="btn" type="submit">
            Save Changes
        </button>
    </div>
</form>

<form method="post" class="card"
    onsubmit="return confirm('Are you sure you want to delete this subject? This cannot be undone.');">

    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete">

    <div class="card-head">
        <h3>Delete Subject</h3>
    </div>

    <p class="muted">
        Subjects with recorded student grades cannot be deleted.
    </p>

    <button type="submit" class="btn btn-danger">
        Delete Subject
    </button>
</form>

<?php require __DIR__ . '/includes_footer.php'; ?>
