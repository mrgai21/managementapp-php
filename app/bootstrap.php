<?php
/**
 * Bootstrap: configuration, database connection, session, helpers.
 * Every page and every api endpoint includes this file first.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$CONFIG = require APP_ROOT . '/app/config.php';

date_default_timezone_set($CONFIG['app']['timezone']);

define('APP_NAME', $CONFIG['app']['name']);
define('APP_SHORT', $CONFIG['app']['short_name']);
define('APP_INITIALS', $CONFIG['app']['initials']);
define('BASE_URL', rtrim($CONFIG['app']['base_url'], '/'));
define('CURRENCY', $CONFIG['app']['currency']);
define('PER_PAGE', (int) $CONFIG['app']['per_page']);

/**
 * PDO connection. The failure is reported as a readable message instead of a
 * stack trace, because the usual cause on a fresh XAMPP install is that MySQL
 * is not running or the database was not imported yet.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $CONFIG;
    $c = $CONFIG['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], $c['port'], $c['name'], $c['charset']);

    try {
        $pdo = new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        throw new RuntimeException(
            'Cannot connect to the database "' . $c['name'] . '". '
            . 'Check that MySQL is running in XAMPP and that you imported database/schema.sql then database/seed.sql. '
            . 'MySQL said: ' . $e->getMessage(),
            0,
            $e
        );
    }

    return $pdo;
}

/** True when the database is reachable and the tables exist. */
function db_ready(): bool
{
    try {
        db()->query('SELECT 1 FROM users LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

require_once APP_ROOT . '/app/helpers.php';
require_once APP_ROOT . '/app/auth.php';
