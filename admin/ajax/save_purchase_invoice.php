<?php
/**
 * حفظ فاتورة الشراء مع خصم من رصيد طريقة الدفع
 * المسار: admin/ajax/save_purchase_invoice.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['items']) || count($data['items']) == 0) {
    echo json_encode(['success' => false, 'message' => 'لا توجد منتجات في الفاتورة']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $invoice_no = generateInvoiceNo('PUR');
    $user_id = $_SESSION['user_id'];
    $supplier_id = isset($data['supplier_id']) ? $data['supplier_id'] : null;
    
    // حساب المجموع الفرعي من المنتجات
    $subtotal = 0;
    foreach ($data['items'] as $item) {
        $subtotal += $item['purchase_price'] * $item['quantity'];
    }
    $subtotal = round($subtotal, 2);
    
    // حساب الضريبة (اختيارية)
    $tax_enabled = isset($data['tax_enabled']) ? intval($data['tax_enabled']) : 0;
    $tax = $tax_enabled ? round($subtotal * 0.15, 2) : 0;
    $grand_total = round($subtotal + $tax, 2);
    
    // المبلغ المدفوع والمتبقي
    $paid = isset($data['paid']) ? floatval($data['paid']) : 0;
    $paid = min($paid, $grand_total);
    $remaining = round($grand_total - $paid, 2);
    
    $payment_status = isset($data['payment_status']) ? $data['payment_status'] : 'unpaid';
    if ($remaining <= 0) {
        $payment_status = 'paid';
    } elseif ($paid > 0 && $remaining > 0) {
        $payment_status = 'partial';
    } else {
        $payment_status = 'unpaid';
    }
    
    $payment_method = isset($data['payment_method']) ? $data['payment_method'] : 'cash';
    $notes = isset($data['notes']) ? $data['notes'] : '';
    
    // ============================================
    // إدراج الفاتورة
    // ============================================
    $stmt = $pdo->prepare("INSERT INTO purchase_invoices 
        (invoice_no, supplier_id, user_id, total, tax, tax_enabled, grand_total, paid_amount, remaining_amount, payment_status, payment_method, notes, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')");
    $stmt->execute([
        $invoice_no, 
        $supplier_id, 
        $user_id, 
        $subtotal, 
        $tax, 
        $tax_enabled,
        $grand_total, 
        $paid, 
        $remaining, 
        $payment_status, 
        $payment_method, 
        $notes
    ]);
    $invoice_id = $pdo->lastInsertId();
    
    // ============================================
    // إدراج تفاصيل الفاتورة وتحديث المخزون
    // ============================================
    foreach ($data['items'] as $item) {
        $purchase_price = round(floatval($item['purchase_price']), 2);
        $selling_price = round(floatval($item['selling_price']), 2);
        $quantity = intval($item['quantity']);
        $subtotal_item = round($purchase_price * $quantity, 2);
        
        $stmt = $pdo->prepare("INSERT INTO purchase_invoice_items (purchase_invoice_id, product_id, purchase_price, selling_price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$invoice_id, $item['id'], $purchase_price, $selling_price, $quantity, $subtotal_item]);
        
        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ?, cost = ?, price = ? WHERE id = ?");
        $stmt->execute([$quantity, $purchase_price, $selling_price, $item['id']]);
    }
    
    // ============================================
    // إنشاء سند صرف إذا تم دفع أي مبلغ
    // ============================================
    if ($paid > 0) {
        $voucher_no = generateVoucherNo('PAY');
        
        // ✅ mapping ثابت لطرق الدفع
        $method_map = [
            'cash' => 1,
            'instapay' => 2,
            'vodafone' => 3,
            'bank' => 4
        ];
        $payment_method_id = $method_map[$payment_method] ?? 1;
        
        // ✅ التحقق من وجود طريقة الدفع في جدول payment_methods
        $stmt = $pdo->prepare("SELECT id FROM payment_methods WHERE id = ?");
        $stmt->execute([$payment_method_id]);
        if (!$stmt->fetch()) {
            // لو مش موجودة، استخدم طريقة الدفع الافتراضية (كاش)
            $payment_method_id = 1;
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
            $paid,
            $payment_method_id,
            'سداد فاتورة شراء ' . $invoice_no . ' - المبلغ: ' . $paid,
            date('Y-m-d'),
            $user_id
        ]);
        
        // ============================================
        // 🔻 خصم من رصيد طريقة الدفع
        // ============================================
        $stmt = $pdo->prepare("
            INSERT INTO payment_balances (payment_method_id, balance) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE balance = balance - ?
        ");
        $stmt->execute([$payment_method_id, $paid, $paid]);
        
        // تسجيل الحركة في سجل طرق الدفع
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'withdraw', 'purchase_invoice', ?, ?, ?)
        ");
        $stmt->execute([
            $payment_method_id, 
            $paid, 
            $invoice_id, 
            'صرف من فاتورة شراء ' . $invoice_no,
            $user_id
        ]);
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'invoice_no' => $invoice_no,
        'invoice_id' => $invoice_id,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'grand_total' => $grand_total,
        'paid' => $paid,
        'remaining' => $remaining,
        'payment_status' => $payment_status,
        'message' => 'تم حفظ فاتورة الشراء بنجاح'
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>