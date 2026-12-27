<?php
/**
 * حفظ فاتورة البيع مع الخصومات والنقاط وتحديث طرق الدفع
 * المسار: admin/ajax/save_invoice.php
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
    
    $invoice_no = generateInvoiceNo();
    $user_id = $_SESSION['user_id'];
    $customer_id = isset($data['customer_id']) && $data['customer_id'] ? $data['customer_id'] : null;
    
    // ============================================
    // ✅ جلب الخصومات من البيانات
    // ============================================
    $discount_percent = isset($data['discount_percent']) ? floatval($data['discount_percent']) : 0;
    $discount_amount = isset($data['discount_amount']) ? floatval($data['discount_amount']) : 0;
    $points_used = isset($data['points_used']) ? intval($data['points_used']) : 0;
    $points_discount = isset($data['points_discount']) ? floatval($data['points_discount']) : 0;
    
    // حساب الإجماليات
    $subtotal = isset($data['subtotal']) ? round(floatval($data['subtotal']), 2) : 0;
    
    // حساب الخصم الإجمالي
    $discount_from_percent = ($subtotal * $discount_percent / 100);
    $total_discount = round($discount_from_percent + $discount_amount + $points_discount, 2);
    
    // التأكد من أن الخصم لا يتجاوز المجموع
    if ($total_discount > $subtotal) {
        $total_discount = $subtotal;
    }
    
    $after_discount = round($subtotal - $total_discount, 2);
    $tax = isset($data['tax']) ? round(floatval($data['tax']), 2) : 0;
    $grand_total = isset($data['total']) ? round(floatval($data['total']), 2) : 0;
    $paid = isset($data['paid']) ? round(floatval($data['paid']), 2) : 0;
    
    // ✅ جلب payment_method_id من البيانات
    $payment_method_input = isset($data['payment_method']) ? $data['payment_method'] : 'cash';
    
    // ✅ تحويل إلى ID رقمي
    if (is_numeric($payment_method_input)) {
        $payment_method_id = intval($payment_method_input);
    } else {
        // خريطة طرق الدفع القديمة (للتوافق مع الإصدارات السابقة)
        $method_map = [
            'cash' => 1,
            'instapay' => 2,
            'vodafone' => 3,
            'bank' => 4,
            'card' => 5
        ];
        $payment_method_id = $method_map[$payment_method_input] ?? 1;
    }
    
    // ✅ التحقق من وجود طريقة الدفع في قاعدة البيانات
    $stmt = $pdo->prepare("SELECT id, name FROM payment_methods WHERE id = ?");
    $stmt->execute([$payment_method_id]);
    $pm = $stmt->fetch();
    
    if (!$pm) {
        // إذا لم توجد، استخدم كاش (ID = 1)
        $payment_method_id = 1;
        $stmt = $pdo->prepare("SELECT id, name FROM payment_methods WHERE id = 1");
        $stmt->execute();
        $pm = $stmt->fetch();
    }
    
    $payment_method_name = $pm ? $pm['name'] : 'كاش';
    
    $notes = isset($data['notes']) ? $data['notes'] : '';
    $status = isset($data['status']) ? $data['status'] : 'pending';
    
    // ============================================
    // ✅ إدراج الفاتورة مع payment_method_id
    // ============================================
    $stmt = $pdo->prepare("INSERT INTO invoices 
        (invoice_no, customer_id, user_id, subtotal, discount_percent, discount_amount, points_used, points_discount, tax, grand_total, paid_amount, payment_method, payment_method_id, notes, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $invoice_no, 
        $customer_id, 
        $user_id, 
        $subtotal, 
        $discount_percent,
        $discount_amount,
        $points_used,
        $points_discount,
        $tax, 
        $grand_total, 
        $paid, 
        $payment_method_name,
        $payment_method_id,
        $notes, 
        $status
    ]);
    $invoice_id = $pdo->lastInsertId();
    
    // ============================================
    // ✅ إدراج تفاصيل الفاتورة وتحديث المخزون
    // ============================================
    foreach ($data['items'] as $item) {
        $item_price = round(floatval($item['price']), 2);
        $item_qty = intval($item['quantity']);
        $item_subtotal = round($item_price * $item_qty, 2);
        
        $stmt = $pdo->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, price, subtotal) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$invoice_id, $item['id'], $item_qty, $item_price, $item_subtotal]);
        
        // تحديث المخزون (خصم الكميات)
        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
        $stmt->execute([$item_qty, $item['id']]);
    }
    
    // ============================================
    // ✅ خصم النقاط المستخدمة من العميل
    // ============================================
    if ($customer_id && $points_used > 0) {
        $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
        $stmt->execute([$customer_id]);
        $customer_points = $stmt->fetchColumn();
        
        if ($customer_points >= $points_used) {
            $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
            $stmt->execute([$points_used, $customer_id]);
            
            $stmt = $pdo->prepare("INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                                   VALUES (?, ?, 'used', ?, 'invoice', ?, ?)");
            $stmt->execute([$customer_id, -$points_used, $invoice_id, 'خصم نقاط من فاتورة ' . $invoice_no, $user_id]);
        }
    }
    
    // ============================================
    // ✅ إضافة نقاط جديدة للعميل (عند الدفع)
    // ============================================
    if ($customer_id && $status == 'paid' && $paid > 0) {
        $settings = [];
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        $points_enabled = $settings['points_enabled'] ?? 1;
        $points_per_pound = $settings['points_per_pound'] ?? 1;
        
        if ($points_enabled && $paid > 0) {
            $earned_points = floor($paid * $points_per_pound);
            
            if ($earned_points > 0) {
                $stmt = $pdo->prepare("UPDATE customers SET points = points + ? WHERE id = ?");
                $stmt->execute([$earned_points, $customer_id]);
                
                $stmt = $pdo->prepare("INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                                       VALUES (?, ?, 'earned', ?, 'invoice', ?, ?)");
                $stmt->execute([$customer_id, $earned_points, $invoice_id, 'نقاط مكتسبة من فاتورة ' . $invoice_no, $user_id]);
            }
        }
    }
    
    // ============================================
    // 🔺 زيادة رصيد طريقة الدفع
    // ============================================
    if ($paid > 0 && ($status == 'paid' || $status == 'partial')) {
        // ✅ تحديث رصيد طريقة الدفع
        $stmt = $pdo->prepare("
            INSERT INTO payment_balances (payment_method_id, balance) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE balance = balance + ?
        ");
        $stmt->execute([$payment_method_id, $paid, $paid]);
        
        // ✅ تسجيل الحركة في سجل المعاملات
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'deposit', 'sales_invoice', ?, ?, ?)
        ");
        $stmt->execute([
            $payment_method_id, 
            $paid, 
            $invoice_id, 
            'فاتورة بيع ' . $invoice_no . ' (' . $payment_method_name . ')',
            $user_id
        ]);
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'invoice_no' => $invoice_no,
        'invoice_id' => $invoice_id,
        'payment_method_id' => $payment_method_id,
        'payment_method_name' => $payment_method_name,
        'message' => 'تم حفظ الفاتورة بنجاح'
    ]);
    
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ في قاعدة البيانات: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>