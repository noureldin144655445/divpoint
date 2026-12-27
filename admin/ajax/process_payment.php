<?php
/**
 * معالج سداد الموردين - توزيع المبلغ على الفواتير
 * المسار: admin/ajax/process_payment.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
checkActivation();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

// قراءة البيانات
$data = json_decode(file_get_contents('php://input'), true);

// التحقق من البيانات
if (!$data || !isset($data['supplier_id']) || !isset($data['amount']) || $data['amount'] <= 0) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']);
    exit;
}

$supplier_id = intval($data['supplier_id']);
$total_amount = floatval($data['amount']);
$payment_method_id = isset($data['payment_method_id']) ? intval($data['payment_method_id']) : 1;
$notes = isset($data['notes']) ? trim($data['notes']) : '';

try {
    $pdo->beginTransaction();
    
    $user_id = $_SESSION['user_id'];
    $remaining_amount = $total_amount;
    $invoices_updated = [];
    $total_paid = 0;
    
    // ============================================
    // ✅ 1. جلب الفواتير غير المسددة للمورد (الأقدم أولاً)
    // ============================================
    $stmt = $pdo->prepare("
        SELECT id, invoice_no, grand_total, paid_amount, remaining_amount
        FROM purchase_invoices
        WHERE supplier_id = ? 
        AND remaining_amount > 0.01
        AND status = 'completed'
        ORDER BY created_at ASC
    ");
    $stmt->execute([$supplier_id]);
    $invoices = $stmt->fetchAll();
    
    if (count($invoices) == 0) {
        throw new Exception('لا توجد فواتير غير مسددة لهذا المورد');
    }
    
    // ============================================
    // ✅ 2. توزيع المبلغ على الفواتير واحدة تلو الأخرى
    // ============================================
    foreach ($invoices as $invoice) {
        // إذا نفذ المبلغ توقف
        if ($remaining_amount <= 0.01) break;
        
        $invoice_remaining = floatval($invoice['remaining_amount']);
        
        // المبلغ الذي سيدفع لهذه الفاتورة (إما باقي المبلغ أو رصيد الفاتورة أيهما أقل)
        $amount_to_pay = min($remaining_amount, $invoice_remaining);
        
        if ($amount_to_pay <= 0.01) continue;
        
        // حساب القيم الجديدة
        $new_paid = floatval($invoice['paid_amount']) + $amount_to_pay;
        $new_remaining = $invoice_remaining - $amount_to_pay;
        $new_status = ($new_remaining <= 0.01) ? 'paid' : 'partial';
        
        // ✅ تحديث الفاتورة في قاعدة البيانات
        $stmt = $pdo->prepare("
            UPDATE purchase_invoices 
            SET paid_amount = ?, 
                remaining_amount = ?, 
                payment_status = ?
            WHERE id = ?
        ");
        $stmt->execute([$new_paid, $new_remaining, $new_status, $invoice['id']]);
        
        // تسجيل التحديث
        $invoices_updated[] = [
            'invoice_id' => $invoice['id'],
            'invoice_no' => $invoice['invoice_no'],
            'old_remaining' => $invoice_remaining,
            'amount_paid' => $amount_to_pay,
            'new_remaining' => $new_remaining,
            'new_status' => $new_status
        ];
        
        $total_paid += $amount_to_pay;
        $remaining_amount -= $amount_to_pay;
    }
    
    // ============================================
    // ✅ 3. إنشاء سند صرف واحد (إذا تم دفع أي مبلغ)
    // ============================================
    if ($total_paid > 0) {
        $voucher_no = generateVoucherNo('PAY');
        
        // إنشاء تفاصيل السند
        $details = [];
        foreach ($invoices_updated as $inv) {
            $details[] = $inv['invoice_no'] . ' (' . number_format($inv['amount_paid'], 2) . ')';
        }
        $notes_detail = 'سداد فواتير: ' . implode('، ', $details);
        
        if (!empty($notes)) {
            $notes_detail .= ' - ' . $notes;
        }
        
        // إدراج سند الصرف
        $stmt = $pdo->prepare("
            INSERT INTO payment_vouchers 
            (voucher_no, supplier_id, amount, payment_method_id, notes, date, created_by, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 'completed')
        ");
        $stmt->execute([
            $voucher_no,
            $supplier_id,
            $total_paid,
            $payment_method_id,
            $notes_detail,
            date('Y-m-d'),
            $user_id
        ]);
        
        // 🔻 خصم من رصيد طريقة الدفع
        $stmt = $pdo->prepare("
            INSERT INTO payment_balances (payment_method_id, balance) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE balance = balance - ?
        ");
        $stmt->execute([$payment_method_id, $total_paid, $total_paid]);
        
        // تسجيل الحركة
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'withdraw', 'supplier_payment', ?, ?, ?)
        ");
        $stmt->execute([
            $payment_method_id,
            $total_paid,
            'سند صرف للمورد - ' . $notes_detail,
            $user_id
        ]);
    }
    
    $pdo->commit();
    
    // ============================================
    // ✅ 4. إرجاع النتيجة مع تفاصيل التوزيع
    // ============================================
    $remaining_text = ($remaining_amount > 0.01) ? 
        ' (لم يتم تسديد ' . number_format($remaining_amount, 2) . ' لعدم كفاية الفواتير)' : '';
    
    echo json_encode([
        'success' => true,
        'message' => 'تم تسديد ' . number_format($total_paid, 2) . ' بنجاح' . $remaining_text,
        'voucher_no' => $voucher_no ?? '',
        'invoices_updated' => $invoices_updated,
        'total_paid' => $total_paid,
        'remaining_amount' => $remaining_amount
    ]);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>