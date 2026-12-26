<?php
/** enrollment_applications.php - registrar reviews online applications: approve (creates student + enrollment) or reject. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$currentYear = get_current_school_year();

if (is_post()) {
    verify_csrf();
    $appId = post_int('application_id');
    $action = post_str('action');
    $stmt = db()->prepare('SELECT * FROM enrollment_applications WHERE id = ? AND status = "pending"');
    $stmt->execute([$appId]);
    $app = $stmt->fetch();

    if (!$app) {
        flash('error', 'That application was not found or was already reviewed.');
    } elseif ($action === 'reject') {
        db()->prepare('UPDATE enrollment_applications SET status="rejected", reviewed_by=?, reviewed_at=NOW(), review_note=?, account_username=NULL, account_password_hash=NULL WHERE id=?')
            ->execute([current_user()['id'], post_str('note') ?: null, $appId]);
        log_activity('Application rejected', $app['last_name'] . ', ' . $app['first_name']);
        flash('success', 'Application rejected.');
    } elseif ($action === 'approve') {
        $sectionId = post_int('section_id');
        $problem = '';
        if (empty($app['account_username'])) {
            $problem = 'This application does not have a student portal username. Ask the family to submit a new application.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $app['account_username'])) {
            $problem = 'The student account username is invalid. Ask the family to submit a new application.';
        } elseif (empty($app['account_password_hash'])) {
            $problem = 'This application does not include a student portal password. Reject it, then ask the family to submit a new application with a username and password.';
        }
        if (!$currentYear) {
            if (!$problem) $problem = 'Set a current school year first (Administration > School Years).';
        }
        $stmt = db()->prepare('SELECT COUNT(*) FROM students WHERE first_name = ? AND last_name = ? AND birth_date = ?');
        $stmt->execute([$app['first_name'], $app['last_name'], $app['birth_date']]);
        if (!$problem && $stmt->fetchColumn() > 0) {
            $problem = 'A student with the same name and birth date already exists. Reject this application or enroll the existing student.';
        }
        if (!$problem && $app['lrn']) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM students WHERE lrn = ?');
            $stmt->execute([$app['lrn']]);
            if ($stmt->fetchColumn() > 0) $problem = 'Another student already uses this LRN.';
        }
        if (!$problem) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
            $stmt->execute([$app['account_username']]);
            if ($stmt->fetchColumn() > 0) $problem = 'The student username is already in use. Ask the family to submit a new application with a different username.';
        }
        if (!$problem && $sectionId) {
            $stmt = db()->prepare('SELECT grade_level_id, capacity FROM sections WHERE id = ? AND school_year_id = ?');
            $stmt->execute([$sectionId, $currentYear['id']]);
            $sec = $stmt->fetch();
            if (!$sec || (int) $sec['grade_level_id'] !== (int) $app['grade_level_id']) {
                $problem = 'The selected section does not match the applicant\'s grade level.';
            } elseif (section_student_count($sectionId) >= $sec['capacity']) {
                $problem = 'The selected section is full.';
            }
        }

        if ($problem) {
            flash('error', $problem);
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $fullName = mb_substr(trim($app['first_name'] . ' ' . ($app['middle_name'] ?? '') . ' ' . $app['last_name']), 0, 120);
                $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (?,?,?,"student")')
                    ->execute([$app['account_username'], $app['account_password_hash'], $fullName]);
                $userId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO guardians (full_name, relationship, phone, email) VALUES (?,?,?,?)')
                    ->execute([$app['guardian_name'], $app['guardian_relationship'], $app['guardian_phone'], $app['guardian_email']]);
                $guardianId = (int) $pdo->lastInsertId();
                $studentLrn = $app['lrn'] ?: null;
                $pdo->prepare('INSERT INTO students (user_id, student_no, lrn, first_name, middle_name, last_name, sex, birth_date, address, guardian_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$userId, generate_student_no(), $studentLrn, $app['first_name'], $app['middle_name'], $app['last_name'], $app['sex'], $app['birth_date'], $app['address'], $guardianId]);
                $studentId = (int) $pdo->lastInsertId();
                if (!$studentLrn) {
                    $studentLrn = generate_student_lrn($appId);
                    if (!$studentLrn) throw new RuntimeException('No unused 12-digit LRN is available. Please contact the system administrator.');
                    $pdo->prepare('UPDATE students SET lrn = ? WHERE id = ?')->execute([$studentLrn, $studentId]);
                }
                $pdo->prepare('INSERT INTO enrollments (student_id, school_year_id, grade_level_id, section_id, status, enrolled_on, created_by) VALUES (?,?,?,?, "enrolled", CURDATE(), ?)')
                    ->execute([$studentId, $currentYear['id'], $app['grade_level_id'], $sectionId ?: null, current_user()['id']]);
                $pdo->prepare('UPDATE enrollment_applications SET status="approved", reviewed_by=?, reviewed_at=NOW(), student_id=?, lrn=?, account_password_hash=NULL WHERE id=?')
                    ->execute([current_user()['id'], $studentId, $studentLrn, $appId]);
                log_activity('Application approved', $app['last_name'] . ', ' . $app['first_name']);
                $pdo->commit();
                flash('success', 'Approved and enrolled for S.Y. ' . $currentYear['name'] . '. LRN: ' . $studentLrn . '.');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $databaseError = (string) ($ex->errorInfo[2] ?? '');
                if ($ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062 && strpos($databaseError, 'uq_users_username') !== false) {
                    flash('error', 'The student portal username is already in use. Ask the family to submit a new application with a different username.');
                } elseif ($ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062 && strpos($databaseError, 'uq_students_lrn') !== false) {
                    flash('error', 'The LRN was just assigned to another student. Please retry approval.');
                } else {
                    flash('error', DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not approve the application.');
                }
            } catch (RuntimeException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', $ex->getMessage());
            }
        }
    }
    redirect('enrollment_applications.php?status=' . urlencode(get_str('status') ?: 'pending'));
}

$status = get_str('status') ?: 'pending';
if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) $status = 'pending';
$sql = 'SELECT a.*, g.name AS grade_name, u.full_name AS reviewer
        FROM enrollment_applications a
        JOIN grade_levels g ON g.id = a.grade_level_id
        LEFT JOIN users u ON u.id = a.reviewed_by';
$params = [];
if ($status !== 'all') { $sql .= ' WHERE a.status = ?'; $params[] = $status; }
$stmt = db()->prepare($sql . ' ORDER BY a.submitted_at DESC LIMIT 100');
$stmt->execute($params);
$apps = $stmt->fetchAll();
$sections = $currentYear ? get_sections((int) $currentYear['id']) : [];

$page_title = 'Enrollment applications';
$active = 'applications';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Online applications</h2>
    <p>Submitted by parents at <a href="<?= e(url('apply.php')) ?>" target="_blank" rel="noopener">the public application page</a>. Approving creates the student record and enrolls them for S.Y. <?= e($currentYear['name'] ?? '—') ?>.</p></div></div>
<div class="tabs">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label): ?>
        <a href="?status=<?= $k ?>"<?= $status === $k ? ' class="active"' : '' ?>><?= $label ?></a><?php endforeach; ?>
</div>
<?php foreach ($apps as $a): ?>
<div class="card">
    <div class="card-head">
        <div><h3 style="margin:0"><?= e($a['last_name'] . ', ' . $a['first_name'] . ' ' . $a['middle_name']) ?></h3>
            <span class="muted small">APP-<?= str_pad((string) $a['id'], 5, '0', STR_PAD_LEFT) ?> · submitted <?= e(format_date($a['submitted_at'], 'M j, Y g:i A')) ?></span></div>
        <?= badge($a['status']) ?>
    </div>
    <dl class="dl">
        <div><dt>Applying for</dt><dd><?= e($a['grade_name']) ?></dd></div>
        <div><dt>Sex / Birth date</dt><dd><?= e($a['sex']) ?> · <?= e(format_date($a['birth_date'])) ?></dd></div>
        <div><dt>LRN</dt><dd><?= e($a['lrn'] ?: ($a['status'] === 'pending' ? 'Generated on approval' : '—')) ?></dd></div>
        <div><dt>Address</dt><dd><?= e($a['address']) ?></dd></div>
        <div><dt>Guardian</dt><dd><?= e($a['guardian_name']) ?> (<?= e($a['guardian_relationship']) ?>)</dd></div>
        <div><dt>Contact</dt><dd><?= e($a['guardian_phone']) ?><?= $a['guardian_email'] ? ' · ' . e($a['guardian_email']) : '' ?></dd></div>
        <?php if ($a['account_username']): ?><div><dt>Student portal username</dt><dd><?= e($a['account_username']) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($a['status'] === 'pending' && empty($a['account_password_hash'])): ?>
        <div class="alert alert-error">This application does not include a student portal password. Reject it, then ask the family to submit a new application with a username and password.</div>
    <?php endif; ?>
    <?php if ($a['status'] === 'pending'): ?>
        <div class="form-actions" style="align-items:flex-end">
            <form method="post" class="actions" style="align-items:flex-end"><?= csrf_field() ?>
                <input type="hidden" name="application_id" value="<?= $a['id'] ?>">
                <div class="field"><label for="sec<?= $a['id'] ?>">Section (optional)</label>
                    <select id="sec<?= $a['id'] ?>" name="section_id"><option value="">Assign later</option>
                        <?php foreach ($sections as $sec): if ((int) $sec['grade_level_id'] !== (int) $a['grade_level_id']) continue; ?>
                            <option value="<?= $sec['id'] ?>"><?= e($sec['name'] . ' (' . $sec['student_count'] . '/' . $sec['capacity'] . ')') ?></option><?php endforeach; ?></select></div>
                <button class="btn" name="action" value="approve" data-confirm="Approve and enroll this applicant?"><?= icon('check') ?> Approve &amp; enroll</button>
            </form>
            <form method="post" class="actions" style="align-items:flex-end"><?= csrf_field() ?>
                <input type="hidden" name="application_id" value="<?= $a['id'] ?>">
                <div class="field"><label for="note<?= $a['id'] ?>">Reason (optional)</label><input type="text" id="note<?= $a['id'] ?>" name="note" maxlength="255"></div>
                <button class="btn btn-danger" name="action" value="reject" data-confirm="Reject this application?"><?= icon('x') ?> Reject</button>
            </form>
        </div>
    <?php else: ?>
        <p class="muted small" style="margin:14px 0 0">Reviewed by <?= e($a['reviewer'] ?: '—') ?> on <?= e(format_date($a['reviewed_at'])) ?>
            <?= $a['review_note'] ? ' · ' . e($a['review_note']) : '' ?>
            <?php if ($a['student_id']): ?> · <a href="<?= e(url('students_view.php?id=' . $a['student_id'])) ?>">Open student record</a><?php endif; ?></p>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$apps): ?><div class="card empty-state"><h2>No <?= $status === 'all' ? '' : e($status) ?> applications</h2><p>New online applications will appear here.</p></div><?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
