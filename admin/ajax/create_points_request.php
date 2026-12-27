<?php
/**
 * إنشاء طلب خصم نقاط
 * المسار: admin/ajax/create_points_request.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$customer_id = $input['customer_id'] ?? 0;
$points_used = intval($input['points_used'] ?? 0);
$invoice_id = $input['invoice_id'] ?? null;
$notes = $input['notes'] ?? 'طلب خصم نقاط';

if (!$customer_id || $points_used <= 0) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير مكتملة']);
    exit;
}

// جلب بيانات العميل
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    echo json_encode(['success' => false, 'message' => 'العميل غير موجود']);
    exit;
}

if ($customer['points'] < $points_used) {
    echo json_encode(['success' => false, 'message' => 'نقاط غير كافية']);
    exit;
}

// توليد كود عشوائي
$code = str_pad(random_int(100000, 999999), 6, '0');

// إنشاء طلب في قاعدة البيانات
$stmt = $pdo->prepare("
    INSERT INTO points_verification 
    (customer_id, invoice_id, verification_code, points_used, phone, status, expires_at) 
    VALUES (?, ?, ?, ?, ?, 'pending', DATE_ADD(NOW(), INTERVAL 15 MINUTE))
");
$stmt->execute([
    $customer_id,
    $invoice_id,
    $code,
    $points_used,
    $customer['phone']
]);

$verification_id = $pdo->lastInsertId();

if ($verification_id) {
    echo json_encode([
        'success' => true,
        'verification_id' => $verification_id,
        'message' => 'تم إنشاء طلب الخصم بنجاح',
        'portal_url' => '../points_portal.php'
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'فشل إنشاء الطلب']);
}