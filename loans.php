<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();
require_once __DIR__ . '/inc/layout.php';
$pdo = get_db();

// Issue loan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue') {
    $book_id = (int)($_POST['book_id'] ?? 0);
    $borrower_id = (int)($_POST['borrower_id'] ?? 0);
    $due_date = trim($_POST['due_date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (!$book_id || !$borrower_id) {
        flash('error', 'اختر كتابًا ومستعيرًا.');
    } else {
        // verify book is not currently on loan
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE book_id=? AND return_date IS NULL");
        $stmt->execute([$book_id]);
        if ($stmt->fetchColumn() > 0) {
            flash('error', 'هذا الكتاب مُعار حاليًا.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO loans (book_id, borrower_id, due_date, notes) VALUES (?,?,?,?)');
            $stmt->execute([$book_id, $borrower_id, $due_date ?: null, $notes]);
            flash('success', 'تم تسجيل الإعارة.');
        }
    }
    redirect('loans.php');
}

// Return loan
if (($_GET['action'] ?? '') === 'return') {
    $loan_id = (int)($_GET['id'] ?? 0);
    if ($loan_id) {
        $pdo->prepare("UPDATE loans SET return_date = date('now') WHERE id=? AND return_date IS NULL")->execute([$loan_id]);
        flash('success', 'تم إرجاع الكتاب.');
    }
    redirect('loans.php');
}

// data for selects
$availableBooks = $pdo->query("SELECT b.* FROM books b
    WHERE b.id NOT IN (SELECT book_id FROM loans WHERE return_date IS NULL)
    ORDER BY b.title ASC")->fetchAll(PDO::FETCH_ASSOC);
$borrowers = $pdo->query('SELECT * FROM borrowers ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

// Pagination for Active Loans
$pageActive = isset($_GET['page_active']) ? max(1, (int)$_GET['page_active']) : 1;
$perPage = 10;
$offsetActive = ($pageActive - 1) * $perPage;
$activeTotal = (int)$pdo->query("SELECT COUNT(*) FROM loans l WHERE l.return_date IS NULL")->fetchColumn();
$activePages = max(1, (int)ceil($activeTotal / $perPage));
if ($pageActive > $activePages) { $pageActive = $activePages; $offsetActive = ($pageActive - 1) * $perPage; }

$stmt = $pdo->prepare("SELECT l.*, b.title, br.name FROM loans l
    JOIN books b ON b.id = l.book_id
    JOIN borrowers br ON br.id = l.borrower_id
    WHERE l.return_date IS NULL
    ORDER BY l.loan_date DESC, l.id DESC LIMIT ? OFFSET ?");
$stmt->execute([$perPage, $offsetActive]);
$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pagination for History Loans
$pageHist = isset($_GET['page_hist']) ? max(1, (int)$_GET['page_hist']) : 1;
$offsetHist = ($pageHist - 1) * $perPage;
$histTotal = (int)$pdo->query("SELECT COUNT(*) FROM loans l WHERE l.return_date IS NOT NULL")->fetchColumn();
$histPages = max(1, (int)ceil($histTotal / $perPage));
if ($pageHist > $histPages) { $pageHist = $histPages; $offsetHist = ($pageHist - 1) * $perPage; }

$stmt2 = $pdo->prepare("SELECT l.*, b.title, br.name FROM loans l
    JOIN books b ON b.id = l.book_id
    JOIN borrowers br ON br.id = l.borrower_id
    WHERE l.return_date IS NOT NULL
    ORDER BY l.return_date DESC, l.id DESC LIMIT ? OFFSET ?");
$stmt2->execute([$perPage, $offsetHist]);
$historyLoans = $stmt2->fetchAll(PDO::FETCH_ASSOC);

render_header('الإعارات');
?>
<h1>الإعارات</h1>

<!-- Modal: Issue Loan -->
<div id="loanModal" class="modal-backdrop">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">إعارة كتاب</h3>
      <button class="modal-close" onclick="closeModal('loanModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="post" class="form-grid">
        <input type="hidden" name="action" value="issue">
        <label>الكتاب
          <select name="book_id" required>
            <option value="">— اختر كتابًا متاحًا —</option>
            <?php foreach ($availableBooks as $b): ?>
              <option value="<?= (int)$b['id'] ?>"><?= h($b['title']) ?><?= $b['author'] ? ' — ' . h($b['author']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>المستعير
          <select name="borrower_id" required>
            <option value="">— اختر مستعيرًا —</option>
            <?php foreach ($borrowers as $br): ?>
              <option value="<?= (int)$br['id'] ?>"><?= h($br['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>تاريخ الاستحقاق
          <input type="date" name="due_date">
        </label>
        <label>ملاحظات
          <input type="text" name="notes" placeholder="اختياري">
        </label>
        <div class="actions">
          <button class="btn" type="submit">تسجيل الإعارة</button>
          <button class="btn secondary" type="button" onclick="closeModal('loanModal')">إغلاق</button>
        </div>
      </form>
      <?php if (!$availableBooks): ?>
        <p class="muted">لا توجد كتب متاحة. ربما جميعها مُعارة.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<section class="card mt">
  <h2 style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <span>إعارات نشطة</span>
    <span class="actions" style="margin:0;">
      <button type="button" class="btn small" onclick="openModal('loanModal')" title="إعارة كتاب">+</button>
    </span>
  </h2>
  <div class="table-responsive">
  <table class="responsive-stack">
    <thead>
      <tr>
        <th>#</th>
        <th>الكتاب</th>
        <th>المستعير</th>
        <th>تاريخ الإعارة</th>
        <th>الاستحقاق</th>
        <th>إجراءات</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($activeLoans as $i => $l): ?>
      <tr>
        <td data-label="#"><?= (int)($offsetActive + $i + 1) ?></td>
        <td data-label="الكتاب"><?= h($l['title']) ?></td>
        <td data-label="المستعير"><?= h($l['name']) ?></td>
        <td data-label="تاريخ الإعارة"><?= h($l['loan_date']) ?></td>
        <td data-label="الاستحقاق"><?= h($l['due_date']) ?></td>
        <td data-label="إجراءات">
          <a class="btn small" href="loans.php?action=return&id=<?= (int)$l['id'] ?>" onclick="return confirm('تأكيد إرجاع الكتاب؟');">إرجاع</a>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$activeLoans): ?>
      <tr><td colspan="6">لا توجد إعارات نشطة.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($activePages > 1): ?>
  <div class="actions" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap;justify-content:center">
    <?php if ($pageActive > 1): ?>
      <a class="btn small secondary" href="loans.php?page_active=<?= (int)($pageActive-1) ?>&page_hist=<?= (int)$pageHist ?>">السابق</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $activePages; $p++): ?>
      <?php if ($p === $pageActive): ?>
        <span class="btn small" style="pointer-events:none;opacity:.9;"> <?= $p ?> </span>
      <?php else: ?>
        <a class="btn small secondary" href="loans.php?page_active=<?= $p ?>&page_hist=<?= (int)$pageHist ?>"> <?= $p ?> </a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($pageActive < $activePages): ?>
      <a class="btn small secondary" href="loans.php?page_active=<?= (int)($pageActive+1) ?>&page_hist=<?= (int)$pageHist ?>">التالي</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<section class="card mt">
  <h2>سجل الإعارات</h2>
  <div class="table-responsive">
  <table class="responsive-stack">
    <thead>
      <tr>
        <th>#</th>
        <th>الكتاب</th>
        <th>المستعير</th>
        <th>الإعارة</th>
        <th>الاستحقاق</th>
        <th>الإرجاع</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($historyLoans as $i => $l): ?>
      <tr>
        <td data-label="#"><?= (int)($offsetHist + $i + 1) ?></td>
        <td data-label="الكتاب"><?= h($l['title']) ?></td>
        <td data-label="المستعير"><?= h($l['name']) ?></td>
        <td data-label="الإعارة"><?= h($l['loan_date']) ?></td>
        <td data-label="الاستحقاق"><?= h($l['due_date']) ?></td>
        <td data-label="الإرجاع"><?= h($l['return_date']) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$historyLoans): ?>
      <tr><td colspan="6">لا يوجد سجل بعد.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($histPages > 1): ?>
  <div class="actions" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap;justify-content:center">
    <?php if ($pageHist > 1): ?>
      <a class="btn small secondary" href="loans.php?page_active=<?= (int)$pageActive ?>&page_hist=<?= (int)($pageHist-1) ?>">السابق</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $histPages; $p++): ?>
      <?php if ($p === $pageHist): ?>
        <span class="btn small" style="pointer-events:none;opacity:.9;"> <?= $p ?> </span>
      <?php else: ?>
        <a class="btn small secondary" href="loans.php?page_active=<?= (int)$pageActive ?>&page_hist=<?= $p ?>"> <?= $p ?> </a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($pageHist < $histPages): ?>
      <a class="btn small secondary" href="loans.php?page_active=<?= (int)$pageActive ?>&page_hist=<?= (int)($pageHist+1) ?>">التالي</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>

