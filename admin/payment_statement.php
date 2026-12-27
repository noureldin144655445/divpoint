<?php
/**
 * نظام كشف الحساب المالي الشامل
 * المسار: admin/financial_statement.php
 * ✅ يتم عرض فقط الحركات المالية الفعلية:
 *    - سندات قبض (وارد)
 *    - سندات صرف (منصرف)
 *    - فواتير مبيعات (وارد) - ✅ باستثناء فواتير المتجر
 *    - فواتير شراء (منصرف)
 *    - مصروفات (منصرف)
 *    - مرتجعات مبيعات (منصرف) - ✅ باستثناء مرتجعات المتجر
 *    - مرتجعات مشتريات (وارد)
 * ❌ لا يتم عرض أي شيء متعلق بالمتجر:
 *    - فواتير المتجر (STORE-)
 *    - مرتجعات المتجر (SR-)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// ============================================
// ✅ جلب المتغيرات من الرابط
// ============================================
$from_date = isset($_GET['from']) ? $_GET['from'] : date('Y-m-d', strtotime('-30 days'));
$to_date = isset($_GET['to']) ? $_GET['to'] : date('Y-m-d');
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : 'all';
$payment_method_id = isset($_GET['payment_method_id']) ? intval($_GET['payment_method_id']) : 0;
$action = isset($_GET['action']) ? $_GET['action'] : 'view';

// ✅ متغير للتحقق من وجود فلتر نشط
$has_filter = isset($_GET['from']) || isset($_GET['to']) || isset($_GET['filter_type']) || isset($_GET['payment_method_id']);

// ============================================
// ✅ جلب طرق الدفع للفلتر
// ============================================
$paymentMethods = $pdo->query("
    SELECT id, name, type FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC
")->fetchAll();

// ============================================
// ✅ جلب جميع العمليات المالية
// ============================================
$all_transactions = [];
$total_income = 0;
$total_expenses = 0;
$net_balance = 0;
$show_results = false;

// ✅ تنفيذ الاستعلام فقط إذا كان هناك فلتر نشط
if ($has_filter) {
    $show_results = true;
    
    try {
        // ============================================
        // 1️⃣ فواتير المبيعات (الوارد) - ✅ استبعاد فواتير المتجر فقط
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'sales_invoice' as transaction_type,
                i.id,
                i.invoice_no as reference_no,
                i.grand_total as amount,
                i.created_at,
                c.name as party_name,
                pm.name as payment_method_name,
                i.payment_method_id,
                'فاتورة بيع' as type_label,
                'deposit' as flow_type,
                i.status,
                i.notes
            FROM invoices i
            LEFT JOIN customers c ON i.customer_id = c.id
            LEFT JOIN payment_methods pm ON i.payment_method_id = pm.id
            WHERE i.status != 'cancelled'
            AND i.status != 'pending'
            AND i.invoice_no NOT LIKE 'STORE-%'   -- ✅ بس استبعاد فواتير المتجر
            AND DATE(i.created_at) BETWEEN ? AND ?
            " . ($payment_method_id > 0 ? "AND i.payment_method_id = ?" : "") . "
            ORDER BY i.created_at DESC
        ");
        $params = [$from_date, $to_date];
        if ($payment_method_id > 0) $params[] = $payment_method_id;
        $stmt->execute($params);
        $sales = $stmt->fetchAll();
        
        foreach ($sales as $s) {
            $s['amount'] = floatval($s['amount']);
            $all_transactions[] = $s;
            $total_income += $s['amount'];
        }

        // ============================================
        // 2️⃣ فواتير المشتريات (المنصرف)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'purchase_invoice' as transaction_type,
                pi.id,
                pi.invoice_no as reference_no,
                pi.grand_total as amount,
                pi.created_at,
                s.name as party_name,
                pm.name as payment_method_name,
                pi.payment_method_id,
                'فاتورة شراء' as type_label,
                'withdraw' as flow_type,
                pi.payment_status as status,
                pi.notes
            FROM purchase_invoices pi
            LEFT JOIN suppliers s ON pi.supplier_id = s.id
            LEFT JOIN payment_methods pm ON pi.payment_method_id = pm.id
            WHERE pi.status = 'completed'
            AND DATE(pi.created_at) BETWEEN ? AND ?
            " . ($payment_method_id > 0 ? "AND pi.payment_method_id = ?" : "") . "
            ORDER BY pi.created_at DESC
        ");
        $params = [$from_date, $to_date];
        if ($payment_method_id > 0) $params[] = $payment_method_id;
        $stmt->execute($params);
        $purchases = $stmt->fetchAll();
        
        foreach ($purchases as $p) {
            $p['amount'] = floatval($p['amount']);
            $all_transactions[] = $p;
            $total_expenses += $p['amount'];
        }

        // ============================================
        // 3️⃣ سندات القبض (الوارد)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'receipt_voucher' as transaction_type,
                rv.id,
                rv.voucher_no as reference_no,
                rv.amount as amount,
                rv.created_at,
                COALESCE(c.name, s.name, p.name, rv.party_name) as party_name,
                pm.name as payment_method_name,
                rv.payment_method_id,
                'سند قبض' as type_label,
                'deposit' as flow_type,
                rv.status,
                rv.notes
            FROM receipt_vouchers rv
            LEFT JOIN customers c ON rv.customer_id = c.id
            LEFT JOIN suppliers s ON rv.supplier_id = s.id
            LEFT JOIN parties p ON rv.party_id = p.id
            LEFT JOIN payment_methods pm ON rv.payment_method_id = pm.id
            WHERE rv.status = 'completed'
            AND DATE(rv.created_at) BETWEEN ? AND ?
            " . ($payment_method_id > 0 ? "AND rv.payment_method_id = ?" : "") . "
            ORDER BY rv.created_at DESC
        ");
        $params = [$from_date, $to_date];
        if ($payment_method_id > 0) $params[] = $payment_method_id;
        $stmt->execute($params);
        $receipts = $stmt->fetchAll();
        
        foreach ($receipts as $r) {
            $r['amount'] = floatval($r['amount']);
            $all_transactions[] = $r;
            $total_income += $r['amount'];
        }

        // ============================================
        // 4️⃣ سندات الصرف (المنصرف)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'payment_voucher' as transaction_type,
                pv.id,
                pv.voucher_no as reference_no,
                pv.amount as amount,
                pv.created_at,
                COALESCE(c.name, s.name, p.name, pv.party_name) as party_name,
                pm.name as payment_method_name,
                pv.payment_method_id,
                'سند صرف' as type_label,
                'withdraw' as flow_type,
                pv.status,
                pv.notes
            FROM payment_vouchers pv
            LEFT JOIN customers c ON pv.customer_id = c.id
            LEFT JOIN suppliers s ON pv.supplier_id = s.id
            LEFT JOIN parties p ON pv.party_id = p.id
            LEFT JOIN payment_methods pm ON pv.payment_method_id = pm.id
            WHERE pv.status = 'completed'
            AND DATE(pv.created_at) BETWEEN ? AND ?
            " . ($payment_method_id > 0 ? "AND pv.payment_method_id = ?" : "") . "
            ORDER BY pv.created_at DESC
        ");
        $params = [$from_date, $to_date];
        if ($payment_method_id > 0) $params[] = $payment_method_id;
        $stmt->execute($params);
        $payments = $stmt->fetchAll();
        
        foreach ($payments as $p) {
            $p['amount'] = floatval($p['amount']);
            $all_transactions[] = $p;
            $total_expenses += $p['amount'];
        }

        // ============================================
        // 5️⃣ المصروفات (المنصرف)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'expense' as transaction_type,
                e.id,
                e.expense_no as reference_no,
                e.amount as amount,
                e.created_at,
                e.category as party_name,
                pm.name as payment_method_name,
                e.payment_method_id,
                'مصروف' as type_label,
                'withdraw' as flow_type,
                e.status,
                e.notes
            FROM expenses e
            LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id
            WHERE e.status = 'completed'
            AND DATE(e.created_at) BETWEEN ? AND ?
            " . ($payment_method_id > 0 ? "AND e.payment_method_id = ?" : "") . "
            ORDER BY e.created_at DESC
        ");
        $params = [$from_date, $to_date];
        if ($payment_method_id > 0) $params[] = $payment_method_id;
        $stmt->execute($params);
        $expenses = $stmt->fetchAll();
        
        foreach ($expenses as $e) {
            $e['amount'] = floatval($e['amount']);
            $all_transactions[] = $e;
            $total_expenses += $e['amount'];
        }

        // ============================================
        // 6️⃣ مرتجعات المبيعات (المنصرف) - ✅ استبعاد مرتجعات المتجر فقط
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'sales_return' as transaction_type,
                sr.id,
                sr.return_no as reference_no,
                sr.total as amount,
                sr.created_at,
                c.name as party_name,
                NULL as payment_method_name,
                NULL as payment_method_id,
                'مرتجع مبيعات' as type_label,
                'withdraw' as flow_type,
                sr.status,
                sr.notes
            FROM sales_returns sr
            LEFT JOIN customers c ON sr.customer_id = c.id
            WHERE sr.status = 'approved'
            AND sr.return_no NOT LIKE 'SR-%'   -- ✅ استبعاد مرتجعات المتجر
            AND DATE(sr.created_at) BETWEEN ? AND ?
            ORDER BY sr.created_at DESC
        ");
        $stmt->execute([$from_date, $to_date]);
        $sales_returns = $stmt->fetchAll();
        
        foreach ($sales_returns as $s) {
            $s['amount'] = floatval($s['amount']);
            $all_transactions[] = $s;
            $total_expenses += $s['amount'];
        }

        // ============================================
        // 7️⃣ مرتجعات المشتريات (الوارد)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT 
                'purchase_return' as transaction_type,
                pr.id,
                pr.return_no as reference_no,
                pr.total as amount,
                pr.created_at,
                s.name as party_name,
                NULL as payment_method_name,
                NULL as payment_method_id,
                'مرتجع مشتريات' as type_label,
                'deposit' as flow_type,
                pr.status,
                pr.notes
            FROM purchase_returns pr
            LEFT JOIN suppliers s ON pr.supplier_id = s.id
            WHERE pr.status = 'approved'
            AND DATE(pr.created_at) BETWEEN ? AND ?
            ORDER BY pr.created_at DESC
        ");
        $stmt->execute([$from_date, $to_date]);
        $purchase_returns = $stmt->fetchAll();
        
        foreach ($purchase_returns as $p) {
            $p['amount'] = floatval($p['amount']);
            $all_transactions[] = $p;
            $total_income += $p['amount'];
        }

        // ============================================
        // ✅ ترتيب الحركات حسب التاريخ (الأحدث أولاً)
        // ============================================
        usort($all_transactions, function($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });

        // ============================================
        // ✅ تطبيق فلتر حسب نوع العملية
        // ============================================
        if ($filter_type != 'all') {
            $all_transactions = array_filter($all_transactions, function($t) use ($filter_type) {
                return $t['transaction_type'] == $filter_type;
            });
        }

        // ============================================
        // ✅ حساب صافي الرصيد
        // ============================================
        $net_balance = $total_income - $total_expenses;

    } catch (Exception $e) {
        $error = '❌ حدث خطأ: ' . $e->getMessage();
    }
}

// ============================================
// ✅ تصدير Excel
// ============================================
if ($action == 'export' && !empty($all_transactions)) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="كشف_الحساب_المالي_' . date('Y-m-d') . '.xls"');
    
    echo '<html><head><meta charset="UTF-8"></head><body>';
    echo '<h2>' . $system_name . ' - كشف الحساب المالي الشامل</h2>';
    echo '<p>الفترة: ' . $from_date . ' إلى ' . $to_date . '</p>';
    echo '<p>إجمالي الوارد: ' . number_format($total_income, 2) . ' ' . $currency_name . '</p>';
    echo '<p>إجمالي المنصرف: ' . number_format($total_expenses, 2) . ' ' . $currency_name . '</p>';
    echo '<p>صافي الرصيد: ' . number_format($net_balance, 2) . ' ' . $currency_name . '</p>';
    echo '<br>';
    
    echo '<table border="1" cellpadding="5">';
    echo '<tr>
            <th>#</th>
            <th>التاريخ</th>
            <th>نوع العملية</th>
            <th>الرقم المرجعي</th>
            <th>الطرف</th>
            <th>المبلغ</th>
            <th>التدفق</th>
            <th>طريقة الدفع</th>
            <th>البيان</th>
            <th>الحالة</th>
          </tr>';
    
    $i = 1;
    foreach ($all_transactions as $t) {
        $flow_label = $t['flow_type'] == 'deposit' ? 'وارد' : 'منصرف';
        $flow_color = $t['flow_type'] == 'deposit' ? '#28a745' : '#dc3545';
        
        echo '<tr>
                <td>' . $i++ . '</td>
                <td>' . date('Y-m-d H:i', strtotime($t['created_at'])) . '</td>
                <td>' . $t['type_label'] . '</td>
                <td>' . $t['reference_no'] . '</td>
                <td>' . ($t['party_name'] ?? '-') . '</td>
                <td style="color:' . $flow_color . ';">' . number_format($t['amount'], 2) . '</td>
                <td style="color:' . $flow_color . ';">' . $flow_label . '</td>
                <td>' . ($t['payment_method_name'] ?? '-') . '</td>
                <td>' . htmlspecialchars($t['notes'] ?? '-') . '</td>
                <td>' . ($t['status'] ?? 'مكتمل') . '</td>
              </tr>';
    }
    
    echo '<tr style="font-weight:bold;background:#f0f0f0;">
            <td colspan="5" style="text-align:center;">الإجمالي</td>
            <td style="text-align:center;color:#28a745;">وارد: ' . number_format($total_income, 2) . '</td>
            <td style="text-align:center;color:#dc3545;">منصرف: ' . number_format($total_expenses, 2) . '</td>
            <td colspan="3" style="text-align:center;color:' . ($net_balance >= 0 ? '#28a745' : '#dc3545') . ';">
                صافي الرصيد: ' . number_format($net_balance, 2) . ' ' . $currency_name . '
            </td>
          </tr>';
    
    echo '</table></body></html>';
    exit;
}

?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>كشف الحساب المالي الشامل - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .financial-container { padding: 20px; max-width: 1200px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .search-form { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
        .search-form .form-group { margin-bottom: 0; flex: 1; min-width: 120px; }
        .search-form .btn { min-width: 80px; }
        
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: center; border-bottom: 2px solid var(--border-color); white-space: nowrap; }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); text-align: center; }
        tr:hover { background: var(--bg-hover); }
        
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .badge-primary { background: #007bff; color: #fff; }
        .badge-secondary { background: #6c757d; color: #fff; }
        
        .deposit { color: #28a745; font-weight: bold; }
        .withdraw { color: #dc3545; font-weight: bold; }
        
        .total-row { background: var(--bg-hover); font-weight: bold; border-top: 2px solid var(--border-color); }
        .total-row td { padding: 10px; border-top: 2px solid #333; }
        
        .filter-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 15px; }
        .filter-tab { 
            padding: 6px 16px; 
            border-radius: 20px; 
            border: 2px solid var(--border-color); 
            cursor: pointer; 
            font-size: 13px; 
            transition: all 0.3s; 
            background: var(--bg-card); 
            color: var(--text-secondary); 
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .filter-tab:hover { border-color: var(--primary-color); color: var(--primary-color); }
        .filter-tab.active { 
            background: var(--primary-color); 
            color: #fff; 
            border-color: var(--primary-color); 
        }
        .filter-tab .count { 
            background: rgba(255,255,255,0.2); 
            padding: 0 8px; 
            border-radius: 12px; 
            font-size: 10px; 
        }
        .filter-tab.active .count { background: rgba(255,255,255,0.25); }
        
        .print-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 15px; }
        .print-actions .btn { min-width: 100px; }
        
        .reference-link { color: var(--primary-color); text-decoration: none; font-weight: bold; }
        .reference-link:hover { text-decoration: underline; }
        
        .flow-badge { display: inline-block; padding: 2px 12px; border-radius: 12px; font-size: 11px; font-weight: 600; }
        .flow-deposit { background: #d4edda; color: #155724; }
        .flow-withdraw { background: #f8d7da; color: #721c24; }
        
        /* ============================================ */
        /* ✅ الإحصائيات - مربعات واضحة وجذابة */
        /* ============================================ */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px 18px;
            text-align: center;
            border: 2px solid var(--border-color);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }
        
        .stat-card .stat-icon {
            font-size: 28px;
            display: block;
            margin-bottom: 8px;
        }
        .stat-card .stat-number {
            font-size: 26px;
            font-weight: 800;
            display: block;
            margin-bottom: 4px;
        }
        .stat-card .stat-label {
            font-size: 13px;
            color: var(--text-muted);
            font-weight: 500;
        }
        .stat-card .stat-sub {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 3px;
            opacity: 0.7;
        }
        
        /* ✅ ألوان كل بطاقة */
        .stat-card.income {
            border-color: #28a745;
            background: linear-gradient(145deg, #f0fff4, #e6ffed);
        }
        .stat-card.income .stat-number { color: #28a745; }
        
        .stat-card.expense {
            border-color: #dc3545;
            background: linear-gradient(145deg, #fff5f5, #fee2e2);
        }
        .stat-card.expense .stat-number { color: #dc3545; }
        
        .stat-card.net-profit {
            border-color: #28a745;
            background: linear-gradient(145deg, #ebf8ff, #d4edda);
        }
        .stat-card.net-profit .stat-number { color: #28a745; }
        
        .stat-card.net-loss {
            border-color: #dc3545;
            background: linear-gradient(145deg, #fff5f5, #f8d7da);
        }
        .stat-card.net-loss .stat-number { color: #dc3545; }
        
        .stat-card.net-zero {
            border-color: #6c757d;
            background: linear-gradient(145deg, #f8f9fa, #e9ecef);
        }
        .stat-card.net-zero .stat-number { color: #6c757d; }
        
        .stat-card.total {
            border-color: #4a6cf7;
            background: linear-gradient(145deg, #f0f4ff, #e0edff);
        }
        .stat-card.total .stat-number { color: #4a6cf7; }
        
        /* ===== رسالة عدم وجود فلتر ===== */
        .filter-message {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }
        .filter-message .icon {
            font-size: 64px;
            color: #dee2e6;
            display: block;
            margin-bottom: 15px;
        }
        .filter-message h3 {
            color: var(--text-primary);
            margin-bottom: 10px;
        }
        .filter-message p {
            font-size: 15px;
        }
        
        @media print {
            .no-print { display: none !important; }
            .sidebar { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; page-break-inside: avoid; }
            table { font-size: 10px !important; }
            th, td { padding: 4px 6px !important; }
            body { background: #fff !important; }
            .financial-container { padding: 5px !important; max-width: 100% !important; }
            .filter-tabs { display: none !important; }
            .stat-card { border: 1px solid #ddd !important; background: #f8f9fa !important; }
            .stat-card .stat-number { color: #000 !important; }
            .stat-card.income .stat-number { color: #28a745 !important; }
            .stat-card.expense .stat-number { color: #dc3545 !important; }
            .stat-card.net-profit .stat-number { color: #28a745 !important; }
            .stat-card.net-loss .stat-number { color: #dc3545 !important; }
        }
        
        @media (max-width: 768px) {
            .search-form { flex-direction: column; }
            .search-form .form-group { width: 100%; }
            .search-form .btn { width: 100%; justify-content: center; }
            .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
            .stat-card { padding: 14px 12px; }
            .stat-card .stat-number { font-size: 20px; }
            .stat-card .stat-icon { font-size: 22px; }
            .print-actions { flex-direction: column; }
            .print-actions .btn { width: 100%; justify-content: center; }
            .financial-container { padding: 10px; }
            .card { padding: 12px; }
            table { font-size: 11px; min-width: 600px; }
            th, td { padding: 6px 8px; }
            .filter-tabs { flex-wrap: nowrap; overflow-x: auto; }
            .filter-tab { font-size: 11px; padding: 4px 12px; white-space: nowrap; }
        }
        @media (max-width: 480px) {
            .financial-container { padding: 5px; }
            .card { padding: 8px; }
            .stats-grid { grid-template-columns: 1fr 1fr; gap: 6px; }
            .stat-card { padding: 10px 8px; }
            .stat-card .stat-number { font-size: 16px; }
            .stat-card .stat-icon { font-size: 18px; }
            .stat-card .stat-label { font-size: 11px; }
            table { font-size: 10px; min-width: 500px; }
            th, td { padding: 4px 6px; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="financial-container">
            <h2><i class="fas fa-file-invoice"></i> كشف الحساب المالي الشامل</h2>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- ===== نموذج البحث ===== -->
            <div class="card no-print">
                <div class="card-title">🔍 فلترة العمليات المالية</div>
                <form method="GET" action="" class="search-form">
                    <div class="form-group">
                        <label>طريقة الدفع</label>
                        <select name="payment_method_id">
                            <option value="0">-- جميع طرق الدفع --</option>
                            <?php foreach ($paymentMethods as $pm): ?>
                                <option value="<?php echo $pm['id']; ?>" <?php echo ($payment_method_id == $pm['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($pm['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>نوع العملية</label>
                        <select name="filter_type">
                            <option value="all" <?php echo $filter_type == 'all' ? 'selected' : ''; ?>>-- جميع العمليات --</option>
                            <option value="sales_invoice" <?php echo $filter_type == 'sales_invoice' ? 'selected' : ''; ?>>📊 فواتير بيع</option>
                            <option value="purchase_invoice" <?php echo $filter_type == 'purchase_invoice' ? 'selected' : ''; ?>>📊 فواتير شراء</option>
                            <option value="receipt_voucher" <?php echo $filter_type == 'receipt_voucher' ? 'selected' : ''; ?>>💰 سندات قبض</option>
                            <option value="payment_voucher" <?php echo $filter_type == 'payment_voucher' ? 'selected' : ''; ?>>💸 سندات صرف</option>
                            <option value="expense" <?php echo $filter_type == 'expense' ? 'selected' : ''; ?>>📝 مصروفات</option>
                            <option value="sales_return" <?php echo $filter_type == 'sales_return' ? 'selected' : ''; ?>>🔄 مرتجعات مبيعات</option>
                            <option value="purchase_return" <?php echo $filter_type == 'purchase_return' ? 'selected' : ''; ?>>🔄 مرتجعات مشتريات</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>من تاريخ</label>
                        <input type="date" name="from" value="<?php echo $from_date; ?>">
                    </div>
                    <div class="form-group">
                        <label>إلى تاريخ</label>
                        <input type="date" name="to" value="<?php echo $to_date; ?>">
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> عرض</button>
                    <a href="payment_statement.php" class="btn btn-secondary"><i class="fas fa-undo"></i> إعادة تعيين</a>
                </form>
            </div>
            
            <?php if ($show_results && !empty($all_transactions)): ?>
                
                <!-- ============================================ -->
                <!-- ✅ الإحصائيات - مربعات واضحة وجذابة -->
                <!-- ============================================ -->
                <div class="stats-grid">
                    <!-- إجمالي الوارد -->
                    <div class="stat-card income">
                        <span class="stat-icon">💰</span>
                        <span class="stat-number">+ <?php echo number_format($total_income, 2) . ' ' . $currency_name; ?></span>
                        <span class="stat-label">📈 إجمالي الوارد</span>
                        <span class="stat-sub">جميع الإيداعات</span>
                    </div>
                    
                    <!-- إجمالي المنصرف -->
                    <div class="stat-card expense">
                        <span class="stat-icon">💸</span>
                        <span class="stat-number">- <?php echo number_format($total_expenses, 2) . ' ' . $currency_name; ?></span>
                        <span class="stat-label">📉 إجمالي المنصرف</span>
                        <span class="stat-sub">جميع السحوبات</span>
                    </div>
                    
                    <!-- صافي الرصيد -->
                    <?php
                    $net_class = 'net-zero';
                    $net_icon = '⚖️';
                    $net_label = '';
                    if ($net_balance > 0) {
                        $net_class = 'net-profit';
                        $net_icon = '📈';
                        $net_label = '';
                    } elseif ($net_balance < 0) {
                        $net_class = 'net-loss';
                        $net_icon = '📉';
                        $net_label = '';
                    }
                    ?>
                    <div class="stat-card <?php echo $net_class; ?>">
                        <span class="stat-icon"><?php echo $net_icon; ?></span>
                        <span class="stat-number"><?php echo number_format($net_balance, 2) . ' ' . $currency_name; ?></span>
                        <span class="stat-label">📊 صافي الرصيد</span>
                        <span class="stat-sub"><?php echo $net_label; ?></span>
                    </div>
                    
                    <!-- إجمالي العمليات -->
                    <div class="stat-card total">
                        <span class="stat-icon">📋</span>
                        <span class="stat-number"><?php echo count($all_transactions); ?></span>
                        <span class="stat-label">📋 إجمالي العمليات</span>
                        <span class="stat-sub">عدد المعاملات</span>
                    </div>
                </div>
                
                <!-- ===== أزرار الفلتر السريع ===== -->
                <div class="filter-tabs no-print">
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=all&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'all' ? 'active' : ''; ?>">
                        📊 الكل
                        <span class="count"><?php echo count($all_transactions); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=sales_invoice&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'sales_invoice' ? 'active' : ''; ?>">
                        📊 مبيعات
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'sales_invoice'; })); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=purchase_invoice&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'purchase_invoice' ? 'active' : ''; ?>">
                        📊 مشتريات
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'purchase_invoice'; })); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=receipt_voucher&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'receipt_voucher' ? 'active' : ''; ?>">
                        💰 سندات قبض
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'receipt_voucher'; })); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=payment_voucher&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'payment_voucher' ? 'active' : ''; ?>">
                        💸 سندات صرف
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'payment_voucher'; })); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=expense&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'expense' ? 'active' : ''; ?>">
                        📝 مصروفات
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'expense'; })); ?></span>
                    </a>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=sales_return&payment_method_id=<?php echo $payment_method_id; ?>" class="filter-tab <?php echo $filter_type == 'sales_return' ? 'active' : ''; ?>">
                        🔄 مرتجعات مبيعات
                        <span class="count"><?php echo count(array_filter($all_transactions, function($t) { return $t['transaction_type'] == 'sales_return'; })); ?></span>
                    </a>
                </div>
                
                <!-- ===== أزرار الإجراءات ===== -->
                <div class="print-actions no-print">
                    <button onclick="window.print()" class="btn btn-primary">
                        <i class="fas fa-print"></i> طباعة التقرير
                    </button>
                    <a href="financial_statement.php?from=<?php echo $from_date; ?>&to=<?php echo $to_date; ?>&filter_type=<?php echo $filter_type; ?>&payment_method_id=<?php echo $payment_method_id; ?>&action=export" class="btn btn-success">
                        <i class="fas fa-file-excel"></i> تصدير Excel
                    </a>
                    <button onclick="location.reload()" class="btn btn-info">
                        <i class="fas fa-sync-alt"></i> تحديث
                    </button>
                </div>
                
                <!-- ===== جدول العمليات ===== -->
                <div class="card">
                    <div class="card-title">
                        📋 سجل العمليات المالية
                        <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                            <?php echo count($all_transactions); ?> عملية
                            | وارد: <?php echo number_format($total_income, 2) . ' ' . $currency_name; ?>
                            | منصرف: <?php echo number_format($total_expenses, 2) . ' ' . $currency_name; ?>
                        </span>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>التاريخ</th>
                                    <th>نوع العملية</th>
                                    <th>الرقم المرجعي</th>
                                    <th>الطرف</th>
                                    <th>المبلغ</th>
                                    <th>التدفق</th>
                                    <th>طريقة الدفع</th>
                                    <th>البيان</th>
                                    <th>الحالة</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $i = 1; foreach ($all_transactions as $t): 
                                    $flow_label = $t['flow_type'] == 'deposit' ? 'وارد' : 'منصرف';
                                    $flow_class = $t['flow_type'] == 'deposit' ? 'deposit' : 'withdraw';
                                    $badge_class = $t['flow_type'] == 'deposit' ? 'badge-success' : 'badge-danger';
                                ?>
                                    <tr>
                                        <td><?php echo $i++; ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($t['created_at'])); ?></td>
                                        <td>
                                            <span class="badge <?php echo $badge_class; ?>"><?php echo $t['type_label']; ?></span>
                                        </td>
                                        <td>
                                            <span class="reference-link"><?php echo $t['reference_no']; ?></span>
                                        </td>
                                        <td><?php echo $t['party_name'] ?? '-'; ?></td>
                                        <td class="<?php echo $flow_class; ?>">
                                            <?php echo number_format($t['amount'], 2) . ' ' . $currency_name; ?>
                                        </td>
                                        <td>
                                            <span class="flow-badge <?php echo $t['flow_type'] == 'deposit' ? 'flow-deposit' : 'flow-withdraw'; ?>">
                                                <?php echo $flow_label; ?>
                                            </span>
                                        </td>
                                        <td><?php echo $t['payment_method_name'] ?? '-'; ?></td>
                                        <td style="font-size:12px;max-width:150px;word-break:break-word;">
                                            <?php echo htmlspecialchars($t['notes'] ?? '-'); ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $status = $t['status'] ?? 'مكتمل';
                                            if ($status == 'paid' || $status == 'completed' || $status == 'approved') {
                                                echo '<span class="badge badge-success">✅ مكتمل</span>';
                                            } elseif ($status == 'partial') {
                                                echo '<span class="badge badge-warning">⏳ جزئي</span>';
                                            } elseif ($status == 'pending') {
                                                echo '<span class="badge badge-warning">⏳ معلق</span>';
                                            } else {
                                                echo '<span class="badge badge-secondary">' . $status . '</span>';
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <!-- ===== صف الإجمالي ===== -->
                                <tr class="total-row">
                                    <td colspan="5" style="text-align:center;">
                                        <strong>الإجمالي</strong>
                                    </td>
                                    <td style="text-align:center;">
                                        <span class="deposit">وارد: <?php echo number_format($total_income, 2) . ' ' . $currency_name; ?></span>
                                        <br>
                                        <span class="withdraw">منصرف: <?php echo number_format($total_expenses, 2) . ' ' . $currency_name; ?></span>
                                    </td>
                                    <td colspan="4" style="text-align:center;font-weight:bold;color:<?php echo $net_balance >= 0 ? '#28a745' : '#dc3545'; ?>;">
                                        صافي الرصيد: <?php echo number_format($net_balance, 2) . ' ' . $currency_name; ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- ===== تذييل التقرير ===== -->
                <div style="text-align:center;font-size:12px;color:var(--text-muted);margin-top:10px;padding-top:15px;border-top:1px solid var(--border-color);">
                    تم إنشاء هذا التقرير في <?php echo date('Y-m-d H:i'); ?>
                    <br>
                    <?php echo $system_name; ?> - كشف الحساب المالي الشامل
                    <br>
                    الفترة: <?php echo $from_date; ?> إلى <?php echo $to_date; ?>
                    <?php if ($payment_method_id > 0): 
                        $pm_name = '';
                        foreach ($paymentMethods as $pm) {
                            if ($pm['id'] == $payment_method_id) {
                                $pm_name = $pm['name'];
                                break;
                            }
                        }
                    ?>
                        | طريقة الدفع: <?php echo $pm_name; ?>
                    <?php endif; ?>
                    <?php if ($filter_type != 'all'): 
                        $type_labels = [
                            'sales_invoice' => 'فواتير بيع',
                            'purchase_invoice' => 'فواتير شراء',
                            'receipt_voucher' => 'سندات قبض',
                            'payment_voucher' => 'سندات صرف',
                            'expense' => 'مصروفات',
                            'sales_return' => 'مرتجعات مبيعات',
                            'purchase_return' => 'مرتجعات مشتريات'
                        ];
                    ?>
                        | نوع العملية: <?php echo $type_labels[$filter_type] ?? $filter_type; ?>
                    <?php endif; ?>
                </div>
                
            <?php elseif ($show_results && empty($all_transactions)): ?>
                <!-- ===== لا توجد نتائج ===== -->
                <div class="card" style="text-align:center;padding:40px;color:var(--text-muted);">
                    <i class="fas fa-search" style="font-size:48px;display:block;margin-bottom:15px;"></i>
                    <h3 style="color:var(--text-primary);">لا توجد عمليات مالية</h3>
                    <p style="font-size:15px;margin-top:5px;">
                        لا توجد عمليات مالية في الفترة المحددة
                    </p>
                    <p style="font-size:13px;color:#999;margin-top:5px;">
                        حاول تغيير الفترة أو طريقة الدفع أو نوع العملية
                    </p>
                </div>
                
            <?php else: ?>
                <!-- ===== رسالة اختيار الفلتر ===== -->
                <div class="card" style="text-align:center;padding:60px 20px;border:2px dashed var(--border-color);">
                    <div class="filter-message">
                        <span class="icon"><i class="fas fa-sliders-h"></i></span>
                        <h3>🔍 اختر الفلتر المناسب</h3>
                        <p>قم بتحديد الفترة الزمنية وطريقة الدفع ونوع العملية ثم اضغط <strong>"عرض"</strong></p>
                        <p style="font-size:13px;color:#999;margin-top:10px;">
                            سيتم عرض جميع العمليات المالية مع الإحصائيات التفصيلية
                        </p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // ============================================
        // ✅ طباعة تلقائية عند وجود ?print=1
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            if (window.location.search.includes('print=1')) {
                setTimeout(function() {
                    window.print();
                }, 500);
            }
        });
    </script>
</body>
</html>