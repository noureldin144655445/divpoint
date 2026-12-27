<?php
/**
 * التحقق من كود تأكيد النقاط
 * المسار: admin/ajax/verify_points.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['verification_code']) || !isset($data['invoice_id'])) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

$verification_code = trim($data['verification_code']);
$invoice_id = intval($data['invoice_id']);

try {
    // البحث عن كود التحقق
    $stmt = $pdo->prepare("
        SELECT * FROM points_verification 
        WHERE invoice_id = ? 
        AND verification_code = ? 
        AND status = 'pending'
        AND expires_at > NOW()
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$invoice_id, $verification_code]);
    $verification = $stmt->fetch();
    
    if (!$verification) {
        echo json_encode(['success' => false, 'message' => 'كود غير صالح أو منتهي الصلاحية']);
        exit;
    }
    
    // تحديث حالة الكود
    $stmt = $pdo->prepare("
        UPDATE points_verification 
        SET status = 'verified', verified_at = NOW() 
        WHERE id = ?
    ");
    $stmt->execute([$verification['id']]);
    
    // خصم النقاط من العميل
    $stmt = $pdo->prepare("
        UPDATE customers 
        SET points = points - ? 
        WHERE id = ?
    ");
    $stmt->execute([$verification['points_used'], $verification['customer_id']]);
    
    // تسجيل في سجل النقاط
    $stmt = $pdo->prepare("
        INSERT INTO points_log 
        (customer_id, points, type, reference_id, reference_type, notes, created_by) 
        VALUES (?, ?, 'used', ?, 'invoice', ?, ?)
    ");
    $stmt->execute([
        $verification['customer_id'],
        -$verification['points_used'],
        $invoice_id,
        'تم خصم النقاط بعد تأكيد الكود',
        $_SESSION['user_id']
    ]);
    
    echo json_encode([
        'success' => true,
        'points_used' => $verification['points_used'],
        'message' => 'تم تأكيد الكود وخصم النقاط بنجاح'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>