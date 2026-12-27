<?php
/**
 * جلب محتويات السلة (API)
 * المسار: store/api/get_cart.php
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

// قراءة البيانات من الطلب
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['items']) || !is_array($data['items'])) {
    echo json_encode([
        'success' => false,
        'message' => 'بيانات غير صالحة'
    ]);
    exit;
}

try {
    $items = [];
    $subtotal = 0;
    $product_ids = array_column($data['items'], 'id');
    
    if (empty($product_ids)) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'subtotal' => 0,
            'tax' => 0,
            'total' => 0,
            'count' => 0
        ]);
        exit;
    }
    
    // ✅ جلب جميع المنتجات دفعة واحدة
    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, price, quantity FROM products WHERE id IN ($placeholders)");
    $stmt->execute($product_ids);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $products_map = [];
    foreach ($products as $p) {
        $products_map[$p['id']] = $p;
    }
    
    foreach ($data['items'] as $item) {
        $product_id = intval($item['id']);
        $quantity = intval($item['quantity']);
        
        if (!isset($products_map[$product_id])) {
            continue;
        }
        
        $product = $products_map[$product_id];
        $item_subtotal = floatval($product['price']) * $quantity;
        $subtotal += $item_subtotal;
        
        $items[] = [
            'id' => $product_id,
            'name' => $product['name'],
            'price' => floatval($product['price']),
            'quantity' => $quantity,
            'max_quantity' => intval($product['quantity']),
            'subtotal' => round($item_subtotal, 2)
        ];
    }
    
    $tax = round($subtotal * 0.15, 2);
    $total = $subtotal + $tax;
    
    echo json_encode([
        'success' => true,
        'items' => $items,
        'subtotal' => round($subtotal, 2),
        'tax' => $tax,
        'total' => round($total, 2),
        'count' => count($items)
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}