<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/layout.php';

if (auth_current_user()) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        flash('error', 'يرجى إدخال اسم المستخدم وكلمة المرور.');
    } else if (auth_login($username, $password)) {
        flash('success', 'تم تسجيل الدخول.');
        redirect('index.php');
    } else {
        flash('error', 'بيانات اعتماد غير صحيحة.');
    }
}

render_header('تسجيل الدخول');
?>
<div class="login-wrapper">
  <div class="login-hero">
    <div class="login-blob"></div>
    <div class="login-blob second"></div>
  </div>
  <div class="login-card">
    <div class="login-brand">
      <i class="ri-book-2-line"></i>
      <div class="titles">
        <h1>مرحبًا بك</h1>
        <p class="muted">سجّل الدخول لإدارة المكتبة</p>
      </div>
    </div>
    <form method="post" class="login-form" autocomplete="on">
      <label>اسم المستخدم
        <div class="input-wrap">
          <i class="ri-user-3-line"></i>
          <input type="text" name="username" placeholder="اسم المستخدم" autocomplete="username" required>
        </div>
      </label>
      <label>كلمة المرور
        <div class="input-wrap">
          <i class="ri-lock-2-line"></i>
          <input type="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
        </div>
      </label>
      <div class="login-actions">
        <button class="btn" type="submit">دخول</button>
        <a class="btn secondary" href="index.php">الصفحة الرئيسية</a>
      </div>
      <div class="login-hint muted">تلميح: المسؤول الافتراضي admin / admin123</div>
    </form>
  </div>
  <div class="login-footer muted">
    &copy; <?= date('Y') ?> إدارة المكتبة المنزلية
  </div>
  
</div>
<script>
  // Fallback auto-dismiss for login page alerts
  (function(){
    function schedule(el){
      if (!el || el.dataset.autodismiss === '1') return;
      el.dataset.autodismiss = '1';
      setTimeout(function(){
        try {
          el.style.transition = el.style.transition ? el.style.transition + ', opacity .4s ease' : 'opacity .4s ease';
          el.style.opacity = '0';
          setTimeout(function(){ if (el && el.parentNode) el.parentNode.removeChild(el); }, 450);
        } catch(e){}
      }, 5000);
    }
    try {
      document.querySelectorAll('.alert').forEach(schedule);
    } catch(e){}
  })();
</script>
<?php render_footer(); ?>
