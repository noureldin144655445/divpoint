<?php
/**
 * تحديث السلة (API) - نسخة كاملة
 * المسار: store/api/update_cart.php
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

if (!$data || !isset($data['items']) || !is_array($data['items'])) {
    echo json_encode([
        'success' => false,
        'message' => 'بيانات غير صالحة'
    ]);
    exit;
}

try {
    $errors = [];
    $updated_items = [];
    $product_ids = array_column($data['items'], 'id');
    
    if (empty($product_ids)) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'message' => 'السلة فارغة'
        ]);
        exit;
    }
    
    // ✅ جلب جميع المنتجات دفعة واحدة
    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, price, quantity FROM products WHERE id IN ($placeholders)");
    $stmt->execute($product_ids);
    $products = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // ✅ التحقق من الكميات
    foreach ($data['items'] as $item) {
        $product_id = intval($item['id']);
        $quantity = intval($item['quantity']);
        
        if (!isset($products[$product_id])) {
            $errors[] = 'المنتج غير موجود: ' . $product_id;
            continue;
        }
        
        $product = $products[$product_id];
        
        if ($quantity <= 0) {
            $errors[] = 'الكمية يجب أن تكون أكبر من صفر لـ ' . $product['name'];
            continue;
        }
        
        if ($product['quantity'] < $quantity) {
            $errors[] = 'الكمية المتوفرة من ' . $product['name'] . ' هي ' . $product['quantity'] . ' فقط';
            continue;
        }
        
        $updated_items[] = [
            'id' => $product_id,
            'name' => $product['name'],
            'price' => floatval($product['price']),
            'quantity' => $quantity,
            'max_quantity' => intval($product['quantity']),
            'subtotal' => floatval($product['price']) * $quantity
        ];
    }
    
    if (!empty($errors)) {
        echo json_encode([
            'success' => false,
            'errors' => $errors,
            'items' => $updated_items
        ]);
        exit;
    }
    
    // ✅ حساب الإجماليات
    $subtotal = array_sum(array_column($updated_items, 'subtotal'));
    $tax = round($subtotal * 0.15, 2);
    $total = $subtotal + $tax;
    
    echo json_encode([
        'success' => true,
        'items' => $updated_items,
        'subtotal' => round($subtotal, 2),
        'tax' => $tax,
        'total' => round($total, 2),
        'count' => count($updated_items),
        'message' => 'تم تحديث السلة'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}