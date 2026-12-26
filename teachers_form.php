<?php
/** teachers_form.php - add/edit a teacher and (optionally) create or reset their login account. Admin only. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

$id = get_int('id');
$teacher = null;
$account = null;
if ($id) {
    $stmt = db()->prepare('SELECT * FROM teachers WHERE id = ?');
    $stmt->execute([$id]);
    $teacher = $stmt->fetch();
    if (!$teacher) { flash('error', 'Teacher not found.'); redirect('teachers_index.php'); }
    if ($teacher['user_id']) {
        $stmt = db()->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute([$teacher['user_id']]);
        $account = $stmt->fetch();
    }
}
$isEdit = $teacher !== null;
$errors = [];

if (is_post()) {
    verify_csrf();
    $d = [];
    foreach (['first_name', 'middle_name', 'last_name', 'sex', 'email', 'phone', 'username'] as $f) $d[$f] = post_str($f);
    $d['employee_no'] = $isEdit ? post_str('employee_no') : '';
    $password = $_POST['password'] ?? '';
    $createLogin = isset($_POST['create_login']);

    if ($isEdit && ($d['employee_no'] === '' || mb_strlen($d['employee_no']) > 30)) $errors[] = 'Employee number is required.';
    if (!valid_name($d['first_name'])) $errors[] = 'First name is required (letters only).';
    if ($d['middle_name'] !== '' && !valid_name($d['middle_name'])) $errors[] = 'Middle name contains invalid characters.';
    if (!valid_name($d['last_name'])) $errors[] = 'Last name is required (letters only).';
    if (!in_array($d['sex'], ['Male', 'Female'], true)) $errors[] = 'Please choose the sex.';
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
    if ($d['phone'] !== '' && !valid_phone($d['phone'])) $errors[] = 'Phone number is not valid.';

    if ($isEdit) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM teachers WHERE employee_no = ? AND id <> ?');
        $stmt->execute([$d['employee_no'], $id]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That employee number is already used.';
    }

    $needsLogin = !$account && $createLogin;
    $resetting = $account && $password !== '';
    if ($needsLogin || $resetting) {
        if ($needsLogin) {
            if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $d['username'])) $errors[] = 'Username must be 3–50 characters: letters, numbers, dot, dash or underscore.';
            else {
                $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
                $stmt->execute([$d['username']]);
                if ($stmt->fetchColumn() > 0) $errors[] = 'That username is already taken.';
            }
        }
        if ($msg = password_problem($password)) $errors[] = $msg;
    }
    if ($d['email'] !== '' && !$errors) {   // login email must be unique among users
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$d['email'], $account['id'] ?? 0]);
        if (($needsLogin || $account) && $stmt->fetchColumn() > 0) $errors[] = 'That email is already used by another account.';
    }

    $temporaryEmployeeNo = null;
    if (!$errors && !$isEdit) {
        try {
            $temporaryEmployeeNo = 'TMP-' . bin2hex(random_bytes(12));
        } catch (Random\RandomException $ex) {
            $errors[] = 'Could not generate the employee number. Please try again.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $employeeNumber = null;
        try {
            $pdo->beginTransaction();
            $fullName = trim($d['first_name'] . ' ' . $d['last_name']);
            $userId = $account['id'] ?? null;
            if ($needsLogin) {
                $pdo->prepare('INSERT INTO users (username, password_hash, full_name, email, role) VALUES (?,?,?,?, "teacher")')
                    ->execute([$d['username'], password_hash($password, PASSWORD_DEFAULT), $fullName, $d['email'] ?: null]);
                $userId = (int) $pdo->lastInsertId();
            } elseif ($account) {
                $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([$fullName, $d['email'] ?: null, $account['id']]);
                if ($resetting) {
                    $pdo->prepare('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $account['id']]);
                }
            }
            if ($isEdit) {
                $pdo->prepare('UPDATE teachers SET user_id=?, employee_no=?, first_name=?, middle_name=?, last_name=?, sex=?, email=?, phone=? WHERE id=?')
                    ->execute([$userId, $d['employee_no'], $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['sex'], $d['email'] ?: null, $d['phone'] ?: null, $id]);
                $savedId = $id;
            } else {
                $pdo->prepare('INSERT INTO teachers (user_id, employee_no, first_name, middle_name, last_name, sex, email, phone) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$userId, $temporaryEmployeeNo, $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['sex'], $d['email'] ?: null, $d['phone'] ?: null]);
                $savedId = (int) $pdo->lastInsertId();

                $employeeNumberBase = 'EMP-' . date('Y') . '-' . str_pad((string) $savedId, 3, '0', STR_PAD_LEFT);
                $employeeNumber = $employeeNumberBase;
                $suffix = 1;
                while (true) {
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM teachers WHERE employee_no = ?');
                    $stmt->execute([$employeeNumber]);
                    $teacherNumberExists = (int) $stmt->fetchColumn() > 0;
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM faculty_account_requests WHERE employee_no = ?');
                    $stmt->execute([$employeeNumber]);
                    $requestNumberExists = (int) $stmt->fetchColumn() > 0;
                    if (!$teacherNumberExists && !$requestNumberExists) break;
                    $employeeNumber = $employeeNumberBase . '-' . $suffix++;
                }
                $pdo->prepare('UPDATE teachers SET employee_no = ? WHERE id = ?')->execute([$employeeNumber, $savedId]);
            }
            $pdo->commit();
            log_activity($isEdit ? 'Teacher updated' : 'Teacher added', $d['last_name'] . ', ' . $d['first_name']);
            $successMessage = $isEdit ? 'Teacher updated.' : 'Teacher added with employee number ' . $employeeNumber . '.';
            if ($needsLogin) $successMessage .= ' Login account created.';
            flash('success', $successMessage);
            redirect('teachers_view.php?id=' . $savedId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $duplicateKey = $ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062;
            $databaseError = (string) ($ex->errorInfo[2] ?? '');
            if ($duplicateKey && !$isEdit && strpos($databaseError, 'uq_teachers_employee_no') !== false) {
                $errors[] = 'The generated employee number was just assigned. Please save the teacher again.';
            } else {
                $errors[] = DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not save the teacher.';
            }
        }
    }
}

$page_title = $isEdit ? 'Edit teacher' : 'Add teacher';
$active = 'teachers';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2><?= $isEdit ? 'Edit teacher' : 'Add a teacher' ?></h2></div><a class="btn btn-outline" href="<?= e(url('teachers_index.php')) ?>"><?= icon('back') ?> Back</a></div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="card" novalidate autocomplete="off"><?= csrf_field() ?>
    <div class="form-section"><h3>Teacher information</h3></div>
    <div class="form-grid">
        <div class="field"><label for="employee_no">Employee no.</label>
            <?php if ($isEdit): ?><input type="text" id="employee_no" name="employee_no" value="<?= value('employee_no', $teacher) ?>" required maxlength="30">
            <?php else: ?><span class="hint">Generated automatically when you save this teacher.</span><?php endif; ?>
        </div>
        <div class="field"><label for="first_name">First name <span class="req">*</span></label><input type="text" id="first_name" name="first_name" value="<?= value('first_name', $teacher) ?>" required maxlength="60"></div>
        <div class="field"><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= value('middle_name', $teacher) ?>" maxlength="60"></div>
        <div class="field"><label for="last_name">Last name <span class="req">*</span></label><input type="text" id="last_name" name="last_name" value="<?= value('last_name', $teacher) ?>" required maxlength="60"></div>
        <div class="field"><label for="sex">Sex <span class="req">*</span></label><select id="sex" name="sex" required><option value="">Select…</option><?php foreach (['Male', 'Female'] as $o): ?><option<?= selected(is_post() ? ($_POST['sex'] ?? '') : ($teacher['sex'] ?? ''), $o) ?>><?= $o ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="phone">Phone</label><input type="tel" id="phone" name="phone" value="<?= value('phone', $teacher) ?>" maxlength="30"></div>
        <div class="field wide"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= value('email', $teacher) ?>" maxlength="120"></div>
    </div>
    <div class="form-section"><h3>Login account</h3>
        <p class="muted small" style="margin:0"><?= $account ? 'Linked account: <strong>' . e($account['username']) . '</strong>. Fill in a new password only if you want to reset it.' : 'Teachers need an account to enter grades and attendance.' ?></p></div>
    <?php if (!$account): ?><label class="check" style="margin-bottom:14px"><input type="checkbox" name="create_login" value="1"<?= isset($_POST['create_login']) ? ' checked' : '' ?>> Create a login account for this teacher</label><?php endif; ?>
    <div class="form-grid cols-2">
        <?php if (!$account): ?><div class="field"><label for="username">Username</label><input type="text" id="username" name="username" value="<?= value('username') ?>" maxlength="50" autocomplete="off"></div><?php endif; ?>
        <div class="field"><label for="password"><?= $account ? 'New password' : 'Password' ?></label><input type="password" id="password" name="password" autocomplete="new-password"><span class="hint">At least 8 characters with letters and numbers.</span></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Save teacher</button><a class="btn btn-outline" href="<?= e(url('teachers_index.php')) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/includes_footer.php'; ?>
