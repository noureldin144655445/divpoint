<?php
/**
 * جلب بيانات العميل (API)
 * المسار: store/api/get_customer.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../../includes/database.php';

header('Content-Type: application/json');

// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'غير مصرح'
    ]);
    exit;
}

$customer_id = $_SESSION['store_customer_id'];

try {
    $stmt = $pdo->prepare("
        SELECT c.*, cs.security_question, cs.created_at as secret_created_at
        FROM customers c
        LEFT JOIN customer_secrets cs ON c.id = cs.customer_id
        WHERE c.id = ?
    ");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();

    if (!$customer) {
        echo json_encode([
            'success' => false,
            'message' => 'العميل غير موجود'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'customer' => $customer
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}