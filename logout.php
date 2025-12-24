<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/auth.php';

auth_logout();
flash('success', 'تم تسجيل الخروج.');
redirect('login.php');
