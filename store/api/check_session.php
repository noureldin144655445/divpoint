<?php
/**
 * التحقق من الجلسة (API)
 * المسار: store/api/check_session.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

header('Content-Type: application/json');

$is_customer = isset($_SESSION['store_customer_id']);
$is_staff = isset($_SESSION['store_user_id']);

echo json_encode([
    'logged_in' => $is_customer || $is_staff,
    'is_customer' => $is_customer,
    'is_staff' => $is_staff,
    'customer_id' => $_SESSION['store_customer_id'] ?? null,
    'customer_name' => $_SESSION['store_customer_name'] ?? null,
    'user_id' => $_SESSION['store_user_id'] ?? null,
    'user_name' => $_SESSION['store_user_name'] ?? null,
    'user_role' => $_SESSION['store_user_role'] ?? null
]);