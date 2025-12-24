<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

function render_header(string $title = APP_NAME): void {
    $base = BASE_URL;
    $cur = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $active = function(string $file) use ($cur) { return $cur === $file ? 'nav-link active' : 'nav-link'; };

    $u = auth_current_user();
    $displayName = $u['name'] ?? 'غير مسجل';
    $avatar = $u['avatar'] ?? '';
    // Normalize potential backslashes to forward slashes (Windows paths)
    if ($avatar) { $avatar = str_replace('\\', '/', $avatar); }
    // Build absolute avatar URL if relative
    $avatarUrl = '';
    if ($avatar) {
        if (preg_match('/^https?:\/\//', $avatar) || substr($avatar, 0, 1) === '/') {
            $avatarUrl = $avatar;
        } else {
            $avatarUrl = rtrim($base, '/') . '/' . ltrim($avatar, '/');
        }
    }
    $initial = function(string $name) { return function_exists('mb_substr') ? mb_substr($name, 0, 1) : substr($name, 0, 1); };
    $usersLink = auth_is_admin() ? '<a href="' . $base . '/users.php" class="' . $active('users.php') . '">المستخدمون</a>' : '';
    $authLinks = $u
        ? '<a class="nav-link" href="' . $base . '/profile.php" title="حسابي">حسابي</a>'
          . '<a class="nav-link" href="' . $base . '/logout.php" title="خروج" aria-label="خروج"><i class="ri-logout-box-r-line"></i></a>'
        : '<a class="nav-link" href="' . $base . '/login.php">دخول</a>';
    $hideChrome = !$u || $cur === 'login.php';
    $headerTag = '<header class="topbar"' . ($hideChrome ? ' style="display:none"' : '') . '>';

    echo "<!DOCTYPE html>
    \n<html lang=\"ar\" dir=\"rtl\">
    \n<head>\n
    <meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title>" . h($title) . "</title>\n<link rel=\"stylesheet\" href=\"{$base}/assets/style.css\">\n<link href=\"https://cdn.jsdelivr.net/npm/remixicon@2.5.0/fonts/remixicon.css\" rel=\"stylesheet\">\n<script>(function(){try{var t=localStorage.getItem('theme');if(t){document.documentElement.setAttribute('data-theme',t);}}catch(e){}})();</script>\n</head>\n<body>\n";

    // Use single-column layout when chrome is hidden (login page)
    $appClass = $hideChrome ? 'app no-chrome' : 'app';
    echo '<div class="' . $appClass . '"><div class="sidebar-backdrop"></div>';

    if (!$hideChrome) {
        // Build sidebar links based on permissions
        $navLinks = '';
        $navLinks .= '<a href="' . $base . '/index.php" class="' . $active('index.php') . '">لوحة التحكم</a>';
        if (auth_has_perm('manage_books')) {
            $navLinks .= '<a href="' . $base . '/books.php" class="' . $active('books.php') . '">الكتب</a>';
        }
        if (auth_has_perm('manage_shelves')) {
            $navLinks .= '<a href="' . $base . '/shelves.php" class="' . $active('shelves.php') . '">الأرفف</a>';
        }
        if (auth_has_perm('manage_categories')) {
            $navLinks .= '<a href="' . $base . '/categories.php" class="' . $active('categories.php') . '">الأقسام</a>';
        }
        if (auth_has_perm('manage_borrowers')) {
            $navLinks .= '<a href="' . $base . '/borrowers.php" class="' . $active('borrowers.php') . '">المستعيرون</a>';
        }
        if (auth_has_perm('manage_loans')) {
            $navLinks .= '<a href="' . $base . '/loans.php" class="' . $active('loans.php') . '">الإعارات</a>';
        }
        // Admin-only links
        if (auth_is_admin()) {
            $navLinks .= $usersLink;
            $navLinks .= '<a href="' . $base . '/init_db.php" onclick="return confirm(\'تهيئة/ترقية قاعدة البيانات؟\');" class="nav-link">تهيئة القاعدة</a>';
        }

        echo "\n  <aside class=\"sidebar\">\n    <div class=\"sidebar-brand\"><a href=\"{$base}/index.php\" class=\"brand\">" . h(APP_NAME) . "</a></div>\n    <nav class=\"sidebar-nav\">\n      " . $navLinks . "\n    </nav>\n    <div class=\"sidebar-footer\">&copy; " . date('Y') . "</div>\n  </aside>";

        // Topbar
        echo "\n  <div class=\"content\">\n    <header class=\"topbar\">\n      <div class=\"topbar-actions\">\n        <div class=\"left-group\" style=\"display:flex;align-items:center;gap:10px;\">\n          <button id=\"sidebarToggle\" class=\"icon-btn\" aria-label=\"فتح/إغلاق القائمة\"><i class=\"ri-menu-line\"></i></button>\n   <a class='nav-link' href='profile.php'>       <div class=\"user-info\">" . (
                $avatarUrl
                    ? '<img src="' . h(str_replace('\\', '/', $avatarUrl)) . '" alt=\"assets/avatars/" style=\"width:28px;height:28px;border-radius:50%;object-fit:cover;\">'
                    : '<span class=\"avatar-fallback\">' . h($initial($displayName)) . '</span>'
            ) . "<span class=\"user-name\">" . h($displayName) . "</span></div>\n      </a>\n  </div>\n        
            <button id=\"themeToggle\" class=\"icon-btn\" aria-label=\"تبديل الوضع\"><i id=\"themeIcon\" class=\"ri-moon-line\"></i></button>\n      
              <div style=\"display:flex;align-items:center;gap:8px;margin-inline-start:10px;\">" . $authLinks . "</div>\n      </div>\n    </header>";
    } else {
        // Content container without chrome (for login or unauthenticated)
        echo "\n  <div class=\"content\">";

    // Main start
    echo "\n    <main class=\"page\">";
    

    if ($msg = flash('success')) { echo '<div class="alert success">' . h($msg) . '</div>'; }
    if ($msg = flash('error')) { echo '<div class="alert error">' . h($msg) . '</div>'; }
}
}
function render_footer(): void {
    $base = BASE_URL;
    // Cache-bust app.js to ensure latest behavior is loaded by the browser
    $appPath = __DIR__ . '/../assets/app.js';
    $ver = @file_exists($appPath) ? (string)@filemtime($appPath) : (string)time();
    echo "</main>\n  </div>\n</div>\n<script src=\"{$base}/assets/app.js?v={$ver}\"></script>\n</body>\n</html>";
}
