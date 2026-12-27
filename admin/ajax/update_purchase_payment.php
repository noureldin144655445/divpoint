<?php
/**
 * تحديث حالة السداد وطريقة الدفع لفواتير المشتريات
 * المسار: admin/ajax/update_purchase_payment.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$status = isset($_POST['status']) ? $_POST['status'] : 'unpaid';
$method = isset($_POST['method']) ? $_POST['method'] : 'cash';

if ($id == 0) {
    echo json_encode(['success' => false, 'message' => 'رقم الفاتورة غير صحيح']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE purchase_invoices SET payment_status = ?, payment_method = ? WHERE id = ?");
    $stmt->execute([$status, $method, $id]);
    
    echo json_encode(['success' => true, 'message' => 'تم التحديث بنجاح']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>