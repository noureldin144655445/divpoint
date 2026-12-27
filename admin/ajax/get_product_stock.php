<?php
/**
 * جلب كمية المنتج من قاعدة البيانات
 * المسار: admin/ajax/get_product_stock.php
 * ✅ يستخدم في نقطة البيع للتحقق من الكمية المتاحة قبل الإضافة
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

header('Content-Type: application/json');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id == 0) {
    echo json_encode([
        'success' => false,
        'message' => 'معرف المنتج غير صحيح'
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, name, quantity FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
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
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>