<?php
/**
 * تحديث الجلسة (Refresh Session)
 * المسار: admin/ajax/refresh_session.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'غير مصرح']);
    exit;
}

// التحقق من الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'طريقة غير مسموحة']);
    exit;
}

try {
    // ============================================
    // ✅ إعادة تحميل إعدادات النظام من قاعدة البيانات
    // ============================================
    require_once '../../includes/database.php';
    
    // جلب اسم النظام والعملة من قاعدة البيانات
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('system_name', 'system_currency')");
    while ($row = $stmt->fetch()) {
        if ($row['setting_key'] == 'system_name') {
            $_SESSION['system_name'] = $row['setting_value'];
        }
        if ($row['setting_key'] == 'system_currency') {
            $_SESSION['currency'] = $row['setting_value'];
        }
    }
    
    // ✅ حذف رمز العملة من الجلسة (لو موجود)
    unset($_SESSION['currency_symbol']);
    
    // ✅ تحديث تعريف الثوابت في الجلسة
    if (!defined('SYSTEM_CURRENCY')) {
        define('SYSTEM_CURRENCY', $_SESSION['currency'] ?? 'ريال');
    }
    
    // ✅ مسح OpCache
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'تم تحديث الجلسة بنجاح',
        'system_name' => $_SESSION['system_name'] ?? 'نظام المبيعات',
        'currency' => $_SESSION['currency'] ?? 'ريال'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>