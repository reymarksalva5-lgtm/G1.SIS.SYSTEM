<?php
/** profile.php - account picture and password settings. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar', 'teacher', 'student', 'principal']);
$errors = [];
$pictureErrors = [];

if (is_post()) {
    verify_csrf();
    $action = post_str('action');
    if ($action === 'upload_profile_picture') {
        $upload = $_FILES['profile_picture'] ?? null;
        if (!is_array($upload) || !isset($upload['error']) || is_array($upload['error'])) {
            $pictureErrors[] = 'Choose a profile picture to upload.';
        } elseif ($upload['error'] !== UPLOAD_ERR_OK) {
            if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
                $pictureErrors[] = 'Choose a profile picture to upload.';
            } elseif ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
                $pictureErrors[] = 'The image is too large. Choose an image no larger than 5 MB.';
            } else {
                $pictureErrors[] = 'The image upload failed. Please try again.';
            }
        } elseif (!isset($upload['tmp_name'], $upload['size'])
            || !is_string($upload['tmp_name'])
            || !is_numeric($upload['size'])
            || !is_uploaded_file($upload['tmp_name'])) {
            $pictureErrors[] = 'The uploaded file could not be verified. Please try again.';
        } elseif ((int) $upload['size'] > 5 * 1024 * 1024) {
            $pictureErrors[] = 'The image is too large. Choose an image no larger than 5 MB.';
        } else {
            $imageInfo = getimagesize($upload['tmp_name']);
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $fileInfo->file($upload['tmp_name']);
            $allowedImages = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if ($imageInfo === false || !isset($allowedImages[$mime]) || $imageInfo['mime'] !== $mime) {
                $pictureErrors[] = 'Use a valid JPEG, PNG, or WebP image.';
            } elseif ($imageInfo[0] > 4096 || $imageInfo[1] > 4096) {
                $pictureErrors[] = 'The image dimensions must be 4096 by 4096 pixels or smaller.';
            } else {
                $uploadDirectory = __DIR__ . '/uploads/profile-pictures';
                if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                    $pictureErrors[] = 'Profile picture storage is unavailable. Please contact the administrator.';
                } else {
                    $filename = bin2hex(random_bytes(16)) . '.' . $allowedImages[$mime];
                    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
                    if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                        $pictureErrors[] = 'The profile picture could not be saved. Please try again.';
                    } else {
                        $oldPicture = current_user()['profile_picture'] ?? '';
                        db()->prepare('UPDATE users SET profile_picture = ? WHERE id = ?')
                            ->execute([$filename, current_user()['id']]);
                        $_SESSION['user']['profile_picture'] = $filename;

                        if (is_string($oldPicture) && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $oldPicture)) {
                            $oldPath = $uploadDirectory . DIRECTORY_SEPARATOR . $oldPicture;
                            if (is_file($oldPath) && !unlink($oldPath)) {
                                error_log('Unable to remove a replaced profile picture for user #' . current_user()['id']);
                            }
                        }

                        log_activity('Profile picture changed', current_user()['username']);
                        flash('success', 'Your profile picture was updated.');
                        redirect('profile.php');
                    }
                }
            }
        }
    } elseif ($action === 'change_password') {
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([current_user()['id']]);
        if (!password_verify($current, (string) $stmt->fetchColumn())) $errors[] = 'Your current password is incorrect.';
        if ($m = password_problem($new)) $errors[] = $m;
        if ($new !== $confirm) $errors[] = 'The new passwords do not match.';
        if (!$errors && $new === $current) $errors[] = 'Choose a password different from the current one.';
        if (!$errors) {
            if (current_user()['role'] === 'admin') {
                db()->prepare('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
                session_regenerate_id(true);
                log_activity('Password changed', current_user()['username']);
                flash('success', 'Your password was changed.');
            } else {
                $pendingRequest = db()->prepare(
                    'SELECT id FROM password_change_requests
                     WHERE user_id = ? AND status = "pending"
                     LIMIT 1'
                );
                $pendingRequest->execute([current_user()['id']]);
                if ($pendingRequest->fetchColumn()) {
                    $errors[] = 'You already have a password change request awaiting administrator review.';
                } else {
                    db()->prepare(
                        'INSERT INTO password_change_requests
                            (user_id, requested_by_username, requested_by_name, requested_password_hash)
                         VALUES (?, ?, ?, ?)'
                    )->execute([
                        current_user()['id'],
                        current_user()['username'],
                        current_user()['full_name'],
                        password_hash($new, PASSWORD_DEFAULT),
                    ]);
                    log_activity('Password change requested', current_user()['username']);
                    flash('success', 'Your request was sent to an administrator. Your current password remains active until approval.');
                }
            }
            if (!$errors) {
                redirect('profile.php');
            }
        }
    } else {
        $errors[] = 'Choose a valid account action.';
    }
}
$passwordRequest = null;
if (current_user()['role'] !== 'admin') {
    $requestStmt = db()->prepare(
        'SELECT status, requested_at, reviewed_at
         FROM password_change_requests
         WHERE user_id = ?
         ORDER BY requested_at DESC, id DESC
         LIMIT 1'
    );
    $requestStmt->execute([current_user()['id']]);
    $passwordRequest = $requestStmt->fetch() ?: null;
}
$profilePicture = current_user()['profile_picture'] ?? '';
$profilePictureUrl = is_string($profilePicture)
    && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $profilePicture)
        ? url('uploads/profile-pictures/' . $profilePicture)
        : '';
$page_title = 'My account';
$active = '';
require __DIR__ . '/includes_header.php';
?>
<div class="grid-2">
<?php if ($passwordRequest): ?>
    <div class="alert alert-<?= $passwordRequest['status'] === 'approved' ? 'success' : ($passwordRequest['status'] === 'rejected' ? 'error' : 'info') ?>" role="<?= $passwordRequest['status'] === 'rejected' ? 'alert' : 'status' ?>" style="grid-column:1/-1">
        <?php if ($passwordRequest['status'] === 'approved'): ?>
            Your request to change your account password was approved. Your new password is active.
        <?php elseif ($passwordRequest['status'] === 'rejected'): ?>
            Your password change request was rejected. Your current password is unchanged.
        <?php else: ?>
            Your password change request is awaiting administrator approval. Your current password remains active.
        <?php endif; ?>
        Requested <?= e(format_date($passwordRequest['requested_at'], 'M j, Y g:i A')) ?><?= $passwordRequest['reviewed_at'] ? ' · Reviewed ' . e(format_date($passwordRequest['reviewed_at'], 'M j, Y g:i A')) : '' ?>.
    </div>
<?php endif; ?>
<section class="card">
    <div class="profile-head">
        <div class="profile-avatar"><?php if ($profilePictureUrl !== ''): ?><img src="<?= e($profilePictureUrl) ?>" alt=""><?php else: ?><?= e(initials(current_user()['full_name'])) ?><?php endif; ?></div>
        <div><h2><?= e(current_user()['full_name']) ?></h2><p class="muted" style="margin:0"><?= e(current_user()['username']) ?> · <?= e(ucfirst(current_user()['role'])) ?></p></div>
    </div>
    <form method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_profile_picture">
        <div class="card-head"><h3>Profile picture</h3></div>
        <?php if ($pictureErrors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($pictureErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <div class="field"><label for="profile_picture">Choose an image</label><input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png,image/webp" required><span class="hint">JPEG, PNG, or WebP; up to 5 MB and 4096 × 4096 pixels.</span></div>
        <div class="form-actions"><button class="btn" type="submit"><?= icon('edit') ?> Update profile picture</button></div>
    </form>
</section>
<form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="change_password"><div class="card-head"><h3><?= current_user()['role'] === 'admin' ? 'Change password' : 'Request password change' ?></h3></div>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div class="form-grid" style="grid-template-columns:1fr">
        <div class="field"><label for="current_password">Current password</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" required></div>
        <div class="field"><label for="new_password">New password</label><input type="password" id="new_password" name="new_password" autocomplete="new-password" required><span class="hint">At least 8 characters with letters and numbers.</span></div>
        <div class="field"><label for="confirm_password">Confirm new password</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required></div></div>
    <?php if (current_user()['role'] !== 'admin'): ?><p class="hint">An administrator must approve your request before the new password takes effect.</p><?php endif; ?>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> <?= current_user()['role'] === 'admin' ? 'Update password' : 'Send password request' ?></button></div></form>
</div>
<?php require __DIR__ . '/includes_footer.php'; ?>
