<?php
/**
 * إضافة رصيد لطريقة دفع
 * المسار: admin/ajax/add_payment_balance.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$method_id = isset($_POST['method_id']) ? intval($_POST['method_id']) : 0;
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
$notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

if ($method_id == 0 || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // تحديث الرصيد
    $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?");
    $stmt->execute([$method_id, $amount, $amount]);
    
    // تسجيل الحركة
    $stmt = $pdo->prepare("INSERT INTO payment_transactions (payment_method_id, amount, type, notes, created_by) VALUES (?, ?, 'deposit', ?, ?)");
    $stmt->execute([$method_id, $amount, $notes, $_SESSION['user_id']]);
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'تم إيداع المبلغ بنجاح'
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>