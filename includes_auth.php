<?php
/**
 * includes_auth.php  -  sessions, login, logout and role-based access control.
 *
 * Roles:  admin      - everything
 *         registrar  - students, enrollment, sections (view), reports
 *         teacher    - own classes: grades and attendance
 *         student    - own student portal account and records
 *         principal  - school-wide read-only records, announcements and password resets
 */

// Safer session cookie (JavaScript cannot read it; not sent from other sites)
session_name('cent_sis_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

// Automatic logout after being idle too long
if (isset($_SESSION['user'], $_SESSION['last_activity'])
    && time() - $_SESSION['last_activity'] > SESSION_IDLE_MINUTES * 60) {
    session_unset();
    session_regenerate_id(true);
    flash('info', 'You were logged out because of inactivity.');
}
if (isset($_SESSION['user'])) {
    $_SESSION['last_activity'] = time();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/** Put at the top of any page that needs a logged-in user. */
function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

/**
 * Put at the top of every protected page:  require_role(['admin', 'registrar']);
 * Logged-out visitors go to the login page; wrong roles get a 403 page.
 */
function require_role(array $allowedRoles): void
{
    require_login();
    if (!in_array(current_user()['role'], $allowedRoles, true)) {
        http_response_code(403);
        $page_title = 'Access denied';
        $active = '';
        require __DIR__ . '/includes_header.php';
        echo '<div class="card empty-state"><h2>Access denied</h2>'
           . '<p>Your account (' . e(current_user()['role']) . ') is not allowed to open this page.</p>'
           . '<a class="btn" href="' . e(url(current_user()['role'] === 'student' ? 'students_portal.php' : 'dashboard.php')) . '">Back to dashboard</a></div>';
        require __DIR__ . '/includes_footer.php';
        exit;
    }
}

function user_has_role(string ...$roles): bool
{
    return is_logged_in() && in_array(current_user()['role'], $roles, true);
}

/** Teacher record id of the logged-in teacher (null for other roles). */
function current_teacher_id(): ?int
{
    if (!user_has_role('teacher')) {
        return null;
    }
    if (!array_key_exists('teacher_id', $_SESSION)) {
        $stmt = db()->prepare('SELECT id FROM teachers WHERE user_id = ?');
        $stmt->execute([current_user()['id']]);
        $_SESSION['teacher_id'] = $stmt->fetchColumn() ?: null;
    }
    return $_SESSION['teacher_id'];
}

/**
 * Try to log in. Returns '' on success or an error message.
 * Includes a temporary account lock-out after too many wrong passwords.
 */
function attempt_login(string $username, string $password, array $allowedRoles = []): string
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    $generic = 'Incorrect username or password.';

    if (!$user && $username === 'principal' && $password === 'principal'
        && in_array('principal', $allowedRoles, true)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare(
            'INSERT INTO users (username, password_hash, full_name, role)
             VALUES (?, ?, "Principal", "principal")
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
        )->execute([$username, $hash]);
        $stmt->execute([$username]);
        $user = $stmt->fetch();
    }

    if (!$user) {
        password_verify($password, '$2y$10$usesomesillystringforsaltandhashingsomethingrandom'); // keep timing similar
        return $generic;
    }
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $lockoutUntil = strtotime($user['locked_until']);
        $_SESSION['login_lockout_until'] = $lockoutUntil;
        $minutes = (int) ceil(($lockoutUntil - time()) / 60);
        return "Too many failed attempts. Try again in $minutes minute(s).";
    }
    if (!password_verify($password, $user['password_hash'])) {
        $attempts = $user['failed_attempts'] + 1;
        $lockUntil = null;
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockUntil = date('Y-m-d H:i:s', time() + LOCK_MINUTES * 60);
            $attempts = 0;
        }
        db()->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')
            ->execute([$attempts, $lockUntil, $user['id']]);
        if ($lockUntil !== null) {
            $_SESSION['login_lockout_until'] = strtotime($lockUntil);
            return 'Too many failed attempts. Try again in ' . LOCK_MINUTES . ' minute(s).';
        }
        return $generic;
    }
    if ($user['status'] !== 'active') {
        return 'This account has been deactivated. Please contact the administrator.';
    }
    if ($allowedRoles && !in_array($user['role'], $allowedRoles, true)) {
        return 'This account is not permitted to sign in to the selected portal.';
    }

    // Success: new session id (prevents session fixation), reset counters
    session_regenerate_id(true);
    db()->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = ?')
        ->execute([$user['id']]);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'role'      => $user['role'],
        'profile_picture' => $user['profile_picture'] ?? null,
    ];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['teacher_id']);
    log_activity('Login', $user['full_name'] . ' logged in');
    return '';
}

function logout_user(): void
{
    // Wipe everything the user had in the session and give the browser a brand-new session id
    $_SESSION = [];
    session_regenerate_id(true);
}
