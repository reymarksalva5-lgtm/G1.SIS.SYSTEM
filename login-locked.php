<?php
/** login-locked.php - account lockout notice and countdown. */
require_once __DIR__ . '/includes_bootstrap.php';

if (is_logged_in()) {
    redirect(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
}

$lockoutUntil = (int) ($_SESSION['login_lockout_until'] ?? 0);
$portal = $_SESSION['login_lockout_portal'] ?? '';
if (!is_string($portal) || !in_array($portal, ['admin', 'faculty', 'student'], true)) {
    $portal = '';
}
if ($lockoutUntil <= time()) {
    unset($_SESSION['login_lockout_until'], $_SESSION['login_lockout_portal']);
    redirect('login.php' . ($portal !== '' ? '?portal=' . urlencode($portal) : ''));
}

$remainingSeconds = $lockoutUntil - time();
$timerText = sprintf('%02d:%02d', intdiv($remainingSeconds, 60), $remainingSeconds % 60);
$returnUrl = 'login.php' . ($portal !== '' ? '?portal=' . urlencode($portal) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign-in temporarily locked · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_login.css')) ?>?v=<?= filemtime(__DIR__ . '/css_login.css') ?>">
</head>
<body class="lockout-page">
    <main class="lockout-card" role="alertdialog" aria-modal="true" aria-labelledby="lockout-title" aria-describedby="lockout-message">
        <div class="lockout-icon"><?= icon('shield', 26) ?></div>
        <p class="lockout-eyebrow"><?= e(SCHOOL_NAME) ?></p>
        <h1 id="lockout-title">Portal temporarily closed</h1>
        <p id="lockout-message">This portal is currently closed after <?= MAX_LOGIN_ATTEMPTS ?> incorrect username or password attempts. Please wait <?= LOCK_MINUTES ?> minutes for the countdown to finish before trying again.</p>
        <div class="lockout-timer" id="lockoutTimer" role="timer" aria-label="Time remaining" data-until="<?= $lockoutUntil * 1000 ?>"><?= e($timerText) ?></div>
        <p class="lockout-status" id="lockoutStatus" aria-live="polite">Please wait for the timer to finish before trying again.</p>
        <a class="lockout-home" href="<?= e(url('index.php')) ?>">Back to home</a>
        <a class="login-btn lockout-return" id="returnLink" href="<?= e(url($returnUrl)) ?>" hidden>Return to sign in</a>
        <noscript><p class="lockout-status">The countdown needs JavaScript. You can return to sign in, but this account remains locked until the timer ends.</p><a class="login-btn lockout-return" href="<?= e(url($returnUrl)) ?>">Return to sign in</a></noscript>
    </main>
    <script>
        (function () {
            var timer = document.getElementById('lockoutTimer');
            var status = document.getElementById('lockoutStatus');
            var returnLink = document.getElementById('returnLink');
            var deadline = Number(timer.dataset.until);
            var interval;

            function updateTimer() {
                var secondsLeft = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                var minutes = Math.floor(secondsLeft / 60);
                var seconds = secondsLeft % 60;
                timer.textContent = String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
                if (secondsLeft === 0) {
                    window.clearInterval(interval);
                    status.textContent = 'The lockout period has ended. You can try to sign in again.';
                    returnLink.hidden = false;
                }
            }

            interval = window.setInterval(updateTimer, 250);
            updateTimer();
        }());
    </script>
</body>
</html>
