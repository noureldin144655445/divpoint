<?php
/**
 * إفراغ السلة (API)
 * المسار: store/api/clear_cart.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'الرجاء تسجيل الدخول أولاً',
        'redirect' => 'login.php'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'تم إفراغ السلة'
]);