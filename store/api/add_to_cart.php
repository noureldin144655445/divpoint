<?php
/**
 * إضافة منتج للسلة (API)
 * المسار: store/api/add_to_cart.php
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
$quantity = isset($data['quantity']) ? intval($data['quantity']) : 1;

if ($product_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'معرف المنتج غير صحيح'
    ]);
    exit;
}

try {
    // ✅ التحقق من المنتج
    $stmt = $pdo->prepare("SELECT id, name, price, quantity FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product) {
        echo json_encode([
            'success' => false,
            'message' => 'المنتج غير موجود'
        ]);
        exit;
    }

    if ($product['quantity'] <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'هذا المنتج غير متوفر حالياً'
        ]);
        exit;
    }

    if ($product['quantity'] < $quantity) {
        echo json_encode([
            'success' => false,
            'message' => 'الكمية المتوفرة هي ' . $product['quantity'] . ' فقط'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'product' => [
            'id' => $product['id'],
            'name' => $product['name'],
            'price' => floatval($product['price']),
            'quantity' => intval($product['quantity']),
            'max_quantity' => intval($product['quantity'])
        ],
        'message' => 'تم إضافة ' . $product['name'] . ' للسلة'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}