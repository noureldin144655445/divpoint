<?php
/**
 * جلب قائمة الموردين
 * المسار: admin/ajax/get_suppliers_list.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$stmt = $pdo->query("SELECT id, name, phone, email FROM suppliers ORDER BY name ASC LIMIT 50");
$suppliers = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($suppliers);
?>