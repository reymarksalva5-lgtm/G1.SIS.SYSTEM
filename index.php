<?php
/** index.php - public landing page for Cent.SIS. */
require_once __DIR__ . '/includes_bootstrap.php';

$requestStatusNotice = $_SESSION['request_status_notice'] ?? null;
$requestStatusResult = null;
$requestStatusError = '';

if (is_post()) {
    verify_csrf();
    $action = post_str('action');

    if ($action === 'lookup_request_status') {
        $statusCode = strtolower(trim(post_str('request_status_code')));
        if (!preg_match('/^[a-f0-9]{64}$/', $statusCode)) {
            $requestStatusError = 'Enter the 64-character private status code shown after you submitted your request.';
        } else {
            $requestHash = hash('sha256', 'enrollment:' . $statusCode);
            $lookup = db()->prepare(
                'SELECT "enrollment" AS request_type, status, review_note
                 FROM enrollment_applications
                 WHERE status_token_hash = ?'
            );
            $lookup->execute([$requestHash]);
            $requestStatusResult = $lookup->fetch();

            if (!$requestStatusResult) {
                $requestHash = hash('sha256', 'faculty:' . $statusCode);
                $lookup = db()->prepare(
                    'SELECT "faculty" AS request_type, status, review_note
                     FROM faculty_account_requests
                     WHERE status_token_hash = ?'
                );
                $lookup->execute([$requestHash]);
                $requestStatusResult = $lookup->fetch();
            }

            if (!$requestStatusResult) {
                $requestStatusError = 'No request matches that code. Check the code and try again.';
            }
        }
    } elseif ($action === 'acknowledge_request_status') {
        $notice = $_SESSION['request_status_notice'] ?? null;
        $user = current_user();
        $noticeId = is_array($notice) ? (int) ($notice['request_id'] ?? 0) : 0;
        $updated = false;

        if ($user && $noticeId > 0 && is_array($notice)) {
            if (($notice['type'] ?? '') === 'enrollment' && $user['role'] === 'student') {
                $acknowledge = db()->prepare(
                    'UPDATE enrollment_applications
                     SET status_notice_seen_at = NOW()
                     WHERE id = ? AND status = "approved" AND status_notice_seen_at IS NULL
                       AND student_id = (SELECT id FROM students WHERE user_id = ?)'
                );
                $acknowledge->execute([$noticeId, $user['id']]);
                $updated = $acknowledge->rowCount() === 1;
            } elseif (($notice['type'] ?? '') === 'faculty' && $user['role'] === 'teacher') {
                $acknowledge = db()->prepare(
                    'UPDATE faculty_account_requests
                     SET status_notice_seen_at = NOW()
                     WHERE id = ? AND status = "approved" AND status_notice_seen_at IS NULL
                       AND teacher_id = (SELECT id FROM teachers WHERE user_id = ?)'
                );
                $acknowledge->execute([$noticeId, $user['id']]);
                $updated = $acknowledge->rowCount() === 1;
            }
        }

        if ($updated) {
            unset($_SESSION['request_status_notice']);
            redirect($user['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
        }
        $requestStatusError = 'This approval notice could not be confirmed. Please sign in again or contact the school administrator.';
    } else {
        $requestStatusError = 'The submitted action could not be completed.';
    }
}

$requestStatusNotice = $_SESSION['request_status_notice'] ?? null;
if (is_logged_in() && !$requestStatusNotice && !is_post()) {
    redirect(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(SCHOOL_NAME) ?> · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_style.css')) ?>?v=<?= filemtime(__DIR__ . '/css_style.css') ?>">
</head>
<body class="public landing-page">
<a class="skip-link" href="#main">Skip to content</a>
<header class="public-bar landing-bar">
    <a class="public-brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt="">
        <span><strong><?= e(SCHOOL_NAME) ?></strong><small><?= e(SYSTEM_NAME) ?> · <?= e(SCHOOL_TAGLINE) ?></small></span>
    </a>
    <nav class="landing-nav" aria-label="Main navigation">
        <a class="btn btn-outline btn-sm public-login" href="<?= e(url('index.php#request-status')) ?>">Check request</a>
        <a class="btn btn-outline btn-sm public-login" href="<?= e(url('portals.php')) ?>">Sign in</a>
    </nav>
</header>

<main id="main">
    <?php if ($requestStatusNotice): ?>
        <section class="landing-status-feedback" aria-labelledby="request-notice-title">
            <div class="card">
                <p class="landing-kicker">Request update</p>
                <h2 id="request-notice-title"><?= ($requestStatusNotice['type'] ?? '') === 'faculty' ? 'Faculty account approved' : 'Enrollment application approved' ?></h2>
                <p>Your request has been approved. You can continue to your <?= ($requestStatusNotice['type'] ?? '') === 'faculty' ? 'faculty dashboard' : 'student portal' ?>.</p>
                <?php if (!empty($requestStatusNotice['review_note'])): ?><p><strong>Note from the school:</strong> <?= e($requestStatusNotice['review_note']) ?></p><?php endif; ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="acknowledge_request_status">
                    <button class="btn" type="submit">Continue to portal</button>
                </form>
            </div>
        </section>
    <?php endif; ?>
    <?php if ($requestStatusResult): ?>
        <?php
        $statusMessages = [
            'pending' => 'Your request is still under review.',
            'approved' => 'Your request has been approved.',
            'rejected' => 'Your request has been rejected.',
        ];
        $requestTypeLabel = $requestStatusResult['request_type'] === 'faculty' ? 'Faculty account request' : 'Enrollment application';
        ?>
        <section class="landing-status-feedback" role="status" aria-live="polite">
            <div class="card">
                <p class="landing-kicker"><?= e($requestTypeLabel) ?></p>
                <h2><?= e(ucfirst($requestStatusResult['status'])) ?></h2>
                <p><?= e($statusMessages[$requestStatusResult['status']] ?? 'Your request status is unavailable.') ?></p>
                <?php if (!empty($requestStatusResult['review_note'])): ?><p><strong>Note from the school:</strong> <?= e($requestStatusResult['review_note']) ?></p><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php if ($requestStatusError !== ''): ?>
        <section class="landing-status-feedback" role="alert">
            <div class="alert alert-error"><?= e($requestStatusError) ?></div>
        </section>
    <?php endif; ?>
    <section class="landing-hero" style="--landing-photo: url('<?= e(url('images/cae549b6-2110-4c54-bf3c-c938051130e4.jpg')) ?>')" aria-labelledby="landing-title">
        <div class="landing-hero-inner">
            <p class="landing-eyebrow"><?= e(SCHOOL_TAGLINE) ?> <span aria-hidden="true">·</span> Kindergarten to Grade 6</p>
            <h1 id="landing-title">Every learner’s journey starts here.</h1>
            <p class="landing-lead">A welcoming school community, with the information and support families need at every step.</p>
            <div class="landing-actions">
                <a class="btn landing-hero-apply" href="<?= e(url('apply.php')) ?>">Start an enrollment application <span aria-hidden="true">→</span></a>
                <a class="landing-staff-link" href="<?= e(url('portals.php')) ?>">Sign in to a portal</a>
            </div>
            <p class="landing-location"><?= e(SCHOOL_NAME) ?> <span aria-hidden="true">·</span> <?= e(SCHOOL_ADDRESS) ?></p>
        </div>
        <span class="landing-hero-mark" aria-hidden="true">CENT.SIS</span>
    </section>

    <section class="landing-section landing-status-section" id="request-status" aria-labelledby="request-status-title">
        <div class="landing-section-head">
            <p class="landing-kicker">Application update</p>
            <h2 id="request-status-title">Check your request status.</h2>
            <p>Enter the private code you saved after submitting an enrollment or faculty account request.</p>
        </div>
        <form method="post" class="card landing-status-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="lookup_request_status">
            <div class="field">
                <label for="request_status_code">Private status code</label>
                <input type="text" id="request_status_code" name="request_status_code" required maxlength="64"
                       pattern="[A-Fa-f0-9]{64}" inputmode="text" autocapitalize="none" spellcheck="false" autocomplete="off">
            </div>
            <button class="btn" type="submit">Check status</button>
        </form>
    </section>

    <section class="landing-section landing-features" aria-labelledby="landing-features-title">
        <div class="landing-section-head">
            <p class="landing-kicker">A connected school experience</p>
            <h2 id="landing-features-title">Supporting students, families, and educators.</h2>
            <p>Cent.SIS brings essential school information together so the people who support each learner can stay focused on what matters.</p>
        </div>
        <div class="landing-feature-grid">
            <article class="landing-feature">
                <span class="landing-feature-icon"><?= icon('enrollment', 22) ?></span>
                <h3>Enrollment</h3>
                <p>Submit an application online and let the school team guide you through the next steps.</p>
            </article>
            <article class="landing-feature">
                <span class="landing-feature-icon"><?= icon('students', 22) ?></span>
                <h3>Student records</h3>
                <p>Keep important learner information organized throughout the school year.</p>
            </article>
            <article class="landing-feature">
                <span class="landing-feature-icon"><?= icon('grades', 22) ?></span>
                <h3>Learning progress</h3>
                <p>Bring grades and report cards together to support every student’s progress.</p>
            </article>
            <article class="landing-feature">
                <span class="landing-feature-icon"><?= icon('attendance', 22) ?></span>
                <h3>Attendance</h3>
                <p>Make daily attendance and student history easier for school staff to manage.</p>
            </article>
        </div>
    </section>

    <section class="landing-steps-section" aria-labelledby="landing-steps-title">
        <div class="landing-steps-inner">
            <div class="landing-section-head">
                <p class="landing-kicker">Getting started</p>
                <h2 id="landing-steps-title">A simple path to enrollment.</h2>
                <p>Families can send an application online. The school registrar will review it and follow up with you.</p>
            </div>
            <ol class="landing-steps">
                <li><span>01</span><div><h3>Send an application</h3><p>Share your child’s details through the secure enrollment form.</p></div></li>
                <li><span>02</span><div><h3>School review</h3><p>The registrar reviews the application and checks the information provided.</p></div></li>
                <li><span>03</span><div><h3>Hear from the school</h3><p>The school team contacts you using the details in your application.</p></div></li>
            </ol>
        </div>
    </section>

    <section class="landing-cta" aria-labelledby="landing-cta-title">
        <div>
            <p class="landing-kicker">Ready to begin?</p>
            <h2 id="landing-cta-title">Take the first step toward a bright school year.</h2>
        </div>
        <a class="btn landing-hero-apply" href="<?= e(url('apply.php')) ?>">Apply for enrollment <span aria-hidden="true">→</span></a>
    </section>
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
