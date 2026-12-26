<?php
/** teachers_excuse-letters.php - view excuse letters delivered to this teacher. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$teacherId = current_teacher_id();
$letterId = get_int('id');
$letter = null;
$letters = [];

if ($teacherId && $letterId > 0) {
    $stmt = db()->prepare(
        'SELECT l.id, l.section_label, l.letter_body, l.image_mime, l.submitted_at,
                s.first_name, s.middle_name, s.last_name, s.suffix
         FROM excuse_letters l
         JOIN excuse_letter_recipients r ON r.excuse_letter_id = l.id
         JOIN students s ON s.id = l.student_id
         WHERE l.id = ? AND r.teacher_id = ?
         LIMIT 1'
    );
    $stmt->execute([$letterId, $teacherId]);
    $letter = $stmt->fetch() ?: null;
    if ($letter) {
        db()->prepare(
            'UPDATE excuse_letter_recipients
             SET read_at = NOW()
             WHERE excuse_letter_id = ? AND teacher_id = ? AND read_at IS NULL'
        )->execute([$letterId, $teacherId]);
    } else {
        http_response_code(404);
    }
} elseif ($teacherId) {
    $stmt = db()->prepare(
        'SELECT l.id, l.section_label, l.submitted_at, r.read_at,
                s.first_name, s.middle_name, s.last_name, s.suffix
         FROM excuse_letters l
         JOIN excuse_letter_recipients r ON r.excuse_letter_id = l.id
         JOIN students s ON s.id = l.student_id
         WHERE r.teacher_id = ?
         ORDER BY l.submitted_at DESC, l.id DESC'
    );
    $stmt->execute([$teacherId]);
    $letters = $stmt->fetchAll();
}

$page_title = 'Excuse Letters';
$active = 'faculty_excuse_letters';
require __DIR__ . '/includes_header.php';
?>
<?php if ($letterId > 0): ?>
    <div class="page-head">
        <div><h2>Excuse letter</h2><p><?= e($letter ? person_name_natural($letter) . ' · ' . $letter['section_label'] : 'This letter is not available to your account.') ?></p></div>
        <a class="btn btn-outline" href="<?= e(url('teachers_excuse-letters.php')) ?>"><?= icon('back') ?> All excuse letters</a>
    </div>
    <?php if (!$letter): ?>
        <div class="card empty-state"><h3>Letter not found</h3><p>This excuse letter does not exist or was not sent to your account.</p></div>
    <?php else: ?>
        <section class="card">
            <div class="card-head"><div><h3><?= e(person_name_natural($letter)) ?></h3><p class="muted small"><?= e($letter['section_label']) ?> · Submitted <?= e(format_date($letter['submitted_at'], 'M j, Y g:i A')) ?></p></div></div>
            <div style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($letter['letter_body']) ?></div>
            <h4 style="margin-top:24px">Attached image</h4>
            <img src="<?= e(url('teachers_excuse-letter-image.php?id=' . (int) $letter['id'])) ?>" alt="Image attached to <?= e(person_name_natural($letter)) ?>'s excuse letter" style="display:block;max-width:100%;max-height:700px;object-fit:contain;border:1px solid #d5e0d9;border-radius:8px">
        </section>
    <?php endif; ?>
<?php else: ?>
    <div class="page-head"><div><h2>Excuse Letters</h2><p>Letters submitted by students in sections where you teach a subject.</p></div></div>
    <?php if (!$teacherId): ?>
        <div class="card empty-state"><h3>Teacher account not linked</h3><p>Your login is not linked to a teacher record. Please contact the school administrator.</p></div>
    <?php elseif (!$letters): ?>
        <div class="card empty-state"><h3>No excuse letters yet</h3><p>Letters sent to your assigned sections will appear here.</p></div>
    <?php else: ?>
        <div class="card flush"><div class="table-wrap"><table class="table">
            <thead><tr><th>Student</th><th>Section</th><th>Submitted</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($letters as $item): ?>
                <tr>
                    <td><a class="name" href="<?= e(url('teachers_excuse-letters.php?id=' . (int) $item['id'])) ?>"><?= e(person_name($item)) ?></a></td>
                    <td><?= e($item['section_label']) ?></td>
                    <td><?= e(format_date($item['submitted_at'], 'M j, Y g:i A')) ?></td>
                    <td><?= $item['read_at'] === null ? '<span class="badge badge-blue">New</span>' : '<span class="muted small">Read</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div></div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
