<?php
/**
 * تسجيل خروج العميل/الموظف من المتجر
 * المسار: store/logout.php
 * ✅ جلسة منفصلة (STORE_SESSION)
 * ✅ لا يؤثر على جلسة النظام الرئيسي
 */

// ✅ استخدام اسم جلسة منفصل
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

// ✅ حذف بيانات المتجر فقط
$_SESSION = array();

// ✅ حذف كوكي الجلسة
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ✅ تدمير الجلسة
session_destroy();

// ✅ توجيه إلى صفحة تسجيل الدخول
header('Location: login.php');
exit;