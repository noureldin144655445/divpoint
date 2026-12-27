<?php
/**
 * جلب قائمة المنتجات
 * المسار: admin/ajax/get_products.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$stmt = $pdo->query("SELECT id, name, price, quantity, image FROM products WHERE quantity > 0 ORDER BY name ASC");
$products = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($products);
?>