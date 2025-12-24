<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/layout.php';

auth_require_login();
if (!auth_is_admin()) { flash('error', 'تتطلب هذه الصفحة صلاحية المدير.'); redirect('index.php'); }

$pdo = get_db();
$uploadDir = __DIR__ . '/assets/avatars';
$uploadUrl = BASE_URL . '/assets/avatars';
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0777, true); }

// Handle create/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create' || $action === 'update') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $username = trim($_POST['username'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $perms = trim($_POST['perms'] ?? '');
        $is_admin = ($perms === '*') ? 1 : 0;
        $password = trim($_POST['password'] ?? '');

        if ($username === '' || $name === '') {
            flash('error', 'يرجى إدخال اسم المستخدم والاسم.');
        } else {
            // Handle avatar upload
            $avatarPath = null;
            if (!empty($_FILES['avatar']['name']) && is_uploaded_file($_FILES['avatar']['tmp_name'])) {
                $ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $username) . '_' . time();
                $file = $safe . ($ext ? ('.' . strtolower($ext)) : '');
                $dest = $uploadDir . '/' . $file;
                if (@move_uploaded_file($_FILES['avatar']['tmp_name'], $dest)) {
                    $avatarPath = 'assets/avatars/' . $file;
                }
            }

            try {
                if ($action === 'create') {
                    if ($password === '') { flash('error', 'يرجى تعيين كلمة مرور.'); }
                    else {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare('INSERT INTO users (username, name, avatar, perms, is_admin, password_hash) VALUES (?,?,?,?,?,?)');
                        $stmt->execute([$username, $name, $avatarPath, $perms, $is_admin, $hash]);
                        flash('success', 'تم إضافة المستخدم.');
                    }
                } else { // update
                    // Build dynamic update
                    $fields = ['username = ?', 'name = ?', 'perms = ?', 'is_admin = ?'];
                    $args = [$username, $name, $perms, $is_admin];
                    if ($avatarPath) { $fields[] = 'avatar = ?'; $args[] = $avatarPath; }
                    if ($password !== '') { $fields[] = 'password_hash = ?'; $args[] = password_hash($password, PASSWORD_DEFAULT); }
                    $args[] = $id;
                    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($args);
                    // If editing current logged-in admin, refresh session
                    if (!empty($_SESSION['user']) && (int)$_SESSION['user']['id'] === $id) {
                        $u = $pdo->prepare('SELECT id, username, name, avatar, perms, is_admin, created_at FROM users WHERE id=?');
                        $u->execute([$id]);
                        $_SESSION['user'] = $u->fetch(PDO::FETCH_ASSOC);
                    }
                    flash('success', 'تم تحديث المستخدم.');
                }
            } catch (Throwable $e) {
                flash('error', 'خطأ: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            if (!empty($_SESSION['user']) && (int)$_SESSION['user']['id'] === $id) {
                flash('error', 'لا يمكن حذف المستخدم الحالي.');
            } else {
                $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                flash('success', 'تم حذف المستخدم.');
            }
        }
    }
    redirect('users.php');
}

// Editing
$edit = null;
if (($_GET['action'] ?? '') === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?');
        $stmt->execute([$id]);
        $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

$users = $pdo->query('SELECT id, username, name, avatar, perms, is_admin, created_at FROM users ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);

render_header('المستخدمون');
?>
<h1>المستخدمون</h1>
<section class="card mt">
  <h2 style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <span>إدارة المستخدمين</span>
    <span class="actions" style="margin:0;">
      <button type="button" class="btn small" onclick="openModal('userModal')">مستخدم جديد</button>
    </span>
  </h2>
  <div class="table-responsive">
    <table class="responsive-stack">
      <thead>
        <tr>
          <th>#</th>
          <th>اسم المستخدم</th>
          <th>الاسم</th>
          <th>صلاحيات</th>
          <th>مدير</th>
          <th>إجراءات</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td data-label="#"><?= (int)$u['id'] ?></td>
          <td data-label="اسم المستخدم">
            <?php if (!empty($u['avatar'])): ?>
              <img src="<?= h($u['avatar']) ?>" alt="" style="width:22px;height:22px;border-radius:50%;object-fit:cover;vertical-align:middle;">
            <?php endif; ?>
            <?= h($u['username']) ?>
          </td>
          <td data-label="الاسم"><?= h($u['name']) ?></td>
          <td data-label="صلاحيات"><?= $u['is_admin'] ? 'الكل (*)' : h($u['perms'] ?: '-') ?></td>
          <td data-label="مدير"><?= $u['is_admin'] ? 'نعم' : 'لا' ?></td>
          <td data-label="إجراءات">
            <div class="actions">
              <a class="btn small" href="users.php?action=edit&id=<?= (int)$u['id'] ?>"><i class="ri-pencil-line action-icon"></i></a>
              <form method="post" style="display:inline" onsubmit="return confirm('حذف هذا المستخدم؟');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn small danger" type="submit"><i class="ri-delete-bin-line action-icon"></i></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$users): ?>
        <tr><td colspan="6">لا يوجد مستخدمون.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<div id="userModal" class="modal-backdrop<?= $edit ? ' show' : '' ?>">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= $edit ? 'تعديل مستخدم' : 'مستخدم جديد' ?></h3>
      <button class="modal-close" onclick="closeModal('userModal')">✕</button>
    </div>
    <div class="modal-body">
      <form method="post" class="form-grid" enctype="multipart/form-data">
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <label>اسم المستخدم*
          <input type="text" name="username" value="<?= h($edit['username'] ?? '') ?>" required>
        </label>
        <label>الاسم*
          <input type="text" name="name" value="<?= h($edit['name'] ?? '') ?>" required>
        </label>
        <label>الصورة (اختياري)
          <input type="file" name="avatar" accept="image/*">
        </label>
        <?php
          // Define available permissions once for UI (extend as needed)
          $allPerms = [
            'manage_books' => 'إدارة الكتب',
            'manage_loans' => 'إدارة الإعارات',
            'manage_shelves' => 'إدارة الأرفف',
            'manage_categories' => 'إدارة الأقسام',
            'manage_borrowers' => 'إدارة المستعيرين',
          ];
          $rawPerms = trim((string)($edit['perms'] ?? ''));
          $selectedPerms = $rawPerms === '*' ? ['*'] : array_filter(array_map('trim', $rawPerms !== '' ? explode(',', $rawPerms) : []));
        ?>
        <div class="form-row">
          <label style="display:block">الصلاحيات</label>
          <div class="perm-dropdown" id="permDropdown" style="position:relative;max-width:420px;">
            <input type="hidden" name="perms" id="permsInput" value="<?= h($rawPerms) ?>">
            <button type="button" id="permToggle" class="btn secondary" style="width:100%;display:flex;align-items:center;justify-content:space-between;">
              <span id="permSummary">
                <?php if ($rawPerms === '*'): ?>كل الصلاحيات (*)<?php elseif (!empty($selectedPerms)): ?>
                  <?= h(implode(', ', array_map(fn($k) => $allPerms[$k] ?? $k, $selectedPerms))) ?>
                <?php else: ?>اختر الصلاحيات<?php endif; ?>
              </span>
              <i class="ri-arrow-down-s-line"></i>
            </button>
            <div id="permMenu" class="card" style="position:absolute;inset-inline:0;z-index:9999;margin-top:6px;display:none;padding:10px 10px 14px 10px;max-height:50vh;overflow:auto;box-sizing:border-box;">
              <div style="display:grid;gap:6px;">
                <label style="display:flex;align-items:center;gap:8px;">
                  <input type="checkbox" value="*" <?= $rawPerms==='*' ? 'checked' : '' ?>> <span>كل الصلاحيات (*)</span>
                </label>
                <?php foreach ($allPerms as $k=>$label): ?>
                <label style="display:flex;align-items:center;gap:8px;">
                  <input type="checkbox" value="<?= h($k) ?>" <?= in_array($k, $selectedPerms, true) ? 'checked' : '' ?>> <span><?= h($label) ?></span>
                </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>
        <script>
          (function(){
            var root = document.getElementById('permDropdown');
            if (!root) return;
            var toggle = document.getElementById('permToggle');
            var menu = document.getElementById('permMenu');
            var input = document.getElementById('permsInput');
            var summary = document.getElementById('permSummary');

            function computePerms(){
              var boxes = menu.querySelectorAll('input[type="checkbox"]');
              var vals = [];
              var allChecked = false;
              boxes.forEach(function(b){ if (b.value === '*') { allChecked = b.checked || allChecked; }});
              if (allChecked) {
                input.value = '*';
                boxes.forEach(function(b){ if (b.value !== '*') b.checked = false; });
                summary.textContent = 'كل الصلاحيات (*)';
                return;
              }
              boxes.forEach(function(b){ if (b.value !== '*' && b.checked) vals.push(b.value); });
              input.value = vals.join(',');
              if (vals.length === 0) summary.textContent = 'اختر الصلاحيات';
              else summary.textContent = vals.map(function(k){
                var labels = <?php echo json_encode($allPerms, JSON_UNESCAPED_UNICODE); ?>;
                return labels[k] || k;
              }).join(', ');
            }

            toggle.addEventListener('click', function(){
              if (toggle.disabled) return;
              var opening = (menu.style.display === 'none' || menu.style.display === '');
              if (opening) {
                // open as fixed overlay anchored to the toggle to avoid clipping by ancestors
                var tRect = toggle.getBoundingClientRect();
                var cushion = 12; // breathing room from viewport edges
                menu.style.position = 'fixed';
                menu.style.display = 'block';
                menu.style.boxSizing = 'border-box';
                menu.style.width = Math.round(tRect.width) + 'px';
                // compute horizontal anchors (both left and right for RTL safety)
                menu.style.left = Math.round(tRect.left) + 'px';
                menu.style.right = Math.round(window.innerWidth - tRect.right) + 'px';
                // default open downward
                var spaceBelow = window.innerHeight - tRect.bottom - cushion;
                var spaceAbove = tRect.top - cushion;
                var openUp = spaceBelow < 180 && spaceAbove > spaceBelow;
                if (openUp) {
                  menu.style.top = '';
                  menu.style.bottom = Math.round(window.innerHeight - tRect.top + 6) + 'px';
                } else {
                  menu.style.bottom = '';
                  menu.style.top = Math.round(tRect.bottom + 6) + 'px';
                }
                var maxH = Math.max(150, Math.min(450, openUp ? spaceAbove : spaceBelow));
                menu.style.maxHeight = maxH + 'px';
                menu.style.overflowY = 'auto';
              } else {
                menu.style.display = 'none';
              }
            });
            document.addEventListener('click', function(e){
              if (!root.contains(e.target)) { menu.style.display = 'none'; }
            });
            menu.addEventListener('change', function(e){
              var t = e.target;
              if (t && t.type === 'checkbox') {
                if (t.value === '*') {
                  // uncheck others when * chosen
                  var others = menu.querySelectorAll('input[type="checkbox"][value!="*"]');
                  others.forEach(function(b){ b.checked = false; });
                } else {
                  // uncheck * if any specific chosen
                  var star = menu.querySelector('input[type="checkbox"][value="*"]');
                  if (star) star.checked = false;
                }
                computePerms();
              }
            });
            // Initialize summary if empty to reflect current boxes
            if (!input.value) { computePerms(); }
          })();
        </script>
        <label>كلمة المرور <?= $edit ? '(اتركها فارغة بدون تغيير)' : '*' ?>
          <input type="password" name="password" <?= $edit ? '' : 'required' ?>>
        </label>
        <div class="actions">
          <button class="btn" type="submit">حفظ</button>
          <button class="btn secondary" type="button" onclick="closeModal('userModal')">إغلاق</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php render_footer(); ?>
