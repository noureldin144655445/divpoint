<?php
/**
 * التحقق من كود خصم النقاط
 * المسار: admin/ajax/verify_points_code.php
 * ✅ التحقق من أن الكود يخص العميل المختار
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => '⚠️ غير مصرح']);
    exit;
}

require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => '⚠️ طريقة غير مسموحة']);
    exit;
}

$code = isset($_POST['code']) ? trim($_POST['code']) : '';
$customer_id = isset($_POST['customer_id']) ? intval($_POST['customer_id']) : 0;

// ✅ التحقق من وجود customer_id
if ($customer_id == 0) {
    echo json_encode(['success' => false, 'message' => '⚠️ الرجاء اختيار عميل أولاً']);
    exit;
}

if (empty($code) || strlen($code) != 5) {
    echo json_encode(['success' => false, 'message' => '❌ كود غير صحيح (5 أرقام)']);
    exit;
}

if (!ctype_digit($code)) {
    echo json_encode(['success' => false, 'message' => '❌ الكود يجب أن يحتوي على أرقام فقط']);
    exit;
}

try {
    // ✅ البحث عن الكود مع التحقق من customer_id
    $stmt = $pdo->prepare("
        SELECT * FROM points_verification 
        WHERE verification_code = ? 
        AND customer_id = ? 
        AND status = 'pending'
    ");
    $stmt->execute([$code, $customer_id]);
    $verification = $stmt->fetch();
    
    if (!$verification) {
        // ✅ التحقق مما إذا كان الكود موجود ولكن لعميل آخر
        $stmt = $pdo->prepare("
            SELECT customer_id, status, expires_at FROM points_verification WHERE verification_code = ?
        ");
        $stmt->execute([$code]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            if ($existing['customer_id'] != $customer_id) {
                echo json_encode(['success' => false, 'message' => '⚠️ هذا الكود يخص عميل آخر']);
            } elseif ($existing['status'] == 'verified') {
                echo json_encode(['success' => false, 'message' => '⚠️ هذا الكود تم استخدامه مسبقاً']);
            } elseif ($existing['status'] == 'expired' || strtotime($existing['expires_at']) < time()) {
                echo json_encode(['success' => false, 'message' => '⏰ هذا الكود منتهي الصلاحية']);
            } else {
                echo json_encode(['success' => false, 'message' => '❌ الكود غير صحيح']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => '❌ الكود غير صحيح']);
        }
        exit;
    }
    
    // ✅ التحقق من صلاحية الكود
    if (strtotime($verification['expires_at']) < time()) {
        $stmt = $pdo->prepare("UPDATE points_verification SET status = 'expired' WHERE id = ?");
        $stmt->execute([$verification['id']]);
        echo json_encode(['success' => false, 'message' => '⏰ هذا الكود منتهي الصلاحية']);
        exit;
    }
    
    // ✅ التحقق من أن العميل لديه نقاط كافية
    $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer_points = $stmt->fetchColumn();
    
    if ($customer_points < $verification['points_used']) {
        echo json_encode([
            'success' => false, 
            'message' => '❌ نقاط العميل غير كافية (المتاح: ' . number_format($customer_points) . ')'
        ]);
        exit;
    }
    
    // ✅ إرجاع النتيجة
    echo json_encode([
        'success' => true,
        'points_used' => (int)$verification['points_used'],
        'customer_id' => (int)$verification['customer_id'],
        'verification_id' => (int)$verification['id'],
        'message' => '✅ تم التحقق من الكود بنجاح'
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => '❌ خطأ في قاعدة البيانات: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => '❌ حدث خطأ: ' . $e->getMessage()]);
}
?>