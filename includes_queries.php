<?php
/**
 * includes_queries.php  -  lookups that many pages share
 * (school years, grade levels, sections, teacher access rules).
 */

function get_school_years(): array
{
    return db()->query('SELECT * FROM school_years ORDER BY start_date DESC')->fetchAll();
}

function get_current_school_year(): ?array
{
    $row = db()->query('SELECT * FROM school_years WHERE is_current = 1 LIMIT 1')->fetch();
    return $row ?: null;
}

/** The school year chosen with ?year=ID, or the current one. Used by filters. */
function get_selected_school_year(): ?array
{
    $id = get_int('year');
    if ($id > 0) {
        $stmt = db()->prepare('SELECT * FROM school_years WHERE id = ?');
        $stmt->execute([$id]);
        if ($row = $stmt->fetch()) {
            return $row;
        }
    }
    return get_current_school_year() ?? (get_school_years()[0] ?? null);
}

function get_grade_levels(): array
{
    return db()->query('SELECT * FROM grade_levels ORDER BY level_order')->fetchAll();
}

function get_next_grade_level(int $gradeLevelId): ?array
{
    $stmt = db()->prepare(
        'SELECT g2.* FROM grade_levels g1
         JOIN grade_levels g2 ON g2.level_order = g1.level_order + 1
         WHERE g1.id = ?');
    $stmt->execute([$gradeLevelId]);
    return $stmt->fetch() ?: null;
}

/** Sections of a school year, with grade level, adviser and number of enrolled students. */
function get_sections(int $schoolYearId, ?int $gradeLevelId = null): array
{
    $sql = 'SELECT s.*, g.name AS grade_name, g.level_order,
                   CONCAT(t.last_name, ", ", t.first_name) AS adviser_name,
                   (SELECT COUNT(*) FROM enrollments e
                     WHERE e.section_id = s.id AND e.status = "enrolled") AS student_count
            FROM sections s
            JOIN grade_levels g ON g.id = s.grade_level_id
            LEFT JOIN teachers t ON t.id = s.adviser_teacher_id
            WHERE s.school_year_id = ?';
    $params = [$schoolYearId];
    if ($gradeLevelId) {
        $sql .= ' AND s.grade_level_id = ?';
        $params[] = $gradeLevelId;
    }
    $sql .= ' ORDER BY g.level_order, s.name';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Published advisory sections the teacher may view in the faculty portal. */
function get_published_advisory_sections(int $teacherId, int $schoolYearId): array
{
    $stmt = db()->prepare(
        'SELECT sec.id, sec.name AS section_name, g.name AS grade_name, sy.name AS school_year_name,
                CONCAT(adviser.first_name, " ", adviser.last_name) AS adviser_name, publication.published_at
         FROM sections sec
         JOIN grade_levels g ON g.id = sec.grade_level_id
         JOIN school_years sy ON sy.id = sec.school_year_id
         JOIN teachers adviser ON adviser.id = sec.adviser_teacher_id AND adviser.status = "active"
         JOIN section_schedule_publications publication ON publication.section_id = sec.id
         WHERE sec.adviser_teacher_id = ? AND sec.school_year_id = ?
           AND EXISTS (
               SELECT 1 FROM schedules s
               JOIN section_subjects ss ON ss.id = s.section_subject_id
               WHERE ss.section_id = sec.id
           )
         ORDER BY g.level_order, sec.name');
    $stmt->execute([$teacherId, $schoolYearId]);
    return $stmt->fetchAll();
}

/** Published schedule details, restricted to the logged-in teacher's advisory section. */
function get_published_advisory_schedule(int $teacherId, int $schoolYearId, int $sectionId): ?array
{
    $section = null;
    foreach (get_published_advisory_sections($teacherId, $schoolYearId) as $candidate) {
        if ((int) $candidate['id'] === $sectionId) {
            $section = $candidate;
            break;
        }
    }
    if (!$section) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT s.day_of_week, s.start_time, s.end_time, s.room, sub.name AS subject_name,
                CONCAT(t.first_name, " ", t.last_name) AS teacher_name
         FROM schedules s
         JOIN section_subjects ss ON ss.id = s.section_subject_id
         JOIN subjects sub ON sub.id = ss.subject_id
         LEFT JOIN teachers t ON t.id = ss.teacher_id
         WHERE ss.section_id = ?
         ORDER BY FIELD(s.day_of_week, "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"),
                  s.start_time, sub.name');
    $stmt->execute([$sectionId]);
    $section['schedules'] = $stmt->fetchAll();
    return $section;
}

function get_active_teachers(): array
{
    return db()->query('SELECT id, first_name, last_name FROM teachers WHERE status = "active" ORDER BY last_name, first_name')->fetchAll();
}

/**
 * Sections a teacher may work with in a school year:
 *  - sections where the teacher is the adviser, or
 *  - sections where the teacher teaches at least one subject.
 * Returns an array of section ids.
 */
function teacher_section_ids(int $teacherId, int $schoolYearId): array
{
    $stmt = db()->prepare(
        'SELECT s.id FROM sections s
         WHERE s.school_year_id = :y AND (s.adviser_teacher_id = :t
            OR EXISTS (SELECT 1 FROM section_subjects ss WHERE ss.section_id = s.id AND ss.teacher_id = :t2))');
    $stmt->execute(['y' => $schoolYearId, 't' => $teacherId, 't2' => $teacherId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** True when the logged-in user may see this section (admin/registrar always; teacher only if assigned). */
function can_access_section(int $sectionId): bool
{
    if (user_has_role('admin', 'registrar')) {
        return true;
    }
    $teacherId = current_teacher_id();
    if (!$teacherId) {
        return false;
    }
    $stmt = db()->prepare('SELECT school_year_id FROM sections WHERE id = ?');
    $stmt->execute([$sectionId]);
    $yearId = $stmt->fetchColumn();
    return $yearId && in_array($sectionId, teacher_section_ids($teacherId, (int) $yearId), true);
}

/** Section ids the current user can pick from in a school year (null = unrestricted). */
function allowed_section_ids(int $schoolYearId): ?array
{
    if (user_has_role('teacher')) {
        $teacherId = current_teacher_id();
        return $teacherId ? teacher_section_ids($teacherId, $schoolYearId) : [];
    }
    return null;
}

/** Generate the next student number like 2026-0007. */
function generate_student_no(): string
{
    $prefix = date('Y');
    $stmt = db()->prepare('SELECT MAX(student_no) FROM students WHERE student_no LIKE ?');
    $stmt->execute([$prefix . '-%']);
    $last = $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, 5)) + 1 : 1;
    return sprintf('%s-%04d', $prefix, $next);
}

/** Generate the next unused 12-digit LRN across students and applications. */
function generate_student_lrn(int $applicationId): ?string
{
    $stmt = db()->prepare(
        'SELECT lrn FROM students WHERE lrn IS NOT NULL
         UNION ALL
         SELECT lrn FROM enrollment_applications WHERE lrn IS NOT NULL AND id <> ?
         ORDER BY lrn DESC LIMIT 1'
    );
    $stmt->execute([$applicationId]);
    $last = $stmt->fetchColumn();
    $next = $last === false ? 100000000001 : (int) $last + 1;
    if ($next > 999999999999) return null;
    return str_pad((string) $next, 12, '0', STR_PAD_LEFT);
}

/** Copy the curriculum of a grade level into section_subjects for a new section. */
function add_curriculum_to_section(int $sectionId, int $gradeLevelId): void
{
    db()->prepare(
        'INSERT IGNORE INTO section_subjects (section_id, subject_id)
         SELECT ?, gls.subject_id FROM grade_level_subjects gls
         JOIN subjects s ON s.id = gls.subject_id AND s.is_active = 1
         WHERE gls.grade_level_id = ?')
        ->execute([$sectionId, $gradeLevelId]);
}

/** Number of students already in a section (enrolled status only). */
function section_student_count(int $sectionId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = "enrolled"');
    $stmt->execute([$sectionId]);
    return (int) $stmt->fetchColumn();
}

/** Move an enrolled student to a different section in the same year and grade. */
function move_enrollment_to_section(int $enrollmentId, int $sourceSectionId, int $targetSectionId): array
{
    if (!$enrollmentId || !$sourceSectionId || !$targetSectionId || $sourceSectionId === $targetSectionId) {
        return ['error' => 'Choose a student and a different destination section.'];
    }

    $stmt = db()->prepare(
        'SELECT e.school_year_id, e.grade_level_id, e.status, s.first_name, s.middle_name, s.last_name, s.suffix,
                source.name AS source_section_name
         FROM enrollments e
         JOIN students s ON s.id = e.student_id
         JOIN sections source ON source.id = e.section_id
         WHERE e.id = ? AND e.section_id = ? AND e.status = "enrolled"'
    );
    $stmt->execute([$enrollmentId, $sourceSectionId]);
    $enrollment = $stmt->fetch();
    if (!$enrollment) return ['error' => 'That student is no longer enrolled in the selected source section.'];

    $stmt = db()->prepare('SELECT name, capacity FROM sections WHERE id = ? AND school_year_id = ? AND grade_level_id = ?');
    $stmt->execute([$targetSectionId, $enrollment['school_year_id'], $enrollment['grade_level_id']]);
    $targetSection = $stmt->fetch();
    if (!$targetSection) return ['error' => 'Choose a destination section in the same grade and school year.'];
    if (section_student_count($targetSectionId) >= (int) $targetSection['capacity']) {
        return ['error' => 'The destination section is full.'];
    }

    $stmt = db()->prepare('UPDATE enrollments SET section_id = ? WHERE id = ? AND section_id = ? AND status = "enrolled"');
    $stmt->execute([$targetSectionId, $enrollmentId, $sourceSectionId]);
    if ($stmt->rowCount() !== 1) return ['error' => 'The student could not be moved. Refresh and try again.'];

    return [
        'student_name' => person_name($enrollment),
        'source_section_name' => $enrollment['source_section_name'],
        'target_section_name' => $targetSection['name'],
    ];
}
