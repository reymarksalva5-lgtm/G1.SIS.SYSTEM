<?php
/** schedules_faculty-pdf.php - download a published advisory schedule as a PDF. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['teacher']);

$teacherId = current_teacher_id();
$year = get_current_school_year();
$sectionId = get_int('section_id');
$schedule = $teacherId && $year && $sectionId
    ? get_published_advisory_schedule($teacherId, (int) $year['id'], $sectionId)
    : null;
if (!$schedule || !$schedule['schedules']) {
    http_response_code(404);
    exit('This schedule is not available in your faculty portal.');
}

function schedule_pdf_escape(string $text): string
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

function schedule_pdf_text(int $x, int $y, int $size, string $font, string $text): string
{
    return 'BT /' . $font . ' ' . $size . ' Tf ' . $x . ' ' . $y . ' Td ('
        . schedule_pdf_escape($text) . ") Tj ET\n";
}

function schedule_pdf_limited_text(string $text, int $maxLength): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if (mb_strlen($text) > $maxLength) {
        return mb_substr($text, 0, $maxLength - 3) . '...';
    }
    return $text;
}

$rows = [];
foreach ($schedule['schedules'] as $entry) {
    $rows[] = [
        $entry['day_of_week'],
        date('g:i A', strtotime($entry['start_time'])) . ' - ' . date('g:i A', strtotime($entry['end_time'])),
        schedule_pdf_limited_text($entry['subject_name'], 30),
        schedule_pdf_limited_text($entry['teacher_name'] ?: 'Not assigned', 30),
        schedule_pdf_limited_text($entry['room'] ?: '-', 22),
    ];
}
$pages = array_chunk($rows, 25);
$objects = [
    1 => '<< /Type /Catalog /Pages 2 0 R >>',
    3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
];
$pageReferences = [];
foreach ($pages as $pageIndex => $pageRows) {
    $pageId = 5 + $pageIndex * 2;
    $contentId = $pageId + 1;
    $pageReferences[] = $pageId . ' 0 R';
    $content = schedule_pdf_text(30, 560, 17, 'F2', 'Class Schedule');
    $content .= schedule_pdf_text(30, 538, 12, 'F2', $schedule['grade_name'] . ' - ' . $schedule['section_name']);
    $content .= schedule_pdf_text(30, 520, 10, 'F1', 'School year: ' . $schedule['school_year_name']);
    $content .= schedule_pdf_text(300, 520, 10, 'F1', 'Adviser: ' . $schedule['adviser_name']);
    $content .= schedule_pdf_text(30, 502, 9, 'F1', 'Shared on: ' . date('M j, Y g:i A', strtotime($schedule['published_at'])));
    $content .= "0.78 G 30 485 m 812 485 l S 0 G\n";
    $columns = [[30, 'Day'], [110, 'Time'], [210, 'Subject'], [405, 'Teacher'], [650, 'Room']];
    foreach ($columns as $column) {
        $content .= schedule_pdf_text($column[0], 468, 9, 'F2', $column[1]);
    }
    $content .= "0.78 G 30 460 m 812 460 l S 0 G\n";
    $y = 442;
    foreach ($pageRows as $row) {
        foreach (array_values($row) as $columnIndex => $value) {
            $content .= schedule_pdf_text($columns[$columnIndex][0], $y, 9, 'F1', $value);
        }
        $separatorY = $y - 7;
        $content .= "0.9 G 30 " . $separatorY . " m 812 " . $separatorY . " l S 0 G\n";
        $y -= 16;
    }
    $pageNumber = $pageIndex + 1;
    $content .= schedule_pdf_text(760, 24, 8, 'F1', 'Page ' . $pageNumber . ' of ' . count($pages));

    $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] '
        . '/Resources << /ProcSet [/PDF /Text] /Font << /F1 3 0 R /F2 4 0 R >> >> '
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

$filenamePart = preg_replace('/[^A-Za-z0-9]+/', '-', $schedule['grade_name'] . '-' . $schedule['section_name']);
$filenamePart = trim($filenamePart, '-');
$filename = 'schedule-' . ($filenamePart ?: 'section-' . $sectionId) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
