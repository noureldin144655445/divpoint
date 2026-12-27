<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || !isset($data['items']) || count($data['items']) == 0) {
    echo json_encode(['success' => false, 'message' => 'لا توجد منتجات']);
    exit;
}

try {
    $suspend_no = generateInvoiceNo('SUS');
    $items_json = json_encode($data['items']);
    $subtotal = $data['subtotal'] ?? 0;
    $tax = $data['tax'] ?? 0;
    $grand_total = $subtotal + $tax;
    $customer_id = $data['customer_id'] ?? null;
    $notes = $data['notes'] ?? '';

    $stmt = $pdo->prepare("INSERT INTO suspended_invoices (suspend_no, customer_id, items, subtotal, tax, grand_total, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$suspend_no, $customer_id, $items_json, $subtotal, $tax, $grand_total, $notes, $_SESSION['user_id']]);

    echo json_encode(['success' => true, 'suspend_no' => $suspend_no]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>