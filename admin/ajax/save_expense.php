<?php
/**
 * حفظ مصروف
 * المسار: admin/ajax/save_expense.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['amount']) || $data['amount'] <= 0) {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $user_id = $_SESSION['user_id'];
    $category = $data['category'] ?? 'أخرى';
    $amount = round(floatval($data['amount']), 2);
    $payment_method_id = isset($data['payment_method_id']) ? intval($data['payment_method_id']) : 1;
    $notes = isset($data['notes']) ? trim($data['notes']) : '';
    $date = isset($data['date']) ? $data['date'] : date('Y-m-d');
    
    // توليد رقم مصروف
    $expense_no = generateVoucherNo('EXP');
    
    // ✅ إدراج المصروف
    $stmt = $pdo->prepare("
        INSERT INTO expenses 
        (expense_no, category, amount, payment_method_id, notes, date, created_by, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 'completed')
    ");
    $stmt->execute([
        $expense_no,
        $category,
        $amount,
        $payment_method_id,
        $notes,
        $date,
        $user_id
    ]);
    $expense_id = $pdo->lastInsertId();
    
    // ✅ تسجيل سند صرف للمصروف
    $voucher_no = generateVoucherNo('PAY');
    
    // إدراج سند الصرف (بدون عميل أو مورد)
    $stmt = $pdo->prepare("
        INSERT INTO payment_vouchers 
        (voucher_no, customer_id, supplier_id, amount, payment_method_id, notes, date, created_by, status) 
        VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, 'completed')
    ");
    $stmt->execute([
        $voucher_no,
        $amount,
        $payment_method_id,
        'مصروف: ' . $category . ' - ' . $notes,
        $date,
        $user_id
    ]);
    
    // 🔻 خصم من رصيد طريقة الدفع
    $stmt = $pdo->prepare("
        UPDATE payment_balances SET balance = balance - ? WHERE payment_method_id = ?
    ");
    $stmt->execute([$amount, $payment_method_id]);
    
    if ($stmt->rowCount() == 0) {
        $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
        $stmt->execute([$payment_method_id, -$amount]);
    }
    
    // تسجيل الحركة في سجل طرق الدفع
    $stmt = $pdo->prepare("
        INSERT INTO payment_transactions 
        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
        VALUES (?, ?, 'withdraw', 'expense', ?, ?, ?)
    ");
    $stmt->execute([
        $payment_method_id,
        $amount,
        $expense_id,
        'مصروف ' . $expense_no . ' - ' . $category,
        $user_id
    ]);
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'expense_no' => $expense_no,
        'voucher_no' => $voucher_no,
        'message' => 'تم حفظ المصروف بنجاح'
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>