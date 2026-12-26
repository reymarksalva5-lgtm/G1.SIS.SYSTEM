<?php
/** schedules_index.php - manage weekly class schedules. Admin only. */
require_once __DIR__ . '/includes_bootstrap.php';
require_role(['admin']);

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
$years = get_school_years();
$yearId = is_post() ? post_int('school_year_id') : (get_selected_school_year()['id'] ?? 0);
$selectedSectionId = is_post() ? post_int('section_id') : get_int('section_id');
$year = null;
foreach ($years as $schoolYear) {
    if ((int) $schoolYear['id'] === $yearId) {
        $year = $schoolYear;
        break;
    }
}
$sections = $year ? get_sections($yearId) : [];

$errors = [];
$form = [
    'id' => 0,
    'section_id' => '',
    'day_of_week' => '',
];
$entries = [[
    'subject_id' => '',
    'start_time' => '',
    'end_time' => '',
    'room' => '',
]];
$requestedDay = '';
if (!is_post()) {
    $dayFromUrl = get_str('day');
    $requestedDay = in_array($dayFromUrl, $days, true) ? $dayFromUrl : '';
    $form['day_of_week'] = $requestedDay;
}

if (is_post()) {
    verify_csrf();
    $action = post_str('action');
    $id = post_int('id');

    if (!$year) {
        $errors[] = 'Choose a valid school year.';
    } elseif ($action === 'delete') {
        $stmt = db()->prepare(
            'SELECT s.id, sec.id AS section_id FROM schedules s
             JOIN section_subjects ss ON ss.id = s.section_subject_id
             JOIN sections sec ON sec.id = ss.section_id
             WHERE s.id = ? AND sec.school_year_id = ?');
        $stmt->execute([$id, $yearId]);
        $schedule = $stmt->fetch();
        if (!$schedule) {
            $errors[] = 'Schedule not found for this school year.';
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM section_schedule_publications WHERE section_id = ?')
                    ->execute([(int) $schedule['section_id']]);
                $pdo->prepare('DELETE FROM schedules WHERE id = ?')->execute([$id]);
                $pdo->commit();
                log_activity('Class schedule deleted', 'Schedule #' . $id);
                flash('success', 'Schedule deleted. Send the updated schedule to the adviser when ready.');
                redirect('schedules_index.php?year=' . $yearId . '&section_id=' . (int) $schedule['section_id']);
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not delete the schedule.';
            }
        }
    } elseif ($action === 'publish') {
        $sectionId = post_int('section_id');
        $selectedSectionId = $sectionId;
        $stmt = db()->prepare(
            'SELECT sec.id, sec.adviser_teacher_id, adviser.user_id, adviser.status AS teacher_status,
                    u.role, u.status AS user_status
             FROM sections sec
             LEFT JOIN teachers adviser ON adviser.id = sec.adviser_teacher_id
             LEFT JOIN users u ON u.id = adviser.user_id
             WHERE sec.id = ? AND sec.school_year_id = ?');
        $stmt->execute([$sectionId, $yearId]);
        $section = $stmt->fetch();
        if (!$section) {
            $errors[] = 'Section not found for this school year.';
        } elseif (!$section['adviser_teacher_id']) {
            $errors[] = 'Assign an adviser to this section before sending its schedule.';
        } elseif (!$section['user_id'] || $section['teacher_status'] !== 'active'
            || $section['role'] !== 'teacher' || $section['user_status'] !== 'active') {
            $errors[] = 'The section adviser needs an active faculty portal account before receiving schedules.';
        } else {
            $stmt = db()->prepare(
                'SELECT COUNT(*)
                 FROM schedules s
                 JOIN section_subjects ss ON ss.id = s.section_subject_id
                 WHERE ss.section_id = ?');
            $stmt->execute([$sectionId]);
            if ((int) $stmt->fetchColumn() === 0) {
                $errors[] = 'Add at least one schedule before sending it to the adviser.';
            } else {
                db()->prepare(
                    'INSERT INTO section_schedule_publications (section_id, published_by, published_at)
                     VALUES (?, ?, NOW())
                     ON DUPLICATE KEY UPDATE published_by = VALUES(published_by), published_at = NOW()')
                    ->execute([$sectionId, current_user()['id']]);
                log_activity('Class schedule shared with adviser', 'Section #' . $sectionId);
                flash('success', 'Schedule shared with the adviser in the faculty portal. The adviser can download its PDF.');
                redirect('schedules_index.php?year=' . $yearId . '&section_id=' . $sectionId);
            }
        }
    } elseif ($action === 'save') {
        $form['id'] = $id;
        $form['section_id'] = post_int('section_id');
        $selectedSectionId = (int) $form['section_id'];
        $form['day_of_week'] = post_str('day_of_week');
        $entries = [];
        $postedEntries = $_POST['entries'] ?? null;
        if (!is_array($postedEntries) || !$postedEntries) {
            $errors[] = 'Add at least one subject schedule.';
        } else {
            foreach ($postedEntries as $postedEntry) {
                if (!is_array($postedEntry)) {
                    $errors[] = 'A subject schedule entry is invalid.';
                    continue;
                }
                $entries[] = [
                    'subject_id' => is_scalar($postedEntry['subject_id'] ?? null) ? trim((string) $postedEntry['subject_id']) : '',
                    'start_time' => is_scalar($postedEntry['start_time'] ?? null) ? trim((string) $postedEntry['start_time']) : '',
                    'end_time' => is_scalar($postedEntry['end_time'] ?? null) ? trim((string) $postedEntry['end_time']) : '',
                    'room' => is_scalar($postedEntry['room'] ?? null) ? trim((string) $postedEntry['room']) : '',
                ];
            }
        }
        if (!$entries) {
            $entries = [[
                'subject_id' => '',
                'start_time' => '',
                'end_time' => '',
                'room' => '',
            ]];
        }

        if (!in_array($form['day_of_week'], $days, true)) {
            $errors[] = 'Choose a valid day of the week.';
        }
        if ($id && count($entries) !== 1) {
            $errors[] = 'Edit one subject schedule at a time.';
        }
        $alreadyScheduledSubjectIds = [];
        if ($year && in_array($form['day_of_week'], $days, true) && (int) $form['section_id'] > 0) {
            $stmt = db()->prepare(
                'SELECT ss.subject_id
                 FROM schedules s
                 JOIN section_subjects ss ON ss.id = s.section_subject_id
                 JOIN sections sec ON sec.id = ss.section_id
                 WHERE sec.id = ? AND sec.school_year_id = ? AND s.day_of_week = ? AND s.id <> ?');
            $stmt->execute([(int) $form['section_id'], $yearId, $form['day_of_week'], $id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $scheduledSubjectId) {
                $alreadyScheduledSubjectIds[(int) $scheduledSubjectId] = true;
            }
        }
        $selectedSubjectIds = [];
        foreach ($entries as $index => $entry) {
            $entryNumber = $index + 1;
            $subjectId = filter_var($entry['subject_id'], FILTER_VALIDATE_INT);
            if ($subjectId === false || $subjectId < 1) {
                $errors[] = 'Choose a subject for entry ' . $entryNumber . '.';
            } else {
                if (isset($alreadyScheduledSubjectIds[$subjectId])) {
                    $errors[] = 'The subject for entry ' . $entryNumber . ' is already scheduled on ' . $form['day_of_week'] . '.';
                }
                if (isset($selectedSubjectIds[$subjectId])) {
                    $errors[] = 'The same subject cannot be added more than once on ' . $form['day_of_week'] . '.';
                }
                $selectedSubjectIds[$subjectId] = true;
            }
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $entry['start_time'])
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $entry['end_time'])
                || $entry['start_time'] >= $entry['end_time']) {
                $errors[] = 'Enter valid start and end times for entry ' . $entryNumber . '; the end must be later than the start.';
            }
            if (mb_strlen($entry['room']) > 80) {
                $errors[] = 'Room for entry ' . $entryNumber . ' must be 80 characters or fewer.';
            }
        }

        $entryAssignments = [];
        if (!$errors) {
            foreach ($entries as $index => $entry) {
                $stmt = db()->prepare(
                    'SELECT sec.id AS section_id, gls.subject_id, ss.id, ss.teacher_id
                     FROM sections sec
                     JOIN grade_level_subjects gls ON gls.grade_level_id = sec.grade_level_id
                     JOIN subjects sub ON sub.id = gls.subject_id AND sub.is_active = 1
                     LEFT JOIN section_subjects ss ON ss.section_id = sec.id AND ss.subject_id = gls.subject_id
                     WHERE sec.id = ? AND sec.school_year_id = ? AND gls.subject_id = ?');
                $stmt->execute([(int) $form['section_id'], $yearId, (int) $entry['subject_id']]);
                $assignment = $stmt->fetch();
                if (!$assignment) {
                    $entryNumber = $index + 1;
                    $errors[] = 'Choose a subject from the selected section grade level curriculum for entry ' . $entryNumber . '.';
                } else {
                    $entryAssignments[$index] = $assignment;
                }
            }
        }

        if (!$errors && $id) {
            $stmt = db()->prepare(
                'SELECT s.id FROM schedules s
                 JOIN section_subjects ss ON ss.id = s.section_subject_id
                 JOIN sections sec ON sec.id = ss.section_id
                 WHERE s.id = ? AND sec.school_year_id = ?');
            $stmt->execute([$id, $yearId]);
            if (!$stmt->fetchColumn()) {
                $errors[] = 'Schedule not found for this school year.';
            }
        }

        if (!$errors) {
            for ($left = 0; $left < count($entries); $left++) {
                for ($right = $left + 1; $right < count($entries); $right++) {
                    if ($entries[$left]['start_time'] < $entries[$right]['end_time']
                        && $entries[$left]['end_time'] > $entries[$right]['start_time']) {
                        $leftNumber = $left + 1;
                        $rightNumber = $right + 1;
                        $errors[] = 'Entries ' . $leftNumber . ' and ' . $rightNumber . ' overlap for this section.';
                    }
                }
            }
        }

        if (!$errors) {
            foreach ($entries as $index => $entry) {
                $entryNumber = $index + 1;
                $assignment = $entryAssignments[$index];
                $conflictTargets = ['existing_ss.section_id = ?'];
                $conflictParams = [(int) $assignment['section_id']];
                if ($assignment['teacher_id'] !== null) {
                    $conflictTargets[] = 'existing_ss.teacher_id = ?';
                    $conflictParams[] = (int) $assignment['teacher_id'];
                }
                if ($entry['room'] !== '') {
                    $conflictTargets[] = 'existing.room = ?';
                    $conflictParams[] = $entry['room'];
                }
                $stmt = db()->prepare(
                    'SELECT COUNT(*)
                     FROM schedules existing
                     JOIN section_subjects existing_ss ON existing_ss.id = existing.section_subject_id
                     JOIN sections existing_sec ON existing_sec.id = existing_ss.section_id
                     WHERE existing_sec.school_year_id = ?
                       AND existing.day_of_week = ?
                       AND existing.start_time < ?
                       AND existing.end_time > ?
                       AND existing.id <> ?
                       AND (' . implode(' OR ', $conflictTargets) . ')');
                $stmt->execute(array_merge([
                    $yearId,
                    $form['day_of_week'],
                    $entry['end_time'],
                    $entry['start_time'],
                    $id,
                ], $conflictParams));
                if ((int) $stmt->fetchColumn() > 0) {
                    $errors[] = 'Entry ' . $entryNumber . ' overlaps another schedule for the same section, teacher, or room.';
                }
            }
        }

        if (!$errors) {
            $pdo = db();
            $savedIds = [];
            try {
                $pdo->beginTransaction();
                foreach ($entries as $index => $entry) {
                    $assignment = $entryAssignments[$index];
                    if (!$assignment['id']) {
                        $pdo->prepare('INSERT IGNORE INTO section_subjects (section_id, subject_id) VALUES (?, ?)')->execute([
                            $assignment['section_id'],
                            $assignment['subject_id'],
                        ]);
                        $stmt = $pdo->prepare('SELECT id FROM section_subjects WHERE section_id = ? AND subject_id = ?');
                        $stmt->execute([$assignment['section_id'], $assignment['subject_id']]);
                        $assignment['id'] = $stmt->fetchColumn();
                        if (!$assignment['id']) {
                            throw new RuntimeException('Could not link a selected subject to this section.');
                        }
                    }
                    $room = $entry['room'] !== '' ? $entry['room'] : null;
                    if ($id) {
                        $pdo->prepare(
                            'UPDATE schedules
                             SET section_subject_id = ?, day_of_week = ?, start_time = ?, end_time = ?, room = ?
                             WHERE id = ?')->execute([
                                $assignment['id'],
                                $form['day_of_week'],
                                $entry['start_time'],
                                $entry['end_time'],
                                $room,
                                $id,
                            ]);
                        $savedIds[] = $id;
                    } else {
                        $pdo->prepare(
                            'INSERT INTO schedules (section_subject_id, day_of_week, start_time, end_time, room)
                             VALUES (?, ?, ?, ?, ?)')->execute([
                                $assignment['id'],
                                $form['day_of_week'],
                                $entry['start_time'],
                                $entry['end_time'],
                                $room,
                            ]);
                        $savedIds[] = (int) $pdo->lastInsertId();
                    }
                }
                $pdo->prepare('DELETE FROM section_schedule_publications WHERE section_id = ?')
                    ->execute([(int) $form['section_id']]);
                $pdo->commit();
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = DEBUG_MODE ? 'Database error: ' . $ex->getMessage() : 'Could not save the schedule(s).';
            } catch (RuntimeException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $ex->getMessage();
            }

            if (!$errors) {
                if ($id) {
                    log_activity('Class schedule updated', 'Schedule #' . $id);
                    flash('success', 'Schedule updated. Send the updated schedule to the adviser when ready.');
                } else {
                    log_activity(
                        count($savedIds) === 1 ? 'Class schedule created' : 'Class schedules created',
                        count($savedIds) . ' schedule(s) for section #' . (int) $form['section_id']
                    );
                    flash('success', count($savedIds) === 1
                        ? 'Schedule added. Send it to the adviser when ready.'
                        : count($savedIds) . ' schedules added. Send them to the adviser when ready.');
                }
                redirect('schedules_index.php?year=' . $yearId . '&section_id=' . (int) $form['section_id']);
            }
        }
    } else {
        $errors[] = 'Invalid schedule action.';
    }
}

$editId = is_post() ? (int) $form['id'] : get_int('edit');
if ($editId && !is_post() && $year) {
    $stmt = db()->prepare(
        'SELECT s.id, ss.section_id, ss.subject_id, s.day_of_week,
                TIME_FORMAT(s.start_time, "%H:%i") AS start_time,
                TIME_FORMAT(s.end_time, "%H:%i") AS end_time,
                s.room
         FROM schedules s
         JOIN section_subjects ss ON ss.id = s.section_subject_id
         JOIN sections sec ON sec.id = ss.section_id
         WHERE s.id = ? AND sec.school_year_id = ?');
    $stmt->execute([$editId, $yearId]);
    $savedSchedule = $stmt->fetch();
    if ($savedSchedule) {
        $form['id'] = (int) $savedSchedule['id'];
        $form['section_id'] = (int) $savedSchedule['section_id'];
        $form['day_of_week'] = $savedSchedule['day_of_week'];
        if ($requestedDay !== '') {
            $form['day_of_week'] = $requestedDay;
        }
        $entries = [[
            'subject_id' => (string) $savedSchedule['subject_id'],
            'start_time' => $savedSchedule['start_time'],
            'end_time' => $savedSchedule['end_time'],
            'room' => $savedSchedule['room'] ?? '',
        ]];
        $selectedSectionId = (int) $form['section_id'];
    } else {
        flash('error', 'Schedule not found for this school year.');
        redirect('schedules_index.php?year=' . $yearId);
    }
}

$selectedSection = null;
foreach ($sections as $section) {
    if ((int) $section['id'] === $selectedSectionId) {
        $selectedSection = $section;
        break;
    }
}

$assignments = [];
$schedules = [];
$schedulesByDay = array_fill_keys($days, []);
$publication = null;
$adviserCanReceive = false;
if ($year) {
    if ($selectedSection) {
        if ($selectedSection['adviser_teacher_id']) {
            $stmt = db()->prepare(
                'SELECT u.id
                 FROM teachers t
                 JOIN users u ON u.id = t.user_id AND u.role = "teacher" AND u.status = "active"
                 WHERE t.id = ? AND t.status = "active"');
            $stmt->execute([(int) $selectedSection['adviser_teacher_id']]);
            $adviserCanReceive = (bool) $stmt->fetchColumn();
        }
        $stmt = db()->prepare(
            'SELECT gls.subject_id, sub.name AS subject_name,
                    CONCAT(t.first_name, " ", t.last_name) AS teacher_name
             FROM grade_level_subjects gls
             JOIN subjects sub ON sub.id = gls.subject_id AND sub.is_active = 1
             LEFT JOIN section_subjects ss ON ss.section_id = ? AND ss.subject_id = gls.subject_id
             LEFT JOIN teachers t ON t.id = ss.teacher_id
             WHERE gls.grade_level_id = ?
             ORDER BY sub.name');
        $stmt->execute([$selectedSectionId, $selectedSection['grade_level_id']]);
        $assignments = $stmt->fetchAll();
    }

    if ($selectedSection) {
        $stmt = db()->prepare(
            'SELECT s.id, ss.subject_id, s.day_of_week, s.start_time, s.end_time, s.room,
                    sub.name AS subject_name, CONCAT(t.first_name, " ", t.last_name) AS teacher_name
             FROM schedules s
             JOIN section_subjects ss ON ss.id = s.section_subject_id
             JOIN sections sec ON sec.id = ss.section_id
             JOIN subjects sub ON sub.id = ss.subject_id
             LEFT JOIN teachers t ON t.id = ss.teacher_id
             WHERE sec.school_year_id = ? AND sec.id = ?
               AND s.day_of_week IN ("Monday", "Tuesday", "Wednesday", "Thursday", "Friday")
             ORDER BY FIELD(s.day_of_week, "Monday", "Tuesday", "Wednesday", "Thursday", "Friday"),
                      s.start_time, sub.name');
        $stmt->execute([$yearId, $selectedSectionId]);
        $schedules = $stmt->fetchAll();
        foreach ($schedules as $schedule) {
            $schedulesByDay[$schedule['day_of_week']][] = $schedule;
        }
        $stmt = db()->prepare('SELECT published_at FROM section_schedule_publications WHERE section_id = ?');
        $stmt->execute([$selectedSectionId]);
        $publication = $stmt->fetch() ?: null;
    }
}

$scheduledSubjectIds = [];
if ($selectedSection && in_array($form['day_of_week'], $days, true)) {
    foreach ($schedulesByDay[$form['day_of_week']] as $schedule) {
        if ((int) $schedule['id'] !== (int) $form['id']) {
            $scheduledSubjectIds[(int) $schedule['subject_id']] = true;
        }
    }
}
$dayAssignments = array_values(array_filter($assignments, function ($assignment) use ($scheduledSubjectIds) {
    return !isset($scheduledSubjectIds[(int) $assignment['subject_id']]);
}));

$isEditing = (int) $form['id'] > 0;
$page_title = 'Schedules';
$active = 'schedules';
require __DIR__ . '/includes_header.php';
?>
<div class="page-head">
    <div><h2>Class schedules</h2><p>Set weekly class times and avoid section, teacher, and room conflicts.</p></div>
    <form method="get" class="inline-form">
        <label class="sr-only" for="year">School year</label>
        <select id="year" name="year" onchange="this.form.submit()">
            <?php foreach ($years as $schoolYear): ?>
                <option value="<?= (int) $schoolYear['id'] ?>"<?= selected($yearId, $schoolYear['id']) ?>><?= e($schoolYear['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>
<?php if ($errors): ?><div class="alert alert-error" role="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if (!$year): ?>
    <div class="alert alert-info">Add a school year before creating class schedules.</div>
<?php else: ?>
    <div class="card flush">
        <div class="card-head"><h3>Choose a section · <?= e($year['name']) ?></h3></div>
        <?php if ($sections): ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Grade / section</th><th>Adviser</th><th>Students</th><th class="text-right">Schedule</th></tr></thead>
            <tbody>
            <?php foreach ($sections as $section): $isSelected = (int) $section['id'] === $selectedSectionId; ?>
                <tr>
                    <td><a class="name" href="<?= e(url('schedules_index.php?year=' . $yearId . '&section_id=' . $section['id'])) ?>"><?= e($section['grade_name'] . ' – ' . $section['name']) ?></a></td>
                    <td><?= e($section['adviser_name'] ?: 'Not assigned') ?></td>
                    <td><?= (int) $section['student_count'] ?></td>
                    <td class="text-right"><a class="btn <?= $isSelected ? '' : 'btn-outline' ?> btn-sm" href="<?= e(url('schedules_index.php?year=' . $yearId . '&section_id=' . $section['id'])) ?>"><?= $isSelected ? 'Selected' : 'Select section' ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php else: ?><div class="empty-state">No sections exist for this school year.</div><?php endif; ?>
    </div>

    <?php if (!$selectedSection): ?>
        <div class="empty-state">Select a section above to create or manage its weekly schedule.</div>
    <?php else: ?>
    <?php if ($form['day_of_week'] !== '' || $isEditing): ?>
    <form method="post" class="card" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
        <input type="hidden" name="school_year_id" value="<?= $yearId ?>">
        <input type="hidden" name="section_id" value="<?= (int) $selectedSectionId ?>">
        <input type="hidden" name="day_of_week" value="<?= e($form['day_of_week']) ?>">
        <div class="card-head">
            <h3><span data-schedule-form-title><?= $isEditing ? 'Edit schedule' : (count($entries) > 1 ? 'Add schedules' : 'Add a schedule') ?></span> · <?= e($selectedSection['grade_name'] . ' – ' . $selectedSection['name']) ?> · <?= e($form['day_of_week']) ?></h3>
            <div class="actions">
                <?php if (!$isEditing): ?><a class="btn btn-outline btn-sm" href="<?= e(url('schedules_index.php?year=' . $yearId . '&section_id=' . $selectedSectionId)) ?>">Choose another day</a><?php endif; ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('schedules_index.php?year=' . $yearId)) ?>">Clear section</a>
            </div>
        </div>
        <?php if (!$assignments): ?>
            <p class="muted">There are no active subjects in the curriculum for <?= e($selectedSection['grade_name']) ?>. Update the grade-level curriculum in Subjects &amp; curriculum first.</p>
        <?php elseif (!$dayAssignments): ?>
            <p class="muted">All active curriculum subjects are already scheduled for <?= e($form['day_of_week']) ?>.</p>
        <?php else: ?>
            <div id="scheduleEntries" class="schedule-entries">
                <?php foreach ($entries as $entryIndex => $entry): ?>
                    <div class="schedule-entry" data-schedule-entry>
                        <div class="schedule-entry-head">
                            <h4 data-entry-title>Subject schedule <?= $entryIndex + 1 ?></h4>
                            <?php if (!$isEditing): ?><button class="btn btn-outline btn-sm" type="button" data-remove-entry hidden>Remove subject</button><?php endif; ?>
                        </div>
                        <div class="form-grid cols-2">
                            <fieldset class="field subject-field">
                                <legend class="label">Subject <span class="req">*</span></legend>
                                <div class="subject-picker" role="radiogroup" aria-label="Choose a curriculum subject">
                                    <?php foreach ($dayAssignments as $assignment): ?>
                                        <?php
                                            $assignmentSubjectId = (string) $assignment['subject_id'];
                                            $selectedInAnotherEntry = false;
                                            foreach ($entries as $otherIndex => $otherEntry) {
                                                if ($otherIndex !== $entryIndex && (string) $otherEntry['subject_id'] === $assignmentSubjectId) {
                                                    $selectedInAnotherEntry = true;
                                                    break;
                                                }
                                            }
                                        ?>
                                        <?php if (!$selectedInAnotherEntry || (string) $entry['subject_id'] === $assignmentSubjectId): ?>
                                        <label class="subject-choice">
                                            <input type="radio" name="entries[<?= $entryIndex ?>][subject_id]" value="<?= (int) $assignment['subject_id'] ?>" required<?= (string) $entry['subject_id'] === $assignmentSubjectId ? ' checked' : '' ?>>
                                            <span class="subject-choice-copy">
                                                <strong><?= e($assignment['subject_name']) ?></strong>
                                                <small><?= e($assignment['teacher_name'] ?: 'No teacher assigned') ?></small>
                                            </span>
                                        </label>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                            <div class="field"><label for="room-<?= $entryIndex ?>">Room</label><input type="text" id="room-<?= $entryIndex ?>" name="entries[<?= $entryIndex ?>][room]" maxlength="80" value="<?= e($entry['room']) ?>" placeholder="Optional"></div>
                            <div class="field"><label for="start-time-<?= $entryIndex ?>">Starts <span class="req">*</span></label><input type="time" id="start-time-<?= $entryIndex ?>" name="entries[<?= $entryIndex ?>][start_time]" value="<?= e($entry['start_time']) ?>" required></div>
                            <div class="field"><label for="end-time-<?= $entryIndex ?>">Ends <span class="req">*</span></label><input type="time" id="end-time-<?= $entryIndex ?>" name="entries[<?= $entryIndex ?>][end_time]" value="<?= e($entry['end_time']) ?>" required></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (!$isEditing): ?>
                <template id="scheduleEntryTemplate">
                    <div class="schedule-entry" data-schedule-entry>
                        <div class="schedule-entry-head">
                            <h4 data-entry-title></h4>
                            <button class="btn btn-outline btn-sm" type="button" data-remove-entry>Remove subject</button>
                        </div>
                        <div class="form-grid cols-2">
                            <fieldset class="field subject-field">
                                <legend class="label">Subject <span class="req">*</span></legend>
                                <div class="subject-picker" role="radiogroup" aria-label="Choose a curriculum subject">
                                    <?php foreach ($dayAssignments as $assignment): ?>
                                        <label class="subject-choice">
                                            <input type="radio" name="entries[__INDEX__][subject_id]" value="<?= (int) $assignment['subject_id'] ?>" required>
                                            <span class="subject-choice-copy">
                                                <strong><?= e($assignment['subject_name']) ?></strong>
                                                <small><?= e($assignment['teacher_name'] ?: 'No teacher assigned') ?></small>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                            <div class="field"><label for="room-__INDEX__">Room</label><input type="text" id="room-__INDEX__" name="entries[__INDEX__][room]" maxlength="80" placeholder="Optional"></div>
                            <div class="field"><label for="start-time-__INDEX__">Starts <span class="req">*</span></label><input type="time" id="start-time-__INDEX__" name="entries[__INDEX__][start_time]" required></div>
                            <div class="field"><label for="end-time-__INDEX__">Ends <span class="req">*</span></label><input type="time" id="end-time-__INDEX__" name="entries[__INDEX__][end_time]" required></div>
                        </div>
                    </div>
                </template>
            <?php endif; ?>
            <div class="form-actions">
                <?php if (!$isEditing): ?><button class="btn btn-outline" id="addScheduleEntry" type="button" aria-controls="scheduleEntries" hidden><?= icon('plus') ?> Add another subject</button><?php endif; ?>
                <button class="btn" type="submit"><?= icon($isEditing ? 'check' : 'plus') ?> <?= $isEditing ? 'Save changes' : 'Add to timetable' ?></button>
                <?php if ($isEditing): ?><a class="btn btn-outline" href="<?= e(url('schedules_index.php?year=' . $yearId . '&section_id=' . $selectedSectionId)) ?>">Cancel</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </form>
    <?php else: ?>
        <div class="empty-state">Choose <strong>Add schedule</strong> beside a weekday below to add a class for that day, or edit an existing schedule.</div>
    <?php endif; ?>
    <?php if ($form['day_of_week'] !== '' && !$isEditing && $assignments): ?>
    <script>
        (function () {
            var container = document.getElementById('scheduleEntries');
            var template = document.getElementById('scheduleEntryTemplate');
            var addButton = document.getElementById('addScheduleEntry');
            if (!container || !template || !addButton) return;
            var nextIndex = container.querySelectorAll('[data-schedule-entry]').length;

            function updateEntries() {
                var rows = container.querySelectorAll('[data-schedule-entry]');
                var selectedValues = [];
                rows.forEach(function (row, index) {
                    row.querySelector('[data-entry-title]').textContent = 'Subject schedule ' + (index + 1);
                    var removeButton = row.querySelector('[data-remove-entry]');
                    if (removeButton) removeButton.hidden = rows.length < 2;
                    var selectedRadio = row.querySelector('input[type=radio]:checked');
                    if (selectedRadio) selectedValues.push(selectedRadio.value);
                });
                rows.forEach(function (row) {
                    row.querySelectorAll('input[type=radio]').forEach(function (radio) {
                        var selectedInAnotherRow = false;
                        rows.forEach(function (otherRow) {
                            if (otherRow !== row) {
                                var selectedRadio = otherRow.querySelector('input[type=radio]:checked');
                                if (selectedRadio && selectedRadio.value === radio.value) {
                                    selectedInAnotherRow = true;
                                }
                            }
                        });
                        radio.closest('.subject-choice').hidden = selectedInAnotherRow && !radio.checked;
                });
                });
                var title = document.querySelector('[data-schedule-form-title]');
                if (title) title.textContent = rows.length > 1 ? 'Add schedules' : 'Add a schedule';
                var anotherSubjectAvailable = false;
                template.content.querySelectorAll('input[type=radio]').forEach(function (radio) {
                    if (selectedValues.indexOf(radio.value) === -1) anotherSubjectAvailable = true;
                });
                addButton.disabled = !anotherSubjectAvailable;
            }

            addButton.addEventListener('click', function () {
                var index = nextIndex++;
                var fragment = template.content.cloneNode(true);
                fragment.querySelectorAll('[name], [id], [for]').forEach(function (element) {
                    ['name', 'id', 'for'].forEach(function (attribute) {
                        if (element.hasAttribute(attribute)) {
                            element.setAttribute(attribute, element.getAttribute(attribute).replace(/__INDEX__/g, String(index)));
                        }
                    });
                });
                container.appendChild(fragment);
                updateEntries();
            });

            container.addEventListener('click', function (event) {
                var removeButton = event.target.closest('[data-remove-entry]');
                if (!removeButton) return;
                var row = removeButton.closest('[data-schedule-entry]');
                if (row) row.remove();
                updateEntries();
            });
            container.addEventListener('change', function (event) {
                if (event.target.matches('input[type=radio]')) updateEntries();
            });

            addButton.hidden = false;
            updateEntries();
        })();
    </script>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($selectedSection): ?>
    <div class="card flush">
        <div class="card-head">
            <h3>Weekly timetable · <?= e($selectedSection['grade_name'] . ' – ' . $selectedSection['name']) ?></h3>
            <div class="actions">
                <?php if (!$schedules): ?>
                    <span class="muted small">Add schedules before sending them.</span>
                <?php elseif (!$selectedSection['adviser_teacher_id']): ?>
                    <span class="muted small">Assign an adviser before sending.</span>
                <?php elseif (!$adviserCanReceive): ?>
                    <span class="muted small">The adviser needs an active faculty portal account.</span>
                <?php else: ?>
                    <?php if ($publication): ?><span class="muted small">Shared <?= e(date('M j, Y g:i A', strtotime($publication['published_at']))) ?></span><?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="publish">
                        <input type="hidden" name="school_year_id" value="<?= $yearId ?>">
                        <input type="hidden" name="section_id" value="<?= $selectedSectionId ?>">
                        <button class="btn btn-sm" type="submit"><?= $publication ? 'Resend to adviser' : 'Send to adviser' ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="weekly-days">
            <?php foreach ($days as $day): $daySchedules = $schedulesByDay[$day]; ?>
                <?php
                    $dayUrl = 'schedules_index.php?year=' . $yearId . '&section_id=' . $selectedSectionId . '&day=' . urlencode($day);
                    if ($isEditing) {
                        $dayUrl .= '&edit=' . (int) $form['id'];
                    }
                ?>
                <section class="weekly-day" aria-labelledby="day-<?= strtolower($day) ?>">
                    <div class="weekly-day-header">
                        <h4 id="day-<?= strtolower($day) ?>"><?= e($day) ?></h4>
                        <a class="btn btn-outline btn-sm" href="<?= e(url($dayUrl)) ?>"><?= icon($isEditing ? 'edit' : 'plus', 15) ?> <?= $isEditing ? 'Move here' : 'Add schedule' ?></a>
                    </div>
                    <?php if ($daySchedules): ?>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>Time</th><th>Subject</th><th>Teacher</th><th>Room</th><th class="text-right">Actions</th></tr></thead>
                        <tbody><?php foreach ($daySchedules as $schedule): ?>
                            <tr>
                                <td class="small nowrap"><?= e(date('g:i A', strtotime($schedule['start_time'])) . ' – ' . date('g:i A', strtotime($schedule['end_time']))) ?></td>
                                <td class="name"><?= e($schedule['subject_name']) ?></td>
                                <td><?= e($schedule['teacher_name'] ?: 'Not assigned') ?></td>
                                <td><?= e($schedule['room'] ?: '—') ?></td>
                                <td><div class="actions" style="justify-content:flex-end">
                                    <a class="btn btn-outline btn-sm" href="<?= e(url('schedules_index.php?year=' . $yearId . '&section_id=' . $selectedSectionId . '&edit=' . $schedule['id'])) ?>"><?= icon('edit', 15) ?> Edit</a>
                                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $schedule['id'] ?>"><input type="hidden" name="school_year_id" value="<?= $yearId ?>">
                                        <button class="btn btn-danger btn-sm" type="submit" data-confirm="Delete this schedule?">Delete</button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                    <?php else: ?><p class="weekly-day-empty">No schedules for this day.</p><?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes_footer.php'; ?>
