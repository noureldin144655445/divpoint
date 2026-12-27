<?php
/**
 * لوحة التحكم الرئيسية (Dashboard)
 * المسار: admin/index.php
 * 🔐 معدلة مع CSRF
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/auth.php';
checkLogin();
checkActivation();
checkPageAccess('index');
require_once '../includes/database.php';
require_once '../includes/functions.php';

// ✅ توليد توكن CSRF
$csrf_token = generateCSRFToken();

$system_name = $_SESSION['system_name'] ?? 'نقطة تطوير';
$currency_name = getCurrencySymbol();

// جلب الصلاحيات
$permissions = getUserPermissions();

// ===== تحديد المتغيرات =====
$is_admin = ($_SESSION['user_role'] ?? '') === 'admin';
$is_manager = in_array($_SESSION['user_role'] ?? '', ['admin', 'manager']);

try {
    $totalProducts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    $totalCustomers = $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
    $totalSuppliers = $pdo->query("SELECT COUNT(*) FROM suppliers")->fetchColumn();
    $todayInvoices = $pdo->query("SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $todaySales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE DATE(created_at) = CURDATE() AND status = 'paid'")->fetchColumn();
    $monthSales = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'paid'")->fetchColumn();
    
    $lowStockProducts = $pdo->query("SELECT id, name, quantity, min_quantity FROM products WHERE quantity <= min_quantity LIMIT 5")->fetchAll();
    $lowStock = count($lowStockProducts);
    
    $recentInvoices = $pdo->query("SELECT i.*, c.name as customer_name FROM invoices i LEFT JOIN customers c ON i.customer_id = c.id ORDER BY i.id DESC LIMIT 5")->fetchAll();
    
    $topProducts = $pdo->query("
        SELECT p.id, p.name, p.price, p.image, 
               COALESCE(SUM(ii.quantity), 0) as total_sold,
               COALESCE(SUM(ii.subtotal), 0) as total_revenue
        FROM products p
        LEFT JOIN invoice_items ii ON p.id = ii.product_id
        GROUP BY p.id
        ORDER BY total_sold DESC
        LIMIT 5
    ")->fetchAll();
    
    $paymentBalances = $pdo->query("
        SELECT 
            pm.id,
            pm.name,
            pm.type,
            COALESCE(pb.balance, 0) as balance,
            (SELECT notes FROM payment_transactions pt WHERE pt.payment_method_id = pm.id ORDER BY pt.id DESC LIMIT 1) as last_transaction_note,
            (SELECT created_at FROM payment_transactions pt WHERE pt.payment_method_id = pm.id ORDER BY pt.id DESC LIMIT 1) as last_transaction_date,
            (SELECT type FROM payment_transactions pt WHERE pt.payment_method_id = pm.id ORDER BY pt.id DESC LIMIT 1) as last_transaction_type,
            (SELECT amount FROM payment_transactions pt WHERE pt.payment_method_id = pm.id ORDER BY pt.id DESC LIMIT 1) as last_transaction_amount
        FROM payment_methods pm
        LEFT JOIN payment_balances pb ON pm.id = pb.payment_method_id
        WHERE pm.is_active = 1
        GROUP BY pm.id, pm.name, pm.type, pb.balance
        ORDER BY pm.sort_order ASC
    ")->fetchAll();
    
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
    
} catch (PDOException $e) {
    $totalProducts = $totalCustomers = $totalSuppliers = $todayInvoices = 0;
    $todaySales = $monthSales = $lowStock = 0;
    $lowStockProducts = [];
    $recentInvoices = [];
    $topProducts = [];
    $paymentBalances = [];
    $recentTransactions = [];
}

$isActivated = isset($_SESSION['activated']) && $_SESSION['activated'] === true;
$isTrial = isset($_SESSION['trial']) && $_SESSION['trial'] === true;
$daysLeft = $_SESSION['days_left'] ?? 0;

// ✅ تجديد توكن CSRF
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - <?php echo $system_name; ?> DIV POINT</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .dashboard-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .stat-card { background: var(--bg-card); border-radius: 10px; padding: 18px; box-shadow: var(--shadow); text-align: center; border: 1px solid var(--border-color); transition: all 0.3s; }
        .stat-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); }
        .stat-card .icon { font-size: 28px; margin-bottom: 8px; }
        .stat-card .number { font-size: 26px; font-weight: bold; color: var(--text-primary); }
        .stat-card .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .stat-card.primary .icon { color: #1a1a2e; }
        .stat-card.success .icon { color: #28a745; }
        .stat-card.warning .icon { color: #ffc107; }
        .stat-card.danger .icon { color: #dc3545; }
        .stat-card.info .icon { color: #17a2b8; }
        .dashboard-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 18px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        .card-title { font-size: 17px; font-weight: bold; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .card-title a { font-size: 12px; font-weight: normal; color: var(--primary-color); }
        .invoice-list { list-style: none; padding: 0; }
        .invoice-list li { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border-color); font-size: 13px; }
        .invoice-list li:last-child { border-bottom: none; }
        .invoice-list .invoice-no { font-weight: bold; font-size: 13px; }
        .invoice-list .invoice-customer { font-size: 12px; color: var(--text-muted); }
        .invoice-list .invoice-amount { font-weight: bold; color: #28a745; font-size: 13px; }
        .product-list { list-style: none; padding: 0; }
        .product-list li { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--border-color); font-size: 13px; }
        .product-list li:last-child { border-bottom: none; }
        .product-list .product-img { width: 35px; height: 35px; border-radius: 6px; object-fit: cover; background: var(--bg-secondary); }
        .product-list .product-name { font-weight: bold; font-size: 13px; }
        .product-list .product-sales { font-size: 11px; color: var(--text-muted); }
        .product-list .product-revenue { font-weight: bold; color: #28a745; font-size: 13px; }
        .activation-status { background: var(--bg-card); border-radius: 8px; padding: 12px 18px; margin-bottom: 18px; border: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .activation-status .info { display: flex; align-items: center; gap: 10px; font-size: 14px; }
        .activation-status .info .icon { font-size: 22px; }
        .activation-status .btn { padding: 6px 16px; border-radius: 5px; font-size: 13px; font-weight: bold; border: none; cursor: pointer; transition: var(--transition); }
        .activation-status .btn-success { background: #28a745; color: #fff; }
        .activation-status .btn-success:hover { background: #218838; }
        .activation-status .btn-warning { background: #ffc107; color: #000; }
        .activation-status .btn-warning:hover { background: #e0a800; }
        .alert-box { background: #fff3cd; border: 1px solid #ffc107; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px; display: flex; align-items: center; gap: 12px; font-size: 14px; }
        .alert-box .icon { font-size: 20px; color: #856404; }
        .alert-box .content { flex: 1; }
        .alert-box .content .title { font-weight: bold; color: #856404; }
        .alert-box .content .desc { font-size: 13px; color: #856404; }
        .alert-box .btn { background: #ffc107; color: #000; padding: 4px 14px; border-radius: 5px; font-size: 12px; font-weight: bold; border: none; cursor: pointer; }
        .alert-box .btn:hover { background: #e0a800; }
        .balances-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .balance-card { background: var(--bg-card); border-radius: 10px; padding: 18px; box-shadow: var(--shadow); border: 1px solid var(--border-color); transition: all 0.3s; }
        .balance-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); }
        .balance-card .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .balance-card .header .name { font-size: 15px; font-weight: bold; color: var(--text-primary); }
        .balance-card .header .icon { font-size: 22px; }
        .balance-card .balance { font-size: 24px; font-weight: bold; }
        .balance-card .balance.positive { color: #28a745; }
        .balance-card .balance.negative { color: #dc3545; }
        .balance-card .balance.zero { color: #999; }
        .balance-card .last-transaction { font-size: 11px; color: var(--text-muted); margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border-color); }
        .balance-card .last-transaction .type-deposit { color: #28a745; }
        .balance-card .last-transaction .type-withdraw { color: #dc3545; }
        .transaction-list { list-style: none; padding: 0; }
        .transaction-list li { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; border-bottom: 1px solid var(--border-color); font-size: 12px; }
        .transaction-list li:last-child { border-bottom: none; }
        .transaction-list .deposit { color: #28a745; }
        .transaction-list .withdraw { color: #dc3545; }
        .transaction-list .date { font-size: 10px; color: var(--text-muted); }
        @media (max-width: 768px) { .dashboard-stats { grid-template-columns: repeat(2, 1fr); gap: 10px; } .stat-card .number { font-size: 20px; } .dashboard-grid { grid-template-columns: 1fr; } .activation-status { flex-direction: column; align-items: stretch; text-align: center; } .activation-status .info { justify-content: center; } .balances-grid { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 480px) { .dashboard-stats { grid-template-columns: 1fr; } .balances-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <?php if ($is_admin): ?>
        <div class="activation-status">
            <div class="info">
                <span class="icon"><?php if ($isActivated): ?>✅<?php elseif ($isTrial && $daysLeft > 0): ?>⏳<?php else: ?>🔒<?php endif; ?></span>
                <span>
                    <?php if ($isActivated): ?>
                        <strong style="color: #28a745;">✅ النظام مفعل</strong>
                        <span style="color: #666; font-size: 13px;">- ينتهي في: <?php echo $_SESSION['expiry'] ?? 'غير محدد'; ?> (متبقي <?php echo $daysLeft; ?> يوم)</span>
                    <?php elseif ($isTrial && $daysLeft > 0): ?>
                        <strong style="color: #ffc107;">⏳ الفترة التجريبية</strong>
                        <span style="color: #666; font-size: 13px;">- متبقي <?php echo $daysLeft; ?> يوم</span>
                    <?php else: ?>
                        <strong style="color: #dc3545;">🔒 النظام غير مفعل</strong>
                        <span style="color: #666; font-size: 13px;">- يرجى التفعيل أو بدء الفترة التجريبية</span>
                    <?php endif; ?>
                </span>
            </div>
            <div>
                <?php if (!$isActivated && !$isTrial): ?>
                    <a href="activate.php" class="btn btn-success">🔓 تفعيل النظام</a>
                <?php elseif ($isTrial && $daysLeft > 0): ?>
                    <a href="activate.php?force=1" class="btn btn-warning">🔄 تجديد التفعيل</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- ===== أرصدة طرق الدفع ===== -->
        <?php if (($is_admin || $is_manager) && count($paymentBalances) > 0): ?>
            <div class="balances-grid">
                <?php foreach ($paymentBalances as $pm): 
                    $balance = floatval($pm['balance']);
                    $balance_class = $balance > 0 ? 'positive' : ($balance < 0 ? 'negative' : 'zero');
                    $type_icons = ['cash' => '💰', 'instapay' => '📱', 'vodafone' => '📱', 'bank' => '🏦', 'other' => '🔹'];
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
                        <?php if ($pm['last_transaction_date']): ?>
                            <div class="last-transaction">
                                <?php 
                                    $type_label = $pm['last_transaction_type'] == 'deposit' ? 'إيداع' : 'صرف';
                                    $type_class = $pm['last_transaction_type'] == 'deposit' ? 'type-deposit' : 'type-withdraw';
                                    $amount = floatval($pm['last_transaction_amount']);
                                    $amount_text = ($pm['last_transaction_type'] == 'deposit' ? '+' : '-') . number_format(abs($amount), 2) . ' ' . $currency_name;
                                ?>
                                <span class="<?php echo $type_class; ?>">
                                    <?php echo $type_label; ?>: <?php echo $amount_text; ?>
                                </span>
                                <br>
                                <span style="font-size:10px;color:#999;">
                                    <?php echo date('Y-m-d H:i', strtotime($pm['last_transaction_date'])); ?>
                                </span>
                                <br>
                                <span style="font-size:10px;color:#999;">
                                    <?php echo htmlspecialchars($pm['last_transaction_note'] ?? '-'); ?>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="last-transaction" style="color:#999;">لا توجد حركات</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- ===== آخر الحركات المالية ===== -->
        <?php if (count($recentTransactions) > 0): ?>
            <div class="card" style="margin-bottom:20px;">
                <div class="card-title">
                    📋 آخر الحركات المالية
                    <a href="payment_statement.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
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
        
        <?php if ($lowStock > 0 && ($is_admin || $is_manager)): ?>
            <div class="alert-box">
                <span class="icon">⚠️</span>
                <div class="content">
                    <div class="title">📦 تنبيه: منتجات منخفضة المخزون</div>
                    <div class="desc">
                        <?php foreach ($lowStockProducts as $p): ?>
                            <div style="font-size:13px;padding:3px 0;border-bottom:1px dashed rgba(255,193,7,0.3);">
                                🟡 <strong><?php echo htmlspecialchars($p['name']); ?></strong> 
                                - المتبقي: <strong style="color:#dc3545;"><?php echo $p['quantity']; ?></strong> 
                                (الحد الأدنى: <?php echo $p['min_quantity']; ?>)
                            </div>
                        <?php endforeach; ?>
                        <?php if ($lowStock > 5): ?>
                            <div style="font-size:12px;color:#856404;margin-top:5px;">+ <?php echo ($lowStock - 5); ?> منتجات أخرى...</div>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="products.php?filter=low" class="btn">عرض الكل</a>
            </div>
        <?php endif; ?>
        
        <div class="dashboard-stats">
            <?php if ($permissions['products_view']): ?>
            <div class="stat-card primary">
                <div class="icon"><i class="fas fa-box"></i></div>
                <div class="number"><?php echo number_format($totalProducts); ?></div>
                <div class="label">إجمالي المنتجات</div>
            </div>
            <?php endif; ?>
            
            <?php if ($permissions['customers_view']): ?>
            <div class="stat-card success">
                <div class="icon"><i class="fas fa-users"></i></div>
                <div class="number"><?php echo number_format($totalCustomers); ?></div>
                <div class="label">إجمالي العملاء</div>
            </div>
            <?php endif; ?>
            
            <?php if ($permissions['suppliers_view']): ?>
            <div class="stat-card warning">
                <div class="icon"><i class="fas fa-truck"></i></div>
                <div class="number"><?php echo number_format($totalSuppliers); ?></div>
                <div class="label">إجمالي الموردين</div>
            </div>
            <?php endif; ?>
            
            <?php if ($permissions['dashboard']): ?>
            <div class="stat-card info">
                <div class="icon"><i class="fas fa-file-invoice"></i></div>
                <div class="number"><?php echo number_format($todayInvoices); ?></div>
                <div class="label">فواتير اليوم</div>
            </div>
            <?php endif; ?>
            
            <?php if ($permissions['dashboard']): ?>
            <div class="stat-card success">
                <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                <div class="number"><?php echo number_format($todaySales, 2) . ' ' . $currency_name; ?></div>
                <div class="label">مبيعات اليوم</div>
            </div>
            <?php endif; ?>
            
            <?php if ($permissions['dashboard']): ?>
            <div class="stat-card primary">
                <div class="icon"><i class="fas fa-calendar-alt"></i></div>
                <div class="number"><?php echo number_format($monthSales, 2) . ' ' . $currency_name; ?></div>
                <div class="label">مبيعات الشهر</div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="dashboard-grid">
            <div class="card">
                <div class="card-title">
                    📋 آخر الفواتير
                    <a href="reports.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                </div>
                <?php if (count($recentInvoices) > 0): ?>
                    <ul class="invoice-list">
                        <?php foreach ($recentInvoices as $invoice): ?>
                            <li>
                                <div>
                                    <div class="invoice-no"><?php echo $invoice['invoice_no']; ?></div>
                                    <div class="invoice-customer"><i class="fas fa-user"></i> <?php echo $invoice['customer_name'] ?? 'عميل غير محدد'; ?></div>
                                    <div style="font-size: 11px; color: var(--text-muted);"><i class="fas fa-clock"></i> <?php echo date('Y-m-d H:i', strtotime($invoice['created_at'])); ?></div>
                                </div>
                                <div style="text-align: left;">
                                    <div class="invoice-amount"><?php echo number_format($invoice['grand_total'], 2) . ' ' . $currency_name; ?></div>
                                    <span class="badge badge-<?php echo $invoice['status'] == 'paid' ? 'success' : 'warning'; ?>">
                                        <?php echo $invoice['status'] == 'paid' ? '✅ مدفوع' : '⏳ معلق'; ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-muted); padding: 20px 0; font-size: 14px;">
                        <i class="fas fa-inbox" style="font-size: 36px; display: block; margin-bottom: 8px;"></i>
                        لا توجد فواتير حتى الآن
                    </p>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <div class="card-title">
                    🏆 أفضل المنتجات
                    <a href="reports.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                </div>
                <?php if (count($topProducts) > 0): ?>
                    <ul class="product-list">
                        <?php foreach ($topProducts as $product): ?>
                            <li>
                                <img src="../assets/images/products/<?php echo $product['image'] ?? 'default.jpg'; ?>" 
                                     alt="<?php echo $product['name']; ?>" 
                                     class="product-img"
                                     onerror="this.src='../assets/images/default-product.jpg'">
                                <div style="flex:1;">
                                    <div class="product-name"><?php echo $product['name']; ?></div>
                                    <div class="product-sales"><i class="fas fa-shopping-cart"></i> <?php echo $product['total_sold']; ?> مبيعات</div>
                                </div>
                                <div class="product-revenue"><?php echo number_format($product['total_revenue'], 2) . ' ' . $currency_name; ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-muted); padding: 20px 0; font-size: 14px;">
                        <i class="fas fa-chart-line" style="font-size: 36px; display: block; margin-bottom: 8px;"></i>
                        لا توجد مبيعات حتى الآن
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/main.js"></script>
</body>
</html>