<?php
/** users_form.php - create/edit an account. Teacher accounts are normally created from Teachers, but can be made here too. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

$id = get_int('id');
$user = null;
if ($id) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) { flash('error', 'Account not found.'); redirect('users_index.php'); }
}
$isEdit = $user !== null;
$isSelf = $isEdit && (int) $user['id'] === current_user()['id'];
$errors = [];

if (is_post()) {
    verify_csrf();
    $username = post_str('username'); $fullName = post_str('full_name'); $email = post_str('email');
    $role = post_str('role'); $password = $_POST['password'] ?? '';
    if ($isSelf) $role = $user['role'];   // admins cannot demote themselves by accident

    if (!$isEdit && !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) $errors[] = 'Username must be 3–50 characters: letters, numbers, dot, dash or underscore.';
    if (mb_strlen($fullName) < 2) $errors[] = 'Full name is required.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
    if (!in_array($role, ['admin', 'registrar', 'teacher', 'principal'], true)) $errors[] = 'Choose a role.';
    if (!$isEdit || $password !== '') { if ($m = password_problem($password)) $errors[] = $m; }
    if (!$errors && !$isEdit) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That username is already taken.';
    }
    if (!$errors && $email !== '') {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$email, $id]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That email is already used by another account.';
    }
    if (!$errors) {
        if ($isEdit) {
            db()->prepare('UPDATE users SET full_name=?, email=?, role=? WHERE id=?')->execute([$fullName, $email ?: null, $role, $id]);
            if ($password !== '') {
                db()->prepare('UPDATE users SET password_hash=?, failed_attempts=0, locked_until=NULL WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
        } else {
            db()->prepare('INSERT INTO users (username, password_hash, full_name, email, role) VALUES (?,?,?,?,?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $email ?: null, $role]);
        }
        log_activity($isEdit ? 'Account updated' : 'Account created', $username ?: $user['username']);
        flash('success', $isEdit ? 'Account updated.' : 'Account created.');
        redirect('users_index.php');
    }
}
$page_title = $isEdit ? 'Edit account' : 'New account';
$active = 'users';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2><?= $isEdit ? 'Edit account' : 'Create an account' ?></h2></div><a class="btn btn-outline" href="<?= e(url('users_index.php')) ?>"><?= icon('back') ?> Back</a></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="card" novalidate autocomplete="off"><?= csrf_field() ?>
    <div class="form-grid cols-2">
        <div class="field"><label for="username">Username</label><input type="text" id="username" name="username" value="<?= value('username', $user) ?>" maxlength="50"<?= $isEdit ? ' disabled' : ' required' ?>></div>
        <div class="field"><label for="full_name">Full name <span class="req">*</span></label><input type="text" id="full_name" name="full_name" value="<?= value('full_name', $user) ?>" maxlength="120" required></div>
        <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= value('email', $user) ?>" maxlength="120"></div>
        <div class="field"><label for="role">Role</label><select id="role" name="role"<?= $isSelf ? ' disabled' : '' ?>>
            <?php foreach (['admin' => 'Administrator – full access', 'registrar' => 'Registrar – students, enrollment, records', 'teacher' => 'Teacher – own classes, grades, attendance', 'principal' => 'Principal – school records and announcements'] as $k => $l): ?>
                <option value="<?= $k ?>"<?= selected(is_post() ? ($_POST['role'] ?? '') : ($user['role'] ?? 'registrar'), $k) ?>><?= e($l) ?></option><?php endforeach; ?></select>
            <?php if ($isSelf): ?><span class="hint">You cannot change your own role.</span><?php endif; ?></div>
        <div class="field wide"><label for="password"><?= $isEdit ? 'New password (leave blank to keep the current one)' : 'Password' ?></label><input type="password" id="password" name="password" autocomplete="new-password"><span class="hint">At least 8 characters with letters and numbers.</span></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Save account</button><a class="btn btn-outline" href="<?= e(url('users_index.php')) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/includes_footer.php'; ?>
