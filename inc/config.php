<?php
// Basic configuration and helpers
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_PATH', __DIR__ . '/../data/library.sqlite');

define('APP_NAME', 'إدارة المكتبة المنزلية');

define('BASE_URL', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'));

function get_db(): PDO {
    // Ensure the data directory exists
    $dataDir = dirname(DB_PATH);
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0777, true);
    }

    $dsn = 'sqlite:' . DB_PATH;
    $pdo = new PDO($dsn);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');

    // Lightweight auto-migration to avoid "no such table" errors
    try {
        // create shelves and categories if not exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS shelves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            note TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            note TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        )");

        // ensure columns on books
        $cols = $pdo->query("PRAGMA table_info(books)")->fetchAll(PDO::FETCH_ASSOC);
        $colNames = array_map(fn($c) => $c['name'], $cols ?: []);
        if (!in_array('shelf_id', $colNames, true)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN shelf_id INTEGER REFERENCES shelves(id) ON DELETE SET NULL");
        }
        if (!in_array('category_id', $colNames, true)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN category_id INTEGER REFERENCES categories(id) ON DELETE SET NULL");
        }
        // Ensure users table exists and seed admin if empty
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            avatar TEXT,
            perms TEXT DEFAULT '',
            is_admin INTEGER NOT NULL DEFAULT 0,
            password_hash TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        )");
        $uCount = (int)$pdo->query("SELECT COUNT(1) FROM users")->fetchColumn();
        if ($uCount === 0) {
            $username = 'admin';
            $name = 'المدير';
            $password = 'admin123';
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT OR IGNORE INTO users (username, name, is_admin, perms, password_hash) VALUES (?,?,?,?,?)');
            $stmt->execute([$username, $name, 1, '*', $hash]);
        }
    } catch (Throwable $__) {
        // ignore migration errors silently to not break page load
    }
    return $pdo;
}

function h(?string $v): string {
    return htmlspecialchars($v ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash(string $key, ?string $message = null): ?string {
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    if (isset($_SESSION['flash'][$key])) {
        $m = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $m;
    }
    return null;
}

function redirect(string $path): void {
    header('Location: ' . $path);
    exit;
}
