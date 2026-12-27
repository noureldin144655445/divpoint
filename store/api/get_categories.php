<?php
/**
 * جلب الأقسام (API)
 * المسار: store/api/get_categories.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../../includes/database.php';

header('Content-Type: application/json');

try {
    $categories = $pdo->query("
        SELECT id, name, icon, description 
        FROM categories 
        WHERE is_active = 1 
        ORDER BY sort_order ASC
    ")->fetchAll();

    echo json_encode([
        'success' => true,
        'categories' => $categories
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}