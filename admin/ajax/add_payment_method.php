<?php
/**
 * إضافة طريقة دفع
 * المسار: admin/ajax/add_payment_method.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['name'])) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO payment_methods (name, type, account_number, account_name, is_active) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        $data['name'],
        $data['type'] ?? 'other',
        $data['account'] ?? null,
        $data['accountName'] ?? null,
        $data['isActive'] ?? 1
    ]);
    
    echo json_encode(['success' => true, 'message' => 'تم إضافة طريقة الدفع بنجاح']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>