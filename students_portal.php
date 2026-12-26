<?php
/** students_portal.php - private student view of their own school records. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['student']);

$stmt = db()->prepare(
    'SELECT s.*, g.full_name AS guardian_name, g.relationship AS guardian_relationship,
            g.phone AS guardian_phone, g.email AS guardian_email, g.occupation AS guardian_occupation
     FROM students s JOIN guardians g ON g.id = s.guardian_id
     WHERE s.user_id = ? LIMIT 1'
);
$stmt->execute([current_user()['id']]);
$student = $stmt->fetch();

$page_title = 'My Student Portal';
$active = 'student_portal';
if (!$student) {
    http_response_code(403);
    require __DIR__ . '/includes_header.php';
    ?>
    <div class="alert alert-error" role="alert">This account is not linked to a student record. Please contact the school administrator for help.</div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

$announcements = db()->query(
    'SELECT a.title, a.message, a.created_at, u.full_name AS author
     FROM principal_announcements a
     LEFT JOIN users u ON u.id = a.created_by
     WHERE a.removed_at IS NULL
       AND a.created_at >= DATE_SUB(NOW(), INTERVAL 40 HOUR)
     ORDER BY a.created_at DESC
     LIMIT 8'
)->fetchAll();

$stmt = db()->prepare(
    'SELECT e.id, e.school_year_id, e.grade_level_id, e.section_id, e.status, e.enrolled_on,
            sy.name AS year_name, sy.is_current, sy.start_date,
            gl.name AS grade_name, sec.name AS section_name,
            CONCAT(t.first_name, " ", t.last_name) AS adviser_name
     FROM enrollments e
     JOIN school_years sy ON sy.id = e.school_year_id
     JOIN grade_levels gl ON gl.id = e.grade_level_id
     LEFT JOIN sections sec ON sec.id = e.section_id
     LEFT JOIN teachers t ON t.id = sec.adviser_teacher_id
     WHERE e.student_id = ?
     ORDER BY sy.start_date DESC, e.id DESC'
);
$stmt->execute([$student['id']]);
$enrollments = $stmt->fetchAll();

$currentYear = get_current_school_year();
$currentEnrollment = null;
if ($currentYear) {
    foreach ($enrollments as $enrollment) {
        if ((int) $enrollment['school_year_id'] === (int) $currentYear['id']) {
            $currentEnrollment = $enrollment;
            break;
        }
    }
}

$classSubjects = [];
$todayName = date('l');
$todaySubjectCount = 0;
if ($currentEnrollment && $currentEnrollment['section_id']) {
    $stmt = db()->prepare(
        'SELECT sub.code, sub.name AS subject_name,
                CONCAT(t.first_name, " ", t.last_name) AS teacher_name
         FROM section_subjects ss
         JOIN subjects sub ON sub.id = ss.subject_id
         LEFT JOIN teachers t ON t.id = ss.teacher_id
         WHERE ss.section_id = ?
         ORDER BY sub.name'
    );
    $stmt->execute([$currentEnrollment['section_id']]);
    $classSubjects = $stmt->fetchAll();

    $stmt = db()->prepare(
        'SELECT COUNT(DISTINCT ss.subject_id)
         FROM schedules s
         JOIN section_subjects ss ON ss.id = s.section_subject_id
         WHERE ss.section_id = ? AND s.day_of_week = ?'
    );
    $stmt->execute([$currentEnrollment['section_id'], $todayName]);
    $todaySubjectCount = (int) $stmt->fetchColumn();
}

require __DIR__ . '/includes_header.php';
?>
<?php if ($announcements): ?>
    <section class="card" aria-labelledby="student-announcements-title">
        <div class="card-head"><h3 id="student-announcements-title">School announcements</h3></div>
        <div class="announcement-list">
            <?php foreach ($announcements as $announcement): ?>
                <article class="announcement-item">
                    <h4><?= e($announcement['title']) ?></h4>
                    <p><?= nl2br(e($announcement['message'])) ?></p>
                    <div class="announcement-meta"><?= e($announcement['author'] ?: 'School administration') ?> · <?= e(format_date($announcement['created_at'], 'M j, Y g:i A')) ?></div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<div class="page-head student-welcome">
    <div>
        <h2>Hello, <?= e(explode(' ', $student['first_name'])[0]) ?>. <?= $currentEnrollment ? badge($currentEnrollment['status']) : '<span class="badge badge-gray">Not enrolled</span>' ?></h2>
        <p><?= e(date('l, F j, Y')) ?> · Your school information in one place.</p>
    </div>
</div>

<div class="stat-grid">
    <div class="stat"><div class="stat-icon"><?= icon('students', 22) ?></div><div><strong><?= e($student['student_no']) ?></strong><span class="label">Student number</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('sections', 22) ?></div><div><strong><?= e($currentEnrollment ? $currentEnrollment['grade_name'] : '—') ?></strong><span class="label">Current grade</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('attendance', 22) ?></div><div><strong><?= e($currentEnrollment ? ($currentEnrollment['section_name'] ?: 'Not assigned') : '—') ?></strong><span class="label">Current section</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('clock', 22) ?></div><div><strong><?= count($enrollments) ?></strong><span class="label">School year records</span></div></div>
</div>

<section class="card student-schedule-counts" aria-labelledby="student-schedule-counts-title">
    <div class="card-head">
        <div><h3 id="student-schedule-counts-title">Today's scheduled subjects</h3><p class="muted small">Select today to view Attendance.</p></div>
    </div>
    <?php if ($currentEnrollment && $currentEnrollment['section_id']): ?>
        <div class="schedule-count-grid">
            <a class="schedule-count-link" href="<?= e(url('students_attendance.php')) ?>" aria-label="<?= e($todayName) ?>: <?= $todaySubjectCount ?> scheduled <?= $todaySubjectCount === 1 ? 'subject' : 'subjects' ?>. View Attendance.">
                <span><?= e($todayName) ?></span>
                <strong><?= $todaySubjectCount ?></strong>
                <small><?= $todaySubjectCount === 1 ? 'subject' : 'subjects' ?></small>
            </a>
        </div>
    <?php else: ?>
        <p class="muted small">No current section schedule is available yet.</p>
    <?php endif; ?>
</section>

<div class="student-portal-grid">
    <section class="card student-details">
        <div class="card-head"><h3>My information</h3></div>
        <dl class="dl">
            <div><dt>Full name</dt><dd><?= e(person_name_natural($student)) ?></dd></div>
            <div><dt>LRN</dt><dd><?= e($student['lrn'] ?: '—') ?></dd></div>
            <div><dt>Sex</dt><dd><?= e($student['sex']) ?></dd></div>
            <div><dt>Birth date / Age</dt><dd><?= e(format_date($student['birth_date'])) ?> · <?= age_from($student['birth_date']) ?> years</dd></div>
            <div><dt>Place of birth</dt><dd><?= e($student['birth_place'] ?: '—') ?></dd></div>
            <div><dt>Home address</dt><dd><?= e($student['address']) ?></dd></div>
            <div><dt>Student status</dt><dd><?= badge($student['status']) ?></dd></div>
            <div><dt>Parent / guardian</dt><dd><?= e($student['guardian_name']) ?> (<?= e($student['guardian_relationship']) ?>)</dd></div>
            <div><dt>Guardian contact</dt><dd><?= e($student['guardian_phone']) ?><?= $student['guardian_email'] ? ' · ' . e($student['guardian_email']) : '' ?></dd></div>
            <div><dt>Guardian occupation</dt><dd><?= e($student['guardian_occupation'] ?: '—') ?></dd></div>
        </dl>
    </section>

    <section class="card student-class">
        <div class="card-head"><h3>Current class</h3><span class="muted small"><?= e($currentEnrollment ? 'S.Y. ' . $currentEnrollment['year_name'] : ($currentYear ? 'Not enrolled this school year' : 'No current school year set')) ?></span></div>
        <?php if ($currentEnrollment): ?>
            <p><strong><?= e($currentEnrollment['grade_name'] . ($currentEnrollment['section_name'] ? ' · ' . $currentEnrollment['section_name'] : '')) ?></strong></p>
            <p class="muted">Class adviser: <?= e($currentEnrollment['adviser_name'] ?: 'Not assigned') ?></p>
            <?php if ($classSubjects): ?>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Subject</th><th>Teacher</th></tr></thead><tbody>
                    <?php foreach ($classSubjects as $class): ?>
                        <tr><td><?= e($class['subject_name']) ?></td><td><?= e($class['teacher_name'] ?: 'Not assigned') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php else: ?>
                <p class="muted small">Class subjects and teachers have not been assigned yet.</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="muted">Your current school-year enrollment details will appear here when available.</p>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/includes_footer.php'; ?>
