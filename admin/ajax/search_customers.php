<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
if (strlen($q) < 2) { echo json_encode([]); exit; }

$search = '%' . $q . '%';
$stmt = $pdo->prepare("SELECT id, name, phone FROM customers WHERE name LIKE ? OR phone LIKE ? LIMIT 10");
$stmt->execute([$search, $search]);
$customers = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($customers);
?>