<?php
/** teachers_excuse-letter-image.php - stream an attachment only to its recipient teacher. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$teacherId = current_teacher_id();
$letterId = get_int('id');
if (!$teacherId || $letterId < 1) {
    http_response_code(404);
    exit('Image not found.');
}

$stmt = db()->prepare(
    'SELECT l.image_filename, l.image_mime
     FROM excuse_letters l
     JOIN excuse_letter_recipients r ON r.excuse_letter_id = l.id
     WHERE l.id = ? AND r.teacher_id = ?
     LIMIT 1'
);
$stmt->execute([$letterId, $teacherId]);
$image = $stmt->fetch();
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
if (!$image
    || !in_array($image['image_mime'], $allowedMimes, true)
    || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $image['image_filename'])) {
    http_response_code(404);
    exit('Image not found.');
}

$imagePath = __DIR__ . '/uploads/excuse-letters/' . $image['image_filename'];
if (!is_file($imagePath) || !is_readable($imagePath)) {
    http_response_code(404);
    exit('Image not found.');
}

header('Content-Type: ' . $image['image_mime']);
header('Content-Length: ' . (string) filesize($imagePath));
header('Content-Disposition: inline; filename="excuse-letter-image"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($imagePath);
