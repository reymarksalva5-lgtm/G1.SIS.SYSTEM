<?php
/** principal_announcements.php - create and manage school announcements. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'principal']);

$errors = [];
if (is_post()) {
    verify_csrf();
    $action = post_str('action');

    if ($action === 'remove') {
        $announcementId = post_int('announcement_id');
        if ($announcementId < 1) {
            flash('error', 'Select a valid announcement to remove.');
        } else {
            $stmt = db()->prepare(
                'UPDATE principal_announcements
                 SET removed_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND removed_at IS NULL'
            );
            $stmt->execute([$announcementId]);
            if ($stmt->rowCount() === 1) {
                log_activity('Announcement removed', 'Announcement #' . $announcementId);
                flash('success', 'The announcement was removed from dashboards and retained in history.');
            } else {
                flash('error', 'That announcement was not found or has already been removed.');
            }
        }
        redirect('principal_announcements.php');
    }

    if ($action !== 'publish') {
        flash('error', 'Choose a valid announcement action.');
        redirect('principal_announcements.php');
    }

    $title = post_str('title');
    $message = post_str('message');

    if ($title === '' || mb_strlen($title) > 120) {
        $errors[] = 'Enter a title no longer than 120 characters.';
    }
    if ($message === '' || mb_strlen($message) > 10000) {
        $errors[] = 'Enter an announcement no longer than 10,000 characters.';
    }
    if (!$errors) {
        db()->prepare('INSERT INTO principal_announcements (title, message, created_by) VALUES (?, ?, ?)')
            ->execute([$title, $message, current_user()['id']]);
        log_activity('Announcement published', $title);
        flash('success', 'Announcement sent to administrators, registrars, faculty, and students.');
        redirect('principal_announcements.php');
    }
}

$announcements = db()->query(
    'SELECT a.id, a.title, a.message, a.created_at, a.removed_at, u.full_name AS author
     FROM principal_announcements a
     LEFT JOIN users u ON u.id = a.created_by
     ORDER BY a.created_at DESC'
)->fetchAll();

$page_title = 'Announcements';
$active = user_has_role('admin') ? 'admin_announcements' : 'principal_announcements';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head"><div><h2>Announcements</h2><p>Messages appear at the top of admin, registrar, faculty, and student portals for 40 hours after publication.</p></div></div>

<form method="post" class="card" novalidate>
    <?= csrf_field() ?>
    <div class="card-head"><h3>Send an announcement</h3></div>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div class="form-grid" style="grid-template-columns:1fr">
        <div class="field"><label for="title">Title</label><input id="title" name="title" maxlength="120" value="<?= value('title') ?>" required></div>
        <div class="field"><label for="message">Message</label><textarea id="message" name="message" rows="5" maxlength="10000" required><?= value('message') ?></textarea></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit" name="action" value="publish"><?= icon('inbox') ?> Publish announcement</button></div>
</form>

<section class="card">
    <div class="card-head"><h3>Announcement history</h3><span class="muted small"><?= count($announcements) ?> sent</span></div>
    <?php if ($announcements): ?>
        <div class="announcement-list">
            <?php foreach ($announcements as $announcement): ?>
                <article class="announcement-item">
                    <h4><?= e($announcement['title']) ?><?php if ($announcement['removed_at'] !== null): ?> <span class="badge badge-gray">Removed</span><?php endif; ?></h4>
                    <p><?= nl2br(e($announcement['message'])) ?></p>
                    <div class="announcement-meta"><?= e($announcement['author'] ?: 'School administration') ?> · <?= e(format_date($announcement['created_at'], 'M j, Y g:i A')) ?></div>
                    <?php if ($announcement['removed_at'] !== null): ?>
                        <div class="announcement-meta">Removed <?= e(format_date($announcement['removed_at'], 'M j, Y g:i A')) ?></div>
                    <?php else: ?>
                        <form method="post" class="actions" style="margin-top:10px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="announcement_id" value="<?= (int) $announcement['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit" data-confirm="Remove this announcement from dashboards? The record will remain in history.">Remove announcement</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="muted">No announcements have been published yet.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes_footer.php'; ?>
