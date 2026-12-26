<?php
/**
 * includes_helpers.php  -  small reusable functions used by many pages.
 */

// ---- Output & URLs ------------------------------------------------------

/** Escape text before printing it in HTML (prevents XSS). Use e() on EVERY database value you print. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build a link that works wherever the project folder is located. url('students_index.php') */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

// ---- Flash messages (one-time notices shown after a redirect) ---------------

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];   // type: success | error | info
}

function pull_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---- CSRF protection (stops other websites from submitting our forms) -------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Put inside every <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Your session expired or the form was invalid. Please go back, refresh the page and try again.');
    }
}

// ---- Reading form input ---------------------------------------------------------

/** Trimmed text from POST (or '' when missing). */
function post_str(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get_str(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get_int(string $key): int
{
    return (int) ($_GET[$key] ?? 0);
}

function post_int(string $key): int
{
    return (int) ($_POST[$key] ?? 0);
}

/**
 * Value to show in a form field: what the user just typed (after a failed save)
 * or the saved record's value.   value('first_name', $student)
 */
function value(string $field, ?array $record = null, string $default = ''): string
{
    if (is_post() && isset($_POST[$field]) && is_string($_POST[$field])) {
        return e($_POST[$field]);
    }
    return e($record[$field] ?? $default);
}

function selected($current, $option): string
{
    return (string) $current === (string) $option ? ' selected' : '';
}

// ---- Validation helpers ------------------------------------------------------------

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^[0-9+()\-\s]{7,20}$/', $phone);
}

function valid_lrn(string $lrn): bool
{
    return (bool) preg_match('/^\d{12}$/', $lrn);   // DepEd LRN has 12 digits
}

function valid_name(string $name): bool
{
    return (bool) preg_match("/^[\p{L}\p{M}\s.'\-]{1,60}$/u", $name);
}

/** Rules for passwords created by the admin. Returns an error message or ''. */
function password_problem(string $password): string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain both letters and numbers.';
    }
    return '';
}

// ---- Names & formatting --------------------------------------------------------------

/** "Dela Cruz, Juan A." from a row that has last_name, first_name, middle_name, suffix */
function person_name(array $p): string
{
    $name = $p['last_name'] . ', ' . $p['first_name'];
    if (!empty($p['middle_name'])) {
        $name .= ' ' . mb_substr($p['middle_name'], 0, 1) . '.';
    }
    if (!empty($p['suffix'])) {
        $name .= ' ' . $p['suffix'];
    }
    return $name;
}

/** "Juan A. Dela Cruz" (natural order, for headings and report cards) */
function person_name_natural(array $p): string
{
    $name = $p['first_name'];
    if (!empty($p['middle_name'])) {
        $name .= ' ' . mb_substr($p['middle_name'], 0, 1) . '.';
    }
    $name .= ' ' . $p['last_name'];
    if (!empty($p['suffix'])) {
        $name .= ' ' . $p['suffix'];
    }
    return $name;
}

function initials(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName));
    $letters = mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '');
    return mb_strtoupper($letters);
}

function format_date(?string $date, string $format = 'M j, Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function age_from(string $birthDate): int
{
    return (new DateTime($birthDate))->diff(new DateTime('today'))->y;
}

function time_ago(string $datetime): string
{
    $seconds = time() - strtotime($datetime);
    if ($seconds < 60)    return 'just now';
    if ($seconds < 3600)  return floor($seconds / 60) . ' min ago';
    if ($seconds < 86400) return floor($seconds / 3600) . ' hr ago';
    if ($seconds < 604800) return floor($seconds / 86400) . ' day(s) ago';
    return date('M j, Y', strtotime($datetime));
}

/** Small coloured label. badge('active') */
function badge(string $status): string
{
    $map = [
        'active' => 'green', 'enrolled' => 'green', 'approved' => 'green', 'present' => 'green', 'completed' => 'green',
        'promoted' => 'blue', 'pending' => 'amber', 'late' => 'amber', 'retained' => 'amber', 'excused' => 'blue',
        'inactive' => 'gray', 'archived' => 'gray', 'transferred' => 'gray',
        'dropped' => 'red', 'rejected' => 'red', 'absent' => 'red',
    ];
    $class = $map[$status] ?? 'gray';
    return '<span class="badge badge-' . $class . '">' . e(ucfirst($status)) . '</span>';
}

// ---- Grades (DepEd style) --------------------------------------------------------------

function grade_descriptor(?float $grade): string
{
    if ($grade === null) return '—';
    if ($grade >= 90) return 'Outstanding';
    if ($grade >= 85) return 'Very Satisfactory';
    if ($grade >= 80) return 'Satisfactory';
    if ($grade >= 75) return 'Fairly Satisfactory';
    return 'Did Not Meet Expectations';
}

/** Average of the quarter grades that exist. Returns null when no grade yet. */
function average(array $values): ?float
{
    $values = array_filter($values, fn($v) => $v !== null && $v !== '');
    return $values ? round(array_sum($values) / count($values), 2) : null;
}

// ---- Pagination ---------------------------------------------------------------------------

/** Returns [offset, totalPages, currentPage] */
function paginate(int $totalRows, int $perPage = PER_PAGE): array
{
    $pages = max(1, (int) ceil($totalRows / $perPage));
    $page = min(max(1, get_int('page')), $pages);
    return [($page - 1) * $perPage, $pages, $page];
}

/** Prints "Previous 1 2 3 Next" links and keeps the current search filters. */
function render_pagination(int $page, int $pages): void
{
    if ($pages <= 1) return;
    $query = $_GET;
    $link = function (int $p, string $label, bool $active = false) use ($query): string {
        $query['page'] = $p;
        return '<a class="page-link' . ($active ? ' active' : '') . '" href="?' . e(http_build_query($query)) . '">' . $label . '</a>';
    };
    echo '<nav class="pagination" aria-label="Pages">';
    if ($page > 1) echo $link($page - 1, '‹ Prev');
    for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++) {
        echo $link($p, (string) $p, $p === $page);
    }
    if ($page < $pages) echo $link($page + 1, 'Next ›');
    echo '</nav>';
}

// ---- Activity log -------------------------------------------------------------------------------

/** Record something for the dashboard's "Recent activity" list. */
function log_activity(string $action, string $details = ''): void
{
    $stmt = db()->prepare('INSERT INTO activity_log (user_id, action, details) VALUES (?, ?, ?)');
    $stmt->execute([$_SESSION['user']['id'] ?? null, $action, mb_substr($details, 0, 255)]);
}

// ---- Icons (inline SVG so no extra files are needed) -------------------------------------------

function icon(string $name, int $size = 18): string
{
    static $paths = [
        'dashboard'  => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'students'   => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'enrollment' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
        'inbox'      => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'teachers'   => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'sections'   => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'grades'     => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'attendance' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'settings'   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'menu'       => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'plus'       => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'search'     => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'edit'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
        'eye'        => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'archive'    => '<polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/>',
        'print'      => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'promote'    => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
        'check'      => '<polyline points="20 6 9 17 4 12"/>',
        'x'          => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'back'       => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'clock'      => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}
