<?php
/**
 * database.php  -  database connection (PDO).
 * Use db() anywhere you need the database. Always use prepared statements:
 *     $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
 *     $stmt->execute([$id]);
 */
function db(): PDO
{
    static $pdo = null;          // connect only once per request
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $detail = DEBUG_MODE ? htmlspecialchars($e->getMessage()) : 'Check config.php.';
        echo '<!doctype html><meta charset="utf-8"><title>Database error</title>'
           . '<body style="font-family:system-ui;max-width:640px;margin:15vh auto;padding:0 20px;color:#202923">'
           . '<h1 style="color:#123D2B">Cannot connect to the database</h1>'
           . '<p>Please check that <strong>MySQL is running</strong> in XAMPP, that you imported '
           . '<code>database/cent_sis.sql</code>, and that the settings in <code>config.php</code> are correct.</p>'
           . '<p style="color:#6b756f"><small>' . $detail . '</small></p></body>';
        exit;
    }
    return $pdo;
}
