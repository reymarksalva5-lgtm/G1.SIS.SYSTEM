<?php
/** students_excuse-letter.php - submit a private excuse letter to section subject teachers. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['student']);

$stmt = db()->prepare('SELECT id, first_name, middle_name, last_name, suffix FROM students WHERE user_id = ? LIMIT 1');
$stmt->execute([current_user()['id']]);
$student = $stmt->fetch();

$page_title = 'Excuse Letter';
$active = 'student_excuse_letter';
if (!$student) {
    http_response_code(403);
    require __DIR__ . '/includes_header.php';
    ?>
    <div class="alert alert-error" role="alert">This account is not linked to a student record. Please contact the school administrator for help.</div>
    <?php
    require __DIR__ . '/includes_footer.php';
    exit;
}

$stmt = db()->prepare(
    'SELECT e.id, e.section_id, gl.name AS grade_name, sec.name AS section_name
     FROM enrollments e
     JOIN school_years sy ON sy.id = e.school_year_id
     JOIN grade_levels gl ON gl.id = e.grade_level_id
     JOIN sections sec ON sec.id = e.section_id
     WHERE e.student_id = ? AND sy.is_current = 1 AND e.status = "enrolled"
     LIMIT 1'
);
$stmt->execute([$student['id']]);
$enrollment = $stmt->fetch() ?: null;
$sectionLabel = $enrollment
    ? $enrollment['grade_name'] . ' - ' . $enrollment['section_name']
    : '';

$teachers = [];
if ($enrollment) {
    $stmt = db()->prepare(
        'SELECT DISTINCT t.id, t.first_name, t.middle_name, t.last_name
         FROM section_subjects ss
         JOIN teachers t ON t.id = ss.teacher_id
         WHERE ss.section_id = ? AND ss.teacher_id IS NOT NULL
         ORDER BY t.last_name, t.first_name'
    );
    $stmt->execute([$enrollment['section_id']]);
    $teachers = $stmt->fetchAll();
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $letterBody = post_str('letter_body');
    if (!$enrollment) {
        $errors[] = 'You must be enrolled in a section for the current school year before submitting an excuse letter.';
    } elseif (!$teachers) {
        $errors[] = 'No subject teachers are assigned to your section yet. Please contact the school office.';
    }
    if ($letterBody === '') {
        $errors[] = 'Write your excuse letter before submitting.';
    } elseif (mb_strlen($letterBody, 'UTF-8') > 10000) {
        $errors[] = 'Your excuse letter must be 10,000 characters or fewer.';
    }

    $upload = $_FILES['attachment'] ?? null;
    if (!is_array($upload) || !isset($upload['error']) || is_array($upload['error'])) {
        $errors[] = 'Choose an image to attach to your excuse letter.';
    } elseif ($upload['error'] !== UPLOAD_ERR_OK) {
        if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Choose an image to attach to your excuse letter.';
        } elseif ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = 'The image is too large. Choose an image no larger than 5 MB.';
        } else {
            $errors[] = 'The image upload failed. Please try again.';
        }
    } elseif (!isset($upload['tmp_name'], $upload['size'])
        || !is_string($upload['tmp_name'])
        || !is_numeric($upload['size'])
        || !is_uploaded_file($upload['tmp_name'])) {
        $errors[] = 'The uploaded file could not be verified. Please try again.';
    } elseif ((int) $upload['size'] > 5 * 1024 * 1024) {
        $errors[] = 'The image is too large. Choose an image no larger than 5 MB.';
    } else {
        $imageInfo = getimagesize($upload['tmp_name']);
        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $fileInfo->file($upload['tmp_name']);
        $allowedImages = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($imageInfo === false || !isset($allowedImages[$mime]) || $imageInfo['mime'] !== $mime) {
            $errors[] = 'Use a valid JPEG, PNG, or WebP image.';
        } elseif ($imageInfo[0] > 4096 || $imageInfo[1] > 4096) {
            $errors[] = 'The image dimensions must be 4096 by 4096 pixels or smaller.';
        } else {
            $imageMime = $mime;
            $imageFilename = bin2hex(random_bytes(16)) . '.' . $allowedImages[$mime];
        }
    }

    if (!$errors) {
        $uploadDirectory = __DIR__ . '/uploads/excuse-letters';
        if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
            $errors[] = 'Private image storage is unavailable. Please contact the school administrator.';
        } else {
            $storedFilePath = $uploadDirectory . DIRECTORY_SEPARATOR . $imageFilename;
            if (!move_uploaded_file($upload['tmp_name'], $storedFilePath)) {
                $errors[] = 'The image could not be saved. Please try again.';
            } else {
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        'INSERT INTO excuse_letters (student_id, section_label, letter_body, image_filename, image_mime)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$student['id'], $sectionLabel, $letterBody, $imageFilename, $imageMime]);
                    $letterId = (int) $pdo->lastInsertId();

                    $recipientStmt = $pdo->prepare(
                        'INSERT INTO excuse_letter_recipients (excuse_letter_id, teacher_id) VALUES (?, ?)'
                    );
                    foreach ($teachers as $teacher) {
                        $recipientStmt->execute([$letterId, $teacher['id']]);
                    }
                    $pdo->commit();
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if (is_file($storedFilePath) && !unlink($storedFilePath)) {
                        error_log('Unable to remove an unlinked excuse letter image.');
                    }
                    throw $exception;
                }

                log_activity('Excuse letter submitted', person_name($student) . ' · ' . $sectionLabel);
                flash('success', 'Your excuse letter and image were sent to all subject teachers for ' . $sectionLabel . '.');
                redirect('students_excuse-letter.php');
            }
        }
    }
}

require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Write an excuse letter</h2><p>Your letter and attached image will be sent to every subject teacher assigned to your current section.</p></div>
    <a class="btn btn-outline" href="<?= e(url('students_portal.php')) ?>"><?= icon('back') ?> Student portal</a>
</div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$enrollment): ?>
    <div class="card empty-state"><h3>No current section</h3><p>An excuse letter can be submitted after you are enrolled in a section for the current school year.</p></div>
<?php elseif (!$teachers): ?>
    <div class="card empty-state"><h3>No subject teachers assigned</h3><p>Your section does not have any subject teachers assigned yet. Please contact the school office.</p></div>
<?php else: ?>
    <form class="card" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="card-head"><h3><?= e($sectionLabel) ?></h3></div>
        <div class="field">
            <label for="letter_body">Excuse letter</label>
            <textarea id="letter_body" name="letter_body" rows="10" maxlength="10000" required><?= e(is_post() ? post_str('letter_body') : '') ?></textarea>
            <span class="hint">Write the reason for your absence and any details your teachers need. Maximum 10,000 characters.</span>
        </div>
        <div class="field" style="margin-top:18px">
            <label for="attachment">Image attachment</label>
            <input type="file" id="attachment" name="attachment" accept="image/jpeg,image/png,image/webp" required>
            <span class="hint">JPEG, PNG, or WebP; up to 5 MB and 4096 × 4096 pixels.</span>
        </div>
        <div style="margin-top:16px">
            <img id="imagePreview" alt="Preview of the selected excuse letter attachment" hidden style="display:none;max-width:100%;max-height:420px;object-fit:contain;border:1px solid #d5e0d9;border-radius:8px">
        </div>
        <p class="hint">Recipients: <?php foreach ($teachers as $index => $teacher): ?><?= $index ? ', ' : '' ?><?= e(person_name_natural($teacher)) ?><?php endforeach; ?></p>
        <div class="form-actions"><button class="btn" type="submit"><?= icon('check') ?> Submit excuse letter</button></div>
    </form>
<?php endif; ?>
<script>
(() => {
    const input = document.getElementById('attachment');
    const preview = document.getElementById('imagePreview');
    if (!input || !preview) return;
    let previewUrl = '';
    input.addEventListener('change', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = '';
        const file = input.files && input.files[0];
        if (!file || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            preview.removeAttribute('src');
            preview.hidden = true;
            preview.style.display = 'none';
            return;
        }
        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.hidden = false;
        preview.style.display = 'block';
    });
})();
</script>
<?php require __DIR__ . '/includes_footer.php'; ?>
