<?php
/** login.php - split-screen login page. Logic first, HTML below. */
require_once __DIR__ . '/includes_bootstrap.php';

if (is_logged_in()) {
    redirect(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
}
if ((int) ($_SESSION['login_lockout_until'] ?? 0) > time()) {
    redirect('login-locked.php');
}

$portal = is_post() ? ($_POST['portal'] ?? '') : ($_GET['portal'] ?? '');
if (!is_string($portal) || !in_array($portal, ['admin', 'faculty', 'student', 'principal'], true)) {
    $portal = '';
}
if ($portal === 'principal') {
    $portal = 'admin';
}
$allowedRoles = $portal === 'admin' ? ['admin', 'registrar', 'principal']
    : ($portal === 'faculty' ? ['teacher']
        : ($portal === 'student' ? ['student']
            : ['admin', 'registrar', 'principal', 'teacher']));
$pageTitle = $portal === 'admin' ? 'Administrators'
    : ($portal === 'faculty' ? 'Faculty Portal'
        : ($portal === 'student' ? 'Student Portal'
            : 'Staff sign in'));

$error = '';
$username = '';

if (is_post()) {
    verify_csrf();
    $username = post_str('username');
    $password = $_POST['password'] ?? '';        // passwords are NOT trimmed

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        unset($_SESSION['login_lockout_until'], $_SESSION['login_lockout_portal']);
        $error = attempt_login($username, $password, $allowedRoles);
        if (isset($_SESSION['login_lockout_until'])) {
            $_SESSION['login_lockout_portal'] = $portal;
            unset($_SESSION['login_failed_attempts']);
            redirect('login-locked.php');
        }
        if ($error === '') {
            unset($_SESSION['login_failed_attempts']);
            $user = current_user();
            if ($user['role'] === 'student') {
                $noticeQuery = db()->prepare(
                    'SELECT a.id, a.review_note
                     FROM enrollment_applications a
                     JOIN students s ON s.id = a.student_id
                     WHERE s.user_id = ? AND a.status = "approved" AND a.status_notice_seen_at IS NULL
                     ORDER BY a.reviewed_at DESC, a.id DESC
                     LIMIT 1'
                );
                $noticeQuery->execute([$user['id']]);
                $requestNotice = $noticeQuery->fetch();
                if ($requestNotice) {
                    $_SESSION['request_status_notice'] = [
                        'type' => 'enrollment',
                        'request_id' => (int) $requestNotice['id'],
                        'review_note' => $requestNotice['review_note'],
                    ];
                    redirect('index.php');
                }
            } elseif ($user['role'] === 'teacher') {
                $noticeQuery = db()->prepare(
                    'SELECT r.id, r.review_note
                     FROM faculty_account_requests r
                     JOIN teachers t ON t.id = r.teacher_id
                     WHERE t.user_id = ? AND r.status = "approved" AND r.status_notice_seen_at IS NULL
                     ORDER BY r.reviewed_at DESC, r.id DESC
                     LIMIT 1'
                );
                $noticeQuery->execute([$user['id']]);
                $requestNotice = $noticeQuery->fetch();
                if ($requestNotice) {
                    $_SESSION['request_status_notice'] = [
                        'type' => 'faculty',
                        'request_id' => (int) $requestNotice['id'],
                        'review_note' => $requestNotice['review_note'],
                    ];
                    redirect('index.php');
                }
            }
            redirect(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
        }
        if (strpos($error, 'Incorrect username or password.') === 0) {
            $attempts = (int) ($_SESSION['login_failed_attempts'] ?? 0) + 1;
            if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                $_SESSION['login_lockout_until'] = time() + LOCK_MINUTES * 60;
                $_SESSION['login_lockout_portal'] = $portal;
                unset($_SESSION['login_failed_attempts']);
                redirect('login-locked.php');
            }
            $_SESSION['login_failed_attempts'] = $attempts;
            $remaining = MAX_LOGIN_ATTEMPTS - $attempts;
            $error .= ' You have ' . $remaining . ' login chance' . ($remaining === 1 ? '' : 's') . ' remaining.';
        }
    }
}
$notices = pull_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_login.css')) ?>?v=<?= filemtime(__DIR__ . '/css_login.css') ?>">
</head>
<body>
<div class="login-page">

    <!-- LEFT: school identity -->
    <section class="brand-panel" style="--photo: url('<?= e(url('images/cae549b6-2110-4c54-bf3c-c938051130e4.jpg')) ?>')">
        <span class="shape shape-ring" aria-hidden="true"></span>
        <span class="shape shape-ring small" aria-hidden="true"></span>
        <span class="shape shape-band" aria-hidden="true"></span>
        <div class="brand-inner">
            <div class="brand-top">
                <span class="logo-badge"><img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="<?= e(SYSTEM_NAME) ?> logo"></span>
                <span class="brand-system"><?= e(SYSTEM_NAME) ?></span>
            </div>
            <div class="brand-copy">
                <p class="eyebrow"><?= e(SCHOOL_TAGLINE) ?></p>
                <h1><?= e(SCHOOL_NAME) ?></h1>
                <p class="lead">One trusted place for enrollment, class records, grades and attendance, from Kindergarten to Grade 6.</p>
                <ul class="highlights">
                    <li><?= icon('enrollment', 20) ?><span>Enrollment &amp; student records</span></li>
                    <li><?= icon('grades', 20) ?><span>Grades &amp; report cards</span></li>
                    <li><?= icon('attendance', 20) ?><span>Subject attendance</span></li>
                </ul>
            </div>
            <p class="brand-foot"><?= e(SCHOOL_ADDRESS) ?></p>
        </div>
    </section>

    <!-- RIGHT: sign-in form -->
    <section class="form-panel">
        <div class="form-wrap">

            <h2>Welcome back</h2>
            <p class="sub"><?= $portal === 'admin'
                ? 'Sign in with an administrator, registrar, or principal account to continue.'
                : ($portal === 'faculty'
                    ? 'Sign in with your faculty account to continue.'
                    : ($portal === 'student'
                        ? 'Sign in with the username and password you chose during enrollment. Your account is available after approval.'
                        : 'Sign in with your school staff account to continue.')) ?></p>

            <?php foreach ($notices as $n): ?>
                <div class="notice notice-<?= e($n['type']) ?>" role="status"><?= e($n['message']) ?></div>
            <?php endforeach; ?>
            <?php if ($error !== ''): ?>
                <div class="notice notice-error" role="alert" id="loginError"><?= icon('x', 18) ?> <?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="" id="loginForm" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="portal" value="<?= e($portal) ?>">
                <div class="input-group">
                    <label for="username">Username</label>
                    <div class="input-box">
                        <?= icon('students', 18) ?>
                        <input type="text" id="username" name="username" value="<?= e($username) ?>" autocomplete="username"
                               autocapitalize="none" spellcheck="false" required autofocus
                               <?= $error !== '' ? 'aria-invalid="true" aria-describedby="loginError"' : '' ?>>
                    </div>
                </div>
                <div class="input-group">
                    <label for="password">Password</label>
                    <div class="input-box">
                        <?= icon('shield', 18) ?>
                        <input type="password" id="password" name="password" autocomplete="current-password" required
                               <?= $error !== '' ? 'aria-invalid="true" aria-describedby="loginError"' : '' ?>>
                        <button type="button" class="toggle-pass" id="togglePass" aria-label="Show password" aria-pressed="false"><?= icon('eye', 18) ?></button>
                    </div>
                    <small class="caps-warning" id="capsWarning" hidden>Caps Lock is on.</small>
                </div>
                <button type="submit" class="login-btn" id="loginBtn">Sign in</button>
            </form>

            <div class="form-links">
                <?php if ($portal === 'faculty'): ?>
                    <a href="<?= e(url('faculty-request.php')) ?>">New faculty? Request an account <span aria-hidden="true">→</span></a>
                <?php elseif (!in_array($portal, ['admin', 'faculty'], true)): ?>
                    <a href="<?= e(url('apply.php')) ?>">Parent or guardian? Apply for enrollment <span aria-hidden="true">→</span></a>
                <?php endif; ?>
                <a href="<?= e(url('portals.php')) ?>">Choose a different portal</a>
                <p>Forgot your password? Please contact the school administrator.</p>
            </div>
        </div>
    </section>
</div>
<script src="<?= e(url('js_login.js')) ?>"></script>
</body>
</html>
