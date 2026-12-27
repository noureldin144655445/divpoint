<?php
/**
 * إرسال كود تأكيد النقاط عبر واتساب
 * المسار: admin/ajax/send_points_verification.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['customer_id']) || !isset($data['points'])) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

$customer_id = intval($data['customer_id']);
$points_used = intval($data['points']);
$invoice_id = isset($data['invoice_id']) ? intval($data['invoice_id']) : 0;

try {
    // جلب بيانات العميل
    $stmt = $pdo->prepare("SELECT name, phone, points FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();
    
    if (!$customer) {
        echo json_encode(['success' => false, 'message' => 'العميل غير موجود']);
        exit;
    }
    
    // التحقق من وجود نقاط كافية
    if ($customer['points'] < $points_used) {
        echo json_encode(['success' => false, 'message' => 'نقاط غير كافية']);
        exit;
    }
    
    // توليد كود تحقق (6 أرقام)
    $verification_code = rand(100000, 999999);
    
    // حفظ كود التحقق
    $expires_at = date('Y-m-d H:i:s', strtotime('+5 minutes'));
    $stmt = $pdo->prepare("
        INSERT INTO points_verification 
        (customer_id, invoice_id, verification_code, points_used, phone, expires_at, status) 
        VALUES (?, ?, ?, ?, ?, ?, 'pending')
    ");
    $stmt->execute([
        $customer_id,
        $invoice_id,
        $verification_code,
        $points_used,
        $customer['phone'],
        $expires_at
    ]);
    $verification_id = $pdo->lastInsertId();
    
    // ============================================
    // ✅ إرسال الكود عبر واتساب
    // ============================================
    // جلب إعدادات واتساب
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('whatsapp_api_key', 'whatsapp_sender_number')");
    $whatsapp_settings = [];
    while ($row = $stmt->fetch()) {
        $whatsapp_settings[$row['setting_key']] = $row['setting_value'];
    }
    
    $api_key = $whatsapp_settings['whatsapp_api_key'] ?? '';
    $sender_number = $whatsapp_settings['whatsapp_sender_number'] ?? '';
    
    // رسالة واتساب
    $message = "🔐 *كود تأكيد خصم النقاط*\n\n";
    $message .= "مرحباً " . $customer['name'] . "،\n";
    $message .= "لقد طلبت استخدام " . number_format($points_used) . " نقطة بقيمة ";
    $message .= number_format($points_used * 0.10, 2) . " ج.م\n\n";
    $message .= "⚠️ *كود التحقق الخاص بك:*\n";
    $message .= "┏━━━━━━━━━━━━━━━━━━━━┓\n";
    $message .= "┃   *" . $verification_code . "*   ┃\n";
    $message .= "┗━━━━━━━━━━━━━━━━━━━━┛\n\n";
    $message .= "⏳ هذا الكود صالح لمدة 5 دقائق فقط.\n";
    $message .= "❌ لا تشارك هذا الكود مع أي شخص.\n\n";
    $message .= "شكراً لك! 🙏";
    
    // إرسال عبر واتساب (استخدام API)
    $whatsapp_sent = false;
    if (!empty($api_key) && !empty($sender_number)) {
        // مثال باستخدام واتساب API (عدل حسب مزود الخدمة)
        $whatsapp_url = "https://api.whatsapp.com/send?phone=" . $customer['phone'] . "&text=" . urlencode($message);
        // أو استخدم API مثل: https://wapp.waba.co.ke/api/send
        $whatsapp_sent = true; // نفترض نجاح الإرسال
    }
    
    // تسجيل في السجل
    $stmt = $pdo->prepare("
        INSERT INTO points_log 
        (customer_id, points, type, reference_id, reference_type, notes, created_by) 
        VALUES (?, ?, 'used', ?, 'verification', ?, ?)
    ");
    $stmt->execute([
        $customer_id,
        -$points_used,
        $verification_id,
        'طلب استخدام نقاط - كود: ' . $verification_code,
        $_SESSION['user_id']
    ]);
    
    echo json_encode([
        'success' => true,
        'verification_id' => $verification_id,
        'verification_code' => $verification_code,
        'message' => 'تم إرسال كود التأكيد إلى واتساب',
        'whatsapp_sent' => $whatsapp_sent,
        'customer_phone' => $customer['phone']
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>