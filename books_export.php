<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();

$pdo = get_db();

// Collect filters (same as books.php)
$q = trim($_GET['q'] ?? '');
$isbnF = trim($_GET['isbn'] ?? '');
$yFrom = trim($_GET['year_from'] ?? '');
$yTo = trim($_GET['year_to'] ?? '');
$shelfF = ($_GET['shelf_id'] ?? '') !== '' ? (int)$_GET['shelf_id'] : null;
$catF = ($_GET['category_id'] ?? '') !== '' ? (int)$_GET['category_id'] : null;
$avail = trim($_GET['availability'] ?? ''); // '', 'available', 'onloan'

$sql = "SELECT b.*, s.name AS shelf_name, c.name AS category_name,
        (SELECT COUNT(1) FROM loans l WHERE l.book_id=b.id AND l.return_date IS NULL) AS on_loan
        FROM books b
        LEFT JOIN shelves s ON s.id=b.shelf_id
        LEFT JOIN categories c ON c.id=b.category_id
        WHERE 1=1";
$params = [];
if ($q !== '') { $sql .= " AND (b.title LIKE ? OR b.author LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($isbnF !== '') { $sql .= " AND b.isbn LIKE ?"; $params[] = "%$isbnF%"; }
if ($yFrom !== '') { $sql .= " AND b.year >= ?"; $params[] = (int)$yFrom; }
if ($yTo !== '') { $sql .= " AND b.year <= ?"; $params[] = (int)$yTo; }
if ($shelfF !== null) { $sql .= " AND b.shelf_id = ?"; $params[] = $shelfF; }
if ($catF !== null) { $sql .= " AND b.category_id = ?"; $params[] = $catF; }
if ($avail === 'available') { $sql .= " AND (SELECT COUNT(1) FROM loans l2 WHERE l2.book_id=b.id AND l2.return_date IS NULL)=0"; }
if ($avail === 'onloan') { $sql .= " AND (SELECT COUNT(1) FROM loans l2 WHERE l2.book_id=b.id AND l2.return_date IS NULL)>0"; }
$sql .= " ORDER BY b.created_at DESC, b.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Output CSV (Excel-compatible). We'll use UTF-8 with BOM so Excel detects encoding correctly.
$filename = 'books_export_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// UTF-8 BOM
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
// Header row (Arabic labels)
fputcsv($out, [
    '#', 'العنوان', 'المؤلف', 'السنة', 'ISBN', 'الرف', 'القسم', 'الحالة'
]);

foreach ($rows as $b) {
    $status = ((int)$b['on_loan']) > 0 ? 'مُعار' : 'متاح';
    fputcsv($out, [
        (int)$b['id'],
        (string)($b['title'] ?? ''),
        (string)($b['author'] ?? ''),
        (string)($b['year'] ?? ''),
        (string)($b['isbn'] ?? ''),
        (string)($b['shelf_name'] ?? ''),
        (string)($b['category_name'] ?? ''),
        $status,
    ]);
}

fclose($out);
exit;
