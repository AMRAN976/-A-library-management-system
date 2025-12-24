<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();
require_once __DIR__ . '/inc/layout.php';

$pdo = get_db();

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS books (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        author TEXT,
        year INTEGER,
        isbn TEXT,
        created_at TEXT DEFAULT (datetime('now'))
    )");

    // New: shelves and categories tables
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

    // Add columns to books if missing
    $cols = $pdo->query("PRAGMA table_info(books)")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_map(fn($c) => $c['name'], $cols);
    if (!in_array('shelf_id', $colNames, true)) {
        $pdo->exec("ALTER TABLE books ADD COLUMN shelf_id INTEGER REFERENCES shelves(id) ON DELETE SET NULL");
    }
    if (!in_array('category_id', $colNames, true)) {
        $pdo->exec("ALTER TABLE books ADD COLUMN category_id INTEGER REFERENCES categories(id) ON DELETE SET NULL");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS borrowers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        phone TEXT,
        note TEXT,
        created_at TEXT DEFAULT (datetime('now'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS loans (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        book_id INTEGER NOT NULL,
        borrower_id INTEGER NOT NULL,
        loan_date TEXT NOT NULL DEFAULT (date('now')),
        due_date TEXT,
        return_date TEXT,
        notes TEXT,
        FOREIGN KEY(book_id) REFERENCES books(id) ON DELETE CASCADE,
        FOREIGN KEY(borrower_id) REFERENCES borrowers(id) ON DELETE CASCADE
    )");

    // Users and auth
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

    // Seed default admin if no users exist
    $count = (int)$pdo->query("SELECT COUNT(1) FROM users")->fetchColumn();
    if ($count === 0) {
        $username = 'admin';
        $name = 'المدير';
        $password = 'admin123';
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (username, name, is_admin, perms, password_hash) VALUES (?,?,?,?,?)');
        $stmt->execute([$username, $name, 1, '*', $hash]);
    }

    flash('success', 'تم تهيئة قاعدة البيانات بنجاح.');
} catch (Throwable $e) {
    flash('error', 'حدث خطأ أثناء التهيئة: ' . $e->getMessage());
}

redirect('index.php');
