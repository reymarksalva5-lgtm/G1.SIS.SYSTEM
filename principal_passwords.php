<?php
/** principal_passwords.php - reset passwords for student and staff accounts. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['principal']);

$accountType = is_post() ? post_str('account_type') : get_str('type');
if (!in_array($accountType, ['faculty', 'student', 'registrar'], true)) {
    $accountType = 'faculty';
}
$accountRole = ['faculty' => 'teacher', 'student' => 'student', 'registrar' => 'registrar'][$accountType];
$stmt = db()->prepare(
    'SELECT id, username, full_name, role, status
     FROM users
     WHERE role = ?
     ORDER BY full_name'
);
$stmt->execute([$accountRole]);
$accounts = $stmt->fetchAll();
$selectedAccountId = is_post() ? post_int('user_id') : get_int('user_id');
$selectedAccount = null;
foreach ($accounts as $candidate) {
    if ((int) $candidate['id'] === $selectedAccountId) {
        $selectedAccount = $candidate;
        break;
    }
}
$errors = [];

if (is_post()) {
    verify_csrf();
    $accountId = post_int('user_id');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $accountStmt = db()->prepare('SELECT id, username, full_name FROM users WHERE id = ? AND role = ?');
    $accountStmt->execute([$accountId, $accountRole]);
    $account = $accountStmt->fetch();
    if (!$account) {
        $errors[] = 'Choose an account from the selected category.';
    }
    if (!is_string($password) || ($problem = password_problem($password)) !== '') {
        $errors[] = is_string($password) ? $problem : 'Enter a valid password.';
    }
    if (!is_string($confirmPassword) || $password !== $confirmPassword) {
        $errors[] = 'The new passwords do not match.';
    }

    if (!$errors) {
        $update = db()->prepare(
            'UPDATE users
             SET password_hash = ?, failed_attempts = 0, locked_until = NULL
             WHERE id = ? AND role = ?'
        );
        $update->execute([password_hash($password, PASSWORD_DEFAULT), $accountId, $accountRole]);
        if ($update->rowCount() !== 1) {
            $errors[] = 'The selected account could not be updated. Refresh and try again.';
        } else {
            log_activity('Password reset by principal', $account['username']);
            flash('success', 'Password reset for ' . $account['full_name'] . '.');
            redirect('principal_passwords.php?type=' . urlencode($accountType));
        }
    }
}

$page_title = 'Account passwords';
$active = 'principal_passwords';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Account passwords</h2><p>Reset passwords for student, teacher, and registrar accounts. Administrator and principal accounts are excluded.</p></div></div>

<div class="card">
    <div class="card-head"><h3>Choose account type</h3></div>
    <div class="quick">
        <a class="btn<?= $accountType === 'faculty' ? '' : ' btn-outline' ?>" href="<?= e(url('principal_passwords.php?type=faculty')) ?>"><?= icon('teachers') ?> Faculty</a>
        <a class="btn<?= $accountType === 'student' ? '' : ' btn-outline' ?>" href="<?= e(url('principal_passwords.php?type=student')) ?>"><?= icon('students') ?> Student</a>
    </div>
    <p class="muted small" style="margin-bottom:0">Need to reset a registrar password? <a href="<?= e(url('principal_passwords.php?type=registrar')) ?>">View registrar accounts</a>.</p>
</div>

<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="card flush">
    <div class="card-head"><h3><?= $accountType === 'student' ? 'Student' : ($accountType === 'faculty' ? 'Faculty' : 'Registrar') ?> accounts</h3></div>
    <?php if (!$accounts): ?>
        <p class="muted" style="padding:0 20px">No <?= e($accountType) ?> accounts were found.</p>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Name</th><th>Username</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($accounts as $account): ?>
                    <tr>
                        <td class="name"><?= e($account['full_name']) ?></td>
                        <td><?= e($account['username']) ?></td>
                        <td><?= badge($account['status']) ?></td>
                        <td class="text-right">
                            <a class="btn btn-outline btn-sm" href="<?= e(url('principal_passwords.php?' . http_build_query(['type' => $accountType, 'user_id' => (int) $account['id']]))) ?>">
                                <?= $selectedAccountId === (int) $account['id'] ? 'Selected' : 'Select account' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

<?php if ($selectedAccount): ?>
    <form method="post" class="card" novalidate autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="account_type" value="<?= e($accountType) ?>">
        <input type="hidden" name="user_id" value="<?= (int) $selectedAccount['id'] ?>">
        <div class="card-head"><h3>Reset password for <?= e($selectedAccount['full_name']) ?></h3></div>
        <p class="muted">Username: <strong><?= e($selectedAccount['username']) ?></strong></p>
        <div class="form-grid" style="grid-template-columns:1fr">
            <div class="field"><label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" required><span class="hint">At least 8 characters with letters and numbers.</span></div>
            <div class="field"><label for="confirm_password">Confirm new password</label><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required></div>
        </div>
        <div class="form-actions"><button class="btn" type="submit"><?= icon('shield') ?> Reset password</button></div>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
