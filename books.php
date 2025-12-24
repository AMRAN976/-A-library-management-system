<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/auth.php';
$canManageBooks = auth_has_perm('manage_books');
auth_require_login();
$pdo = get_db();

// Handle create/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManageBooks) { flash('error', 'لا تملك صلاحية تعديل الكتب.'); redirect('books.php'); }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $year = $_POST['year'] !== '' ? (int)$_POST['year'] : null;
    $isbn = trim($_POST['isbn'] ?? '');
    // Bulk add (for multi-volume books)
    $bulkAdd = isset($_POST['bulk_add']);
    $isbnStart = trim($_POST['isbn_start'] ?? '');
    $isbnEnd = trim($_POST['isbn_end'] ?? '');
    $shelf_id = isset($_POST['shelf_id']) && $_POST['shelf_id'] !== '' ? (int)$_POST['shelf_id'] : null;
    $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;

    if ($title === '') {
        flash('error', 'العنوان مطلوب.');
    } else {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE books SET title=?, author=?, year=?, isbn=?, shelf_id=?, category_id=? WHERE id=?');
            $stmt->execute([$title, $author, $year, $isbn, $shelf_id, $category_id, $id]);
            flash('success', 'تم تحديث الكتاب.');
        } else {
            if ($bulkAdd) {
                // Validate range inputs
                $rawStart = preg_replace('/\D+/', '', $isbnStart);
                $rawEnd = preg_replace('/\D+/', '', $isbnEnd);
                if ($rawStart === '' || $rawEnd === '') {
                    flash('error', 'يرجى إدخال أول وآخر رقم ISBN بشكل صحيح.');
                } else {
                    $startNum = (int)$rawStart;
                    $endNum = (int)$rawEnd;
                    if ($startNum <= 0 || $endNum <= 0 || $startNum > $endNum) {
                        flash('error', 'نطاق ISBN غير صحيح. تأكد أن البداية أقل أو تساوي النهاية وكلاهما أرقام صحيحة.');
                    } else {
                        $maxBatch = 1000; // سلامة
                        $count = $endNum - $startNum + 1;
                        if ($count > $maxBatch) {
                            flash('error', 'عدد المجلدات كبير جدًا. الحد الأقصى: ' . $maxBatch);
                        } else {
                            try {
                                $pdo->beginTransaction();
                                $len = strlen($rawStart); // للحفاظ على نفس عدد الخانات مع أصفار بادئة إن وجدت
                                $stmt = $pdo->prepare('INSERT INTO books (title, author, year, isbn, shelf_id, category_id) VALUES (?,?,?,?,?,?)');
                                
                                $namber=0;
                                for ($n = $startNum; $n <= $endNum; $n++) {
                                  $namber++;
                                    $isbnSeq = str_pad((string)$n, $len, '0', STR_PAD_LEFT);
                                    
                                    
                                    $stmt->execute([$title." ".$namber, $author, $year, $isbnSeq, $shelf_id, $category_id]);
                                   
                                  }
                                $pdo->commit();
                                flash('success', 'تمت إضافة ' . $count . ' مجلد/مجلدات لهذا العنوان.');
                            } catch (Throwable $e) {
                                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                                flash('error', 'تعذر إضافة المجلدات. ');
                            }
                        }
                    }
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO books (title, author, year, isbn, shelf_id, category_id) VALUES (?,?,?,?,?,?)');
                $stmt->execute([$title, $author, $year, $isbn, $shelf_id, $category_id]);
                flash('success', 'تم إضافة كتاب جديد.');
            }
        }
    }
    redirect('books.php');
}

// Handle delete
if (($_GET['action'] ?? '') === 'delete') {
    if (!$canManageBooks) { flash('error', 'لا تملك صلاحية حذف الكتب.'); redirect('books.php'); }
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        try {
            $pdo->prepare('DELETE FROM books WHERE id=?')->execute([$id]);
            flash('success', 'تم حذف الكتاب.');
        } catch (Throwable $e) {
            flash('error', 'تعذر حذف الكتاب. قد يكون مرتبطًا بإعارة.');
        }
    }
    redirect('books.php');
}

// Edit fetch
$edit = null;
if (($_GET['action'] ?? '') === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM books WHERE id=?');
        $stmt->execute([$id]);
        $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Fetch filters for advanced search
$q = trim($_GET['q'] ?? '');
$isbnF = trim($_GET['isbn'] ?? '');
$yFrom = trim($_GET['year_from'] ?? '');
$yTo = trim($_GET['year_to'] ?? '');
$shelfF = ($_GET['shelf_id'] ?? '') !== '' ? (int)$_GET['shelf_id'] : null;
$catF = ($_GET['category_id'] ?? '') !== '' ? (int)$_GET['category_id'] : null;
$avail = trim($_GET['availability'] ?? ''); // '', 'available', 'onloan'

// Data for selects
$shelves = $pdo->query('SELECT * FROM shelves ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
$categories = $pdo->query('SELECT * FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

// Pagination: 10 per page
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Build WHERE with filters (to reuse for count and data queries)
$where = " WHERE 1=1";
$params = [];
if ($q !== '') { $where .= " AND (b.title LIKE ? OR b.author LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($isbnF !== '') { $where .= " AND b.isbn LIKE ?"; $params[] = "%$isbnF%"; }
if ($yFrom !== '') { $where .= " AND b.year >= ?"; $params[] = (int)$yFrom; }
if ($yTo !== '') { $where .= " AND b.year <= ?"; $params[] = (int)$yTo; }
if ($shelfF !== null) { $where .= " AND b.shelf_id = ?"; $params[] = $shelfF; }
if ($catF !== null) { $where .= " AND b.category_id = ?"; $params[] = $catF; }
if ($avail === 'available') { $where .= " AND (SELECT COUNT(1) FROM loans l2 WHERE l2.book_id=b.id AND l2.return_date IS NULL)=0"; }
if ($avail === 'onloan') { $where .= " AND (SELECT COUNT(1) FROM loans l2 WHERE l2.book_id=b.id AND l2.return_date IS NULL)>0"; }

// Total count for pagination
$countSql = "SELECT COUNT(*) FROM books b
             LEFT JOIN shelves s ON s.id=b.shelf_id
             LEFT JOIN categories c ON c.id=b.category_id" . $where;
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalBooks = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalBooks / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

// Data query with LIMIT/OFFSET
$dataSql = "SELECT b.*, s.name AS shelf_name, c.name AS category_name,
        (SELECT COUNT(1) FROM loans l WHERE l.book_id=b.id AND l.return_date IS NULL) AS on_loan
        FROM books b
        LEFT JOIN shelves s ON s.id=b.shelf_id
        LEFT JOIN categories c ON c.id=b.category_id" .
        $where .
        " ORDER BY b.created_at DESC, b.id DESC LIMIT ? OFFSET ?";
$dataParams = array_merge($params, [$perPage, $offset]);
$stmt = $pdo->prepare($dataSql);
$stmt->execute($dataParams);
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build base query string for pagination links (preserve filters)
$qs = $_GET;
unset($qs['page']);
$qsBase = http_build_query($qs);
$buildPageLink = function(int $p) use ($qsBase) {
    return 'books.php?' . ($qsBase !== '' ? $qsBase . '&' : '') . 'page=' . $p;
};

render_header('الكتب');
?>
<h1>الكتب</h1>

<!-- Filter Modal -->
<div id="filterModal" class="modal-backdrop">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">فلترة الكتب</h3>
      <button class="modal-close" onclick="closeModal('filterModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="get" class="form-grid">
        <label>بحث عام (العنوان/المؤلف)
          <input type="text" name="q" value="<?= h($q) ?>" placeholder="مثال: رواية أو اسم مؤلف">
        </label>
        <label>الرقم
          <input type="text" name="isbn" value="<?= h($isbnF) ?>">
        </label>
        <label>من سنة
          <input type="number" name="year_from" value="<?= h($yFrom) ?>">
        </label>
        <label>إلى سنة
          <input type="number" name="year_to" value="<?= h($yTo) ?>">
        </label>
        <label>الرف
          <select name="shelf_id">
            <option value="">— الكل —</option>
            <?php foreach ($shelves as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= $shelfF===$s['id']? 'selected':'' ?>><?= h($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>القسم
          <select name="category_id">
            <option value="">— الكل —</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $catF===$c['id']? 'selected':'' ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>التوفر
          <select name="availability">
            <option value="" <?= $avail===''? 'selected':'' ?>>— الكل —</option>
            <option value="available" <?= $avail==='available'? 'selected':'' ?>>متاح</option>
            <option value="onloan" <?= $avail==='onloan'? 'selected':'' ?>>مُعار</option>
          </select>
        </label>
        <div class="actions">
          <button class="btn" type="submit" onclick="closeModal('filterModal')">تطبيق البحث</button>
          <a class="btn secondary" href="books.php">إعادة الضبط</a>
        </div>
      </form>
    </div>
  </div>
  
</div>

<!-- Modal: Add/Edit Book -->
<div id="bookModal" class="modal-backdrop<?= $edit ? ' show' : '' ?>">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= $edit ? 'تعديل كتاب' : 'إضافة كتاب' ?></h3>
      <button class="modal-close" onclick="closeModal('bookModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="post" class="form-grid" id="bookForm">
        <?php if ($edit): ?>
          <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <?php endif; ?>
        <label>العنوان*
          <input type="text" name="title" value="<?= h($edit['title'] ?? '') ?>" required>
        </label>
        <label>المؤلف
          <input type="text" name="author" value="<?= h($edit['author'] ?? '') ?>">
        </label>
        <label>السنة
          <input type="number" name="year" value="<?= h($edit['year'] ?? '') ?>">
        </label>
        <?php $isEdit = !!$edit; ?>
        <?php if (!$isEdit): ?>
        <div class="full-row">
          <label style="display:flex;align-items:center;gap:8px;">
            <input type="checkbox" name="bulk_add" id="bulkAddToggle"> إضافة عدة مجلدات (من-إلى)
          </label>
        </div>
        <?php endif; ?>
        <div class="single-isbn" <?= !$edit ? '' : '' ?>>
          <label>الرقم
            <input type="text" name="isbn" id="isbnSingle" value="<?= h($edit['isbn'] ?? '') ?>">
          </label>
        </div>
        <?php if (!$isEdit): ?>
        <div class="bulk-isbn" style="display:none;">
          <label>أول رقم
            <input type="text" name="isbn_start" id="isbnStart" placeholder="مثال: 0001">
          </label>
          <label>آخر رقم
            <input type="text" name="isbn_end" id="isbnEnd" placeholder="مثال: 0010">
          </label>
        </div>
        <?php endif; ?>
        <label>الرف
          <select name="shelf_id">
            <option value="">— اختر رفًا —</option>
            <?php foreach ($shelves as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= isset($edit['shelf_id']) && $edit['shelf_id']==$s['id']? 'selected':'' ?>><?= h($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>القسم
          <select name="category_id">
            <option value="">— اختر قسمًا —</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= isset($edit['category_id']) && $edit['category_id']==$c['id']? 'selected':'' ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="actions">
          <button class="btn" type="submit">حفظ</button>
          <button class="btn secondary" type="button" onclick="closeModal('bookModal')">إغلاق</button>
        </div>
      </form>
      <script>
        (function(){
          var form = document.getElementById('bookForm');
          if (!form) return;
          var toggle = document.getElementById('bulkAddToggle');
          var singleBox = form.querySelector('.single-isbn');
          var bulkBox = form.querySelector('.bulk-isbn');
          var singleInput = document.getElementById('isbnSingle');
          var startInput = document.getElementById('isbnStart');
          var endInput = document.getElementById('isbnEnd');
          function apply(){
            var bulk = toggle && toggle.checked;
            if (singleBox) singleBox.style.display = bulk ? 'none' : '';
            if (bulkBox) bulkBox.style.display = bulk ? '' : 'none';
            if (singleInput) singleInput.required = !bulk;
            if (startInput) startInput.required = !!bulk;
            if (endInput) endInput.required = !!bulk;
          }
          if (toggle) {
            toggle.addEventListener('change', apply);
            apply();
          }
        })();
      </script>
    </div>
  </div>
</div>

<section class="card mt">
  <h2 style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <span>قائمة الكتب</span>
    <span class="actions" style="margin:0;">
      <button type="button" class="btn secondary small" onclick="openModal('filterModal')">فلتر</button>
      <?php if ($canManageBooks): ?>
      <button type="button" class="btn small" onclick="openModal('bookModal')" title="إضافة كتاب">+</button>
      <?php endif; ?>
      <a class="btn small" href="books_export.php?<?= http_build_query($_GET) ?>" target="_blank" rel="noopener">تصدير Excel</a>
    </span>
  </h2>
  <div class="table-responsive">
  <table class="responsive-stack">
    <thead>
      <tr>
        <th>#</th>
        <th>العنوان</th>
        <th>المؤلف</th>
        <th>السنة</th>
        <th>الرقم</th>
        <th>الرف</th>
        <th>القسم</th>
        <th>الحالة</th>
        <th>إجراءات</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($books as $i => $b): ?>
      <tr>
        <td data-label="#"><?= (int)($offset + $i + 1) ?></td>
        <td data-label="العنوان"><?= h($b['title']) ?></td>
        <td data-label="المؤلف"><?= h($b['author']) ?></td>
        <td data-label="السنة"><?= h($b['year']) ?></td>
        <td data-label="ISBN"><?= h($b['isbn']) ?></td>
        <td data-label="الرف"><?= h($b['shelf_name']) ?></td>
        <td data-label="القسم"><?= h($b['category_name']) ?></td>
        <td data-label="الحالة"><?= ((int)$b['on_loan']) > 0 ? 'مُعار' : 'متاح' ?></td>
        <td data-label="إجراءات">
          <div class="actions">
            <?php if ($canManageBooks): ?>
              <a class="btn small" href="books.php?action=edit&id=<?= (int)$b['id'] ?>" title="تعديل"><i class="ri-pencil-line action-icon"></i></a>
              <a class="btn small danger" href="books.php?action=delete&id=<?= (int)$b['id'] ?>" onclick="return confirm('حذف هذا الكتاب؟');" title="حذف"><i class="ri-delete-bin-line action-icon"></i></a>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$books): ?>
      <tr><td colspan="9">لا توجد نتائج.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="actions" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap;justify-content:center">
    <?php if ($page > 1): ?>
      <a class="btn small secondary" href="<?= h($buildPageLink($page - 1)) ?>" title="السابق">السابق</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <?php if ($p === $page): ?>
        <span class="btn small" style="pointer-events:none; opacity:.9;"><?= $p ?></span>
      <?php else: ?>
        <a class="btn small secondary" href="<?= h($buildPageLink($p)) ?>"><?= $p ?></a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
      <a class="btn small secondary" href="<?= h($buildPageLink($page + 1)) ?>" title="التالي">التالي</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
