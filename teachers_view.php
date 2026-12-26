<?php
/** teachers_view.php - teacher profile with advisory and subject assignments per school year. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

$id = get_int('id');
$stmt = db()->prepare('SELECT t.*, u.username, u.last_login FROM teachers t LEFT JOIN users u ON u.id = t.user_id WHERE t.id = ?');
$stmt->execute([$id]);
$t = $stmt->fetch();
if (!$t) { flash('error', 'Teacher not found.'); redirect('teachers_index.php'); }

$stmt = db()->prepare('SELECT sy.name AS year_name, g.name AS grade_name, s.id AS section_id, s.name AS section_name FROM sections s
                       JOIN school_years sy ON sy.id = s.school_year_id JOIN grade_levels g ON g.id = s.grade_level_id
                       WHERE s.adviser_teacher_id = ? ORDER BY sy.start_date DESC');
$stmt->execute([$id]);
$advisory = $stmt->fetchAll();

$stmt = db()->prepare('SELECT sy.name AS year_name, g.name AS grade_name, s.id AS section_id, s.name AS section_name, sub.name AS subject_name
                       FROM section_subjects ss JOIN sections s ON s.id = ss.section_id JOIN school_years sy ON sy.id = s.school_year_id
                       JOIN grade_levels g ON g.id = s.grade_level_id JOIN subjects sub ON sub.id = ss.subject_id
                       WHERE ss.teacher_id = ? ORDER BY sy.start_date DESC, g.level_order, s.name, sub.name');
$stmt->execute([$id]);
$load = $stmt->fetchAll();

$page_title = 'Teacher profile';
$active = 'teachers';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><a class="btn btn-outline" href="<?= e(url('teachers_index.php')) ?>"><?= icon('back') ?> All teachers</a>
    <?php if (user_has_role('admin')): ?><a class="btn btn-outline" href="<?= e(url('teachers_form.php?id=' . $id)) ?>"><?= icon('edit') ?> Edit</a><?php endif; ?></div>
<div class="card">
    <div class="profile-head"><div class="profile-avatar"><?= e(initials($t['first_name'] . ' ' . $t['last_name'])) ?></div>
        <div><h2><?= e(person_name_natural($t)) ?></h2><p class="muted" style="margin:0"><?= e($t['employee_no']) ?> · <?= badge($t['status']) ?></p></div></div>
    <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
    <dl class="dl">
        <div><dt>Sex</dt><dd><?= e($t['sex']) ?></dd></div><div><dt>Email</dt><dd><?= e($t['email'] ?: '—') ?></dd></div><div><dt>Phone</dt><dd><?= e($t['phone'] ?: '—') ?></dd></div>
        <div><dt>Login username</dt><dd><?= e($t['username'] ?: 'No account') ?></dd></div><div><dt>Last login</dt><dd><?= e(format_date($t['last_login'] ?? null, 'M j, Y g:i A')) ?></dd></div>
    </dl>
</div>
<div class="grid-2">
    <div class="card flush"><div class="card-head"><h3>Advisory classes</h3></div><div class="table-wrap"><table class="table"><thead><tr><th>School year</th><th>Section</th></tr></thead><tbody>
        <?php foreach ($advisory as $a): ?><tr><td><?= e($a['year_name']) ?></td><td><a href="<?= e(url('sections_view.php?id=' . $a['section_id'])) ?>"><?= e($a['grade_name'] . ' – ' . $a['section_name']) ?></a></td></tr><?php endforeach; ?>
        <?php if (!$advisory): ?><tr><td colspan="2" class="muted center" style="padding:24px">Not an adviser.</td></tr><?php endif; ?></tbody></table></div></div>
    <div class="card flush"><div class="card-head"><h3>Subjects taught</h3></div><div class="table-wrap"><table class="table"><thead><tr><th>School year</th><th>Section</th><th>Subject</th></tr></thead><tbody>
        <?php foreach ($load as $l): ?><tr><td><?= e($l['year_name']) ?></td><td><a href="<?= e(url('sections_view.php?id=' . $l['section_id'])) ?>"><?= e($l['grade_name'] . ' – ' . $l['section_name']) ?></a></td><td><?= e($l['subject_name']) ?></td></tr><?php endforeach; ?>
        <?php if (!$load): ?><tr><td colspan="3" class="muted center" style="padding:24px">No subjects assigned.</td></tr><?php endif; ?></tbody></table></div></div>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
