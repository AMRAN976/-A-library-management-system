<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();
require_once __DIR__ . '/inc/layout.php';
$pdo = get_db();

// Create/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : 0;
    $name = trim($_POST['name'] ?? '');
    $note = trim($_POST['note'] ?? '');
    if ($name === '') {
        flash('error', 'الاسم مطلوب.');
    } else {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE categories SET name=?, note=? WHERE id=?');
            $stmt->execute([$name, $note, $id]);
            flash('success', 'تم تحديث القسم.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO categories (name, note) VALUES (?,?)');
            $stmt->execute([$name, $note]);
            flash('success', 'تم إضافة قسم جديد.');
        }
    }
    redirect('categories.php');
}

// Delete
if (($_GET['action'] ?? '') === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        try {
            $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$id]);
            flash('success', 'تم حذف القسم.');
        } catch (Throwable $e) {
            flash('error', 'تعذر حذف القسم.');
        }
    }
    redirect('categories.php');
}

// Edit fetch
$edit = null;
if (($_GET['action'] ?? '') === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM categories WHERE id=?');
        $stmt->execute([$id]);
        $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// List with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;
$totalCats = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$totalPages = max(1, (int)ceil($totalCats / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

$stmt = $pdo->prepare("SELECT c.*, (SELECT COUNT(1) FROM books b WHERE b.category_id=c.id) AS book_count
                       FROM categories c ORDER BY name ASC LIMIT ? OFFSET ?");
$stmt->execute([$perPage, $offset]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

render_header('الأقسام');
?>
<h1>الأقسام</h1>

<!-- Modal: Add/Edit Category -->
<div id="categoryModal" class="modal-backdrop<?= $edit ? ' show' : '' ?>">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= $edit ? 'تعديل قسم' : 'إضافة قسم' ?></h3>
      <button class="modal-close" onclick="closeModal('categoryModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="post" class="form-grid">
        <?php if ($edit): ?>
          <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <?php endif; ?>
        <label>الاسم*
          <input type="text" name="name" value="<?= h($edit['name'] ?? '') ?>" required>
        </label>
        <label>ملاحظات
          <input type="text" name="note" value="<?= h($edit['note'] ?? '') ?>">
        </label>
        <div class="actions">
          <button class="btn" type="submit">حفظ</button>
          <button class="btn secondary" type="button" onclick="closeModal('categoryModal')">إغلاق</button>
        </div>
      </form>
    </div>
  </div>
</div>

<section class="card mt">
  <h2 style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <span>قائمة الأقسام</span>
    <span class="actions" style="margin:0;">
      <button type="button" class="btn small" onclick="openModal('categoryModal')">إضافة قسم</button>
    </span>
  </h2>
  <div class="table-responsive">
  <table class="responsive-stack">
    <thead>
      <tr>
        <th>#</th>
        <th>الاسم</th>
        <th>عدد الكتب</th>
        <th>ملاحظات</th>
        <th>إجراءات</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td data-label="#"><?= (int)($offset + $i + 1) ?></td>
        <td data-label="الاسم"><?= h($r['name']) ?></td>
        <td data-label="عدد الكتب"><?= (int)$r['book_count'] ?></td>
        <td data-label="ملاحظات"><?= h($r['note']) ?></td>
        <td data-label="إجراءات">
          <div class="actions">
            <a class="btn small" href="categories.php?action=edit&id=<?= (int)$r['id'] ?>"><i class="ri-pencil-line action-icon"></i></a>
            <a class="btn small danger" href="categories.php?action=delete&id=<?= (int)$r['id'] ?>" onclick="return confirm('حذف هذا القسم؟ سيُزال الربط من الكتب فقط.');"><i class="ri-delete-bin-line action-icon"></i></a>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
      <tr><td colspan="5">لا توجد أقسام بعد.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="actions" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap;justify-content:center">
    <?php if ($page > 1): ?>
      <a class="btn small secondary" href="categories.php?page=<?= (int)($page-1) ?>">السابق</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <?php if ($p === $page): ?>
        <span class="btn small" style="pointer-events:none;opacity:.9;"> <?= $p ?> </span>
      <?php else: ?>
        <a class="btn small secondary" href="categories.php?page=<?= $p ?>"> <?= $p ?> </a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
      <a class="btn small secondary" href="categories.php?page=<?= (int)($page+1) ?>">التالي</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>

