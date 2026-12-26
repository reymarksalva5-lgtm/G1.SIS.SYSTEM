<?php
/**
 * includes_header.php  -  top of every logged-in page (sidebar + top bar).
 * Before including it, a page sets:
 *     $page_title = 'Students';     // shown in the top bar and browser tab
 *     $active     = 'students';     // which sidebar link is highlighted
 */
$user = current_user();
$role = $user['role'] ?? '';
$profilePicture = $user['profile_picture'] ?? '';
$profilePictureUrl = is_string($profilePicture)
    && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $profilePicture)
        ? url('uploads/profile-pictures/' . $profilePicture)
        : '';
$currentYear = get_current_school_year();

// Sidebar menu. 'roles' decides who sees each link.
$menu = [
    ['key' => 'dashboard',    'label' => 'Dashboard',    'icon' => 'dashboard',  'href' => 'dashboard.php',              'roles' => ['admin', 'registrar', 'teacher', 'principal']],
    ['key' => 'student_portal','label' => 'My Student Portal','icon' => 'dashboard','href' => 'students_portal.php',      'roles' => ['student']],
    ['key' => 'student_schedules','label' => 'Schedules','icon' => 'clock','href' => 'students_schedules.php','roles' => ['student']],
    ['key' => 'student_grades','label' => 'Grades','icon' => 'grades','href' => 'students_grades.php','roles' => ['student']],
    ['key' => 'student_attendance','label' => 'Attendance','icon' => 'attendance','href' => 'students_attendance.php','roles' => ['student']],
    ['key' => 'student_excuse_letter','label' => 'Excuse Letter','icon' => 'inbox','href' => 'students_excuse-letter.php','roles' => ['student']],
    ['group' => 'Principal', 'roles' => ['principal']],
    ['key' => 'principal_students', 'label' => 'Students', 'icon' => 'students', 'href' => 'principal_records.php?view=students', 'roles' => ['principal']],
    ['key' => 'principal_enrollments', 'label' => 'Enrollments', 'icon' => 'enrollment', 'href' => 'principal_records.php?view=enrollments', 'roles' => ['principal']],
    ['key' => 'principal_faculty', 'label' => 'Faculty information', 'icon' => 'teachers', 'href' => 'principal_records.php?view=faculty', 'roles' => ['principal']],
    ['key' => 'principal_student_information', 'label' => 'Student information', 'icon' => 'students', 'href' => 'principal_records.php?view=student-information', 'roles' => ['principal']],
    ['key' => 'principal_announcements', 'label' => 'Announcements', 'icon' => 'inbox', 'href' => 'principal_announcements.php', 'roles' => ['principal']],
    ['key' => 'principal_passwords', 'label' => 'Account passwords', 'icon' => 'shield', 'href' => 'principal_passwords.php', 'roles' => ['principal']],
    ['group' => 'Records', 'roles' => ['admin', 'registrar', 'teacher']],
    ['key' => 'students',     'label' => 'Students',     'icon' => 'students',   'href' => 'students_index.php',         'roles' => ['admin', 'registrar', 'teacher']],
    ['key' => 'archives',     'label' => 'Archives',     'icon' => 'archive',    'href' => 'students_index.php?status=archived', 'roles' => ['admin']],
    ['key' => 'enrollment',   'label' => 'Enrollment',   'icon' => 'enrollment', 'href' => 'enrollment_index.php',       'roles' => ['admin', 'registrar']],
    ['key' => 'applications', 'label' => 'Applications', 'icon' => 'inbox',      'href' => 'enrollment_applications.php','roles' => ['admin', 'registrar'], 'count' => true],
    ['key' => 'promotion',    'label' => 'Promotion',    'icon' => 'promote',    'href' => 'enrollment_promote.php',     'roles' => ['admin', 'registrar']],
    ['group' => 'School', 'roles' => ['admin', 'registrar', 'teacher']],
    ['key' => 'sections',     'label' => 'Sections',     'icon' => 'sections',   'href' => 'sections_index.php',         'roles' => ['admin', 'registrar', 'teacher']],
    ['key' => 'teachers',     'label' => 'Teachers',     'icon' => 'teachers',   'href' => 'teachers_index.php',         'roles' => ['admin', 'registrar']],
    ['group' => 'Academics', 'roles' => ['admin', 'registrar', 'teacher']],
    ['key' => 'grades',       'label' => 'Grades',       'icon' => 'grades',     'href' => 'grades_index.php',           'roles' => ['registrar', 'teacher']],
    ['key' => 'schedules',    'label' => 'Schedules',    'icon' => 'clock',      'href' => 'schedules_index.php',        'roles' => ['admin']],
    ['key' => 'faculty_schedules', 'label' => 'Schedules', 'icon' => 'clock', 'href' => 'schedules_faculty.php', 'roles' => ['teacher']],
    ['key' => 'summary',      'label' => 'Class Summary','icon' => 'sections',   'href' => 'grades_summary.php',         'roles' => ['registrar', 'teacher']],
    ['key' => 'attendance',   'label' => 'Attendance',   'icon' => 'attendance', 'href' => $role === 'registrar' ? 'attendance_summary.php' : 'attendance_index.php', 'roles' => ['registrar', 'teacher']],
    ['key' => 'faculty_excuse_letters', 'label' => 'Excuse Letters', 'icon' => 'inbox', 'href' => 'teachers_excuse-letters.php', 'roles' => ['teacher']],
    ['group' => 'Administration', 'roles' => ['admin']],
    ['key' => 'years',        'label' => 'School Years', 'icon' => 'clock',      'href' => 'settings_school_years.php',  'roles' => ['admin']],
    ['key' => 'subjects',     'label' => 'Subjects',     'icon' => 'settings',   'href' => 'settings_subjects.php',      'roles' => ['admin']],
    ['key' => 'users',        'label' => 'User Accounts','icon' => 'shield',     'href' => 'users_index.php',            'roles' => ['admin']],
    ['key' => 'faculty_requests','label' => 'Faculty requests','icon' => 'inbox','href' => 'teachers_requests.php',       'roles' => ['admin']],
    ['key' => 'password_requests', 'label' => 'Password requests', 'icon' => 'shield', 'href' => 'admin_password_requests.php', 'roles' => ['admin']],
    ['key' => 'admin_announcements', 'label' => 'Announcements', 'icon' => 'inbox', 'href' => 'principal_announcements.php', 'roles' => ['admin']],
];

$pendingApplications = 0;
if (in_array($role, ['admin', 'registrar'], true)) {
    $pendingApplications = (int) db()->query('SELECT COUNT(*) FROM enrollment_applications WHERE status = "pending"')->fetchColumn();
}
$pendingPasswordRequests = 0;
if ($role === 'admin') {
    $pendingPasswordRequests = (int) db()->query('SELECT COUNT(*) FROM password_change_requests WHERE status = "pending"')->fetchColumn();
}
$unreadExcuseLetters = 0;
if ($role === 'teacher') {
    $teacherId = current_teacher_id();
    if ($teacherId) {
        $hasReadAtColumn = (bool) db()->query(
            'SELECT EXISTS(SELECT 1 FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE()
                             AND TABLE_NAME = "excuse_letter_recipients"
                             AND COLUMN_NAME = "read_at")'
        )->fetchColumn();
        if ($hasReadAtColumn) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM excuse_letter_recipients WHERE teacher_id = ? AND read_at IS NULL');
            $stmt->execute([$teacherId]);
            $unreadExcuseLetters = (int) $stmt->fetchColumn();
        }
    }
}
$roleLabels = ['admin' => 'Administrator', 'registrar' => 'Registrar', 'teacher' => 'Teacher', 'student' => 'Student', 'principal' => 'Principal'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title ?? 'Page') ?> · <?= e(SYSTEM_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('css_style.css')) ?>?v=<?= filemtime(__DIR__ . '/css_style.css') ?>">
</head>
<body class="app<?= $role === 'student' ? ' student-app' : ($role === 'admin' ? ' admin-app' : ($role === 'teacher' ? ' faculty-app' : ($role === 'principal' ? ' principal-app' : ''))) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <a class="brand" href="<?= e(url($role === 'student' ? 'students_portal.php' : 'dashboard.php')) ?>">
            <span class="brand-logo"><img src="<?= e(url('images/800993864_1101780865751076_3825643816467572779_n.png')) ?>" alt=""></span>
            <span class="brand-text"><strong><?= e(SYSTEM_NAME) ?></strong><small><?= e(SCHOOL_NAME) ?></small></span>
        </a>
        <nav class="nav">
            <?php foreach ($menu as $item): ?>
                <?php if (isset($item['group'])): ?>
                    <?php if (!isset($item['roles']) || in_array($role, $item['roles'], true)): ?>
                        <div class="nav-group"><?= e($item['group']) ?></div>
                    <?php endif; ?>
                <?php elseif (in_array($role, $item['roles'], true)): ?>
                    <a class="nav-link<?= ($active ?? '') === $item['key'] ? ' active' : '' ?>" href="<?= e(url($item['href'])) ?>"<?= ($active ?? '') === $item['key'] ? ' aria-current="page"' : '' ?>>
                        <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
                        <?php if (!empty($item['count']) && $pendingApplications > 0): ?>
                            <span class="nav-count"><?= $pendingApplications ?></span>
                        <?php elseif ($item['key'] === 'password_requests' && $pendingPasswordRequests > 0): ?>
                            <span class="nav-count"><?= $pendingPasswordRequests ?></span>
                        <?php elseif ($item['key'] === 'faculty_excuse_letters' && $unreadExcuseLetters > 0): ?>
                            <span class="nav-count"><?= $unreadExcuseLetters ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-user">
            <a class="user-chip" href="<?= e(url('profile.php')) ?>" title="My account">
                <span class="avatar"><?php if ($profilePictureUrl !== ''): ?><img src="<?= e($profilePictureUrl) ?>" alt=""><?php else: ?><?= e(initials($user['full_name'] ?? '?')) ?><?php endif; ?></span>
                <span><strong><?= e($user['full_name'] ?? '') ?></strong><small><?= e($roleLabels[$role] ?? '') ?></small></span>
            </a>
            <a class="logout" href="<?= e(url('logout.php')) ?>" title="Log out"><?= icon('logout') ?><span class="sr-only">Log out</span></a>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main-col">
        <header class="topbar">
            <button class="icon-btn menu-toggle" id="menuToggle" type="button" aria-label="Open menu" aria-controls="sidebar"><?= icon('menu', 22) ?></button>
            <h1 class="topbar-title"><?= e($page_title ?? '') ?></h1>
            <?php if ($currentYear): ?>
                <span class="year-pill" title="Current school year">S.Y. <?= e($currentYear['name']) ?></span>
            <?php endif; ?>
        </header>
        <main class="content" id="main">
            <?php foreach (pull_flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
                    <?= e($f['message']) ?>
                    <button type="button" class="alert-close" aria-label="Dismiss">×</button>
                </div>
            <?php endforeach; ?>
