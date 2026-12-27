<?php
/**
 * جلب منتجات السلايدر - فقط المنتجات المختارة من لوحة تحكم المتجر
 * المسار: store/api/get_slider_products.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once __DIR__ . '/../../includes/database.php';
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');
header('Cache-Control: no-cache');

$response = [
    'success' => false,
    'message' => '',
    'products' => [],
    'total' => 0
];

try {
    if (!isset($pdo)) {
        throw new Exception('خطأ في الاتصال بقاعدة البيانات');
    }

    // ✅ جلب المنتجات المختارة للظهور في السلايدر فقط
    $stmt = $pdo->query("
        SELECT p.*, 
               c.name as category_name,
               COALESCE(SUM(ii.quantity), 0) as total_sold
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN invoice_items ii ON p.id = ii.product_id
        WHERE p.show_in_store_slider = 1 AND p.quantity > 0
        GROUP BY p.id
        ORDER BY p.id DESC
    ");
    $products = $stmt->fetchAll();
    
    // ✅ إذا لم يتم اختيار أي منتج، نرسل رسالة بدلاً من عرض منتجات عشوائية
    if (empty($products)) {
        $response['message'] = 'لم يتم اختيار أي منتج للعرض في السلايدر. يرجى اختيار منتجات من لوحة التحكم.';
        echo json_encode($response);
        exit;
    }
    
    $slider_products = [];
    foreach ($products as $p) {
        $image = $p['image'] ?? 'default.jpg';
        if (empty($image) || !file_exists(__DIR__ . '/../../assets/images/products/' . $image)) {
            $image = 'default.jpg';
        }
        
        $slider_products[] = [
            'id' => intval($p['id']),
            'name' => htmlspecialchars($p['name']),
            'price' => floatval($p['price']),
            'quantity' => intval($p['quantity']),
            'image' => $image,
            'category_name' => htmlspecialchars($p['category_name'] ?? 'عام'),
            'category_id' => intval($p['category_id']),
            'total_sold' => intval($p['total_sold'] ?? 0)
        ];
    }
    
    $response['success'] = true;
    $response['products'] = $slider_products;
    $response['total'] = count($slider_products);
    $response['message'] = 'تم تحميل ' . count($slider_products) . ' منتج';
    
    echo json_encode($response);
    
} catch (PDOException $e) {
    $response['message'] = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
    echo json_encode($response);
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    echo json_encode($response);
}
?>