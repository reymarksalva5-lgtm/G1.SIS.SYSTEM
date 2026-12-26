<?php
/** dashboard.php - home page. Shows school-wide numbers for admin/registrar, "my classes" for teachers. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher', 'principal']);

$year = get_current_school_year();
$yearId = $year['id'] ?? 0;
$announcements = [];
if (user_has_role('admin', 'registrar', 'teacher')) {
    $announcements = db()->query(
        'SELECT a.title, a.message, a.created_at, u.full_name AS author
         FROM principal_announcements a
         LEFT JOIN users u ON u.id = a.created_by
         WHERE a.removed_at IS NULL
           AND a.created_at >= DATE_SUB(NOW(), INTERVAL 40 HOUR)
         ORDER BY a.created_at DESC LIMIT 8'
    )->fetchAll();
}

// ---------------------------------------------------------------- PRINCIPAL VIEW
if (user_has_role('principal')) {
    $totalStudents = (int) db()->query('SELECT COUNT(*) FROM students WHERE status = "active"')->fetchColumn();
    $totalTeachers = (int) db()->query('SELECT COUNT(*) FROM teachers WHERE status = "active"')->fetchColumn();
    $enrolledNow = 0;
    if ($yearId) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE school_year_id = ? AND status = "enrolled"');
        $stmt->execute([$yearId]);
        $enrolledNow = (int) $stmt->fetchColumn();
    }

    $page_title = 'Principal Dashboard';
    $active = 'dashboard';
    require __DIR__ . '/includes_header.php';
    ?>
    <div class="page-head">
        <div><h2>Welcome, <?= e(explode(' ', current_user()['full_name'])[0]) ?>.</h2>
        <p><?= date('l, F j, Y') ?><?= $year ? ' · School year ' . e($year['name']) : '' ?></p></div>
    </div>
    <div class="stat-grid">
        <div class="stat"><div class="stat-icon"><?= icon('students', 22) ?></div><div><strong><?= $totalStudents ?></strong><span class="label">Active students</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('enrollment', 22) ?></div><div><strong><?= $enrolledNow ?></strong><span class="label">Enrolled this school year</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('teachers', 22) ?></div><div><strong><?= $totalTeachers ?></strong><span class="label">Active faculty</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('inbox', 22) ?></div><div><strong><?= (int) db()->query('SELECT COUNT(*) FROM principal_announcements')->fetchColumn() ?></strong><span class="label">Announcements sent</span></div></div>
    </div>
    <div class="dash-grid">
        <div class="card">
            <div class="card-head"><h3>School records</h3></div>
            <div class="quick">
                <a class="btn btn-outline" href="<?= e(url('principal_records.php?view=students')) ?>"><?= icon('students') ?> Student overview</a>
                <a class="btn btn-outline" href="<?= e(url('principal_records.php?view=enrollments')) ?>"><?= icon('enrollment') ?> Enrollments</a>
                <a class="btn btn-outline" href="<?= e(url('principal_records.php?view=faculty')) ?>"><?= icon('teachers') ?> Faculty information</a>
                <a class="btn btn-outline" href="<?= e(url('principal_records.php?view=student-information')) ?>"><?= icon('students') ?> Student information</a>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3>Principal tools</h3></div>
            <div class="quick">
                <a class="btn" href="<?= e(url('principal_announcements.php')) ?>"><?= icon('inbox') ?> Send an announcement</a>
                <a class="btn btn-outline" href="<?= e(url('principal_passwords.php')) ?>"><?= icon('shield') ?> Reset an account password</a>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

// ---------------------------------------------------------------- TEACHER VIEW
if (user_has_role('teacher')) {
    $teacherId = current_teacher_id();
    $todayName = date('l');
    $sectionsToday = 0;
    if ($teacherId && $yearId) {
        $stmt = db()->prepare(
            'SELECT COUNT(DISTINCT sec.id)
             FROM schedules s
             JOIN section_subjects ss ON ss.id = s.section_subject_id
             JOIN sections sec ON sec.id = ss.section_id
             WHERE sec.school_year_id = ? AND ss.teacher_id = ? AND s.day_of_week = ?'
        );
        $stmt->execute([$yearId, $teacherId, $todayName]);
        $sectionsToday = (int) $stmt->fetchColumn();
    }

    $mySections = [];
    if ($teacherId && $yearId) {
        $ids = teacher_section_ids($teacherId, $yearId);
        foreach (get_sections($yearId) as $s) {
            if (in_array((int) $s['id'], $ids, true)) {
                $mySections[] = $s;
            }
        }
    }
    $myLoad = [];
    if ($teacherId && $yearId) {
        $stmt = db()->prepare(
            'SELECT sec.id AS section_id, sec.name AS section_name, g.name AS grade_name,
                    sub.id AS subject_id, sub.name AS subject_name,
                    (SELECT COUNT(*) FROM enrollments e
                     WHERE e.section_id = sec.id AND e.status = "enrolled") AS student_count,
                    (SELECT COUNT(*) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id
                     WHERE e.section_id = sec.id AND e.status = "enrolled"
                       AND a.subject_id = ss.subject_id AND a.attendance_date = CURDATE()) AS attendance_count
             FROM section_subjects ss
             JOIN sections sec ON sec.id = ss.section_id AND sec.school_year_id = ?
             JOIN grade_levels g ON g.id = sec.grade_level_id
             JOIN subjects sub ON sub.id = ss.subject_id
             WHERE ss.teacher_id = ? ORDER BY g.level_order, sec.name, sub.name');
        $stmt->execute([$yearId, $teacherId]);
        $myLoad = $stmt->fetchAll();
    }
    $myStudents = array_sum(array_column($mySections, 'student_count'));
    // Track completion for each subject rather than marking a section complete after one record.
    $needAttendance = [];
    foreach ($myLoad as $assignment) {
        if ((int) $assignment['student_count'] > 0
            && (int) $assignment['attendance_count'] < (int) $assignment['student_count']) {
            $needAttendance[] = $assignment;
        }
    }

    $page_title = 'My Dashboard';
    $active = 'dashboard';
    require __DIR__ . '/includes_header.php';
    ?>
    <section class="card" aria-labelledby="school-announcements-title">
        <div class="card-head"><h3 id="school-announcements-title">School announcements</h3></div>
        <?php if ($announcements): ?>
            <div class="announcement-list">
                <?php foreach ($announcements as $announcement): ?>
                    <article class="announcement-item">
                        <h4><?= e($announcement['title']) ?></h4>
                        <p><?= nl2br(e($announcement['message'])) ?></p>
                        <div class="announcement-meta"><?= e($announcement['author'] ?: 'School administration') ?> · <?= e(format_date($announcement['created_at'], 'M j, Y g:i A')) ?></div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="muted">No school announcements have been published yet.</p>
        <?php endif; ?>
    </section>
    <div class="page-head">
        <div><h2>Good day, <?= e(explode(' ', current_user()['full_name'])[0]) ?>.</h2>
        <p><?= date('l, F j, Y') ?></p></div>
    </div>
    <?php if (!$teacherId): ?>
        <div class="alert alert-info">Your login is not linked to a teacher record yet. Please ask the administrator to link it in <strong>Teachers</strong>.</div>
    <?php endif; ?>
    <div class="stat-grid">
        <div class="stat"><div class="stat-icon"><?= icon('sections', 22) ?></div><div><strong><?= count($mySections) ?></strong><span class="label">My sections</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('students', 22) ?></div><div><strong><?= (int) $myStudents ?></strong><span class="label">Students in my classes</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('grades', 22) ?></div><div><strong><?= count($myLoad) ?></strong><span class="label">Subjects I teach</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('attendance', 22) ?></div><div><strong><?= count($needAttendance) ?></strong><span class="label">Subject sessions to complete today</span></div></div>
        <a class="stat stat-link" href="<?= e(url('schedules_faculty-today.php')) ?>" aria-label="<?= $sectionsToday ?> sections to meet today, <?= e($todayName) ?>. View sections.">
            <div class="stat-icon"><?= icon('sections', 22) ?></div>
            <div><strong><?= $sectionsToday ?></strong><span class="label">Sections to meet today · <?= e($todayName) ?></span></div>
        </a>
    </div>
    <div class="dash-grid">
        <div class="card flush">
            <div class="card-head"><h3>My teaching load</h3><a class="btn btn-outline btn-sm" href="<?= e(url('grades_index.php')) ?>">Enter grades</a></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Grade &amp; section</th><th>Subject</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($myLoad as $row): ?>
                    <tr><td class="name"><?= e($row['grade_name'] . ' – ' . $row['section_name']) ?></td><td><?= e($row['subject_name']) ?></td>
                        <td class="text-right"><a class="btn btn-outline btn-sm" href="<?= e(url('sections_view.php?id=' . $row['section_id'])) ?>">Class list</a></td></tr>
                <?php endforeach; ?>
                <?php if (!$myLoad): ?><tr><td colspan="3" class="muted">No subjects assigned to you for this school year.</td></tr><?php endif; ?>
                </tbody></table></div>
        </div>
        <div class="card">
            <div class="card-head"><h3>Today</h3></div>
            <?php if ($needAttendance): ?>
                <p>Attendance is incomplete for:</p>
                <?php foreach ($needAttendance as $assignment): ?>
                    <p><a class="btn" href="<?= e(url('attendance_index.php?section_id=' . $assignment['section_id'] . '&subject_id=' . $assignment['subject_id'])) ?>"><?= icon('attendance') ?> <?= e($assignment['grade_name'] . ' – ' . $assignment['section_name'] . ' · ' . $assignment['subject_name']) ?></a></p>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="muted">Nothing pending. Attendance for your assigned subjects is up to date.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

// ---------------------------------------------------------------- ADMIN / REGISTRAR VIEW
$totalStudents  = (int) db()->query('SELECT COUNT(*) FROM students WHERE status = "active"')->fetchColumn();
$totalTeachers  = (int) db()->query('SELECT COUNT(*) FROM teachers WHERE status = "active"')->fetchColumn();
$pendingApps    = (int) db()->query('SELECT COUNT(*) FROM enrollment_applications WHERE status = "pending"')->fetchColumn();

$enrolledNow = 0; $unsectioned = 0; $sectionCount = 0; $byGrade = []; $byStatus = [];
if ($yearId) {
    $stmt = db()->prepare('SELECT status, COUNT(*) c FROM enrollments WHERE school_year_id = ? GROUP BY status');
    $stmt->execute([$yearId]);
    $byStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $enrolledNow = (int) ($byStatus['enrolled'] ?? 0);

    $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE school_year_id = ? AND status = "enrolled" AND section_id IS NULL');
    $stmt->execute([$yearId]);
    $unsectioned = (int) $stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM sections WHERE school_year_id = ?');
    $stmt->execute([$yearId]);
    $sectionCount = (int) $stmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT g.name, COUNT(e.id) AS total
         FROM grade_levels g
         LEFT JOIN enrollments e ON e.grade_level_id = g.id AND e.school_year_id = ? AND e.status = "enrolled"
         GROUP BY g.id, g.name, g.level_order ORDER BY g.level_order');
    $stmt->execute([$yearId]);
    $byGrade = $stmt->fetchAll();
}
$maxInGrade = max(1, ...array_map('intval', array_column($byGrade, 'total') ?: [1]));

$recent = db()->query(
    'SELECT l.action, l.details, l.created_at, u.full_name
     FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
     ORDER BY l.id DESC LIMIT 8')->fetchAll();

$page_title = 'Dashboard';
$active = 'dashboard';
require __DIR__ . '/includes_header.php';
?>
<section class="card" aria-labelledby="school-announcements-title">
    <div class="card-head"><h3 id="school-announcements-title">School announcements</h3></div>
    <?php if ($announcements): ?>
        <div class="announcement-list">
            <?php foreach ($announcements as $announcement): ?>
                <article class="announcement-item">
                    <h4><?= e($announcement['title']) ?></h4>
                    <p><?= nl2br(e($announcement['message'])) ?></p>
                    <div class="announcement-meta"><?= e($announcement['author'] ?: 'School administration') ?> · <?= e(format_date($announcement['created_at'], 'M j, Y g:i A')) ?></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="muted">No school announcements have been published yet.</p>
    <?php endif; ?>
</section>
<div class="page-head">
    <div><h2>Welcome, <?= e(explode(' ', current_user()['full_name'])[0]) ?>.</h2>
    <p><?= date('l, F j, Y') ?><?= $year ? ' · School year ' . e($year['name']) : '' ?></p></div>
</div>

<?php if (!$year): ?>
    <div class="alert alert-error">No current school year is set. <?php if (user_has_role('admin')): ?><a href="<?= e(url('settings_school_years.php')) ?>">Set one now</a>.<?php endif; ?></div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat"><div class="stat-icon"><?= icon('students', 22) ?></div><div><strong><?= $totalStudents ?></strong><span class="label">Active students</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('teachers', 22) ?></div><div><strong><?= $totalTeachers ?></strong><span class="label">Teachers</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('enrollment', 22) ?></div><div><strong><?= $enrolledNow ?></strong><span class="label">Enrolled this school year</span></div></div>
    <div class="stat"><div class="stat-icon"><?= icon('inbox', 22) ?></div><div><strong><?= $pendingApps ?></strong><span class="label">Pending applications</span></div></div>
</div>

<div class="dash-grid">
    <div>
        <div class="card">
            <div class="card-head"><h3>Students by grade level</h3><span class="muted small">Enrolled · S.Y. <?= e($year['name'] ?? '—') ?></span></div>
            <div class="bars">
                <?php foreach ($byGrade as $row): ?>
                    <div class="bar-row">
                        <span><?= e($row['name']) ?></span>
                        <div class="bar-track"><div class="bar-fill" style="width: <?= round($row['total'] / $maxInGrade * 100) ?>%"></div></div>
                        <b><?= (int) $row['total'] ?></b>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3>Enrollment overview</h3></div>
            <div class="mini-stats">
                <div class="mini"><b><?= $enrolledNow ?></b><small>Enrolled</small></div>
                <div class="mini"><b><?= $sectionCount ?></b><small>Sections</small></div>
                <div class="mini"><b><?= $unsectioned ?></b><small>Without section</small></div>
                <div class="mini"><b><?= (int) (($byStatus['promoted'] ?? 0) + ($byStatus['retained'] ?? 0)) ?></b><small>Promoted / retained</small></div>
                <div class="mini"><b><?= (int) (($byStatus['dropped'] ?? 0) + ($byStatus['transferred'] ?? 0)) ?></b><small>Dropped / transferred</small></div>
            </div>
        </div>
    </div>
    <div>
        <div class="card">
            <div class="card-head"><h3>Quick actions</h3></div>
            <div class="quick">
                <a class="btn" href="<?= e(url('students_form.php')) ?>"><?= icon('plus') ?> New student</a>
                <a class="btn btn-outline" href="<?= e(url('enrollment_form.php')) ?>"><?= icon('enrollment') ?> Enroll</a>
                <a class="btn btn-outline" href="<?= e(url('enrollment_applications.php')) ?>"><?= icon('inbox') ?> Applications</a>
                <a class="btn btn-outline" href="<?= e(url('attendance_summary.php')) ?>"><?= icon('attendance') ?> Attendance summary</a>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3>Recent activity</h3></div>
            <div class="activity-scroll" tabindex="0" aria-label="Recent activity list">
                <ul class="activity">
                    <?php foreach ($recent as $r): ?>
                        <li><span class="dot"></span><div><strong><?= e($r['action']) ?></strong>
                            <small><?= e($r['details']) ?> · <?= e(time_ago($r['created_at'])) ?></small></div></li>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?><li class="muted">No activity yet.</li><?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
