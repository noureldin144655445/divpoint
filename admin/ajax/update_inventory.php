<?php
/**
 * تحديث المخزون
 * المسار: admin/ajax/update_inventory.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
$new_quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 0;
$notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

if ($product_id == 0) {
    echo json_encode(['success' => false, 'message' => 'معرف المنتج غير صحيح']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // جلب الكمية القديمة
    $stmt = $pdo->prepare("SELECT quantity FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $old_quantity = $stmt->fetchColumn();
    
    if ($old_quantity === false) {
        echo json_encode(['success' => false, 'message' => 'المنتج غير موجود']);
        exit;
    }
    
    // تحديث الكمية
    $stmt = $pdo->prepare("UPDATE products SET quantity = ? WHERE id = ?");
    $stmt->execute([$new_quantity, $product_id]);
    
    // تسجيل في سجل الجرد
    $stmt = $pdo->prepare("INSERT INTO inventory_logs (product_id, old_quantity, new_quantity, change_type, notes, created_by) VALUES (?, ?, ?, 'adjust', ?, ?)");
    $stmt->execute([$product_id, $old_quantity, $new_quantity, $notes, $_SESSION['user_id']]);
    
    $pdo->commit();
    
    echo json_encode(['success' => true, 'message' => 'تم تحديث المخزون بنجاح']);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>