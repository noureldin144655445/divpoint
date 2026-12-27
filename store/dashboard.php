<?php
/**
 * لوحة تحكم العميل - المتجر الإلكتروني
 * المسار: store/dashboard.php
 * ✅ عرض ملخص الحساب
 * ✅ عرض سجل الطلبات مع الحالات
 * ✅ إمكانية إلغاء الطلب
 * ✅ إمكانية عرض تفاصيل الطلب
 * ✅ إحصائيات سريعة
 * ✅ عرض اسم العميل ورقم الهاتف بشكل صحيح
 * ✅ إصلاح مشكلة تاريخ التسجيل
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

// ✅ التحقق من تسجيل الدخول - يجب أن يكون العميل مسجل دخول
if (!isset($_SESSION['store_customer_id'])) {
    header('Location: login.php?redirect=dashboard');
    exit;
}

$customer_id = $_SESSION['store_customer_id'];

// ✅ جلب بيانات العميل من قاعدة البيانات مباشرة
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    // إذا لم يوجد العميل، تدمير الجلسة والخروج
    session_destroy();
    header('Location: login.php');
    exit;
}
// stie name
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $system_name = $row['setting_value'];
}

$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}

// ✅ تحديث متغيرات الجلسة من قاعدة البيانات
$_SESSION['store_customer_name'] = $customer['name'];
$_SESSION['store_customer_phone'] = $customer['phone'];

// ✅ متغيرات العرض
$customer_name = $customer['name'];
$customer_phone = $customer['phone'];

$currency_name = getCurrencySymbol();

// ✅ التحقق من تاريخ التسجيل - إذا كان فارغاً أو 1970 نستخدم تاريخ اليوم
$registration_date = $customer['created_at'] ?? date('Y-m-d H:i:s');
if (strpos($registration_date, '1970') !== false || $registration_date == '0000-00-00 00:00:00' || empty($registration_date)) {
    $registration_date = date('Y-m-d H:i:s');
}

// ============================================
// ✅ جلب إحصائيات العميل
// ============================================
// إجمالي الطلبات
$stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = ?");
$stmt->execute([$customer_id]);
$total_orders = $stmt->fetchColumn();

// الطلبات المدفوعة
$stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status = 'paid'");
$stmt->execute([$customer_id]);
$paid_orders = $stmt->fetchColumn();

// الطلبات المعلقة (قيد المراجعة)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status IN ('pending', 'processing')");
$stmt->execute([$customer_id]);
$pending_orders = $stmt->fetchColumn();

// الطلبات الملغية
$stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status = 'cancelled'");
$stmt->execute([$customer_id]);
$cancelled_orders = $stmt->fetchColumn();

// إجمالي المشتريات
$stmt = $pdo->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE customer_id = ? AND status = 'paid'");
$stmt->execute([$customer_id]);
$total_spent = $stmt->fetchColumn();

// ============================================
// ✅ جلب آخر 10 طلبات
// ============================================
$stmt = $pdo->prepare("
    SELECT i.*, 
           COALESCE(
               (SELECT COUNT(*) FROM order_status_logs WHERE invoice_id = i.id),
               0
           ) as status_updates_count
    FROM invoices i
    WHERE i.customer_id = ?
    ORDER BY i.id DESC
    LIMIT 10
");
$stmt->execute([$customer_id]);
$recent_orders = $stmt->fetchAll();

// ============================================
// ✅ جلب سجل النقاط (آخر 10)
// ============================================
$stmt = $pdo->prepare("
    SELECT * FROM points_log 
    WHERE customer_id = ? 
    ORDER BY id DESC 
    LIMIT 10
");
$stmt->execute([$customer_id]);
$points_history = $stmt->fetchAll();

// ============================================
// ✅ معالجة إلغاء الطلب
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'cancel_order' && isset($_GET['id'])) {
    $order_id = intval($_GET['id']);
    
    // التحقق من أن الطلب يخص العميل
    $stmt = $pdo->prepare("SELECT status, invoice_no, paid_amount FROM invoices WHERE id = ? AND customer_id = ?");
    $stmt->execute([$order_id, $customer_id]);
    $order = $stmt->fetch();
    
    if ($order && in_array($order['status'], ['pending', 'confirmed', 'processing'])) {
        try {
            $pdo->beginTransaction();
            
            // ✅ جلب منتجات الفاتورة لاسترجاع المخزون
            $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
            $stmt->execute([$order_id]);
            $items = $stmt->fetchAll();
            
            // ✅ استرجاع المخزون
            foreach ($items as $item) {
                $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
            
            // ✅ إذا كان هناك مبلغ مدفوع، نقوم بإنشاء مرتجع
            if ($order['paid_amount'] > 0) {
                // إنشاء مرتجع مبيعات
                $return_no = generateReturnNo('SR');
                $stmt = $pdo->prepare("
                    INSERT INTO sales_returns 
                    (return_no, invoice_id, customer_id, user_id, total, notes, status) 
                    VALUES (?, ?, ?, ?, ?, ?, 'approved')
                ");
                $stmt->execute([
                    $return_no,
                    $order_id,
                    $customer_id,
                    1,
                    $order['paid_amount'],
                    'مرتجع تلقائي بسبب إلغاء الطلب بواسطة العميل'
                ]);
                $return_id = $pdo->lastInsertId();
                
                // إضافة تفاصيل المرتجع
                foreach ($items as $item) {
                    $stmt = $pdo->prepare("
                        INSERT INTO sales_return_items (return_id, product_id, quantity, price, subtotal) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $return_id,
                        $item['product_id'],
                        $item['quantity'],
                        $item['price'],
                        $item['subtotal']
                    ]);
                }
                
                // إنشاء سند صرف (Refund)
                $voucher_no = generateVoucherNo('PAY');
                $stmt = $pdo->prepare("
                    INSERT INTO payment_vouchers 
                    (voucher_no, customer_id, amount, notes, date, created_by, status) 
                    VALUES (?, ?, ?, ?, NOW(), ?, 'completed')
                ");
                $stmt->execute([
                    $voucher_no,
                    $customer_id,
                    $order['paid_amount'],
                    'استرداد مبلغ طلب ملغي ' . $order['invoice_no'] . ' (مرتجع #' . $return_no . ')',
                    1
                ]);
                
                // خصم النقاط إذا كانت مكتسبة
                $stmt = $pdo->prepare("
                    SELECT points FROM points_log 
                    WHERE reference_id = ? AND reference_type = 'invoice' AND type = 'earned'
                ");
                $stmt->execute([$order_id]);
                $points = $stmt->fetchAll();
                
                if (!empty($points)) {
                    $total_points = 0;
                    foreach ($points as $p) {
                        $total_points += $p['points'];
                    }
                    if ($total_points > 0) {
                        $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
                        $stmt->execute([$total_points, $customer_id]);
                        
                        $stmt = $pdo->prepare("
                            INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes) 
                            VALUES (?, ?, 'adjusted', ?, 'refund', ?)
                        ");
                        $stmt->execute([
                            $customer_id,
                            -$total_points,
                            $order_id,
                            'خصم نقاط بسبب إلغاء الطلب #' . $order['invoice_no']
                        ]);
                    }
                }
                
                // تحديث الفاتورة - تصفير المبلغ المدفوع
                $stmt = $pdo->prepare("
                    UPDATE invoices 
                    SET paid_amount = 0, 
                        remaining_amount = grand_total, 
                        status = 'cancelled' 
                    WHERE id = ?
                ");
                $stmt->execute([$order_id]);
                
                $refund_message = ' وتم إرجاع المبلغ المدفوع (' . number_format($order['paid_amount'], 2) . ' ' . $currency_name . ')';
                
            } else {
                // ✅ إذا لم يكن هناك مبلغ مدفوع
                $stmt = $pdo->prepare("UPDATE invoices SET status = 'cancelled' WHERE id = ?");
                $stmt->execute([$order_id]);
                $refund_message = '';
            }
            
            // ✅ تسجيل في سجل الحالة
            $stmt = $pdo->prepare("
                INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
                VALUES (?, 'cancelled', ?, ?)
            ");
            $stmt->execute([
                $order_id,
                'تم إلغاء الطلب بواسطة العميل' . $refund_message . ' وتم استرجاع المخزون',
                $customer_name
            ]);
            
            $pdo->commit();
            
            $success_message = '✅ تم إلغاء الطلب بنجاح!' . $refund_message;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error_message = '❌ حدث خطأ أثناء إلغاء الطلب: ' . $e->getMessage();
        }
    } else {
        $error_message = '❌ لا يمكن إلغاء هذا الطلب';
    }
    
    // إعادة التوجيه لتحديث الصفحة
    if (isset($success_message)) {
        $_SESSION['dashboard_message'] = $success_message;
        $_SESSION['dashboard_message_type'] = 'success';
    } elseif (isset($error_message)) {
        $_SESSION['dashboard_message'] = $error_message;
        $_SESSION['dashboard_message_type'] = 'error';
    }
    
    header('Location: dashboard.php');
    exit;
}

// ============================================
// ✅ عرض رسائل الجلسة
// ============================================
$message = '';
$message_type = '';
if (isset($_SESSION['dashboard_message'])) {
    $message = $_SESSION['dashboard_message'];
    $message_type = $_SESSION['dashboard_message_type'] ?? 'success';
    unset($_SESSION['dashboard_message']);
    unset($_SESSION['dashboard_message_type']);
}

// ============================================
// ✅ دالة عرض حالة الطلب
// ============================================
function getOrderBadge($status) {
    $statuses = [
        'pending' => ['label' => '⏳ قيد المراجعة', 'class' => 'pending'],
        'confirmed' => ['label' => '✅ مؤكد', 'class' => 'confirmed'],
        'processing' => ['label' => '📦 جاري التجهيز', 'class' => 'processing'],
        'shipped' => ['label' => '🚚 تم الشحن', 'class' => 'shipped'],
        'delivered' => ['label' => '🏠 تم التسليم', 'class' => 'delivered'],
        'paid' => ['label' => '✅ مدفوع', 'class' => 'paid'],
        'partial' => ['label' => '⏳ مدفوع جزئياً', 'class' => 'partial'],
        'credit' => ['label' => '📝 آجل', 'class' => 'credit'],
        'cancelled' => ['label' => '❌ ملغي', 'class' => 'cancelled'],
        'rejected' => ['label' => '⛔ مرفوض', 'class' => 'rejected']
    ];
    return $statuses[$status] ?? ['label' => $status, 'class' => 'pending'];
}

// ============================================
// ✅ دالة عرض حالة الدفع
// ============================================
function getPaymentStatus($order) {
    $grand_total = floatval($order['grand_total'] ?? 0);
    $paid_amount = floatval($order['paid_amount'] ?? 0);
    $remaining = $grand_total - $paid_amount;
    
    if ($remaining <= 0.01 && $paid_amount > 0) {
        return ['label' => '✅ مدفوع', 'class' => 'paid'];
    } elseif ($paid_amount > 0 && $remaining > 0.01) {
        return ['label' => '⏳ مدفوع جزئياً', 'class' => 'partial'];
    } else {
        return ['label' => '📝 غير مدفوع', 'class' => 'credit'];
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .dashboard-container { max-width: 1200px; margin: 20px auto; }
        
        /* ===== البطاقات الإحصائية ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 18px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            transition: all 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        .stat-card .number {
            font-size: 28px;
            font-weight: 800;
            color: #1a1a2e;
        }
        .stat-card .number.points {
            color: #f7971e;
        }
        .stat-card .number.orders {
            color: #4a6cf7;
        }
        .stat-card .number.spent {
            color: #28a745;
        }
        .stat-card .label {
            font-size: 13px;
            color: #6c757d;
            margin-top: 3px;
        }
        
        /* ===== بنر الترحيب ===== */
        .welcome-banner {
            background: linear-gradient(135deg, #0f0c29, #302b63);
            border-radius: 16px;
            padding: 30px;
            color: #fff;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .welcome-banner .user-info {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .welcome-banner .user-info h2 {
            margin: 0;
            font-size: 24px;
            color: #fff;
        }
        .welcome-banner .user-info .user-details {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            margin-top: 5px;
        }
        .welcome-banner .user-info .user-details span {
            font-size: 14px;
            opacity: 0.85;
            display: flex;
            align-items: center;
            gap: 6px;
            color: rgba(255,255,255,0.9);
        }
        .welcome-banner .user-info .user-details i {
            opacity: 0.7;
            color: #f7971e;
        }
        .welcome-banner .points-display {
            background: rgba(255,255,255,0.1);
            padding: 12px 25px;
            border-radius: 10px;
            font-size: 18px;
            text-align: center;
            min-width: 180px;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .welcome-banner .points-display .points-number {
            color: #f7971e;
            font-weight: 800;
            font-size: 28px;
        }
        .welcome-banner .points-display .points-label {
            display: block;
            font-size: 13px;
            opacity: 0.7;
        }
        .welcome-banner .points-display .points-value {
            display: block;
            font-size: 13px;
            opacity: 0.5;
            margin-top: 2px;
        }
        
        /* ===== جدول الطلبات ===== */
        .orders-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        .orders-table th {
            background: #f8f9fa;
            padding: 12px;
            text-align: right;
            border-bottom: 2px solid #e9ecef;
            font-weight: 600;
            color: #495057;
        }
        .orders-table td {
            padding: 12px;
            border-bottom: 1px solid #e9ecef;
            color: #1a1a2e;
        }
        .orders-table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .status-pending { background: #d1ecf1; color: #0c5460; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-processing { background: #fff3cd; color: #856404; }
        .status-shipped { background: #cce5ff; color: #004085; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-partial { background: #fff3cd; color: #856404; }
        .status-credit { background: #f8d7da; color: #721c24; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        
        .btn-action {
            padding: 4px 12px;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-action:hover {
            transform: translateY(-2px);
        }
        .btn-view { background: #17a2b8; color: #fff; }
        .btn-view:hover { background: #138496; }
        .btn-cancel { background: #dc3545; color: #fff; }
        .btn-cancel:hover { background: #c82333; }
        
        .btn-cancel-disabled {
            background: #6c757d;
            color: #fff;
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .card {
            background: #fff;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            margin-bottom: 20px;
        }
        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #1a1a2e;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .card-title a {
            font-size: 14px;
            font-weight: 400;
            color: #17a2b8;
            text-decoration: none;
        }
        .card-title a:hover {
            text-decoration: underline;
        }
        
        .points-history-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f1f3f5;
            font-size: 13px;
        }
        .points-history-item:last-child {
            border-bottom: none;
        }
        .points-history-item .points-positive {
            color: #28a745;
            font-weight: 700;
        }
        .points-history-item .points-negative {
            color: #dc3545;
            font-weight: 700;
        }
        
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 15px;
            text-align: center;
            font-weight: 600;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .no-orders {
            text-align: center;
            padding: 30px;
            color: #6c757d;
        }
        .no-orders i {
            font-size: 48px;
            display: block;
            margin-bottom: 10px;
            color: #dee2e6;
        }
        
        .quick-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        .quick-actions .btn {
            padding: 10px 25px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }
        .quick-actions .btn:hover {
            transform: translateY(-2px);
        }
        .btn-primary { background: #4a6cf7; color: #fff; }
        .btn-primary:hover { background: #3b5de7; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-info:hover { background: #138496; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .welcome-banner { flex-direction: column; text-align: center; }
            .welcome-banner .user-info .user-details { justify-content: center; }
            .orders-table { font-size: 12px; }
            .orders-table th, .orders-table td { padding: 8px; }
            .quick-actions { flex-direction: column; }
            .quick-actions .btn { width: 100%; justify-content: center; }
        }
        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="dashboard-container">
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <!-- ===== بنر الترحيب ===== -->
            <div class="welcome-banner">
                <div class="user-info">
                    <h2>👋 مرحباً، <strong><?php echo htmlspecialchars($customer_name); ?></strong></h2>
                    <div class="user-details">
                        <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($customer_phone); ?></span>
                        <span><i class="fas fa-calendar-alt"></i> عضو منذ <?php echo date('Y-m-d', strtotime($registration_date)); ?></span>
                        <?php if (!empty($customer['address'])): ?>
                            <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($customer['address']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="points-display">
                    <span class="points-number"><?php echo number_format($customer['points']); ?></span>
                    <span class="points-label">⭐ النقاط المتاحة</span>
                    <span class="points-value">تساوي <?php echo number_format($customer['points'] * 0.10, 2); ?> <?php echo $currency_name; ?></span>
                </div>
            </div>
            
            <!-- ===== الإحصائيات ===== -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="number orders"><?php echo number_format($total_orders); ?></div>
                    <div class="label">📦 إجمالي الطلبات</div>
                </div>
                <div class="stat-card">
                    <div class="number" style="color:#28a745;"><?php echo number_format($paid_orders); ?></div>
                    <div class="label">✅ مدفوعة</div>
                </div>
                <div class="stat-card">
                    <div class="number" style="color:#ffc107;"><?php echo number_format($pending_orders); ?></div>
                    <div class="label">⏳ معلقة</div>
                </div>
                <div class="stat-card">
                    <div class="number spent"><?php echo number_format($total_spent, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">💰 إجمالي المشتريات</div>
                </div>
                <div class="stat-card">
                    <div class="number points"><?php echo number_format($customer['points']); ?></div>
                    <div class="label">⭐ النقاط</div>
                </div>
                <div class="stat-card">
                    <div class="number" style="color:#dc3545;"><?php echo number_format($cancelled_orders); ?></div>
                    <div class="label">❌ ملغية</div>
                </div>
            </div>
            
            <!-- ===== أزرار سريعة ===== -->
            <div class="card">
                <div class="card-title">
                    🚀 إجراءات سريعة
                </div>
                <div class="quick-actions">
                    <a href="index.php" class="btn btn-primary"><i class="fas fa-shopping-bag"></i> متابعة التسوق</a>
                    <a href="points.php" class="btn btn-info"><i class="fas fa-star"></i> بوابة النقاط</a>
                    <a href="track_order.php" class="btn btn-success"><i class="fas fa-truck"></i> تتبع الطلب</a>
                    <a href="profile.php" class="btn btn-secondary"><i class="fas fa-user"></i> ملفي الشخصي</a>
                </div>
            </div>
            
            <!-- ===== سجل الطلبات ===== -->
            <div class="card">
                <div class="card-title">
                    📋 آخر الطلبات
                    <?php if ($total_orders > 10): ?>
                        <a href="track_order.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                    <?php endif; ?>
                </div>
                
                <?php if (count($recent_orders) > 0): ?>
                    <div class="table-responsive">
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>رقم الفاتورة</th>
                                    <th>التاريخ</th>
                                    <th>الإجمالي</th>
                                    <th>الدفع</th>
                                    <th>حالة الطلب</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_orders as $order): 
                                    $order_status = getOrderBadge($order['status']);
                                    $payment_status = getPaymentStatus($order);
                                    $can_cancel = in_array($order['status'], ['pending', 'confirmed', 'processing']);
                                    $is_cancelled = $order['status'] == 'cancelled';
                                ?>
                                    <tr>
                                        <td><strong><?php echo $order['invoice_no']; ?></strong></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></td>
                                        <td><?php echo number_format($order['grand_total'], 2) . ' ' . $currency_name; ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $payment_status['class']; ?>">
                                                <?php echo $payment_status['label']; ?>
                                            </span>
                                            <?php if ($is_cancelled && $order['paid_amount'] > 0): ?>
                                                <br>
                                                <small style="color:#28a745;font-size:10px;">🔄 تم الإرجاع</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $order_status['class']; ?>">
                                                <?php echo $order_status['label']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="display:flex;gap:5px;flex-wrap:wrap;">
                                                <a href="track_order.php?invoice_no=<?php echo $order['invoice_no']; ?>" class="btn-action btn-view">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <?php if ($can_cancel): ?>
                                                    <a href="dashboard.php?action=cancel_order&id=<?php echo $order['id']; ?>" 
                                                       class="btn-action btn-cancel"
                                                       onclick="return confirm('⚠️ هل أنت متأكد من إلغاء هذا الطلب؟\nسيتم إرجاع المبلغ المدفوع (إن وجد) واسترجاع المخزون.\nهذا الإجراء لا يمكن التراجع عنه.')">
                                                        <i class="fas fa-times"></i> إلغاء
                                                    </a>
                                                <?php else: ?>
                                                    <span class="btn-action btn-cancel-disabled" title="لا يمكن إلغاء هذا الطلب">
                                                        <i class="fas fa-times"></i> إلغاء
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-orders">
                        <i class="fas fa-inbox"></i>
                        <p>لا توجد طلبات حتى الآن</p>
                        <a href="index.php" class="btn btn-primary btn-sm" style="display:inline-block;width:auto;margin-top:10px;">
                            <i class="fas fa-arrow-right"></i> تسوق الآن
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- ===== سجل النقاط ===== -->
            <div class="card">
                <div class="card-title">
                    ⭐ سجل النقاط
                    <a href="points.php">عرض الكل <i class="fas fa-arrow-left"></i></a>
                </div>
                
                <?php if (count($points_history) > 0): ?>
                    <?php foreach ($points_history as $log): ?>
                        <div class="points-history-item">
                            <div>
                                <span class="<?php echo $log['points'] > 0 ? 'points-positive' : 'points-negative'; ?>">
                                    <?php echo $log['points'] > 0 ? '+' : ''; ?><?php echo $log['points']; ?> نقطة
                                </span>
                                <span style="color:#6c757d;font-size:12px;margin-right:10px;">
                                    <?php 
                                    $types = [
                                        'earned' => 'مكتسبة ✅',
                                        'used' => 'مستخدمة ❌',
                                        'expired' => 'منتهية ⏳',
                                        'adjusted' => 'تعديل 🔄'
                                    ];
                                    echo $types[$log['type']] ?? $log['type'];
                                    ?>
                                </span>
                            </div>
                            <div style="font-size:12px;color:#6c757d;">
                                <?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?>
                                <br>
                                <small><?php echo htmlspecialchars($log['notes'] ?? ''); ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align:center;color:#6c757d;padding:20px;">
                        <i class="fas fa-star" style="font-size:32px;display:block;margin-bottom:10px;color:#dee2e6;"></i>
                        لا توجد سجلات نقاط
                    </div>
                <?php endif; ?>
            </div>
            
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
</body>
</html>