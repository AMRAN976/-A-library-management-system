<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/layout.php';

auth_require_login();
$pdo = get_db();
$user = auth_current_user();

$uploadDir = __DIR__ . '/assets/avatars';
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0777, true); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $avatarPath = null;

    if ($name === '') {
        flash('error', 'الاسم مطلوب.');
    } else {
        if (!empty($_FILES['avatar']['name']) && is_uploaded_file($_FILES['avatar']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
            $safe = 'u' . (int)$user['id'] . '_' . time();
            $file = $safe . ($ext ? ('.' . $ext) : '');
            $dest = $uploadDir . '/' . $file;
            if (@move_uploaded_file($_FILES['avatar']['tmp_name'], $dest)) {
                $avatarPath = 'assets/avatars/' . $file;
            }
        }
        $fields = ['name = ?'];
        $args = [$name];
        if ($avatarPath) { $fields[] = 'avatar = ?'; $args[] = $avatarPath; }
        if ($password !== '') { $fields[] = 'password_hash = ?'; $args[] = password_hash($password, PASSWORD_DEFAULT); }
        $args[] = (int)$user['id'];
        $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        // refresh session
        $q = $pdo->prepare('SELECT id, username, name, avatar, perms, is_admin, created_at FROM users WHERE id = ?');
        $q->execute([(int)$user['id']]);
        $_SESSION['user'] = $q->fetch(PDO::FETCH_ASSOC);
        flash('success', 'تم تحديث الحساب.');
        redirect('profile.php');
    }
}

render_header('حسابي');
$user = auth_current_user();
?>
<h1>حسابي</h1>
<section class="card">
  <form method="post" class="form-grid" enctype="multipart/form-data" style="max-width:520px">
    <div>
      <?php if (!empty($user['avatar'])): ?>
        <img src="<?= h($user['avatar']) ?>" alt="" style="width:64px;height:64px;border-radius:50%;object-fit:cover;">
      <?php endif; ?>
    </div>
    <label>الاسم*
      <input type="text" name="name" value="<?= h($user['name'] ?? '') ?>" required>
    </label>
    <label>الصورة (اختياري)
      <input type="file" name="avatar" accept="image/*">
    </label>
    <label>كلمة المرور الجديدة (اختياري)
      <input type="password" name="password" autocomplete="new-password" placeholder="اتركه فارغًا لعدم التغيير">
    </label>
    <div class="actions">
      <button class="btn" type="submit">حفظ</button>
      <a class="btn secondary" href="index.php">رجوع</a>
    </div>
  </form>
</section>
<?php render_footer(); ?>
