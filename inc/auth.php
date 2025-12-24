<?php
require_once __DIR__ . '/config.php';

function auth_current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function auth_is_admin(): bool {
    $u = auth_current_user();
    return $u && !empty($u['is_admin']);
}

function auth_has_perm(string $perm): bool {
    $u = auth_current_user();
    if (!$u) return false;
    if (!empty($u['is_admin'])) return true;
    $perms = isset($u['perms']) ? (string)$u['perms'] : '';
    if ($perms === '*') return true;
    $list = array_filter(array_map('trim', explode(',', $perms)));
    return in_array($perm, $list, true);
}

function auth_require_login(?string $perm = null): void {
    if (!auth_current_user()) {
        flash('error', 'يرجى تسجيل الدخول.');
        redirect('login.php');
    }
    if ($perm !== null && !auth_has_perm($perm)) {
        flash('error', 'ليست لديك صلاحية للوصول إلى هذه الصفحة.');
        redirect('index.php');
    }
}

function auth_login(string $username, string $password): bool {
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && password_verify($password, $user['password_hash'])) {
        // Avoid exposing password hash in session
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        return true;
    }
    return false;
}

function auth_logout(): void {
    unset($_SESSION['user']);
}
