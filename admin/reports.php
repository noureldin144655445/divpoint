<?php
/**
 * صفحة التقارير والإحصائيات مع أرصدة طرق الدفع
 * المسار: admin/reports.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();

// ===== جلب الإحصائيات العامة =====
$totalProducts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$totalCustomers = $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
$totalSuppliers = $pdo->query("SELECT COUNT(*) FROM suppliers")->fetchColumn();
$totalInvoices = $pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();

$totalSales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE status = 'paid'")->fetchColumn();
$totalPurchases = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM purchase_invoices WHERE status = 'completed'")->fetchColumn();

$profit = $pdo->query("
    SELECT COALESCE(SUM((i.grand_total) - (p.cost * ii.quantity)), 0) 
    FROM invoice_items ii
    JOIN invoices i ON ii.invoice_id = i.id
    JOIN products p ON ii.product_id = p.id
    WHERE i.status = 'paid'
")->fetchColumn();

$lowStock = $pdo->query("SELECT COUNT(*) FROM products WHERE quantity <= min_quantity")->fetchColumn();
$todaySales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE DATE(created_at) = CURDATE() AND status = 'paid'")->fetchColumn();
$monthSales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'paid'")->fetchColumn();

// ===== أفضل 10 عملاء =====
$topCustomers = $pdo->query("
    SELECT c.id, c.name, c.phone, COUNT(i.id) as order_count, COALESCE(SUM(i.grand_total), 0) as total_spent
    FROM customers c
    LEFT JOIN invoices i ON c.id = i.customer_id AND i.status = 'paid'
    GROUP BY c.id
    ORDER BY total_spent DESC
    LIMIT 10
")->fetchAll();

// ===== أفضل 10 منتجات =====
$topProducts = $pdo->query("
    SELECT p.id, p.name, p.price, COALESCE(SUM(ii.quantity), 0) as total_sold, COALESCE(SUM(ii.subtotal), 0) as total_revenue
    FROM products p
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 10
")->fetchAll();

// ============================================
// ✅ أرصدة طرق الدفع مع إجمالي الحركات
// ============================================
$paymentBalances = $pdo->query("
    SELECT 
        pm.id,
        pm.name,
        pm.type,
        COALESCE(pb.balance, 0) as balance,
        (
            SELECT COALESCE(SUM(amount), 0)
            FROM payment_transactions pt 
            WHERE pt.payment_method_id = pm.id AND pt.type = 'deposit'
        ) as total_deposits,
        (
            SELECT COALESCE(SUM(amount), 0)
            FROM payment_transactions pt 
            WHERE pt.payment_method_id = pm.id AND pt.type = 'withdraw'
        ) as total_withdraws,
        (
            SELECT COUNT(*) 
            FROM payment_transactions pt 
            WHERE pt.payment_method_id = pm.id
        ) as transaction_count
    FROM payment_methods pm
    LEFT JOIN payment_balances pb ON pm.id = pb.payment_method_id
    WHERE pm.is_active = 1
    GROUP BY pm.id, pm.name, pm.type, pb.balance
    ORDER BY pm.sort_order ASC
")->fetchAll();

// ============================================
// ✅ آخر 10 حركات مالية
// ============================================
$recentTransactions = $pdo->query("
    SELECT 
        pt.*,
        pm.name as method_name,
        u.full_name as user_name
    FROM payment_transactions pt
    LEFT JOIN payment_methods pm ON pt.payment_method_id = pm.id
    LEFT JOIN users u ON pt.created_by = u.id
    ORDER BY pt.id DESC
    LIMIT 10
")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .reports-container { padding: 20px; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: var(--bg-card);
            border-radius: 10px;
            padding: 18px;
            box-shadow: var(--shadow);
            text-align: center;
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }
        .stat-card .icon { font-size: 26px; margin-bottom: 8px; }
        .stat-card .number { font-size: 22px; font-weight: bold; color: var(--text-primary); }
        .stat-card .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .stat-card.primary .icon { color: #1a1a2e; }
        .stat-card.success .icon { color: #28a745; }
        .stat-card.warning .icon { color: #ffc107; }
        .stat-card.danger .icon { color: #dc3545; }
        .stat-card.info .icon { color: #17a2b8; }
        
        .reports-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }
        .card {
            background: var(--bg-card);
            border-radius: 10px;
            padding: 18px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-color);
        }
        .card-title {
            font-size: 17px;
            font-weight: bold;
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-title a {
            font-size: 12px;
            font-weight: normal;
            color: var(--primary-color);
        }
        .report-list { list-style: none; padding: 0; }
        .report-list li {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid var(--border-color);
            font-size: 13px;
        }
        .report-list li:last-child { border-bottom: none; }
        .report-list .name { font-weight: bold; font-size: 13px; }
        .report-list .count { font-size: 11px; color: var(--text-muted); }
        .report-list .value { font-weight: bold; color: #28a745; font-size: 13px; }
        
        .balances-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .balance-card {
            background: var(--bg-card);
            border-radius: 10px;
            padding: 15px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-color);
            text-align: center;
            transition: all 0.3s;
        }
        .balance-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-hover);
        }
        .balance-card .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }
        .balance-card .name {
            font-size: 14px;
            font-weight: bold;
            color: var(--text-primary);
        }
        .balance-card .icon {
            font-size: 20px;
        }
        .balance-card .balance {
            font-size: 22px;
            font-weight: bold;
        }
        .balance-card .balance.positive { color: #28a745; }
        .balance-card .balance.negative { color: #dc3545; }
        .balance-card .balance.zero { color: #999; }
        .balance-card .stats {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px solid var(--border-color);
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s;
            font-weight: bold;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 4px 10px; font-size: 11px; }
        
        .transaction-list { list-style: none; padding: 0; }
        .transaction-list li {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            border-bottom: 1px solid var(--border-color);
            font-size: 12px;
        }
        .transaction-list li:last-child { border-bottom: none; }
        .transaction-list .deposit { color: #28a745; }
        .transaction-list .withdraw { color: #dc3545; }
        .transaction-list .date { font-size: 10px; color: var(--text-muted); }
        
        .monitor-btn {
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7);
            color: #fff;
            padding: 12px 28px;
            font-size: 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(74,108,247,0.3);
        }
        .monitor-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(74,108,247,0.4);
            background: linear-gradient(145deg, #3b5de7, #5a3de7);
        }
        .monitor-btn .badge {
            background: rgba(255,255,255,0.2);
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
        }
        
        @media (max-width: 768px) {
            .reports-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
            .stat-card .number { font-size: 18px; }
            .balances-grid { grid-template-columns: 1fr 1fr; }
            .monitor-btn { width: 100%; justify-content: center; }
        }
        @media (max-width: 480px) { 
            .stats-grid { grid-template-columns: 1fr; }
            .balances-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="reports-container">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:20px;">
                <h2><i class="fas fa-chart-bar"></i> التقارير والإحصائيات</h2>
                
                <!-- ===== زر الدخول إلى صفحة المراقبة ===== -->
                <a href="monitor.php" class="monitor-btn">
                    <i class="fas fa-eye"></i>
                    مراقبة النشاطات
                    <span class="badge">سجل كامل</span>
                </a>
            </div>
            
            <!-- ===== الإحصائيات السريعة ===== -->
            <div class="stats-grid">
                <div class="stat-card primary">
                    <div class="icon"><i class="fas fa-box"></i></div>
                    <div class="number"><?php echo number_format($totalProducts); ?></div>
                    <div class="label">إجمالي المنتجات</div>
                </div>
                <div class="stat-card success">
                    <div class="icon"><i class="fas fa-users"></i></div>
                    <div class="number"><?php echo number_format($totalCustomers); ?></div>
                    <div class="label">إجمالي العملاء</div>
                </div>
                <div class="stat-card warning">
                    <div class="icon"><i class="fas fa-truck"></i></div>
                    <div class="number"><?php echo number_format($totalSuppliers); ?></div>
                    <div class="label">إجمالي الموردين</div>
                </div>
                <div class="stat-card info">
                    <div class="icon"><i class="fas fa-file-invoice"></i></div>
                    <div class="number"><?php echo number_format($totalInvoices); ?></div>
                    <div class="label">إجمالي الفواتير</div>
                </div>
                <div class="stat-card success">
                    <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                    <div class="number"><?php echo number_format($totalSales, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">إجمالي المبيعات</div>
                </div>
                <div class="stat-card danger">
                    <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="number"><?php echo $lowStock; ?></div>
                    <div class="label">منتجات منخفضة المخزون</div>
                </div>
                <div class="stat-card primary">
                    <div class="icon"><i class="fas fa-calendar-day"></i></div>
                    <div class="number"><?php echo number_format($todaySales, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">مبيعات اليوم</div>
                </div>
                <div class="stat-card info">
                    <div class="icon"><i class="fas fa-calendar-alt"></i></div>
                    <div class="number"><?php echo number_format($monthSales, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">مبيعات الشهر</div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- أرصدة طرق الدفع -->
            <!-- ============================================ -->
            <?php if (count($paymentBalances) > 0): ?>
                <div style="margin-bottom:25px;">
                    <h3 style="font-size:17px;margin-bottom:12px;color:var(--text-primary);">
                        <i class="fas fa-wallet"></i> أرصدة طرق الدفع
                        <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                            (<?php echo count($paymentBalances); ?> طريقة)
                        </span>
                    </h3>
                    <div class="balances-grid">
                        <?php foreach ($paymentBalances as $pm):
                            $balance = floatval($pm['balance']);
                            $balance_class = $balance > 0 ? 'positive' : ($balance < 0 ? 'negative' : 'zero');
                            
                            $type_icons = [
                                'cash' => '💰',
                                'instapay' => '📱',
                                'vodafone' => '📱',
                                'bank' => '🏦',
                                'other' => '🔹'
                            ];
                            $type_icon = $type_icons[$pm['type']] ?? '💰';
                        ?>
                            <div class="balance-card">
                                <div class="header">
                                    <span class="name"><?php echo htmlspecialchars($pm['name']); ?></span>
                                    <span class="icon" style="color:#6c757d;"><?php echo $type_icon; ?></span>
                                </div>
                                <div class="balance <?php echo $balance_class; ?>">
                                    <?php echo number_format($balance, 2) . ' ' . $currency_name; ?>
                                </div>
                                <div class="stats">
                                    <span style="color:#28a745;">↑ <?php echo number_format($pm['total_deposits'] ?? 0, 2) . ' ' . $currency_name; ?></span>
                                    |
                                    <span style="color:#dc3545;">↓ <?php echo number_format($pm['total_withdraws'] ?? 0, 2) . ' ' . $currency_name; ?></span>
                                    |
                                    <span><?php echo $pm['transaction_count']; ?> حركة</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- ============================================ -->
            <!-- آخر الحركات -->
            <!-- ============================================ -->
            <?php if (count($recentTransactions) > 0): ?>
                <div class="card" style="margin-bottom:25px;">
                    <div class="card-title">
                        📋 آخر حركات طرق الدفع
                        <a href="payment_methods.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                    </div>
                    <ul class="transaction-list">
                        <?php foreach ($recentTransactions as $t): 
                            $type_class = $t['type'] == 'deposit' ? 'deposit' : 'withdraw';
                            $type_label = $t['type'] == 'deposit' ? '✅ إيداع' : '❌ صرف';
                            $amount_text = ($t['type'] == 'deposit' ? '+' : '-') . number_format(abs($t['amount']), 2) . ' ' . $currency_name;
                        ?>
                            <li>
                                <div>
                                    <span class="<?php echo $type_class; ?>"><?php echo $type_label; ?></span>
                                    <span style="font-weight:bold;"><?php echo htmlspecialchars($t['method_name']); ?></span>
                                    <span style="color:var(--text-muted);font-size:11px;"><?php echo htmlspecialchars($t['notes'] ?? '-'); ?></span>
                                </div>
                                <div style="text-align:left;">
                                    <span class="<?php echo $type_class; ?>" style="font-weight:bold;"><?php echo $amount_text; ?></span>
                                    <br>
                                    <span class="date"><?php echo date('Y-m-d H:i', strtotime($t['created_at'])); ?></span>
                                    <br>
                                    <span style="font-size:10px;color:var(--text-muted);">بواسطة: <?php echo htmlspecialchars($t['user_name'] ?? '-'); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <!-- ===== التقارير المفصلة ===== -->
            <div class="reports-grid">
                <!-- ===== أفضل العملاء ===== -->
                <div class="card">
                    <div class="card-title">
                        🏆 أفضل العملاء
                        <a href="customers.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                    </div>
                    <?php if (count($topCustomers) > 0): ?>
                        <ul class="report-list">
                            <?php foreach ($topCustomers as $c): ?>
                                <li>
                                    <div>
                                        <span class="name"><?php echo htmlspecialchars($c['name']); ?></span>
                                        <span class="count">(<?php echo $c['order_count']; ?> طلبات)</span>
                                    </div>
                                    <span class="value"><?php echo number_format($c['total_spent'], 2) . ' ' . $currency_name; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p style="text-align:center;color:var(--text-muted);padding:15px 0;font-size:13px;">لا توجد بيانات</p>
                    <?php endif; ?>
                </div>
                
                <!-- ===== أفضل المنتجات ===== -->
                <div class="card">
                    <div class="card-title">
                        🏅 أفضل المنتجات
                        <a href="products.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                    </div>
                    <?php if (count($topProducts) > 0): ?>
                        <ul class="report-list">
                            <?php foreach ($topProducts as $p): ?>
                                <li>
                                    <div>
                                        <span class="name"><?php echo htmlspecialchars($p['name']); ?></span>
                                        <span class="count">(<?php echo $p['total_sold']; ?> مبيعات)</span>
                                    </div>
                                    <span class="value"><?php echo number_format($p['total_revenue'], 2) . ' ' . $currency_name; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p style="text-align:center;color:var(--text-muted);padding:15px 0;font-size:13px;">لا توجد بيانات</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- ===== أزرار التصدير ===== -->
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:15px;">
                <a href="reports.php?action=export&type=sales" class="btn btn-success"><i class="fas fa-file-excel"></i> تصدير المبيعات</a>
                <a href="reports.php?action=export&type=products" class="btn btn-primary"><i class="fas fa-file-excel"></i> تصدير المنتجات</a>
                <a href="reports.php?action=export&type=customers" class="btn btn-secondary"><i class="fas fa-file-excel"></i> تصدير العملاء</a>
                <a href="reports.php?action=export&type=payments" class="btn btn-info"><i class="fas fa-file-excel"></i> تصدير الأرصدة</a>
            </div>
        </div>
    </div>
</body>
</html>