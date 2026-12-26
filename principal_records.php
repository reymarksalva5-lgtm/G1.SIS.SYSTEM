<?php
/** principal_records.php - read-only school records for the principal. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['principal']);

$viewLabels = [
    'students' => 'Students',
    'enrollments' => 'Enrollments',
    'faculty' => 'Faculty information',
    'student-information' => 'Student information',
];
$view = get_str('view') ?: 'students';
if (!isset($viewLabels[$view])) {
    flash('error', 'That records page is not available.');
    redirect('principal_records.php?view=students');
}

$year = get_selected_school_year();
$yearId = (int) ($year['id'] ?? 0);
$q = get_str('q');
$gradeId = get_int('grade');
$gradeFilter = null;
if ($view === 'student-information' && $gradeId > 0) {
    $gradeStmt = db()->prepare('SELECT id, name FROM grade_levels WHERE id = ?');
    $gradeStmt->execute([$gradeId]);
    $gradeFilter = $gradeStmt->fetch() ?: null;
    if (!$gradeFilter) {
        flash('error', 'The selected grade level was not found.');
        redirect('principal_records.php?view=student-information');
    }
}
$rows = [];
$total = 0;
$offset = 0;
$pages = 1;
$page = 1;
$statusCounts = ['active' => 0, 'inactive' => 0, 'archived' => 0];
$gradeCounts = [];

if ($view === 'students') {
    $stmt = db()->query('SELECT status, COUNT(*) AS total FROM students GROUP BY status');
    foreach ($stmt->fetchAll() as $row) {
        $statusCounts[$row['status']] = (int) $row['total'];
    }

    $stmt = db()->prepare(
        'SELECT g.id, g.name, COUNT(DISTINCT CASE WHEN e.status = "enrolled" THEN e.student_id END) AS enrolled
         FROM grade_levels g
         LEFT JOIN enrollments e ON e.grade_level_id = g.id AND e.school_year_id = ?
         GROUP BY g.id, g.name, g.level_order ORDER BY g.level_order'
    );
    $stmt->execute([$yearId]);
    $gradeCounts = $stmt->fetchAll();
} elseif ($view === 'enrollments') {
    $from = ' FROM enrollments e
              JOIN students s ON s.id = e.student_id
              JOIN grade_levels g ON g.id = e.grade_level_id
              LEFT JOIN sections sec ON sec.id = e.section_id';
    $where = ' WHERE e.school_year_id = ?';
    $params = [$yearId];
    if ($q !== '') {
        $where .= ' AND (s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ? OR s.student_no LIKE ? OR s.lrn LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $stmt = db()->prepare('SELECT COUNT(*)' . $from . $where);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    [$offset, $pages, $page] = paginate($total);

    $stmt = db()->prepare(
        'SELECT e.*, s.student_no, s.first_name, s.middle_name, s.last_name, s.suffix,
                g.name AS grade_name, sec.name AS section_name'
        . $from . $where . ' ORDER BY g.level_order, sec.name, s.last_name, s.first_name LIMIT ' . PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} elseif ($view === 'faculty') {
    $where = ' WHERE 1 = 1';
    $params = [];
    if ($q !== '') {
        $where .= ' AND (t.first_name LIKE ? OR t.last_name LIKE ? OR t.employee_no LIKE ? OR t.email LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $stmt = db()->prepare('SELECT COUNT(*) FROM teachers t' . $where);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    [$offset, $pages, $page] = paginate($total);

    $stmt = db()->prepare(
        'SELECT t.*, u.username,
                (SELECT CONCAT(g.name, " – ", s.name) FROM sections s
                 JOIN grade_levels g ON g.id = s.grade_level_id
                 WHERE s.adviser_teacher_id = t.id AND s.school_year_id = ? LIMIT 1) AS advisory,
                (SELECT COUNT(*) FROM section_subjects ss JOIN sections s ON s.id = ss.section_id
                 WHERE ss.teacher_id = t.id AND s.school_year_id = ?) AS subject_load
         FROM teachers t LEFT JOIN users u ON u.id = t.user_id'
        . $where . ' ORDER BY t.last_name, t.first_name LIMIT ' . PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute(array_merge([$yearId, $yearId], $params));
    $rows = $stmt->fetchAll();

    $facultyId = get_int('teacher');
    $facultyProfile = null;
    $facultyAdvisory = [];
    $facultyLoad = [];
    if ($facultyId > 0) {
        $stmt = db()->prepare(
            'SELECT t.*, u.username, u.status AS account_status, u.last_login
             FROM teachers t LEFT JOIN users u ON u.id = t.user_id
             WHERE t.id = ?'
        );
        $stmt->execute([$facultyId]);
        $facultyProfile = $stmt->fetch();
        if (!$facultyProfile) {
            flash('error', 'Faculty member not found.');
            redirect('principal_records.php?view=faculty');
        }

        $stmt = db()->prepare(
            'SELECT sy.name AS year_name, g.name AS grade_name, s.name AS section_name
             FROM sections s
             JOIN school_years sy ON sy.id = s.school_year_id
             JOIN grade_levels g ON g.id = s.grade_level_id
             WHERE s.adviser_teacher_id = ?
             ORDER BY sy.start_date DESC, g.level_order, s.name'
        );
        $stmt->execute([$facultyId]);
        $facultyAdvisory = $stmt->fetchAll();

        $stmt = db()->prepare(
            'SELECT sy.name AS year_name, g.name AS grade_name, s.name AS section_name, sub.name AS subject_name
             FROM section_subjects ss
             JOIN sections s ON s.id = ss.section_id
             JOIN school_years sy ON sy.id = s.school_year_id
             JOIN grade_levels g ON g.id = s.grade_level_id
             JOIN subjects sub ON sub.id = ss.subject_id
             WHERE ss.teacher_id = ?
             ORDER BY sy.start_date DESC, g.level_order, s.name, sub.name'
        );
        $stmt->execute([$facultyId]);
        $facultyLoad = $stmt->fetchAll();
    }
} else {
    $studentId = get_int('student');
    $studentProfile = null;
    $studentHistory = [];
    $from = ' FROM students s
              JOIN guardians gd ON gd.id = s.guardian_id
              LEFT JOIN users u ON u.id = s.user_id
              LEFT JOIN enrollments e ON e.student_id = s.id AND e.school_year_id = ?
              LEFT JOIN grade_levels g ON g.id = e.grade_level_id
              LEFT JOIN sections sec ON sec.id = e.section_id';
    $where = ' WHERE 1 = 1';
    $params = [$yearId];
    if ($gradeFilter) {
        $where .= ' AND e.grade_level_id = ? AND e.status = "enrolled"';
        $params[] = $gradeId;
    }
    if ($q !== '') {
        $where .= ' AND (s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ? OR s.lrn LIKE ? OR s.student_no LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $stmt = db()->prepare('SELECT COUNT(*)' . $from . $where);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    [$offset, $pages, $page] = paginate($total);

    $stmt = db()->prepare(
        'SELECT s.*, gd.full_name AS guardian_name, gd.phone AS guardian_phone, u.username,
                g.name AS grade_name, sec.name AS section_name'
        . $from . $where . ' ORDER BY s.last_name, s.first_name LIMIT ' . PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if ($studentId > 0) {
        $stmt = db()->prepare(
            'SELECT s.*, gd.full_name AS guardian_name, gd.relationship AS guardian_relationship,
                    gd.phone AS guardian_phone, gd.email AS guardian_email, gd.occupation AS guardian_occupation,
                    u.username, u.status AS account_status, u.last_login
             FROM students s
             JOIN guardians gd ON gd.id = s.guardian_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.id = ?'
        );
        $stmt->execute([$studentId]);
        $studentProfile = $stmt->fetch();
        if (!$studentProfile) {
            flash('error', 'Student not found.');
            redirect('principal_records.php?view=student-information');
        }

        $stmt = db()->prepare(
            'SELECT e.*, sy.name AS year_name, g.name AS grade_name, sec.name AS section_name,
                    (SELECT ROUND(AVG(q.fg), 2) FROM (
                        SELECT enrollment_id, subject_id, AVG(grade) AS fg
                        FROM grades GROUP BY enrollment_id, subject_id
                    ) q WHERE q.enrollment_id = e.id) AS general_average
             FROM enrollments e
             JOIN school_years sy ON sy.id = e.school_year_id
             JOIN grade_levels g ON g.id = e.grade_level_id
             LEFT JOIN sections sec ON sec.id = e.section_id
             WHERE e.student_id = ?
             ORDER BY sy.start_date DESC'
        );
        $stmt->execute([$studentId]);
        $studentHistory = $stmt->fetchAll();
    }
}

$page_title = $viewLabels[$view];
$active = 'principal_' . str_replace('-', '_', $view);
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2><?= $view === 'faculty' && $facultyProfile ? e(person_name_natural($facultyProfile)) : ($view === 'student-information' && $studentProfile ? e(person_name_natural($studentProfile)) : e($viewLabels[$view])) ?></h2>
        <p><?php if ($view === 'students'): ?>
                School-wide student status and enrollment overview for S.Y. <?= e($year['name'] ?? '—') ?>
            <?php elseif ($view === 'faculty' && $facultyProfile): ?>
                <?= e($facultyProfile['employee_no']) ?> · <?= strtolower($facultyProfile['status']) ?> faculty profile
            <?php elseif ($view === 'student-information' && $studentProfile): ?>
                <?= e($studentProfile['student_no']) ?> · <?= strtolower($studentProfile['status']) ?> student profile
            <?php elseif ($gradeFilter): ?>
                <?= $total ?> enrolled student<?= $total === 1 ? '' : 's' ?> in <?= e($gradeFilter['name']) ?> for S.Y. <?= e($year['name'] ?? '—') ?>
            <?php else: ?>
                <?= $total ?> record<?= $total === 1 ? '' : 's' ?> for S.Y. <?= e($year['name'] ?? '—') ?>
            <?php endif; ?></p></div>
    <?php if ($view === 'faculty' && $facultyProfile): ?>
        <a class="btn btn-outline" href="<?= e(url('principal_records.php?view=faculty')) ?>"><?= icon('back') ?> All faculty</a>
    <?php elseif ($view === 'student-information' && $studentProfile): ?>
        <a class="btn btn-outline" href="<?= e(url('principal_records.php?' . http_build_query(array_filter([
            'view' => 'student-information',
            'grade' => $gradeFilter ? $gradeId : null,
            'year' => $yearId,
        ], static function ($value) { return $value !== null; })))) ?>"><?= icon('back') ?> All students</a>
    <?php endif; ?>
</div>

<?php if ($view === 'faculty' && $facultyProfile): ?>
    <div class="card">
        <div class="profile-head">
            <div class="profile-avatar"><?= e(initials(person_name_natural($facultyProfile))) ?></div>
            <div><h3><?= e(person_name_natural($facultyProfile)) ?></h3>
                <p class="muted" style="margin:0"><?= e($facultyProfile['employee_no']) ?> · <?= badge($facultyProfile['status']) ?></p></div>
        </div>
        <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
        <div class="card-head"><h3>Faculty information</h3></div>
        <dl class="dl">
            <div><dt>First name</dt><dd><?= e($facultyProfile['first_name']) ?></dd></div>
            <div><dt>Middle name</dt><dd><?= e($facultyProfile['middle_name'] ?: '—') ?></dd></div>
            <div><dt>Last name</dt><dd><?= e($facultyProfile['last_name']) ?></dd></div>
            <div><dt>Sex</dt><dd><?= e($facultyProfile['sex']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($facultyProfile['email'] ?: '—') ?></dd></div>
            <div><dt>Phone</dt><dd><?= e($facultyProfile['phone'] ?: '—') ?></dd></div>
            <div><dt>Employee number</dt><dd><?= e($facultyProfile['employee_no']) ?></dd></div>
            <div><dt>Faculty status</dt><dd><?= e(ucfirst($facultyProfile['status'])) ?></dd></div>
            <div><dt>Login username</dt><dd><?= e($facultyProfile['username'] ?: 'No linked account') ?></dd></div>
            <?php if ($facultyProfile['username']): ?>
                <div><dt>Account status</dt><dd><?= e(ucfirst($facultyProfile['account_status'])) ?></dd></div>
                <div><dt>Last login</dt><dd><?= e(format_date($facultyProfile['last_login'], 'M j, Y g:i A')) ?></dd></div>
            <?php endif; ?>
            <div><dt>Record created</dt><dd><?= e(format_date($facultyProfile['created_at'], 'M j, Y g:i A')) ?></dd></div>
        </dl>
        <div class="alert alert-info" style="margin-top:20px" role="status">
            Passwords are securely hashed and cannot be viewed.
            <?php if ($facultyProfile['user_id']): ?>
                <a href="<?= e(url('principal_passwords.php?' . http_build_query(['type' => 'faculty', 'user_id' => (int) $facultyProfile['user_id']]))) ?>">Reset this account's password</a>.
            <?php endif; ?>
        </div>
    </div>
    <div class="grid-2">
        <div class="card flush"><div class="card-head"><h3>Advisory classes</h3></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>School year</th><th>Grade &amp; section</th></tr></thead>
                <tbody>
                    <?php foreach ($facultyAdvisory as $row): ?>
                        <tr><td><?= e($row['year_name']) ?></td><td><?= e($row['grade_name'] . ' – ' . $row['section_name']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$facultyAdvisory): ?><tr><td colspan="2" class="center muted" style="padding:24px">No advisory classes assigned.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
        <div class="card flush"><div class="card-head"><h3>Subjects taught</h3></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>School year</th><th>Grade &amp; section</th><th>Subject</th></tr></thead>
                <tbody>
                    <?php foreach ($facultyLoad as $row): ?>
                        <tr><td><?= e($row['year_name']) ?></td><td><?= e($row['grade_name'] . ' – ' . $row['section_name']) ?></td><td><?= e($row['subject_name']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$facultyLoad): ?><tr><td colspan="3" class="center muted" style="padding:24px">No subjects assigned.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
<?php elseif ($view === 'student-information' && $studentProfile): ?>
    <div class="card">
        <div class="profile-head">
            <div class="profile-avatar"><?= e(initials(person_name_natural($studentProfile))) ?></div>
            <div><h3><?= e(person_name_natural($studentProfile)) ?></h3>
                <p class="muted" style="margin:0"><?= e($studentProfile['student_no']) ?> · <?= badge($studentProfile['status']) ?></p></div>
        </div>
        <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
        <div class="card-head"><h3>Student information</h3></div>
        <dl class="dl">
            <div><dt>Student number</dt><dd><?= e($studentProfile['student_no']) ?></dd></div>
            <div><dt>LRN</dt><dd><?= e($studentProfile['lrn'] ?: '—') ?></dd></div>
            <div><dt>First name</dt><dd><?= e($studentProfile['first_name']) ?></dd></div>
            <div><dt>Middle name</dt><dd><?= e($studentProfile['middle_name'] ?: '—') ?></dd></div>
            <div><dt>Last name</dt><dd><?= e($studentProfile['last_name']) ?></dd></div>
            <div><dt>Suffix</dt><dd><?= e($studentProfile['suffix'] ?: '—') ?></dd></div>
            <div><dt>Sex</dt><dd><?= e($studentProfile['sex']) ?></dd></div>
            <div><dt>Birth date</dt><dd><?= e(format_date($studentProfile['birth_date'])) ?> (<?= age_from($studentProfile['birth_date']) ?> yrs)</dd></div>
            <div><dt>Place of birth</dt><dd><?= e($studentProfile['birth_place'] ?: '—') ?></dd></div>
            <div><dt>Address</dt><dd><?= e($studentProfile['address']) ?></dd></div>
            <div><dt>Student status</dt><dd><?= e(ucfirst($studentProfile['status'])) ?></dd></div>
            <div><dt>Login username</dt><dd><?= e($studentProfile['username'] ?: 'No linked account') ?></dd></div>
            <?php if ($studentProfile['username']): ?>
                <div><dt>Account status</dt><dd><?= e(ucfirst($studentProfile['account_status'])) ?></dd></div>
                <div><dt>Last login</dt><dd><?= e(format_date($studentProfile['last_login'], 'M j, Y g:i A')) ?></dd></div>
            <?php endif; ?>
            <div><dt>Record created</dt><dd><?= e(format_date($studentProfile['created_at'], 'M j, Y g:i A')) ?></dd></div>
        </dl>
        <div class="alert alert-info" style="margin-top:20px" role="status">
            Passwords are securely hashed and cannot be viewed.
            <?php if ($studentProfile['user_id']): ?>
                <a href="<?= e(url('principal_passwords.php?' . http_build_query(['type' => 'student', 'user_id' => (int) $studentProfile['user_id']]))) ?>">Reset this account's password</a>.
            <?php endif; ?>
        </div>
    </div>
    <div class="grid-2">
        <div class="card"><div class="card-head"><h3>Parent / guardian</h3></div>
            <dl class="dl">
                <div><dt>Name</dt><dd><?= e($studentProfile['guardian_name']) ?></dd></div>
                <div><dt>Relationship</dt><dd><?= e($studentProfile['guardian_relationship']) ?></dd></div>
                <div><dt>Phone</dt><dd><?= e($studentProfile['guardian_phone']) ?></dd></div>
                <div><dt>Email</dt><dd><?= e($studentProfile['guardian_email'] ?: '—') ?></dd></div>
                <div><dt>Occupation</dt><dd><?= e($studentProfile['guardian_occupation'] ?: '—') ?></dd></div>
            </dl>
        </div>
        <div class="card flush"><div class="card-head"><h3>Enrollment &amp; academic history</h3></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>School year</th><th>Grade</th><th>Section</th><th>Status</th><th class="center">Average</th></tr></thead>
                <tbody>
                    <?php foreach ($studentHistory as $row): ?>
                        <tr><td><?= e($row['year_name']) ?></td><td><?= e($row['grade_name']) ?></td><td><?= e($row['section_name'] ?: '—') ?></td>
                            <td><?= badge($row['status']) ?></td>
                            <td class="center"><?= $row['general_average'] !== null ? e(number_format((float) $row['general_average'], 2)) : '—' ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$studentHistory): ?><tr><td colspan="5" class="muted center" style="padding:24px">No enrollment history.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
<?php elseif ($view === 'students'): ?>
    <div class="stat-grid">
        <div class="stat"><div class="stat-icon"><?= icon('students', 22) ?></div><div><strong><?= $statusCounts['active'] ?></strong><span class="label">Active students</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('archive', 22) ?></div><div><strong><?= $statusCounts['archived'] ?></strong><span class="label">Archived records</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('shield', 22) ?></div><div><strong><?= $statusCounts['inactive'] ?></strong><span class="label">Inactive records</span></div></div>
        <div class="stat"><div class="stat-icon"><?= icon('enrollment', 22) ?></div><div><strong><?= array_sum(array_map('intval', array_column($gradeCounts, 'enrolled'))) ?></strong><span class="label">Currently enrolled</span></div></div>
    </div>
    <div class="card flush">
        <div class="card-head"><div><h3>Currently enrolled by grade</h3><span class="muted small">Select a grade level to view its enrolled students.</span></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Grade level</th><th class="text-right">Enrolled students</th></tr></thead>
            <tbody>
                <?php foreach ($gradeCounts as $row): ?>
                    <tr><td class="name"><a href="<?= e(url('principal_records.php?' . http_build_query([
                        'view' => 'student-information',
                        'grade' => (int) $row['id'],
                        'year' => $yearId,
                    ]))) ?>"><?= e($row['name']) ?></a></td><td class="text-right"><?= (int) $row['enrolled'] ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
<?php else: ?>
    <div class="card flush">
        <form class="filters" method="get">
            <input type="hidden" name="view" value="<?= e($view) ?>">
            <?php if ($gradeFilter): ?><input type="hidden" name="grade" value="<?= (int) $gradeFilter['id'] ?>"><?php endif; ?>
            <div class="field grow"><label for="q">Search</label>
                <div class="has-icon"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="<?= $view === 'faculty' ? 'Name, employee number or email' : 'Student name, LRN or student number' ?>"></div>
            </div>
            <div class="field"><label for="year">School year</label>
                <select id="year" name="year" data-autosubmit>
                    <?php foreach (get_school_years() as $schoolYear): ?>
                        <option value="<?= (int) $schoolYear['id'] ?>"<?= selected($yearId, $schoolYear['id']) ?>><?= e($schoolYear['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="flex:0 0 auto"><button class="btn" type="submit">Search</button></div>
        </form>
        <div class="table-wrap"><table class="table">
            <?php if ($view === 'enrollments'): ?>
                <thead><tr><th>Student</th><th>Grade</th><th>Section</th><th>Status</th><th>Enrolled on</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td class="name"><?= e(person_name($row)) ?><span class="sub"><?= e($row['student_no']) ?></span></td>
                            <td><?= e($row['grade_name']) ?></td><td><?= e($row['section_name'] ?: 'Unassigned') ?></td>
                            <td><?= badge($row['status']) ?></td><td><?= e(format_date($row['enrolled_on'])) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            <?php elseif ($view === 'faculty'): ?>
                <thead><tr><th>Faculty member</th><th>Employee no.</th><th>Advisory class</th><th class="center">Subjects</th><th>Contact</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td class="name"><a href="<?= e(url('principal_records.php?' . http_build_query(['view' => 'faculty', 'teacher' => (int) $row['id'], 'year' => $yearId]))) ?>"><?= e(person_name($row)) ?></a><span class="sub"><?= e($row['username'] ?: 'No login account') ?></span></td>
                            <td><?= e($row['employee_no']) ?></td><td><?= e($row['advisory'] ?: '—') ?></td>
                            <td class="center"><?= (int) $row['subject_load'] ?></td>
                            <td><?= e($row['email'] ?: '—') ?><span class="sub"><?= e($row['phone'] ?: '') ?></span></td>
                            <td><?= badge($row['status']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            <?php else: ?>
                <thead><tr><th>Student</th><th>LRN</th><th>Sex / birth date</th><th>Grade &amp; section</th><th>Guardian</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td class="name"><a href="<?= e(url('principal_records.php?' . http_build_query(['view' => 'student-information', 'student' => (int) $row['id'], 'year' => $yearId]))) ?>"><?= e(person_name($row)) ?></a>
                            <span class="sub"><?= e($row['student_no']) ?> · <?= e($row['username'] ?: 'No login account') ?></span></td>
                            <td><?= e($row['lrn'] ?: '—') ?></td><td><?= e($row['sex']) ?><span class="sub"><?= e(format_date($row['birth_date'])) ?></span></td>
                            <td><?= e($row['grade_name'] ?: 'Not enrolled') ?><span class="sub"><?= e($row['section_name'] ?: '') ?></span></td>
                            <td><?= e($row['guardian_name']) ?><span class="sub"><?= e($row['guardian_phone']) ?></span></td>
                            <td><?= badge($row['status']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            <?php endif; ?>
            <?php if (!$rows): ?><tbody><tr><td colspan="6" class="center muted" style="padding:36px">No records match your search.</td></tr></tbody><?php endif; ?>
        </table></div>
        <?php render_pagination($page, $pages); ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
