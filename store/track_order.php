<?php
/**
 * صفحة تتبع الطلب - عرض حالة الفاتورة والتحديثات
 * المسار: store/track_order.php
 * ✅ عرض حالة الدفع بشكل صحيح (مدفوع / غير مدفوع / مسترد)
 * ✅ التحقق من سندات الصرف بعد تاريخ الفاتورة
 * ✅ عرض حالة الطلب
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';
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
$currency_name = getCurrencySymbol();

// ============================================
// ✅ إنشاء جدول order_status_logs إذا لم يكن موجوداً
// ============================================
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `order_status_logs` (
            `id` INT PRIMARY KEY AUTO_INCREMENT,
            `invoice_id` INT NOT NULL,
            `status` VARCHAR(50) NOT NULL,
            `notes` TEXT NULL,
            `created_by` VARCHAR(100) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_invoice_id` (`invoice_id`),
            INDEX `idx_status` (`status`),
            INDEX `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {}

// ============================================
// ✅ الحصول على رقم الطلب أو الهاتف
// ============================================
$invoice_no = isset($_GET['invoice_no']) ? trim($_GET['invoice_no']) : '';
$phone = isset($_GET['phone']) ? trim($_GET['phone']) : '';

// إذا كان العميل مسجل دخول، جلب طلباته
$customer_orders = [];
$is_logged_in = isset($_SESSION['store_customer_id']);

if ($is_logged_in) {
    $customer_id = $_SESSION['store_customer_id'];
    try {
        $stmt = $pdo->prepare("
            SELECT i.*, 
                   COALESCE(
                       (SELECT COUNT(*) FROM order_status_logs WHERE invoice_id = i.id),
                       0
                   ) as status_updates_count
            FROM invoices i
            WHERE i.customer_id = ?
            ORDER BY i.id DESC
            LIMIT 20
        ");
        $stmt->execute([$customer_id]);
        $customer_orders = $stmt->fetchAll();
    } catch (Exception $e) {
        $customer_orders = [];
    }
}

// ============================================
// ✅ جلب بيانات الطلب المحدد
// ============================================
$order = null;
$status_logs = [];
$order_items = [];

if (!empty($invoice_no)) {
    try {
        $stmt = $pdo->prepare("
            SELECT i.*, c.name as customer_name, c.phone as customer_phone
            FROM invoices i
            LEFT JOIN customers c ON i.customer_id = c.id
            WHERE i.invoice_no = ?
        ");
        $stmt->execute([$invoice_no]);
        $order = $stmt->fetch();
        
        if ($order) {
            $stmt = $pdo->prepare("
                SELECT ii.*, p.name as product_name
                FROM invoice_items ii
                LEFT JOIN products p ON ii.product_id = p.id
                WHERE ii.invoice_id = ?
            ");
            $stmt->execute([$order['id']]);
            $order_items = $stmt->fetchAll();
            
            try {
                $stmt = $pdo->prepare("
                    SELECT * FROM order_status_logs 
                    WHERE invoice_id = ? 
                    ORDER BY id DESC
                ");
                $stmt->execute([$order['id']]);
                $status_logs = $stmt->fetchAll();
            } catch (Exception $e) {
                $status_logs = [];
            }
        }
    } catch (Exception $e) {
        $order = null;
    }
} elseif (!empty($phone)) {
    try {
        $stmt = $pdo->prepare("
            SELECT i.*, c.name as customer_name, c.phone as customer_phone
            FROM invoices i
            LEFT JOIN customers c ON i.customer_id = c.id
            WHERE c.phone = ?
            ORDER BY i.id DESC
            LIMIT 1
        ");
        $stmt->execute([$phone]);
        $order = $stmt->fetch();
        
        if ($order) {
            $stmt = $pdo->prepare("
                SELECT ii.*, p.name as product_name
                FROM invoice_items ii
                LEFT JOIN products p ON ii.product_id = p.id
                WHERE ii.invoice_id = ?
            ");
            $stmt->execute([$order['id']]);
            $order_items = $stmt->fetchAll();
            
            try {
                $stmt = $pdo->prepare("
                    SELECT * FROM order_status_logs 
                    WHERE invoice_id = ? 
                    ORDER BY id DESC
                ");
                $stmt->execute([$order['id']]);
                $status_logs = $stmt->fetchAll();
            } catch (Exception $e) {
                $status_logs = [];
            }
        }
    } catch (Exception $e) {
        $order = null;
    }
}

// ============================================
// ✅ دالة عرض حالة الطلب
// ============================================
function getOrderStatusBadge($status) {
    $statuses = [
        'pending' => ['label' => '⏳ قيد المراجعة', 'class' => 'pending', 'icon' => 'fa-clock'],
        'confirmed' => ['label' => '✅ مؤكد', 'class' => 'confirmed', 'icon' => 'fa-check-circle'],
        'processing' => ['label' => '📦 جاري التجهيز', 'class' => 'processing', 'icon' => 'fa-box'],
        'shipped' => ['label' => '🚚 تم الشحن', 'class' => 'shipped', 'icon' => 'fa-truck'],
        'delivered' => ['label' => '🏠 تم التسليم', 'class' => 'delivered', 'icon' => 'fa-home'],
        'cancelled' => ['label' => '❌ ملغي', 'class' => 'cancelled', 'icon' => 'fa-times-circle'],
        'rejected' => ['label' => '⛔ مرفوض', 'class' => 'rejected', 'icon' => 'fa-ban'],
        'paid' => ['label' => '✅ مدفوع', 'class' => 'confirmed', 'icon' => 'fa-check-circle'],
        'partial' => ['label' => '⏳ مدفوع جزئياً', 'class' => 'processing', 'icon' => 'fa-clock'],
        'credit' => ['label' => '📝 آجل', 'class' => 'pending', 'icon' => 'fa-file-invoice'],
        'refunded' => ['label' => '🔄 مسترد', 'class' => 'refunded', 'icon' => 'fa-undo']
    ];
    return $statuses[$status] ?? ['label' => $status, 'class' => 'pending', 'icon' => 'fa-circle'];
}

// ============================================
// ✅ دالة عرض حالة الدفع
// ============================================
function getPaymentStatus($pdo, $order) {
    $grand_total = floatval($order['grand_total'] ?? 0);
    $paid_amount = floatval($order['paid_amount'] ?? 0);
    $remaining = $grand_total - $paid_amount;
    $customer_id = $order['customer_id'] ?? 0;
    $invoice_date = $order['created_at'] ?? date('Y-m-d H:i:s');
    
    // ✅ التحقق من وجود سندات صرف للعميل بعد تاريخ الفاتورة
    $has_refund = false;
    $refund_amount = 0;
    
    if ($customer_id > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT SUM(amount) as total_refund, COUNT(*) as count
                FROM payment_vouchers 
                WHERE customer_id = ? 
                AND date >= DATE(?)
                AND status = 'completed'
            ");
            $stmt->execute([$customer_id, $invoice_date]);
            $result = $stmt->fetch();
            
            if ($result && $result['total_refund'] > 0) {
                $has_refund = true;
                $refund_amount = floatval($result['total_refund']);
            }
        } catch (Exception $e) {
            $has_refund = false;
        }
    }
    
    // ✅ إذا كانت الفاتورة ملغية أو مرفوضة
    if (in_array($order['status'], ['cancelled', 'rejected'])) {
        if ($has_refund || $paid_amount == 0) {
            return ['label' => '🔄 مسترد', 'class' => 'refunded', 'icon' => 'fa-undo'];
        }
    }
    
    // ✅ إذا كان هناك استرداد والمبلغ المدفوع أقل من الإجمالي
    if ($has_refund && $paid_amount < $grand_total && $paid_amount > 0) {
        return ['label' => '🔄 مسترد جزئياً', 'class' => 'partial', 'icon' => 'fa-undo'];
    } elseif ($has_refund && $paid_amount == 0) {
        return ['label' => '🔄 مسترد بالكامل', 'class' => 'refunded', 'icon' => 'fa-undo'];
    } elseif ($remaining <= 0.01 && $paid_amount > 0) {
        return ['label' => '✅ مدفوع', 'class' => 'paid', 'icon' => 'fa-check-circle'];
    } elseif ($paid_amount > 0 && $remaining > 0.01) {
        return ['label' => '⏳ مدفوع جزئياً', 'class' => 'partial', 'icon' => 'fa-clock'];
    } else {
        return ['label' => '📝 غير مدفوع', 'class' => 'credit', 'icon' => 'fa-file-invoice'];
    }
}

// ============================================
// ✅ تعريف حالة الطلب الحالية
// ============================================
$current_status = $order['status'] ?? 'pending';
$status_info = getOrderStatusBadge($current_status);
$payment_info = $order ? getPaymentStatus($pdo, $order) : null;

// ============================================
// ✅ جلب الأقسام للقائمة
// ============================================
$categories = $pdo->query("
    SELECT id, name, icon FROM categories WHERE is_active = 1 ORDER BY sort_order ASC
")->fetchAll();

$categories_with_products = $pdo->query("
    SELECT DISTINCT c.id, c.name, c.icon, c.description 
    FROM categories c
    INNER JOIN products p ON c.id = p.category_id
    WHERE c.is_active = 1 AND p.quantity > 0
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تتبع الطلب - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .track-container { max-width: 1000px; margin: 20px auto; }
        .track-card { background: #fff; border-radius: 16px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); border: 1px solid #e9ecef; margin-bottom: 20px; }
        .track-card h2 { color: #1a1a2e; margin-bottom: 5px; }
        .track-card .subtitle { color: #6c757d; font-size: 14px; margin-bottom: 20px; }
        
        .search-box { display: flex; gap: 10px; max-width: 600px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
        .search-box input { flex: 1; padding: 12px 18px; border: 2px solid #e9ecef; border-radius: 10px; font-size: 15px; min-width: 120px; }
        .search-box input:focus { border-color: #1a1a2e; outline: none; }
        .search-box .btn { padding: 12px 30px; border-radius: 10px; background: #1a1a2e; color: #fff; border: none; cursor: pointer; font-weight: 600; transition: all 0.3s; }
        .search-box .btn:hover { background: #2d2d4a; transform: translateY(-2px); }
        .search-box .or-text { color: #6c757d; font-weight: 600; font-size: 14px; }
        
        .status-banner { padding: 20px 25px; border-radius: 12px; display: flex; align-items: center; gap: 18px; margin-bottom: 20px; flex-wrap: wrap; }
        .status-banner .icon { font-size: 40px; }
        .status-banner .info h3 { margin: 0; font-size: 20px; }
        .status-banner .info p { margin: 3px 0 0; opacity: 0.8; font-size: 14px; }
        
        .status-banner.pending { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .status-banner.confirmed { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-banner.processing { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .status-banner.shipped { background: #cce5ff; color: #004085; border: 1px solid #b8daff; }
        .status-banner.delivered { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-banner.cancelled { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .status-banner.rejected { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .status-banner.refunded { background: #cce5ff; color: #004085; border: 1px solid #b8daff; }
        
        .payment-banner { padding: 12px 20px; border-radius: 10px; display: inline-flex; align-items: center; gap: 10px; font-weight: bold; font-size: 16px; }
        .payment-banner.paid { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .payment-banner.partial { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .payment-banner.credit { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .payment-banner.refunded { background: #cce5ff; color: #004085; border: 1px solid #b8daff; }
        
        .timeline { position: relative; padding-right: 30px; margin: 20px 0; }
        .timeline::before { content: ''; position: absolute; right: 10px; top: 0; bottom: 0; width: 2px; background: #e9ecef; }
        .timeline-item { position: relative; padding: 12px 0 12px 20px; border-bottom: 1px solid #f1f3f5; }
        .timeline-item:last-child { border-bottom: none; }
        .timeline-item::before { content: ''; position: absolute; right: -24px; top: 16px; width: 12px; height: 12px; border-radius: 50%; background: #d1d5db; border: 2px solid #fff; box-shadow: 0 0 0 2px #d1d5db; }
        .timeline-item.active::before { background: #f7971e; box-shadow: 0 0 0 2px #f7971e; }
        .timeline-item .time { font-size: 12px; color: #6c757d; }
        .timeline-item .title { font-weight: 600; color: #1a1a2e; font-size: 15px; }
        .timeline-item .note { font-size: 13px; color: #6c757d; margin-top: 2px; }
        .timeline-empty { text-align: center; padding: 20px; color: #6c757d; font-size: 14px; background: #f8f9fa; border-radius: 10px; border: 1px dashed #e9ecef; }
        
        .order-details-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin: 15px 0; padding: 15px; background: #f8f9fa; border-radius: 10px; }
        .order-details-grid .item .label { font-size: 12px; color: #6c757d; display: block; }
        .order-details-grid .item .value { font-weight: 600; color: #1a1a2e; font-size: 15px; }
        .order-details-grid .item .value.total { color: #28a745; font-size: 20px; }
        .order-details-grid .item .value.paid { color: #28a745; }
        .order-details-grid .item .value.unpaid { color: #dc3545; }
        
        .order-item { border: 1px solid #e9ecef; border-radius: 12px; padding: 18px 20px; margin-bottom: 12px; transition: all 0.3s; background: #f8f9fa; cursor: pointer; }
        .order-item:hover { border-color: #1a1a2e; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .order-item .header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .order-item .header .invoice-no { font-size: 16px; font-weight: bold; color: #1a1a2e; }
        .order-item .header .date { color: #6c757d; font-size: 13px; }
        .order-item .details { display: flex; gap: 20px; flex-wrap: wrap; margin-top: 8px; font-size: 13px; }
        .order-item .details .value { font-weight: 600; }
        .order-item .details .value.total { color: #28a745; }
        
        .status-badge-small { padding: 3px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .status-badge-small.pending { background: #d1ecf1; color: #0c5460; }
        .status-badge-small.confirmed { background: #d4edda; color: #155724; }
        .status-badge-small.processing { background: #fff3cd; color: #856404; }
        .status-badge-small.shipped { background: #cce5ff; color: #004085; }
        .status-badge-small.delivered { background: #d4edda; color: #155724; }
        .status-badge-small.cancelled { background: #f8d7da; color: #721c24; }
        .status-badge-small.rejected { background: #f8d7da; color: #721c24; }
        .status-badge-small.refunded { background: #cce5ff; color: #004085; }
        
        .no-orders { text-align: center; padding: 40px; color: #6c757d; }
        .no-orders i { font-size: 48px; display: block; margin-bottom: 10px; color: #dee2e6; }
        .back-link { display: inline-block; margin-top: 15px; color: #1a1a2e; text-decoration: none; font-weight: 600; }
        .back-link:hover { text-decoration: underline; }
        
        @media (max-width: 600px) {
            .track-card { padding: 20px; }
            .search-box { flex-direction: column; }
            .search-box .btn { width: 100%; justify-content: center; }
            .search-box .or-text { display: none; }
            .status-banner { flex-direction: column; text-align: center; }
            .order-item .header { flex-direction: column; align-items: flex-start; }
            .order-details-grid { grid-template-columns: 1fr 1fr; }
            .timeline { padding-right: 20px; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="track-container">
            <div class="track-card">
                <h2>📦 تتبع الطلب</h2>
                <div class="subtitle">أدخل رقم الفاتورة أو رقم الهاتف لتتبع طلبك</div>
                
                <form class="search-box" method="GET" action="">
                    <input type="text" name="invoice_no" placeholder="📄 رقم الفاتورة" 
                           value="<?php echo htmlspecialchars($invoice_no); ?>" dir="ltr">
                    <span class="or-text">أو</span>
                    <input type="text" name="phone" placeholder="📱 رقم الهاتف" 
                           value="<?php echo htmlspecialchars($phone); ?>" dir="ltr">
                    <button type="submit" class="btn"><i class="fas fa-search"></i> تتبع</button>
                </form>
                
                <?php if ($order): ?>
                    
                    <div class="status-banner <?php echo $status_info['class']; ?>">
                        <span class="icon"><i class="fas <?php echo $status_info['icon']; ?>"></i></span>
                        <div class="info">
                            <h3><?php echo $status_info['label']; ?></h3>
                            <p>الفاتورة رقم: <strong><?php echo $order['invoice_no']; ?></strong> | 
                               العميل: <?php echo htmlspecialchars($order['customer_name'] ?? 'غير محدد'); ?></p>
                        </div>
                        <div style="margin-right:auto;font-size:13px;opacity:0.7;">
                            <?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?>
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <span class="payment-banner <?php echo $payment_info['class']; ?>">
                            <i class="fas <?php echo $payment_info['icon']; ?>"></i>
                            <?php echo $payment_info['label']; ?>
                        </span>
                    </div>
                    
                    <div class="order-details-grid">
                        <div class="item">
                            <span class="label">📄 رقم الفاتورة</span>
                            <span class="value"><?php echo $order['invoice_no']; ?></span>
                        </div>
                        <div class="item">
                            <span class="label">📅 التاريخ</span>
                            <span class="value"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></span>
                        </div>
                        <div class="item">
                            <span class="label">💰 الإجمالي</span>
                            <span class="value total"><?php echo number_format($order['grand_total'], 2) . ' ' . $currency_name; ?></span>
                        </div>
                        <div class="item">
                            <span class="label">💳 المدفوع</span>
                            <span class="value <?php echo $order['paid_amount'] > 0 ? 'paid' : 'unpaid'; ?>">
                                <?php echo number_format($order['paid_amount'], 2) . ' ' . $currency_name; ?>
                            </span>
                        </div>
                        <div class="item">
                            <span class="label">📊 المتبقي</span>
                            <span class="value <?php echo ($order['grand_total'] - $order['paid_amount']) > 0 ? 'unpaid' : 'paid'; ?>">
                                <?php echo number_format($order['grand_total'] - $order['paid_amount'], 2) . ' ' . $currency_name; ?>
                            </span>
                        </div>
                        <div class="item">
                            <span class="label">⭐ نقاط مستخدمة</span>
                            <span class="value"><?php echo number_format($order['points_used'] ?? 0); ?></span>
                        </div>
                    </div>
                    
                    <?php if (count($status_logs) > 0): ?>
                    <div style="margin: 20px 0 10px;">
                        <h4 style="color:#1a1a2e;margin-bottom:12px;">📋 سجل التحديثات</h4>
                        <div class="timeline">
                            <?php foreach ($status_logs as $log): 
                                $log_status = getOrderStatusBadge($log['status']);
                            ?>
                                <div class="timeline-item active">
                                    <div class="time"><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></div>
                                    <div class="title">
                                        <i class="fas <?php echo $log_status['icon']; ?>" style="color:<?php echo $log_status['class'] == 'cancelled' || $log_status['class'] == 'rejected' ? '#dc3545' : '#28a745'; ?>;"></i>
                                        <?php echo $log_status['label']; ?>
                                    </div>
                                    <?php if (!empty($log['notes'])): ?>
                                        <div class="note">📝 <?php echo htmlspecialchars($log['notes']); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="timeline-empty">
                        <i class="fas fa-info-circle"></i>
                        <p>لا توجد تحديثات على هذا الطلب حتى الآن</p>
                        <small>سيتم تحديث الحالة عند معالجة الطلب</small>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (count($order_items) > 0): ?>
                    <div style="margin-top: 15px;">
                        <h4 style="color:#1a1a2e;margin-bottom:10px;">🛍️ منتجات الفاتورة</h4>
                        <div style="background:#f8f9fa;border-radius:10px;padding:10px 15px;border:1px solid #e9ecef;">
                            <?php foreach ($order_items as $item): ?>
                                <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #e9ecef;font-size:14px;">
                                    <span><?php echo htmlspecialchars($item['product_name'] ?? 'منتج غير معروف'); ?> × <?php echo $item['quantity']; ?></span>
                                    <span style="color:#28a745;font-weight:600;"><?php echo number_format($item['subtotal'], 2) . ' ' . $currency_name; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($order['notes'])): ?>
                    <div style="margin-top:12px;padding:10px;background:#f1f3f5;border-radius:8px;font-size:13px;color:#6c757d;">
                        📝 <strong>ملاحظات:</strong> <?php echo htmlspecialchars($order['notes']); ?>
                    </div>
                    <?php endif; ?>
                    
                    <a href="index.php" class="back-link">← العودة للمتجر</a>
                    
                <?php elseif ($is_logged_in && !empty($customer_orders)): ?>
                    
                    <div style="margin-top:10px;">
                        <h3 style="color:#1a1a2e;margin-bottom:12px;">📋 طلباتي السابقة</h3>
                        <?php foreach ($customer_orders as $ord): 
                            $ord_status = getOrderStatusBadge($ord['status']);
                            $ord_payment = getPaymentStatus($pdo, $ord);
                        ?>
                            <a href="track_order.php?invoice_no=<?php echo $ord['invoice_no']; ?>" style="text-decoration:none;color:inherit;">
                                <div class="order-item">
                                    <div class="header">
                                        <span class="invoice-no">📄 <?php echo $ord['invoice_no']; ?></span>
                                        <span class="date">📅 <?php echo date('Y-m-d H:i', strtotime($ord['created_at'])); ?></span>
                                        <span class="status-badge-small <?php echo $ord_status['class']; ?>">
                                            <?php echo $ord_status['label']; ?>
                                        </span>
                                    </div>
                                    <div class="details">
                                        <span>💰 <span class="value total"><?php echo number_format($ord['grand_total'], 2) . ' ' . $currency_name; ?></span></span>
                                        <span>💳 <span class="value <?php echo $ord['paid_amount'] > 0 ? 'paid' : 'unpaid'; ?>">
                                            <?php echo $ord_payment['label']; ?>
                                        </span></span>
                                        <span>📦 <?php echo $ord['status_updates_count']; ?> تحديث</span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    
                <?php elseif (!empty($invoice_no) || !empty($phone)): ?>
                    
                    <div class="no-orders">
                        <i class="fas fa-inbox"></i>
                        <p>لا توجد طلبات بهذا الرقم</p>
                        <a href="index.php" class="btn btn-primary btn-sm" style="display:inline-block;width:auto;margin-top:10px;">
                            <i class="fas fa-arrow-right"></i> تسوق الآن
                        </a>
                    </div>
                    
                <?php else: ?>
                    
                    <div class="no-orders" style="border:2px dashed #e9ecef;border-radius:12px;">
                        <i class="fas fa-search"></i>
                        <p>أدخل رقم الفاتورة أو رقم هاتفك لتتبع طلبك</p>
                        <?php if ($is_logged_in): ?>
                            <small style="color:#6c757d;">ستظهر طلباتك السابقة تلقائياً</small>
                        <?php endif; ?>
                    </div>
                    
                <?php endif; ?>
                
            </div>
        </div>
    </div>
<?php include 'footer.php'; ?>
</body>
</html>