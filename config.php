<?php
/**
 * config.php  -  THE ONLY FILE YOU NEED TO EDIT FOR SETUP
 * ------------------------------------------------------------------
 * 1. Database settings (XAMPP defaults are already filled in).
 * 2. School name shown on the login page, sidebar and report cards.
 */

// ---- Database ------------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'cent_sis');   // database name created by database/cent_sis.sql
define('DB_USER', 'root');       // XAMPP default user
define('DB_PASS', '');           // XAMPP default password is empty

// ---- School identity -----------------------------------------------
define('SYSTEM_NAME',    'Cent.SIS');
define('SCHOOL_NAME',    'Bansud Central School');
define('SCHOOL_TAGLINE', 'Student Information System');
define('SCHOOL_ADDRESS', 'Mabuhay, Bansud, Oriental Mindoro');

// ---- Behaviour -----------------------------------------------------
define('DEBUG_MODE',        true);   // true = show PHP errors (good for learning). Set false when live.
define('PASSING_GRADE',     75);     // DepEd passing mark
define('MAX_LOGIN_ATTEMPTS', 3);     // incorrect credentials before temporary lock
define('LOCK_MINUTES',       2);     // how long sign-in stays locked
define('SESSION_IDLE_MINUTES', 60);  // automatic logout after this much inactivity
define('PER_PAGE',          15);     // rows per page in long lists

// ---- Website address (auto-detected, so the project can sit in any folder) --
$projectRoot = str_replace('\\', '/', realpath(__DIR__));
$documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$basePath = ($documentRoot !== '' && stripos($projectRoot, $documentRoot) === 0)
    ? substr($projectRoot, strlen($documentRoot))
    : '';
define('BASE_URL', rtrim($basePath, '/'));   // e.g. "/Cent.test.SIS" under XAMPP htdocs

date_default_timezone_set('Asia/Manila');

if (DEBUG_MODE) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
