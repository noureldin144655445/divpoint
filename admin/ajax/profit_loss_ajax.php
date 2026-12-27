<?php
/**
 * جلب بيانات الأرباح والخسائر عبر AJAX
 * المسار: admin/ajax/profit_loss_ajax.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

// ============================================
// ✅ جلب الفترة الزمنية
// ============================================
$period = isset($_GET['period']) ? $_GET['period'] : 'month';
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$month = isset($_GET['month']) ? intval($_GET['month']) : date('m');

switch ($period) {
    case 'today':
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
        break;
    case 'week':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d');
        break;
    case 'month':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
        break;
    case 'year':
        $start_date = date('Y-01-01');
        $end_date = date('Y-m-d');
        break;
    case 'custom':
        $start_date = isset($_GET['from']) ? $_GET['from'] : date('Y-m-01');
        $end_date = isset($_GET['to']) ? $_GET['to'] : date('Y-m-d');
        break;
    default:
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
}

try {
    // ============================================
    // ✅ 1. إجمالي المبيعات
    // ============================================
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(grand_total), 0) as total_sales
        FROM invoices 
        WHERE status = 'paid' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_sales = floatval($stmt->fetchColumn());

    // ============================================
    // ✅ 2. إجمالي المشتريات
    // ============================================
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(grand_total), 0) as total_purchases
        FROM purchase_invoices 
        WHERE payment_status = 'paid' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_purchases = floatval($stmt->fetchColumn());

    // ============================================
    // ✅ 3. إجمالي المصروفات
    // ============================================
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0) as total_expenses
        FROM expenses 
        WHERE status = 'completed' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_expenses = floatval($stmt->fetchColumn());

    // ============================================
    // ✅ 4. حساب صافي الربح/الخسارة
    // ============================================
    $net_profit = $total_sales - $total_purchases - $total_expenses;

    // ============================================
    // ✅ 5. تحديد الحالة
    // ============================================
    if ($net_profit > 0) {
        $status = 'profit';
        $status_label = '💰 ربح';
        $status_color = '#28a745';
        $status_icon = '📈';
    } elseif ($net_profit < 0) {
        $status = 'loss';
        $status_label = '💸 خسارة';
        $status_color = '#dc3545';
        $status_icon = '📉';
    } else {
        $status = 'break_even';
        $status_label = '⚖️ نقطة تعادل';
        $status_color = '#ffc107';
        $status_icon = '⚖️';
    }

    // ============================================
    // ✅ 6. تفاصيل المصروفات حسب الفئة
    // ============================================
    $stmt = $pdo->prepare("
        SELECT category, COALESCE(SUM(amount), 0) as total
        FROM expenses 
        WHERE status = 'completed' 
        AND DATE(created_at) BETWEEN ? AND ?
        GROUP BY category
        ORDER BY total DESC
    ");
    $stmt->execute([$start_date, $end_date]);
    $expense_categories = $stmt->fetchAll();

    // ============================================
    // ✅ 7. المبيعات الشهرية (للرسم البياني)
    // ============================================
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN grand_total ELSE 0 END), 0) as sales
        FROM invoices 
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month ASC
    ");
    $stmt->execute([$start_date, $end_date]);
    $monthly_sales = $stmt->fetchAll();

    // ============================================
    // ✅ 8. آخر المعاملات
    // ============================================
    $recent_transactions = [];

    // المبيعات الأخيرة
    $stmt = $pdo->prepare("
        SELECT 'sale' as type, invoice_no as ref_no, grand_total as amount, created_at 
        FROM invoices 
        WHERE status = 'paid' AND DATE(created_at) BETWEEN ? AND ?
        ORDER BY created_at DESC LIMIT 5
    ");
    $stmt->execute([$start_date, $end_date]);
    $sales_trans = $stmt->fetchAll();

    // المشتريات الأخيرة
    $stmt = $pdo->prepare("
        SELECT 'purchase' as type, invoice_no as ref_no, grand_total as amount, created_at 
        FROM purchase_invoices 
        WHERE payment_status = 'paid' AND DATE(created_at) BETWEEN ? AND ?
        ORDER BY created_at DESC LIMIT 5
    ");
    $stmt->execute([$start_date, $end_date]);
    $purchase_trans = $stmt->fetchAll();

    // المصروفات الأخيرة
    $stmt = $pdo->prepare("
        SELECT 'expense' as type, expense_no as ref_no, amount, created_at 
        FROM expenses 
        WHERE status = 'completed' AND DATE(created_at) BETWEEN ? AND ?
        ORDER BY created_at DESC LIMIT 5
    ");
    $stmt->execute([$start_date, $end_date]);
    $expense_trans = $stmt->fetchAll();

    // دمج وترتيب
    $recent_transactions = array_merge($sales_trans, $purchase_trans, $expense_trans);
    usort($recent_transactions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    $recent_transactions = array_slice($recent_transactions, 0, 10);

    // ============================================
    // ✅ 9. إجمالي عدد الفواتير
    // ============================================
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_invoices
        FROM invoices 
        WHERE status = 'paid' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_invoices = intval($stmt->fetchColumn());

    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_purchase_invoices
        FROM purchase_invoices 
        WHERE payment_status = 'paid' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_purchase_invoices = intval($stmt->fetchColumn());

    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_expenses_count
        FROM expenses 
        WHERE status = 'completed' 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $total_expenses_count = intval($stmt->fetchColumn());

    // ============================================
    // ✅ 10. إرسال البيانات
    // ============================================
    echo json_encode([
        'success' => true,
        'data' => [
            'period' => $period,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'total_sales' => $total_sales,
            'total_purchases' => $total_purchases,
            'total_expenses' => $total_expenses,
            'net_profit' => $net_profit,
            'status' => $status,
            'status_label' => $status_label,
            'status_color' => $status_color,
            'status_icon' => $status_icon,
            'total_invoices' => $total_invoices,
            'total_purchase_invoices' => $total_purchase_invoices,
            'total_expenses_count' => $total_expenses_count,
            'expense_categories' => $expense_categories,
            'monthly_sales' => $monthly_sales,
            'recent_transactions' => $recent_transactions
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}