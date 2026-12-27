<?php
/**
 * جلب إحصائيات لوحة التحكم
 * المسار: admin/ajax/get_dashboard_stats.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

try {
    // إجمالي المنتجات
    $totalProducts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    
    // إجمالي العملاء
    $totalCustomers = $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
    
    // إجمالي الفواتير
    $totalInvoices = $pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
    
    // إجمالي المبيعات
    $totalRevenue = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE status = 'paid'")->fetchColumn();
    
    // المنتجات منخفضة المخزون
    $lowStock = $pdo->query("SELECT COUNT(*) FROM products WHERE quantity <= min_quantity")->fetchColumn();
    
    // مبيعات اليوم
    $todaySales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE DATE(created_at) = CURDATE() AND status = 'paid'")->fetchColumn();
    
    // فواتير اليوم
    $todayInvoices = $pdo->query("SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'total_products' => $totalProducts,
        'total_customers' => $totalCustomers,
        'total_invoices' => $totalInvoices,
        'total_revenue' => number_format($totalRevenue, 2),
        'low_stock' => $lowStock,
        'today_sales' => number_format($todaySales, 2),
        'today_invoices' => $todayInvoices
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>