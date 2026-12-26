<?php
/** users_index.php - system accounts. Admin only. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

if (is_post()) {
    verify_csrf();
    $uid = post_int('user_id');
    $newStatus = post_str('action') === 'activate' ? 'active' : 'inactive';
    if ($uid === current_user()['id']) {
        flash('error', 'You cannot deactivate your own account.');
    } else {
        db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $uid]);
        log_activity('Account ' . ($newStatus === 'active' ? 'activated' : 'deactivated'), 'User #' . $uid);
        flash('success', 'Account ' . ($newStatus === 'active' ? 'activated.' : 'deactivated.'));
    }
    redirect('users_index.php');
}
$users = db()->query('SELECT u.*, t.id AS teacher_id FROM users u LEFT JOIN teachers t ON t.user_id = u.id ORDER BY FIELD(u.role, "admin","principal","registrar","teacher","student"), u.full_name')->fetchAll();
$page_title = 'User accounts';
$active = 'users';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>User accounts</h2><p>Who can log in, and what they may do.</p></div><a class="btn" href="<?= e(url('users_form.php')) ?>"><?= icon('plus') ?> New account</a></div>
<div class="card flush"><div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last login</th><th>Status</th><th class="text-right">Actions</th></tr></thead><tbody>
<?php foreach ($users as $u): ?>
    <tr><td class="name"><?= e($u['full_name']) ?><span class="sub"><?= e($u['email'] ?: '') ?></span></td><td><?= e($u['username']) ?></td>
        <td><?= e(ucfirst($u['role'])) ?></td><td class="small"><?= e(format_date($u['last_login'], 'M j, Y g:i A')) ?></td><td><?= badge($u['status']) ?></td>
        <td><div class="actions" style="justify-content:flex-end"><?php if ($u['role'] !== 'student'): ?><a class="btn btn-outline btn-sm" href="<?= e(url('users_form.php?id=' . $u['id'])) ?>"><?= icon('edit', 15) ?> Edit</a><?php endif; ?>
            <?php if ((int) $u['id'] !== current_user()['id']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <?php if ($u['status'] === 'active'): ?><button class="btn btn-danger btn-sm" name="action" value="deactivate" data-confirm="Deactivate this account?">Deactivate</button>
                <?php else: ?><button class="btn btn-outline btn-sm" name="action" value="activate">Activate</button><?php endif; ?></form><?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php require __DIR__ . '/includes_footer.php'; ?>
