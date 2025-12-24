<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();
require_once __DIR__ . '/inc/layout.php';
$pdo = get_db();

// Handle create/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $note = trim($_POST['note'] ?? '');

    if ($name === '') {
        flash('error', 'الاسم مطلوب.');
    } else {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE borrowers SET name=?, phone=?, note=? WHERE id=?');
            $stmt->execute([$name, $phone, $note, $id]);
            flash('success', 'تم تحديث المستعير.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO borrowers (name, phone, note) VALUES (?,?,?)');
            $stmt->execute([$name, $phone, $note]);
            flash('success', 'تم إضافة مستعير جديد.');
        }
    }
    redirect('borrowers.php');
}

// Handle delete
if (($_GET['action'] ?? '') === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        try {
            $pdo->prepare('DELETE FROM borrowers WHERE id=?')->execute([$id]);
            flash('success', 'تم حذف المستعير.');
        } catch (Throwable $e) {
            flash('error', 'تعذر حذف المستعير. قد يكون لديه إعارات.');
        }
    }
    redirect('borrowers.php');
}

// Edit fetch
$edit = null;
if (($_GET['action'] ?? '') === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM borrowers WHERE id=?');
        $stmt->execute([$id]);
        $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// List with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;
$totalBorrowers = (int)$pdo->query('SELECT COUNT(*) FROM borrowers')->fetchColumn();
$totalPages = max(1, (int)ceil($totalBorrowers / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

$stmt = $pdo->prepare('SELECT * FROM borrowers ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
$stmt->execute([$perPage, $offset]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

render_header('المستعيرون');
?>
<h1>المستعيرون</h1>

<!-- Modal: Add/Edit Borrower -->
<div id="borrowerModal" class="modal-backdrop<?= $edit ? ' show' : '' ?>">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= $edit ? 'تعديل مستعير' : 'إضافة مستعير' ?></h3>
      <button class="modal-close" onclick="closeModal('borrowerModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="post" class="form-grid">
        <?php if ($edit): ?>
          <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <?php endif; ?>
        <label>الاسم*
          <input type="text" name="name" value="<?= h($edit['name'] ?? '') ?>" required>
        </label>
        <label>الهاتف
          <input type="text" name="phone" value="<?= h($edit['phone'] ?? '') ?>">
        </label>
        <label>ملاحظات
          <input type="text" name="note" value="<?= h($edit['note'] ?? '') ?>">
        </label>
        <div class="actions">
          <button class="btn" type="submit">حفظ</button>
          <button class="btn secondary" type="button" onclick="closeModal('borrowerModal')">إغلاق</button>
        </div>
      </form>
    </div>
  </div>
  </div>

<section class="card mt">
  <h2 style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <span>قائمة المستعيرين</span>
    <span class="actions" style="margin:0;">
      <button type="button" class="btn small" onclick="openModal('borrowerModal')" title="إضافة مستعير">+</button>
    </span>
  </h2>
  <div class="table-responsive">
  <table class="responsive-stack">
    <thead>
      <tr>
        <th>#</th>
        <th>الاسم</th>
        <th>الهاتف</th>
        <th>ملاحظات</th>
        <th>إجراءات</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td data-label="#"><?= (int)($offset + $i + 1) ?></td>
        <td data-label="الاسم"><?= h($r['name']) ?></td>
        <td data-label="الهاتف"><?= h($r['phone']) ?></td>
        <td data-label="ملاحظات"><?= h($r['note']) ?></td>
        <td data-label="إجراءات">
        <div class="actions">
          <a class="btn small" href="borrowers.php?action=edit&id=<?= (int)$r['id'] ?>" title="تعديل"><i class="ri-pencil-line action-icon"></i></a>
          <a class="btn small danger" href="borrowers.php?action=delete&id=<?= (int)$r['id'] ?>" onclick="return confirm('حذف هذا المستعير؟');" title="حذف"><i class="ri-delete-bin-line action-icon"></i></a>
        </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
      <tr><td colspan="5">لا يوجد مستعيرون بعد.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="actions" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap;justify-content:center">
    <?php if ($page > 1): ?>
      <a class="btn small secondary" href="borrowers.php?page=<?= (int)($page-1) ?>">السابق</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <?php if ($p === $page): ?>
        <span class="btn small" style="pointer-events:none;opacity:.9;"> <?= $p ?> </span>
      <?php else: ?>
        <a class="btn small secondary" href="borrowers.php?page=<?= $p ?>"> <?= $p ?> </a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
      <a class="btn small secondary" href="borrowers.php?page=<?= (int)($page+1) ?>">التالي</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>

