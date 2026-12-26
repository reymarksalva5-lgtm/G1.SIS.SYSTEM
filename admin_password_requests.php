<?php
/** admin_password_requests.php - review password change requests from non-admin accounts. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

if (is_post()) {
    verify_csrf();
    $requestId = post_int('request_id');
    $action = post_str('action');
    if ($requestId < 1 || !in_array($action, ['approve', 'reject'], true)) {
        flash('error', 'Choose a valid password request action.');
        redirect('admin_password_requests.php');
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT r.id, r.user_id, r.requested_by_username, r.requested_by_name,
                    r.requested_password_hash, u.role
             FROM password_change_requests r
             JOIN users u ON u.id = r.user_id
             WHERE r.id = ? AND r.status = "pending"
             FOR UPDATE'
        );
        $stmt->execute([$requestId]);
        $request = $stmt->fetch();
        if (!$request) {
            $pdo->rollBack();
            flash('error', 'That password request was not found or was already reviewed.');
            redirect('admin_password_requests.php');
        }

        if ($action === 'approve') {
            if ($request['role'] === 'admin' || empty($request['requested_password_hash'])) {
                $pdo->rollBack();
                flash('error', 'This request can no longer be approved. Reject it and ask the account holder to submit a new request.');
                redirect('admin_password_requests.php');
            }
            $updateUser = $pdo->prepare(
                'UPDATE users
                 SET password_hash = ?, failed_attempts = 0, locked_until = NULL
                 WHERE id = ? AND role <> "admin"'
            );
            $updateUser->execute([$request['requested_password_hash'], $request['user_id']]);
            if ($updateUser->rowCount() !== 1) {
                $pdo->rollBack();
                flash('error', 'The account could not be updated. Refresh and try again.');
                redirect('admin_password_requests.php');
            }
            $status = 'approved';
        } else {
            $status = 'rejected';
        }

        $review = $pdo->prepare(
            'UPDATE password_change_requests
             SET status = ?, requested_password_hash = NULL, reviewed_by = ?, reviewed_at = NOW()
             WHERE id = ? AND status = "pending"'
        );
        $review->execute([$status, current_user()['id'], $requestId]);
        if ($review->rowCount() !== 1) {
            $pdo->rollBack();
            flash('error', 'The request could not be reviewed. Refresh and try again.');
            redirect('admin_password_requests.php');
        }
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    log_activity(
        'Password change request ' . $status,
        $request['requested_by_name'] . ' (' . $request['requested_by_username'] . ')'
    );
    flash('success', $status === 'approved' ? 'Password request approved.' : 'Password request rejected.');
    redirect('admin_password_requests.php');
}

$status = get_str('status') ?: 'pending';
if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
    $status = 'pending';
}
$sql = 'SELECT r.id, r.requested_by_username, r.requested_by_name, r.status,
               r.requested_at, r.reviewed_at, u.role, reviewer.full_name AS reviewer
        FROM password_change_requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by';
if ($status !== 'all') {
    $sql .= ' WHERE r.status = ?';
}
$sql .= ' ORDER BY (r.status = "pending") DESC, r.requested_at DESC, r.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($status === 'all' ? [] : [$status]);
$requests = $stmt->fetchAll();

$page_title = 'Password requests';
$active = 'password_requests';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Password change requests</h2><p>Review password change requests submitted from non-admin accounts. New passwords take effect only after approval.</p></div></div>
<div class="tabs">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label): ?>
        <a href="?status=<?= e($key) ?>"<?= $status === $key ? ' class="active"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<?php foreach ($requests as $request): ?>
    <article class="card">
        <div class="card-head">
            <div>
                <h3 style="margin:0"><?= e($request['requested_by_name']) ?></h3>
                <span class="muted small"><?= e($request['requested_by_username']) ?> · <?= e(ucfirst($request['role'])) ?> · requested <?= e(format_date($request['requested_at'], 'M j, Y g:i A')) ?></span>
            </div>
            <?= badge($request['status']) ?>
        </div>
        <?php if ($request['status'] === 'pending'): ?>
            <?php if ($request['role'] === 'admin'): ?><p class="alert alert-error" role="alert">This account is now an administrator, so its request cannot be approved.</p><?php endif; ?>
            <div class="form-actions">
                <?php if ($request['role'] !== 'admin'): ?>
                    <form method="post" class="actions">
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                        <button class="btn" type="submit" name="action" value="approve" data-confirm="Approve this password change? The new password will become active immediately."><?= icon('check') ?> Approve request</button>
                    </form>
                <?php endif; ?>
                <form method="post" class="actions">
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                    <button class="btn btn-danger" type="submit" name="action" value="reject" data-confirm="Reject this password change request? The account's current password will remain active."><?= icon('x') ?> Reject</button>
                </form>
            </div>
        <?php else: ?>
            <p class="muted small" style="margin:14px 0 0">Reviewed by <?= e($request['reviewer'] ?: '—') ?> on <?= e(format_date($request['reviewed_at'], 'M j, Y g:i A')) ?>.</p>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (!$requests): ?><div class="card empty-state"><h2>No <?= $status === 'all' ? '' : e($status) ?> password requests</h2><p>Password change requests from non-admin accounts will appear here.</p></div><?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
