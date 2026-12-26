<?php
/**
 * apply.php - PUBLIC online enrollment application (no login needed).
 * Saves into enrollment_applications. The registrar reviews it in Enrollment > Applications.
 */
require_once __DIR__ . '/includes_bootstrap.php';

$gradeLevels = get_grade_levels();
$errors = [];
$submittedId = null;
$statusCode = null;

if (is_post()) {
    verify_csrf();
    $d = [];
    foreach (['first_name', 'middle_name', 'last_name', 'sex', 'birth_date', 'lrn', 'address',
              'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'account_username'] as $f) {
        $d[$f] = post_str($f);
    }
    $password = $_POST['account_password'] ?? '';
    $passwordConfirm = $_POST['account_password_confirm'] ?? '';
    if (!is_string($password)) $password = '';
    if (!is_string($passwordConfirm)) $passwordConfirm = '';
    $gradeId = post_int('grade_level_id');

    // Simple spam protection: hidden field must stay empty + max 5 submissions per session per hour
    if (post_str('website') !== '') {
        exit;
    }
    $_SESSION['apply_times'] = array_filter($_SESSION['apply_times'] ?? [], fn($t) => $t > time() - 3600);
    if (count($_SESSION['apply_times']) >= 5) {
        $errors[] = 'Too many applications submitted. Please try again later.';
    }

    if (!valid_name($d['first_name'])) $errors[] = "Child's first name is required (letters only).";
    if ($d['middle_name'] !== '' && !valid_name($d['middle_name'])) $errors[] = 'Middle name contains invalid characters.';
    if (!valid_name($d['last_name'])) $errors[] = "Child's last name is required (letters only).";
    if (!in_array($d['sex'], ['Male', 'Female'], true)) $errors[] = 'Please choose the sex.';
    if (!valid_date($d['birth_date']) || $d['birth_date'] > date('Y-m-d') || age_from($d['birth_date']) > 20) $errors[] = 'Please enter a valid birth date.';
    if ($d['lrn'] !== '' && !valid_lrn($d['lrn'])) $errors[] = 'LRN must be exactly 12 digits (leave blank if none).';
    if ($d['address'] === '') $errors[] = 'Home address is required.';
    if (!in_array($gradeId, array_column($gradeLevels, 'id'), true)) $errors[] = 'Please choose the grade level.';
    if (mb_strlen($d['guardian_name']) < 2) $errors[] = 'Parent/guardian name is required.';
    if ($d['guardian_relationship'] === '') $errors[] = 'Relationship to the child is required.';
    if (!valid_phone($d['guardian_phone'])) $errors[] = 'Please enter a valid contact number.';
    if ($d['guardian_email'] !== '' && !filter_var($d['guardian_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is not valid.';
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $d['account_username'])) $errors[] = 'Username must be 3–50 characters and use only letters, numbers, dots, underscores, or hyphens.';
    if ($password === '') {
        $errors[] = 'Please choose a password.';
    } elseif ($passwordError = password_problem($password)) {
        $errors[] = $passwordError;
    }
    if ($password !== $passwordConfirm) $errors[] = 'The passwords do not match.';

    if (!$errors) {   // block duplicate pending applications or an existing student
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollment_applications WHERE first_name = ? AND last_name = ? AND birth_date = ? AND status = "pending"');
        $stmt->execute([$d['first_name'], $d['last_name'], $d['birth_date']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'An application for this child is already waiting for review.';
        $stmt = db()->prepare('SELECT COUNT(*) FROM students WHERE first_name = ? AND last_name = ? AND birth_date = ?');
        $stmt->execute([$d['first_name'], $d['last_name'], $d['birth_date']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'This child already has a record in our school. Please contact the registrar.';
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $stmt->execute([$d['account_username']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That username is already in use. Please choose another.';
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollment_applications WHERE account_username = ? AND status = "pending"');
        $stmt->execute([$d['account_username']]);
        if ($stmt->fetchColumn() > 0) $errors[] = 'That username is already reserved by another application. Please choose another.';
    }

    if (!$errors) {
        try {
            $statusCode = bin2hex(random_bytes(32));
            db()->prepare('INSERT INTO enrollment_applications
                (first_name, middle_name, last_name, sex, birth_date, lrn, address, grade_level_id, guardian_name, guardian_relationship, guardian_phone, guardian_email, account_username, account_password_hash, status_token_hash)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['sex'], $d['birth_date'], $d['lrn'] ?: null, $d['address'],
                           $gradeId, $d['guardian_name'], $d['guardian_relationship'], $d['guardian_phone'], $d['guardian_email'] ?: null,
                           $d['account_username'], password_hash($password, PASSWORD_DEFAULT), hash('sha256', 'enrollment:' . $statusCode)]);
            $submittedId = (int) db()->lastInsertId();
            $_SESSION['apply_times'][] = time();
            $_POST = [];
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'That username was just taken. Please choose another and submit again.';
            } else {
                throw $ex;
            }
        }
    }
}
$v = fn(string $k) => e(is_string($_POST[$k] ?? null) ? $_POST[$k] : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Apply for enrollment · <?= e(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_style.css')) ?>?v=<?= filemtime(__DIR__ . '/css_style.css') ?>">
</head>
<body class="public">
<header class="public-bar">
    <a class="public-brand" href="<?= e(url('login.php')) ?>"><img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt=""><span><strong><?= e(SCHOOL_NAME) ?></strong><small><?= e(SYSTEM_NAME) ?> · Online enrollment</small></span></a>
    <a class="btn btn-outline btn-sm public-login" href="<?= e(url('login.php')) ?>">Staff login</a>
</header>
<main class="public-wrap">
<?php if ($submittedId): ?>
    <div class="card empty-state">
        <h2>Application received</h2>
        <p>Thank you! Your application reference number is <strong>APP-<?= str_pad((string) $submittedId, 5, '0', STR_PAD_LEFT) ?></strong>.<br>
        The school registrar will review it and contact you using the details you provided.</p>
        <p><strong>Save your private status code:</strong><br><code><?= e($statusCode) ?></code><br>
        Enter this code on the landing page to check whether your application is pending, approved, or rejected. It will not be shown again.</p>
        <a class="btn" href="<?= e(url('index.php#request-status')) ?>">Check status or return home</a>
    </div>
<?php else: ?>
    <div class="page-head"><div><h2>Apply for enrollment</h2><p>Kindergarten to Grade 6. Fields marked <span class="req">*</span> are required. Submitting this form does not yet confirm enrollment.</p></div></div>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" class="card enrollment-application" novalidate>
        <?= csrf_field() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="form-section"><h3>Child's information</h3></div>
        <div class="form-grid">
            <div class="field"><label for="first_name">First name <span class="req">*</span></label><input type="text" id="first_name" name="first_name" value="<?= $v('first_name') ?>" required maxlength="60"></div>
            <div class="field"><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= $v('middle_name') ?>" maxlength="60"></div>
            <div class="field"><label for="last_name">Last name <span class="req">*</span></label><input type="text" id="last_name" name="last_name" value="<?= $v('last_name') ?>" required maxlength="60"></div>
            <div class="field"><label for="sex">Sex <span class="req">*</span></label><select id="sex" name="sex" required><option value="">Select…</option><?php foreach (['Male', 'Female'] as $o): ?><option<?= selected($_POST['sex'] ?? '', $o) ?>><?= $o ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="birth_date">Birth date <span class="req">*</span></label><input type="date" id="birth_date" name="birth_date" value="<?= $v('birth_date') ?>" max="<?= date('Y-m-d') ?>" required></div>
            <div class="field"><label for="grade_level_id">Grade applying for <span class="req">*</span></label><select id="grade_level_id" name="grade_level_id" required><option value="">Select…</option><?php foreach ($gradeLevels as $gl): ?><option value="<?= $gl['id'] ?>"<?= selected($_POST['grade_level_id'] ?? '', $gl['id']) ?>><?= e($gl['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="lrn">LRN</label><input type="text" id="lrn" name="lrn" value="<?= $v('lrn') ?>" inputmode="numeric" maxlength="12"><span class="hint">12 digits, if your child already has one; otherwise assigned after approval</span></div>
            <div class="field wide"><label for="address">Home address <span class="req">*</span></label><input type="text" id="address" name="address" value="<?= $v('address') ?>" required maxlength="255"></div>
        </div>
        <div class="form-section"><h3>Parent / guardian</h3></div>
        <div class="form-grid">
            <div class="field"><label for="guardian_name">Full name <span class="req">*</span></label><input type="text" id="guardian_name" name="guardian_name" value="<?= $v('guardian_name') ?>" required maxlength="120"></div>
            <div class="field"><label for="guardian_relationship">Relationship <span class="req">*</span></label><input type="text" id="guardian_relationship" name="guardian_relationship" value="<?= $v('guardian_relationship') ?>" required maxlength="40" placeholder="Mother, Father…"></div>
            <div class="field"><label for="guardian_phone">Contact number <span class="req">*</span></label><input type="tel" id="guardian_phone" name="guardian_phone" value="<?= $v('guardian_phone') ?>" required maxlength="30"></div>
            <div class="field"><label for="guardian_email">Email</label><input type="email" id="guardian_email" name="guardian_email" value="<?= $v('guardian_email') ?>" maxlength="120"></div>
        </div>
        <div class="form-section"><h3>Student portal account</h3><p class="muted small">Choose the username and password the student will use to sign in if the application is approved.</p></div>
        <div class="form-grid">
            <div class="field"><label for="account_username">Username <span class="req">*</span></label><input type="text" id="account_username" name="account_username" value="<?= $v('account_username') ?>" autocomplete="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required><span class="hint">3–50 letters, numbers, dots, underscores, or hyphens.</span></div>
            <div class="field"><label for="account_password">Password <span class="req">*</span></label><input type="password" id="account_password" name="account_password" autocomplete="new-password" minlength="8" required><span class="hint">At least 8 characters with letters and numbers.</span></div>
            <div class="field"><label for="account_password_confirm">Confirm password <span class="req">*</span></label><input type="password" id="account_password_confirm" name="account_password_confirm" autocomplete="new-password" minlength="8" required></div>
        </div>
        <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Submit application</button></div>
    </form>
<?php endif; ?>
</main>
</body>
</html>
