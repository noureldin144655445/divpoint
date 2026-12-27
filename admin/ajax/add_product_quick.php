<?php
/**
 * إضافة منتج سريع من فاتورة الشراء
 * المسار: admin/ajax/add_product_quick.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['name']) || empty($data['name'])) {
    echo json_encode(['success' => false, 'message' => 'اسم المنتج مطلوب']);
    exit;
}

try {
    $name = trim($data['name']);
    $sku = isset($data['sku']) ? trim($data['sku']) : 'SKU-' . time();
    $cost = isset($data['cost']) ? floatval($data['cost']) : 0;
    $price = isset($data['price']) ? floatval($data['price']) : 0;
    $category = isset($data['category']) ? trim($data['category']) : '';
    $quantity = isset($data['quantity']) ? intval($data['quantity']) : 0;
    
    if ($cost <= 0 || $price <= 0) {
        echo json_encode(['success' => false, 'message' => 'الأسعار يجب أن تكون أكبر من صفر']);
        exit;
    }
    
    $stmt = $pdo->prepare("INSERT INTO products (name, sku, cost, price, category, quantity) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$name, $sku, $cost, $price, $category, $quantity]);
    $id = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'id' => $id,
        'message' => 'تم إضافة المنتج بنجاح'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>