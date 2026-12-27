<?php
/**
 * جلب تفاصيل الفاتورة للمرتجع
 * المسار: admin/ajax/get_invoice_items.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : 'sales';

if ($id == 0) {
    echo json_encode(['success' => false, 'items' => []]);
    exit;
}

try {
    if ($type == 'sales') {
        $stmt = $pdo->prepare("
            SELECT ii.*, p.name as product_name, p.id as product_id
            FROM invoice_items ii
            LEFT JOIN products p ON ii.product_id = p.id
            WHERE ii.invoice_id = ?
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("
            SELECT pi.*, p.name as product_name, p.id as product_id,
                   pi.purchase_price as price
            FROM purchase_invoice_items pi
            LEFT JOIN products p ON pi.product_id = p.id
            WHERE pi.purchase_invoice_id = ?
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();
    }
    
    echo json_encode(['success' => true, 'items' => $items]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>