<?php
/** students_schedule-pdf.php - download the signed-in student's current weekly schedule. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['student']);

$stmt = db()->prepare(
    'SELECT id, student_no, first_name, middle_name, last_name, suffix
     FROM students
     WHERE user_id = ?
     LIMIT 1'
);
$stmt->execute([current_user()['id']]);
$student = $stmt->fetch();
if (!$student) {
    http_response_code(403);
    exit('This account is not linked to a student record.');
}

$stmt = db()->prepare(
    'SELECT e.section_id, sy.name AS school_year_name, gl.name AS grade_name, sec.name AS section_name,
            COALESCE(NULLIF(CONCAT_WS(" ", NULLIF(t.first_name, ""), NULLIF(t.middle_name, ""), NULLIF(t.last_name, "")), ""),
                     "Not assigned") AS adviser_name
     FROM enrollments e
     JOIN school_years sy ON sy.id = e.school_year_id
     JOIN grade_levels gl ON gl.id = e.grade_level_id
     LEFT JOIN sections sec ON sec.id = e.section_id
     LEFT JOIN teachers t ON t.id = sec.adviser_teacher_id
     WHERE e.student_id = ? AND sy.is_current = 1
     ORDER BY sy.start_date DESC, e.id DESC
     LIMIT 1'
);
$stmt->execute([$student['id']]);
$enrollment = $stmt->fetch();
if (!$enrollment || !$enrollment['section_id']) {
    http_response_code(404);
    exit('A current section schedule is not available.');
}

$stmt = db()->prepare(
    'SELECT s.day_of_week, s.start_time, s.end_time, s.room, sub.name AS subject_name,
            COALESCE(NULLIF(CONCAT(t.first_name, " ", t.last_name), " "), "Not assigned") AS teacher_name
     FROM schedules s
     JOIN section_subjects ss ON ss.id = s.section_subject_id
     JOIN subjects sub ON sub.id = ss.subject_id
     LEFT JOIN teachers t ON t.id = ss.teacher_id
     WHERE ss.section_id = ?
     ORDER BY FIELD(s.day_of_week, "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"),
              s.start_time, sub.name'
);
$stmt->execute([$enrollment['section_id']]);
$scheduleRows = [];
foreach ($stmt->fetchAll() as $entry) {
    $scheduleRows[] = [
        $entry['day_of_week'],
        date('g:i A', strtotime($entry['start_time'])) . ' - ' . date('g:i A', strtotime($entry['end_time'])),
        $entry['subject_name'],
        $entry['teacher_name'],
        $entry['room'] ?: '-',
    ];
}
if (!$scheduleRows) {
    http_response_code(404);
    exit('A weekly schedule is not available for your section.');
}

function student_schedule_pdf_escape(string $text): string
{
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    } else {
        $text = preg_replace('/[^\x20-\x7E]/', '?', $text);
    }
    return str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", ' ', ' '], $text);
}

function student_schedule_pdf_text(int $x, int $y, int $size, string $font, string $text): string
{
    return 'BT /' . $font . ' ' . $size . ' Tf ' . $x . ' ' . $y . ' Td ('
        . student_schedule_pdf_escape($text) . ") Tj ET\n";
}

function student_schedule_pdf_limited_text(string $text, int $maxLength): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if (mb_strlen($text) > $maxLength) {
        return mb_substr($text, 0, $maxLength - 3) . '...';
    }
    return $text;
}

$pages = array_chunk($scheduleRows, 22);
$objects = [
    1 => '<< /Type /Catalog /Pages 2 0 R >>',
    3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>',
];
$pageReferences = [];
foreach ($pages as $pageIndex => $pageRows) {
    $pageId = 6 + $pageIndex * 2;
    $contentId = $pageId + 1;
    $pageReferences[] = $pageId . ' 0 R';
    $content = "0.071 0.239 0.169 rg 0 518 842 77 re f\n";
    $content .= "0.949 0.757 0.306 rg 0 514 842 4 re f\n";
    $content .= "1 1 1 rg\n";
    $content .= student_schedule_pdf_text(30, 574, 14, 'F3', SCHOOL_NAME);
    $content .= student_schedule_pdf_text(30, 557, 8, 'F1', SYSTEM_NAME . ' | Student Portal');
    $content .= student_schedule_pdf_text(30, 532, 20, 'F3', 'Weekly Class Schedule');
    $content .= student_schedule_pdf_text(690, 574, 9, 'F2', 'STUDENT COPY');
    $content .= "0.918 0.953 0.925 rg 30 430 782 70 re f\n";
    $content .= "0.949 0.757 0.306 rg 30 430 4 70 re f\n";
    $content .= "0.071 0.239 0.169 rg\n";
    $content .= student_schedule_pdf_text(46, 482, 10, 'F2', 'Student: ' . student_schedule_pdf_limited_text(person_name_natural($student), 48));
    $content .= student_schedule_pdf_text(440, 482, 10, 'F2', 'Student number: ' . $student['student_no']);
    $content .= student_schedule_pdf_text(46, 462, 10, 'F1', 'Grade / section: ' . student_schedule_pdf_limited_text($enrollment['grade_name'] . ' - ' . $enrollment['section_name'], 42));
    $content .= student_schedule_pdf_text(440, 462, 10, 'F1', 'School year: ' . $enrollment['school_year_name']);
    $content .= student_schedule_pdf_text(46, 442, 10, 'F1', 'Adviser: ' . student_schedule_pdf_limited_text($enrollment['adviser_name'], 60));
    $content .= "0.875 0.906 0.875 RG 30 420 m 812 420 l S\n";
    $content .= "0.09 0.42 0.27 rg 30 393 782 24 re f\n";
    $content .= "1 1 1 rg\n";
    $columns = [[44, 'Day'], [125, 'Time'], [230, 'Subject'], [440, 'Teacher'], [690, 'Room']];
    foreach ($columns as $column) {
        $content .= student_schedule_pdf_text($column[0], 401, 9, 'F2', $column[1]);
    }
    $y = 381;
    foreach ($pageRows as $rowIndex => $row) {
        $row = [
            $row[0],
            $row[1],
            student_schedule_pdf_limited_text($row[2], 34),
            student_schedule_pdf_limited_text($row[3] ?: 'Not assigned', 34),
            student_schedule_pdf_limited_text($row[4], 20),
        ];
        $rowBottom = $y - 6;
        if ($rowIndex % 2 === 0) {
            $content .= "0.965 0.973 0.957 rg 30 " . $rowBottom . " 782 16 re f\n";
        }
        $content .= "0.875 0.906 0.875 RG 30 " . $rowBottom . " m 812 " . $rowBottom . " l S\n";
        $content .= "0.125 0.161 0.137 rg\n";
        foreach (array_values($row) as $columnIndex => $value) {
            $content .= student_schedule_pdf_text($columns[$columnIndex][0], $y, 9, 'F1', $value);
        }
        $y -= 16;
    }
    $content .= "0.949 0.757 0.306 rg 30 32 782 2 re f\n";
    $content .= "0.125 0.161 0.137 rg\n";
    $content .= student_schedule_pdf_text(30, 18, 8, 'F1', SYSTEM_NAME . ' - Weekly student schedule');
    $content .= student_schedule_pdf_text(350, 18, 8, 'F1', student_schedule_pdf_limited_text(SCHOOL_ADDRESS, 56));
    $pageNumber = $pageIndex + 1;
    $content .= student_schedule_pdf_text(760, 18, 8, 'F1', 'Page ' . $pageNumber . ' of ' . count($pages));

    $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] '
        . '/Resources << /ProcSet [/PDF /Text] /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> '
        . '/Contents ' . $contentId . ' 0 R >>';
    $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
}
$objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageReferences) . '] /Count ' . count($pages) . ' >>';
ksort($objects);

$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
$offsets = [0];
foreach ($objects as $objectId => $objectBody) {
    $offsets[$objectId] = strlen($pdf);
    $pdf .= $objectId . " 0 obj\n" . $objectBody . "\nendobj\n";
}
$xrefOffset = strlen($pdf);
$maxObjectId = max(array_keys($objects));
$xrefSize = $maxObjectId + 1;
$pdf .= "xref\n0 " . $xrefSize . "\n0000000000 65535 f \n";
for ($objectId = 1; $objectId <= $maxObjectId; $objectId++) {
    $pdf .= sprintf("%010d 00000 n \n", $offsets[$objectId]);
}
$pdf .= "trailer\n<< /Size " . $xrefSize . " /Root 1 0 R >>\n"
    . "startxref\n" . $xrefOffset . "\n%%EOF";

$filenamePart = preg_replace('/[^A-Za-z0-9]+/', '-', $student['student_no']);
$filenamePart = trim($filenamePart, '-');
$filename = 'schedule-' . ($filenamePart ?: 'student') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
