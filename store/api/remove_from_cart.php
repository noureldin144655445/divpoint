<?php
/**
 * حذف منتج من السلة (API)
 * المسار: store/api/remove_from_cart.php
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

// قراءة البيانات
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['product_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'بيانات غير صالحة'
    ]);
    exit;
}

$product_id = intval($data['product_id']);

try {
    // ✅ التحقق من المنتج (للتأكيد فقط)
    $stmt = $pdo->prepare("SELECT id, name FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product) {
        echo json_encode([
            'success' => false,
            'message' => 'المنتج غير موجود'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'product_id' => $product_id,
        'product_name' => $product['name'],
        'message' => 'تم حذف ' . $product['name'] . ' من السلة'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}