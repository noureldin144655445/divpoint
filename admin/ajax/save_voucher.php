<?php
/**
 * حفظ سند (قبض/صرف) مع تحديث الرصيد والفاتورة
 * المسار: admin/ajax/save_voucher.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['type']) || !isset($data['amount']) || $data['amount'] <= 0) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $user_id = $_SESSION['user_id'];
    $type = $data['type']; // receipt / payment
    $party_type = isset($data['party_type']) ? $data['party_type'] : 'customer'; // customer / supplier / party
    $party_id = isset($data['party_id']) ? $data['party_id'] : null;
    $amount = round(floatval($data['amount']), 2);
    $payment_method_id = isset($data['payment_method_id']) ? intval($data['payment_method_id']) : 1;
    $notes = isset($data['notes']) ? trim($data['notes']) : '';
    $date = isset($data['date']) ? $data['date'] : date('Y-m-d');
    $invoice_id = isset($data['invoice_id']) ? intval($data['invoice_id']) : null;
    
    // التحقق من وجود طريقة الدفع
    $stmt = $pdo->prepare("SELECT id, name FROM payment_methods WHERE id = ?");
    $stmt->execute([$payment_method_id]);
    $payment_method = $stmt->fetch();
    
    if (!$payment_method) {
        $payment_method_id = 1; // كاش افتراضي
    }
    
    $voucher_no = generateVoucherNo($type == 'receipt' ? 'RCP' : 'PAY');
    
    // ============================================
    // إدراج السند
    // ============================================
    if ($type == 'receipt') {
        // ===== سند قبض - يزيد الرصيد =====
        $stmt = $pdo->prepare("
            INSERT INTO receipt_vouchers 
            (voucher_no, customer_id, supplier_id, party_id, amount, payment_method_id, notes, date, created_by, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')
        ");
        
        $customer_id = $party_type == 'customer' ? $party_id : null;
        $supplier_id = $party_type == 'supplier' ? $party_id : null;
        $party_id_value = $party_type == 'party' ? $party_id : null;
        
        $stmt->execute([$voucher_no, $customer_id, $supplier_id, $party_id_value, $amount, $payment_method_id, $notes, $date, $user_id]);
        $voucher_id = $pdo->lastInsertId();
        
        // 🔺 زيادة الرصيد
        $stmt = $pdo->prepare("
            UPDATE payment_balances SET balance = balance + ? WHERE payment_method_id = ?
        ");
        $stmt->execute([$amount, $payment_method_id]);
        
        if ($stmt->rowCount() == 0) {
            $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
            $stmt->execute([$payment_method_id, $amount]);
        }
        
        // تسجيل الحركة
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'deposit', 'receipt_voucher', ?, ?, ?)
        ");
        $stmt->execute([$payment_method_id, $amount, $voucher_id, 'سند قبض ' . $voucher_no, $user_id]);
        
        // ✅ تحديث الفاتورة (لو العميل)
        if ($party_type == 'customer' && $customer_id) {
            // جلب فاتورة غير مسددة للعميل
            $stmt = $pdo->prepare("
                SELECT id, grand_total, paid_amount 
                FROM invoices 
                WHERE customer_id = ? AND status IN ('pending', 'partial', 'credit')
                ORDER BY id ASC LIMIT 1
            ");
            $stmt->execute([$customer_id]);
            $invoice = $stmt->fetch();
            
            if ($invoice) {
                $new_paid = $invoice['paid_amount'] + $amount;
                $remaining = $invoice['grand_total'] - $new_paid;
                $status = $remaining <= 0.01 ? 'paid' : ($new_paid > 0 ? 'partial' : 'pending');
                
                $stmt = $pdo->prepare("
                    UPDATE invoices 
                    SET paid_amount = ?, status = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$new_paid, $status, $invoice['id']]);
                
                // تسجيل الإشعار
                $voucher_type_label = 'قبض';
            }
        }
        
        $voucher_type_label = 'قبض';
        
    } else {
        // ===== سند صرف - يقلل الرصيد =====
        $stmt = $pdo->prepare("
            INSERT INTO payment_vouchers 
            (voucher_no, customer_id, supplier_id, party_id, amount, payment_method_id, notes, date, created_by, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')
        ");
        
        $customer_id = $party_type == 'customer' ? $party_id : null;
        $supplier_id = $party_type == 'supplier' ? $party_id : null;
        $party_id_value = $party_type == 'party' ? $party_id : null;
        
        $stmt->execute([$voucher_no, $customer_id, $supplier_id, $party_id_value, $amount, $payment_method_id, $notes, $date, $user_id]);
        $voucher_id = $pdo->lastInsertId();
        
        // 🔻 نقص الرصيد
        $stmt = $pdo->prepare("
            UPDATE payment_balances SET balance = balance - ? WHERE payment_method_id = ?
        ");
        $stmt->execute([$amount, $payment_method_id]);
        
        if ($stmt->rowCount() == 0) {
            $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
            $stmt->execute([$payment_method_id, -$amount]);
        }
        
        // تسجيل الحركة
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'withdraw', 'payment_voucher', ?, ?, ?)
        ");
        $stmt->execute([$payment_method_id, $amount, $voucher_id, 'سند صرف ' . $voucher_no, $user_id]);
        
        $voucher_type_label = 'صرف';
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'voucher_no' => $voucher_no,
        'voucher_id' => $voucher_id,
        'type' => $type,
        'amount' => $amount,
        'payment_method_id' => $payment_method_id,
        'message' => 'تم حفظ سند ' . $voucher_type_label . ' بنجاح'
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>