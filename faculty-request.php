<?php
/** faculty-request.php - request a faculty account; an admin must approve it before sign-in. */
require_once __DIR__ . '/includes_bootstrap.php';

if (is_logged_in()) {
    redirect(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
}

$errors = [];
$submittedId = null;
$statusCode = null;
if (is_post()) {
    verify_csrf();
    $d = [];
    foreach (['first_name', 'middle_name', 'last_name', 'sex', 'email', 'phone', 'account_username'] as $field) {
        $d[$field] = post_str($field);
    }
    $password = $_POST['account_password'] ?? '';
    $passwordConfirm = $_POST['account_password_confirm'] ?? '';
    if (!is_string($password)) $password = '';
    if (!is_string($passwordConfirm)) $passwordConfirm = '';

    if (post_str('website') !== '') exit;
    $_SESSION['faculty_request_times'] = array_filter($_SESSION['faculty_request_times'] ?? [], fn($time) => $time > time() - 3600);
    if (count($_SESSION['faculty_request_times']) >= 5) $errors[] = 'Too many requests submitted. Please try again later.';

    if (!valid_name($d['first_name'])) $errors[] = 'First name is required (letters only).';
    if ($d['middle_name'] !== '' && !valid_name($d['middle_name'])) $errors[] = 'Middle name contains invalid characters.';
    if (!valid_name($d['last_name'])) $errors[] = 'Last name is required (letters only).';
    if (!in_array($d['sex'], ['Male', 'Female'], true)) $errors[] = 'Please choose the sex.';
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is not valid.';
    if ($d['phone'] !== '' && !valid_phone($d['phone'])) $errors[] = 'Phone number is not valid.';
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $d['account_username'])) $errors[] = 'Username must be 3–50 characters and use only letters, numbers, dots, underscores, or hyphens.';
    if ($password === '') {
        $errors[] = 'Please choose a password.';
    } elseif ($passwordError = password_problem($password)) {
        $errors[] = $passwordError;
    }
    if ($password !== $passwordConfirm) $errors[] = 'The passwords do not match.';

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $stmt->execute([$d['account_username']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That username is already in use.';

        $stmt = db()->prepare('SELECT COUNT(*) FROM faculty_account_requests WHERE account_username = ?');
        $stmt->execute([$d['account_username']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'A request already exists for that username.';

        if ($d['email'] !== '') {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $stmt->execute([$d['email']]);
            if ($stmt->fetchColumn() > 0) $errors[] = 'That email address is already associated with an account.';
        }
    }

    if (!$errors) {
        try {
            $statusCode = bin2hex(random_bytes(32));
            db()->prepare(
                'INSERT INTO faculty_account_requests
                    (first_name, middle_name, last_name, sex, email, phone, account_username, account_password_hash, status_token_hash)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([
                $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['sex'],
                $d['email'] ?: null, $d['phone'] ?: null, $d['account_username'], password_hash($password, PASSWORD_DEFAULT),
                hash('sha256', 'faculty:' . $statusCode),
            ]);
            $submittedId = (int) db()->lastInsertId();
            $_SESSION['faculty_request_times'][] = time();
            $_POST = [];
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'A request with that username already exists. Please choose another or contact the school administrator.';
            } else {
                throw $ex;
            }
        }
    }
}
$v = fn(string $field) => e(is_string($_POST[$field] ?? null) ? $_POST[$field] : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Faculty account request · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_style.css')) ?>?v=<?= filemtime(__DIR__ . '/css_style.css') ?>">
</head>
<body class="public">
<a class="skip-link" href="#main">Skip to content</a>
<header class="public-bar">
    <a class="public-brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="">
        <span><strong><?= e(SCHOOL_NAME) ?></strong><small><?= e(SYSTEM_NAME) ?> · Faculty account request</small></span>
    </a>
    <a class="btn btn-outline btn-sm public-login" href="<?= e(url('login.php?portal=faculty')) ?>">Faculty sign in</a>
</header>
<main class="public-wrap" id="main">
<?php if ($submittedId): ?>
    <div class="card empty-state">
        <h2>Request submitted</h2>
        <p>Your faculty account request number is <strong>FAC-<?= str_pad((string) $submittedId, 5, '0', STR_PAD_LEFT) ?></strong>. An administrator must approve it before you can sign in. Keep your username and password safe and return to the Faculty Portal after approval.</p>
        <p><strong>Save your private status code:</strong><br><code><?= e($statusCode) ?></code><br>
        Enter this code on the landing page to check whether your request is pending, approved, or rejected. It will not be shown again.</p>
        <a class="btn" href="<?= e(url('index.php#request-status')) ?>">Check status or return home</a>
    </div>
<?php else: ?>
    <div class="page-head"><div><h2>Request a faculty account</h2><p>Submit your faculty details and choose your sign-in credentials. Your account will not be active until an administrator approves this request.</p></div></div>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" class="card" novalidate autocomplete="off">
        <?= csrf_field() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="form-section"><h3>Faculty information</h3></div>
        <div class="form-grid">
            <div class="field"><label for="first_name">First name <span class="req">*</span></label><input type="text" id="first_name" name="first_name" value="<?= $v('first_name') ?>" required maxlength="60"></div>
            <div class="field"><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= $v('middle_name') ?>" maxlength="60"></div>
            <div class="field"><label for="last_name">Last name <span class="req">*</span></label><input type="text" id="last_name" name="last_name" value="<?= $v('last_name') ?>" required maxlength="60"></div>
            <div class="field"><label for="sex">Sex <span class="req">*</span></label><select id="sex" name="sex" required><option value="">Select…</option><?php foreach (['Male', 'Female'] as $option): ?><option<?= selected($_POST['sex'] ?? '', $option) ?>><?= $option ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="phone">Phone</label><input type="tel" id="phone" name="phone" value="<?= $v('phone') ?>" maxlength="30"></div>
            <div class="field wide"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= $v('email') ?>" maxlength="120"></div>
        </div>
        <div class="form-section"><h3>Faculty portal credentials</h3><p class="muted small">Use these credentials to sign in after the administrator approves your request. Your password is stored as a secure hash.</p></div>
        <div class="form-grid">
            <div class="field"><label for="account_username">Username <span class="req">*</span></label><input type="text" id="account_username" name="account_username" value="<?= $v('account_username') ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required><span class="hint">3–50 letters, numbers, dots, underscores, or hyphens.</span></div>
            <div class="field"><label for="account_password">Password <span class="req">*</span></label><input type="password" id="account_password" name="account_password" autocomplete="new-password" minlength="8" required><span class="hint">At least 8 characters with letters and numbers.</span></div>
            <div class="field"><label for="account_password_confirm">Confirm password <span class="req">*</span></label><input type="password" id="account_password_confirm" name="account_password_confirm" autocomplete="new-password" minlength="8" required></div>
        </div>
        <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Submit account request</button></div>
    </form>
<?php endif; ?>
</main>
</body>
</html>
