<?php
/**
 * جلب نقاط العميل (API)
 * المسار: store/api/get_points.php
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
        'message' => 'غير مصرح'
    ]);
    exit;
}

$customer_id = $_SESSION['store_customer_id'];

try {
    $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();

    if (!$customer) {
        echo json_encode([
            'success' => false,
            'message' => 'العميل غير موجود'
        ]);
        exit;
    }

    // جلب إعدادات النقاط
    $points_value = 0.10;
    $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'points_value'");
    $row = $stmt->fetch();
    if ($row) {
        $points_value = floatval($row['setting_value']);
    }

    echo json_encode([
        'success' => true,
        'points' => intval($customer['points']),
        'points_value' => $points_value,
        'points_value_currency' => $customer['points'] * $points_value
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}