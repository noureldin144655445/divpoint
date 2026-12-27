<?php
/**
 * حفظ المرتجع (مبيعات أو مشتريات) مع تحديث الأرصدة
 * المسار: admin/ajax/save_return.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['items']) || count($data['items']) == 0) {
    echo json_encode(['success' => false, 'message' => 'لا توجد منتجات في المرتجع']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $user_id = $_SESSION['user_id'];
    $type = $data['type'] ?? 'sales'; // sales / purchase
    $invoice_id = isset($data['invoice_id']) ? $data['invoice_id'] : null;
    $notes = $data['notes'] ?? '';
    $total = $data['total'] ?? 0;
    $payment_method = $data['payment_method'] ?? 'cash';
    
    $method_map = [
        'cash' => 1,
        'instapay' => 2,
        'vodafone' => 3,
        'bank' => 4
    ];
    $payment_method_id = $method_map[$payment_method] ?? 1;
    
    if ($type == 'sales') {
        // ===== مرتجع مبيعات =====
        $return_no = generateReturnNo('SR');
        $customer_id = isset($data['customer_id']) ? $data['customer_id'] : null;
        
        $stmt = $pdo->prepare("INSERT INTO sales_returns (return_no, invoice_id, customer_id, user_id, total, notes, status) VALUES (?, ?, ?, ?, ?, ?, 'approved')");
        $stmt->execute([$return_no, $invoice_id, $customer_id, $user_id, $total, $notes]);
        $return_id = $pdo->lastInsertId();
        
        foreach ($data['items'] as $item) {
            $stmt = $pdo->prepare("INSERT INTO sales_return_items (return_id, product_id, quantity, price, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$return_id, $item['id'], $item['quantity'], $item['price'], $item['subtotal']]);
            
            // إعادة الكمية للمخزون
            $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['id']]);
        }
        
        // ============================================
        // 🔻 نقص الرصيد (مرتجع مبيعات - العميل أخذ فلوس)
        // ============================================
        if ($total > 0) {
            $stmt = $pdo->prepare("
                INSERT INTO payment_balances (payment_method_id, balance) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE balance = balance - ?
            ");
            $stmt->execute([$payment_method_id, $total, $total]);
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                VALUES (?, ?, 'withdraw', 'sales_return', ?, ?, ?)
            ");
            $stmt->execute([$payment_method_id, $total, $return_id, 'مرتجع مبيعات ' . $return_no, $user_id]);
        }
        
    } else {
        // ===== مرتجع مشتريات =====
        $return_no = generateReturnNo('PR');
        $supplier_id = isset($data['supplier_id']) ? $data['supplier_id'] : null;
        
        $stmt = $pdo->prepare("INSERT INTO purchase_returns (return_no, purchase_invoice_id, supplier_id, user_id, total, notes, status) VALUES (?, ?, ?, ?, ?, ?, 'approved')");
        $stmt->execute([$return_no, $invoice_id, $supplier_id, $user_id, $total, $notes]);
        $return_id = $pdo->lastInsertId();
        
        foreach ($data['items'] as $item) {
            $stmt = $pdo->prepare("INSERT INTO purchase_return_items (return_id, product_id, quantity, price, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$return_id, $item['id'], $item['quantity'], $item['price'], $item['subtotal']]);
            
            // خصم الكمية من المخزون
            $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['id']]);
        }
        
        // ============================================
        // 🔺 زيادة الرصيد (مرتجع مشتريات - المورد رجع فلوس)
        // ============================================
        if ($total > 0) {
            $stmt = $pdo->prepare("
                INSERT INTO payment_balances (payment_method_id, balance) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE balance = balance + ?
            ");
            $stmt->execute([$payment_method_id, $total, $total]);
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                VALUES (?, ?, 'deposit', 'purchase_return', ?, ?, ?)
            ");
            $stmt->execute([$payment_method_id, $total, $return_id, 'مرتجع مشتريات ' . $return_no, $user_id]);
        }
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'return_no' => $return_no,
        'return_id' => $return_id,
        'message' => 'تم حفظ المرتجع بنجاح'
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>