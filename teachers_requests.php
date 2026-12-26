<?php
/** teachers_requests.php - admin review of faculty account requests. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

if (is_post()) {
    verify_csrf();
    $requestId = post_int('request_id');
    $action = post_str('action');
    $stmt = db()->prepare('SELECT * FROM faculty_account_requests WHERE id = ? AND status = "pending"');
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();

    if (!$request) {
        flash('error', 'That faculty request was not found or was already reviewed.');
    } elseif ($action === 'reject') {
        db()->prepare(
            'UPDATE faculty_account_requests
             SET status="rejected", reviewed_by=?, reviewed_at=NOW(), review_note=?,
                 employee_no=NULL, account_username=NULL, account_password_hash=NULL
             WHERE id=?'
        )->execute([current_user()['id'], post_str('note') ?: null, $requestId]);
        log_activity('Faculty account request rejected', $request['last_name'] . ', ' . $request['first_name']);
        flash('success', 'Faculty account request rejected.');
    } elseif ($action === 'approve') {
        $problem = '';
        if (empty($request['account_username']) || empty($request['account_password_hash'])) {
            $problem = 'This request is missing required account details and cannot be approved.';
        }
        if (!$problem) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
            $stmt->execute([$request['account_username']]);
            if ($stmt->fetchColumn() > 0) $problem = 'That username is already in use. Contact the applicant to choose another.';
        }
        if (!$problem && $request['email']) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $stmt->execute([$request['email']]);
            if ($stmt->fetchColumn() > 0) $problem = 'That email is already associated with another account. Reject this request and ask the faculty member to submit it again with another email or no email.';
        }

        $employeeNumberBase = 'EMP-' . date('Y') . '-' . str_pad((string) $request['id'], 3, '0', STR_PAD_LEFT);
        $employeeNumber = $employeeNumberBase;
        $suffix = 1;
        while (!$problem) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM teachers WHERE employee_no = ?');
            $stmt->execute([$employeeNumber]);
            $teacherNumberExists = (int) $stmt->fetchColumn() > 0;
            $stmt = db()->prepare('SELECT COUNT(*) FROM faculty_account_requests WHERE employee_no = ? AND id <> ?');
            $stmt->execute([$employeeNumber, $requestId]);
            $requestNumberExists = (int) $stmt->fetchColumn() > 0;
            if (!$teacherNumberExists && !$requestNumberExists) break;
            $employeeNumber = $employeeNumberBase . '-' . $suffix++;
        }

        if ($problem) {
            flash('error', $problem);
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $fullName = mb_substr(trim($request['first_name'] . ' ' . ($request['middle_name'] ?? '') . ' ' . $request['last_name']), 0, 120);
                $pdo->prepare('INSERT INTO users (username, password_hash, full_name, email, role) VALUES (?,?,?,?, "teacher")')
                    ->execute([$request['account_username'], $request['account_password_hash'], $fullName, $request['email'],]);
                $userId = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO teachers (user_id, employee_no, first_name, middle_name, last_name, sex, email, phone)
                     VALUES (?,?,?,?,?,?,?,?)'
                )->execute([
                    $userId, $employeeNumber, $request['first_name'], $request['middle_name'],
                    $request['last_name'], $request['sex'], $request['email'], $request['phone'],
                ]);
                $teacherId = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'UPDATE faculty_account_requests
                     SET status="approved", reviewed_by=?, reviewed_at=NOW(), teacher_id=?, employee_no=?, account_password_hash=NULL
                     WHERE id=?'
                )->execute([current_user()['id'], $teacherId, $employeeNumber, $requestId]);
                $pdo->commit();
                log_activity('Faculty account request approved', $request['last_name'] . ', ' . $request['first_name']);
                flash('success', 'Approved. Faculty account "' . $request['account_username'] . '" is active with employee number ' . $employeeNumber . '. Assign their classes from Sections.');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $databaseError = (string) ($ex->errorInfo[2] ?? '');
                $duplicateKey = $ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062;
                if ($duplicateKey && strpos($databaseError, 'uq_teachers_employee_no') !== false) {
                    flash('error', 'The generated employee number was just assigned. Please retry approval.');
                } elseif ($duplicateKey && (strpos($databaseError, 'uq_users_username') !== false || strpos($databaseError, 'uq_users_email') !== false)) {
                    flash('error', 'A username, email, or employee number is already in use. Reject this request and ask the faculty member to submit it again with updated details.');
                } else {
                    flash('error', DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not approve this faculty request.');
                }
            }
        }
    } else {
        flash('error', 'Choose approve or reject for this faculty request.');
    }
    redirect('teachers_requests.php?status=' . urlencode(get_str('status') ?: 'pending'));
}

$status = get_str('status') ?: 'pending';
if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) $status = 'pending';
$sql = 'SELECT r.*, u.full_name AS reviewer FROM faculty_account_requests r LEFT JOIN users u ON u.id = r.reviewed_by';
$params = [];
if ($status !== 'all') {
    $sql .= ' WHERE r.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare($sql . ' ORDER BY r.submitted_at DESC LIMIT 100');
$stmt->execute($params);
$requests = $stmt->fetchAll();

$page_title = 'Faculty account requests';
$active = 'faculty_requests';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Faculty account requests</h2><p>Review and approve requests before creating faculty logins. Approved accounts are linked to teacher records; assign their subjects and classes from Sections.</p></div></div>
<div class="tabs">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label): ?>
        <a href="?status=<?= e($key) ?>"<?= $status === $key ? ' class="active"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<?php foreach ($requests as $request): ?>
    <article class="card">
        <div class="card-head">
            <div><h3 style="margin:0"><?= e($request['last_name'] . ', ' . $request['first_name'] . ' ' . ($request['middle_name'] ?? '')) ?></h3>
                <span class="muted small">FAC-<?= str_pad((string) $request['id'], 5, '0', STR_PAD_LEFT) ?> · submitted <?= e(format_date($request['submitted_at'], 'M j, Y g:i A')) ?></span></div>
            <?= badge($request['status']) ?>
        </div>
        <dl class="dl">
            <div><dt>Employee number</dt><dd><?= e($request['employee_no'] ?: ($request['status'] === 'pending' ? 'Generated on approval' : '—')) ?></dd></div>
            <div><dt>Sex</dt><dd><?= e($request['sex']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($request['email'] ?: '—') ?></dd></div>
            <div><dt>Phone</dt><dd><?= e($request['phone'] ?: '—') ?></dd></div>
            <?php if ($request['account_username']): ?><div><dt>Requested username</dt><dd><?= e($request['account_username']) ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($request['status'] === 'pending'): ?>
            <div class="form-actions">
                <form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                    <button class="btn" name="action" value="approve" data-confirm="Approve this request and create an active faculty account?"><?= icon('check') ?> Approve request</button>
                </form>
                <form method="post" class="actions" style="align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                    <div class="field"><label for="note<?= (int) $request['id'] ?>">Reason (optional)</label><input type="text" id="note<?= (int) $request['id'] ?>" name="note" maxlength="255"></div>
                    <button class="btn btn-danger" name="action" value="reject" data-confirm="Reject this faculty account request?"><?= icon('x') ?> Reject</button>
                </form>
            </div>
        <?php else: ?>
            <p class="muted small" style="margin:14px 0 0">Reviewed by <?= e($request['reviewer'] ?: '—') ?> on <?= e(format_date($request['reviewed_at'])) ?>
                <?= $request['review_note'] ? ' · ' . e($request['review_note']) : '' ?>
                <?php if ($request['teacher_id']): ?> · <a href="<?= e(url('teachers_view.php?id=' . (int) $request['teacher_id'])) ?>">Open teacher record</a><?php endif; ?></p>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (!$requests): ?><div class="card empty-state"><h2>No <?= $status === 'all' ? '' : e($status) ?> faculty requests</h2><p>New faculty account requests will appear here.</p></div><?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
