<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';
auth_require_login();
require_once __DIR__ . '/inc/layout.php';

render_header('لوحة التحكم - إدارة المكتبة المنزلية');
?>
  <h1>إدارة المكتبة المنزلية</h1>
  <p style="margin: 15px;">اختر قسمًا للبدء:</p>
  <div class="grid">
    <a class="tile" href="books.php">
      <h3>الكتب</h3>
      <p>إضافة/تعديل/حذف الكتب ومشاهدة القائمة.</p>
    </a>
    <a class="tile" href="borrowers.php">
      <h3>المستعيرون</h3>
      <p>إدارة أفراد الأسرة/الأصدقاء.</p>
    </a>
    <a class="tile" href="loans.php">
      <h3>الإعارات</h3>
      <p>إعارة كتاب وإرجاعه وتتبع الحالي.</p>
    </a>
    <a class="tile" href="shelves.php">
      <h3>الأرفف</h3>
      <p>إنشاء الأرفف وتنظيم الكتب حسب الرف.</p>
    </a>
    <a class="tile" href="categories.php">
      <h3>الأقسام</h3>
      <p>تصنيف الكتب ضمن أقسام (روايات، تاريخ، علوم...).</p>
    </a>
  </div>
 
<?php render_footer(); ?>
