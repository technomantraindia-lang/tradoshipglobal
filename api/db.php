<?php
// Shared database and security helpers for the enquiry form and admin panel.
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');

const DATA_DIR = __DIR__ . '/../data';

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    // A random file name, kept in a PHP file, so the database cannot be guessed and downloaded.
    $nameFile = DATA_DIR . '/dbname.php';
    if (!is_file($nameFile)) {
        @file_put_contents($nameFile, "<?php return 'enq-" . bin2hex(random_bytes(12)) . ".sqlite';\n", LOCK_EX);
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/' . (require $nameFile), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 4000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS enquiries (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL,
        category TEXT NOT NULL, market TEXT NOT NULL, details TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT "New", follow_up TEXT, ip TEXT, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS notes (
        id INTEGER PRIMARY KEY AUTOINCREMENT, enquiry_id INTEGER NOT NULL, note TEXT NOT NULL, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)');
    return $pdo;
}

function setting(string $name): ?string
{
    $q = db()->prepare('SELECT value FROM settings WHERE name = ?');
    $q->execute([$name]);
    $v = $q->fetchColumn();
    return $v === false ? null : $v;
}

function save_setting(string $name, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
}
