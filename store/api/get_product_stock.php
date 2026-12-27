<?php
/**
 * جلب كمية المنتج (API)
 * المسار: store/api/get_product_stock.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../../includes/database.php';

header('Content-Type: application/json');

$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($product_id == 0) {
    echo json_encode([
        'success' => false,
        'message' => 'معرف المنتج غير صحيح'
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, name, quantity FROM products WHERE id = ?");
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
        'id' => $product['id'],
        'name' => $product['name'],
        'quantity' => intval($product['quantity'])
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}