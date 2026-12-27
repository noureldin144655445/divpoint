<?php
/**
 * البحث السريع عن المنتجات
 * المسار: admin/ajax/search_products.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$query = isset($_GET['q']) ? trim($_GET['q']) : '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;

if (strlen($query) < 2) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("SELECT id, name, sku, price, quantity, barcode FROM products WHERE name LIKE ? OR sku LIKE ? OR barcode LIKE ? LIMIT ?");
$search = '%' . $query . '%';
$stmt->execute([$search, $search, $search, $limit]);
$products = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($products);
?>