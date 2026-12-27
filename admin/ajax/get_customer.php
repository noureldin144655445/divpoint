<?php
/**
 * جلب عميل واحد للتعديل
 * المسار: admin/ajax/get_customer.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($customer);
} else {
    echo json_encode(null);
}
?>