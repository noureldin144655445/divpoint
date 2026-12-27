<?php
/**
 * جلب منتج لفاتورة الشراء
 * المسار: admin/ajax/get_product_for_purchase.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT id, name, cost, price, sku FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($product);
} else {
    echo json_encode(null);
}
?>