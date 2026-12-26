<?php
/** portals.php - choose an account portal before signing in. */
require_once __DIR__ . '/includes_bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}
if ((int) ($_SESSION['login_lockout_until'] ?? 0) > time()) {
    redirect('login-locked.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a portal · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_style.css')) ?>?v=<?= filemtime(__DIR__ . '/css_style.css') ?>">
</head>
<body class="public portal-page">
<a class="skip-link" href="#main">Skip to content</a>
<header class="public-bar portal-bar">
    <a class="public-brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="">
        <span><strong><?= e(SCHOOL_NAME) ?></strong><small><?= e(SYSTEM_NAME) ?></small></span>
    </a>
    <a class="btn btn-outline btn-sm public-login" href="<?= e(url('index.php')) ?>">Back to home</a>
</header>

<main class="portal-main" id="main">
    <div class="portal-heading">
        <p class="landing-kicker">Welcome to <?= e(SYSTEM_NAME) ?></p>
        <h1>Choose your portal</h1>
        <p>Select the sign-in area that matches your school account.</p>
    </div>

    <div class="portal-grid">
        <article class="portal-card">
            <span class="portal-icon"><?= icon('students', 24) ?></span>
            <p class="portal-audience">Students</p>
            <h2>Student Portal</h2>
            <p>View your enrollment details, grades, attendance, and student information.</p>
            <a class="btn portal-action" href="<?= e(url('login.php?portal=student')) ?>">Student sign in <span aria-hidden="true">→</span></a>
        </article>

        <article class="portal-card">
            <span class="portal-icon"><?= icon('shield', 24) ?></span>
            <p class="portal-audience">Administrators, registrars, and principals</p>
            <h2>Administrators</h2>
            <p>Manage student records, enrollment, staff accounts, announcements, and school settings.</p>
            <a class="btn portal-action" href="<?= e(url('login.php?portal=admin')) ?>">Administrator sign in <span aria-hidden="true">→</span></a>
        </article>

        <article class="portal-card">
            <span class="portal-icon"><?= icon('teachers', 24) ?></span>
            <p class="portal-audience">Teachers and faculty</p>
            <h2>Faculty Portal</h2>
            <p>Access your classes, student grades, and attendance tools.</p>
            <a class="btn portal-action" href="<?= e(url('login.php?portal=faculty')) ?>">Faculty sign in <span aria-hidden="true">→</span></a>
        </article>

    </div>

    <p class="portal-help">Need an account? Please contact the school administrator.</p>
</main>

<footer class="landing-footer">
    <a class="public-brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="">
        <span><strong><?= e(SCHOOL_NAME) ?></strong><small><?= e(SYSTEM_NAME) ?></small></span>
    </a>
    <span><?= e(SCHOOL_ADDRESS) ?></span>
    <span>&copy; <?= date('Y') ?> <?= e(SCHOOL_NAME) ?></span>
</footer>
</body>
</html>
