<?php
/**
 * جلب طريقة دفع للتعديل
 * المسار: admin/ajax/get_payment_method.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM payment_methods WHERE id = ?");
    $stmt->execute([$id]);
    $method = $stmt->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($method);
} else {
    echo json_encode(null);
}
?>