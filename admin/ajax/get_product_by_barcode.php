<?php
/**
 * البحث عن منتج بالباركود
 * المسار: admin/ajax/get_product_by_barcode.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$barcode = isset($_GET['barcode']) ? trim($_GET['barcode']) : '';
if ($barcode) {
    $stmt = $pdo->prepare("SELECT id, name, price, quantity FROM products WHERE barcode = ? AND quantity > 0");
    $stmt->execute([$barcode]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($product);
} else {
    echo json_encode(null);
}
?>