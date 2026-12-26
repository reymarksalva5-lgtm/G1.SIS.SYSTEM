<?php
/** students_status.php - archive or restore a student (POST only). Records are never hard-deleted. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin', 'registrar']);

if (!is_post()) {
    redirect('students_index.php');
}
verify_csrf();

$studentId = post_int('student_id');
$action = post_str('action');

$stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student || !in_array($action, ['archive', 'restore'], true)) {
    flash('error', 'Student not found.');
    redirect('students_index.php');
}

if ($action === 'archive') {
    // Do not archive someone who is still enrolled this school year
    $year = get_current_school_year();
    if ($year) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND school_year_id = ? AND status = "enrolled"');
        $stmt->execute([$studentId, $year['id']]);
        if ($stmt->fetchColumn() > 0) {
            flash('error', 'This student is currently enrolled. Change the enrollment status to Dropped or Transferred first, then archive.');
            redirect('students_view.php?id=' . $studentId);
        }
    }
    db()->prepare('UPDATE students SET status = "archived" WHERE id = ?')->execute([$studentId]);
    log_activity('Student archived', person_name($student));
    flash('success', person_name($student) . ' was archived.');
    redirect('students_index.php?status=archived');
} else {
    db()->prepare('UPDATE students SET status = "active" WHERE id = ?')->execute([$studentId]);
    log_activity('Student restored', person_name($student));
    flash('success', person_name($student) . ' was restored.');
}
redirect('students_index.php');
