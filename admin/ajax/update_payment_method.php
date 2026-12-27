<?php
/**
 * تحديث طريقة دفع
 * المسار: admin/ajax/update_payment_method.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$data = json_decode(file_get_contents('php://input'), true);

if ($id == 0 || !$data || !isset($data['name'])) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE payment_methods SET name = ?, type = ?, account_number = ?, account_name = ?, is_active = ? WHERE id = ?");
    $stmt->execute([
        $data['name'],
        $data['type'] ?? 'other',
        $data['account'] ?? null,
        $data['accountName'] ?? null,
        $data['isActive'] ?? 1,
        $id
    ]);
    
    echo json_encode(['success' => true, 'message' => 'تم تحديث طريقة الدفع بنجاح']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>