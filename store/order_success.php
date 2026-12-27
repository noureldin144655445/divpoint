<?php
/**
 * صفحة نجاح الطلب - عرض الفاتورة مدفوعة عند استخدام النقاط
 * المسار: store/order_success.php
 * ✅ إذا تم الدفع بالنقاط، الفاتورة تكون مدفوعة
 * ✅ عرض تفاصيل الدفع بالنقاط
 * ✅ تحسين تنسيق الطباعة
 * ✅ عرض اسم العميل ورقم الهاتف
 * ✅ تغيير الرسالة حسب طريقة الدفع
 * ✅ جلب اسم الموقع من الإعدادات
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    header('Location: login.php');
    exit;
}

$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$currency_name = getCurrencySymbol();

if ($order_id == 0) {
    header('Location: index.php');
    exit;
}

// ============================================
// ✅ جلب اسم الموقع من قاعدة البيانات
// ============================================
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// جلب اسم الموقع من جدول settings
$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $system_name = $row['setting_value'];
}

// جلب إعدادات المتجر
$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

// استخدام اسم المتجر من إعدادات المتجر إذا كان موجوداً
if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}

// ============================================
// ✅ جلب بيانات الطلب
// ============================================
$stmt = $pdo->prepare("
    SELECT i.*, c.name as customer_name, c.phone as customer_phone
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id
    WHERE i.id = ? AND i.customer_id = ?
");
$stmt->execute([$order_id, $_SESSION['store_customer_id']]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: index.php');
    exit;
}

// جلب تفاصيل الطلب
$stmt = $pdo->prepare("
    SELECT ii.*, p.name as product_name
    FROM invoice_items ii
    LEFT JOIN products p ON ii.product_id = p.id
    WHERE ii.invoice_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll();

// ✅ التحقق مما إذا كانت الفاتورة مدفوعة بالكامل
$is_paid = ($order['status'] == 'paid' || $order['paid_amount'] >= $order['grand_total']);

// ✅ حساب الإجمالي
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += $item['subtotal'];
}

// ✅ الإجمالي شامل الضريبة (إذا كانت مفعلة)
$tax = $order['tax'] ?? 0;
$grand_total = $order['grand_total'];
$display_total = $grand_total;

// ✅ النقاط المستخدمة
$points_used = intval($order['points_used'] ?? 0);
$points_discount = floatval($order['points_discount'] ?? 0);

// ✅ تحديد الحالة المعروضة
$display_status = $is_paid ? 'مدفوعة ✅' : 'آجل 📝';
$display_status_class = $is_paid ? 'paid' : 'credit';
$display_status_color = $is_paid ? '#28a745' : '#dc3545';

// ✅ تحديد طريقة الدفع
$payment_type = $order['payment_type'] ?? 'points';
$payment_method = $order['payment_method'] ?? 'cod';

$methods = [
    'cod' => '💵 الدفع عند الاستلام',
    'vodafone' => '📱 فودافون كاش',
    'instapay' => '🏦 إنستا باي',
    'points' => '⭐ نقاط',
    'cash' => '💵 نقدي'
];

if ($points_used > 0 && $is_paid) {
    $payment_display = '⭐ نقاط (مدفوعة بالكامل)';
} elseif ($points_used > 0 && !$is_paid) {
    $payment_display = '⭐ نقاط + نقدي (جزئي)';
} elseif ($payment_type == 'points') {
    $payment_display = '⭐ نقاط';
} else {
    $payment_display = $methods[$payment_method] ?? '💰 نقدي';
}

// ✅ تحديد الرسالة حسب طريقة الدفع
if ($payment_method == 'cod') {
    $subtitle_message = 'سيتم معالجة طلبك في أقرب وقت. المبلغ المتبقي سيدفع عند الاستلام.';
    $title_message = '🎉 تم استلام طلبك!';
    $icon_color = 'credit';
    $icon_symbol = '📝';
} elseif ($payment_method == 'vodafone' || $payment_method == 'instapay') {
    $subtitle_message = 'سيتم التحقق من مبلغ الفاتورة المحول وسيتم معالجة طلبك في أقرب وقت.';
    $title_message = '🎉 تم استلام طلبك!';
    $icon_color = 'paid';
    $icon_symbol = '✅';
} else {
    $subtitle_message = 'سيتم معالجة طلبك في أقرب وقت.';
    $title_message = '🎉 تم استلام طلبك!';
    $icon_color = $is_paid ? 'paid' : 'credit';
    $icon_symbol = $is_paid ? '✅' : '📝';
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تم الطلب - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        /* ============================================ */
        /* ✅ ترويسة الفاتورة */
        /* ============================================ */
        .invoice-header {
            text-align: center;
            padding-bottom: 15px;
            margin-bottom: 20px;
            border-bottom: 3px solid #e9ecef;
        }
        .invoice-header .company-name {
            font-size: 28px;
            font-weight: 800;
            color: #1a1a2e;
            letter-spacing: 1px;
        }
        .invoice-header .company-name span {
            color: #f7971e;
        }
        .invoice-header .company-details {
            font-size: 13px;
            color: #6c757d;
            margin-top: 5px;
        }
        .invoice-header .company-details i {
            color: #f7971e;
            margin-left: 3px;
        }
        .invoice-header .invoice-title {
            font-size: 18px;
            font-weight: 700;
            color: #1a1a2e;
            margin-top: 10px;
        }

        .success-container {
            max-width: 700px;
            margin: 40px auto;
            text-align: center;
        }
        .success-icon {
            font-size: 80px;
            display: block;
            margin-bottom: 15px;
        }
        .success-icon.paid {
            color: #28a745;
        }
        .success-icon.credit {
            color: #dc3545;
        }
        .success-card {
            background: #fff;
            border-radius: 16px;
            padding: 35px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            text-align: right;
        }
        .success-card h2 {
            color: #1a1a2e;
            margin-bottom: 10px;
            text-align: center;
        }
        .success-card .subtitle {
            text-align: center;
            color: #6c757d;
            margin-bottom: 20px;
        }
        .status-banner {
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            font-size: 18px;
            font-weight: bold;
            margin: 10px 0 20px;
        }
        .status-banner.paid {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .status-banner.credit {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .status-banner.pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .order-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin: 15px 0;
        }
        .order-info .row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            font-size: 14px;
            border-bottom: 1px dashed #e9ecef;
        }
        .order-info .row:last-child {
            border-bottom: none;
        }
        .order-info .row .label {
            color: #6c757d;
        }
        .order-info .row .value {
            font-weight: bold;
            color: #1a1a2e;
        }
        .order-info .row .value.total {
            font-size: 20px;
            color: #28a745;
        }
        .order-info .row .value.points {
            color: #f7971e;
        }
        .order-info .row .value.paid-status {
            color: #28a745;
        }
        .order-info .row .value.credit-status {
            color: #dc3545;
        }
        .order-items {
            margin: 15px 0;
        }
        .order-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f1f3f5;
            font-size: 14px;
        }
        .order-item .name {
            color: #1a1a2e;
        }
        .order-item .price {
            color: #28a745;
            font-weight: 600;
        }
        .btn-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn-actions .btn {
            padding: 10px 30px;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-primary {
            background: #1a1a2e;
            color: #fff;
        }
        .btn-primary:hover {
            background: #2d2d4a;
        }
        .btn-success {
            background: #28a745;
            color: #fff;
        }
        .btn-success:hover {
            background: #218838;
        }
        .btn-outline {
            background: transparent;
            border: 2px solid #1a1a2e;
            color: #1a1a2e;
        }
        .btn-outline:hover {
            background: #1a1a2e;
            color: #fff;
        }
        .points-used-box {
            background: #fef3c7;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid #fcd34d;
            margin: 10px 0;
            color: #92400e;
        }
        .points-used-box strong {
            color: #f7971e;
            font-size: 18px;
        }
        .paid-badge {
            display: inline-block;
            padding: 4px 20px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
            background: #d4edda;
            color: #155724;
        }
        .credit-badge {
            display: inline-block;
            padding: 4px 20px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
            background: #f8d7da;
            color: #721c24;
        }
        .pending-badge {
            display: inline-block;
            padding: 4px 20px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffc107;
        }

        .customer-info {
            background: #f0f4ff;
            padding: 12px 15px;
            border-radius: 10px;
            margin: 10px 0 15px;
            border: 1px solid #d1e0ff;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .customer-info .info-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            color: #1a1a2e;
        }
        .customer-info .info-item i {
            color: #4a6cf7;
            width: 18px;
        }
        .customer-info .info-item .label-text {
            color: #6c757d;
            font-weight: normal;
        }
        .customer-info .info-item .value-text {
            font-weight: bold;
        }

        /* ============================================ */
        /* ✅ تحسينات الطباعة */
        /* ============================================ */
        @media print {
            .no-print {
                display: none !important;
            }
            
            .store-header,
            .store-nav,
            .store-footer,
            footer,
            header,
            nav {
                display: none !important;
            }
            
            .btn-actions,
            .btn,
            button {
                display: none !important;
            }
            
            body {
                background: #fff !important;
                margin: 0 !important;
                padding: 20px !important;
                font-size: 12px !important;
                color: #000 !important;
            }
            
            .store-main {
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                background: #fff !important;
            }
            
            .success-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .success-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
                border-radius: 0 !important;
                padding: 20px !important;
                margin: 0 !important;
                background: #fff !important;
            }
            
            .invoice-header {
                border-bottom: 2px solid #333 !important;
                margin-bottom: 15px !important;
            }
            .invoice-header .company-name {
                font-size: 24px !important;
                color: #000 !important;
            }
            .invoice-header .company-name span {
                color: #000 !important;
            }
            .invoice-header .company-details {
                color: #555 !important;
            }
            .invoice-header .invoice-title {
                color: #000 !important;
            }
            
            .customer-info {
                background: #f5f5f5 !important;
                border: 1px solid #ddd !important;
                color: #000 !important;
            }
            .customer-info .info-item i {
                color: #000 !important;
            }
            .customer-info .info-item .label-text {
                color: #555 !important;
            }
            .customer-info .info-item .value-text {
                color: #000 !important;
            }
            
            .order-info {
                background: #f9f9f9 !important;
                border: 1px solid #ddd !important;
                padding: 10px !important;
                page-break-inside: avoid !important;
            }
            
            .order-info .row {
                padding: 3px 0 !important;
                font-size: 12px !important;
                border-bottom: 1px dashed #ddd !important;
            }
            
            .order-info .row .label {
                color: #555 !important;
            }
            
            .order-info .row .value {
                color: #000 !important;
            }
            
            .order-info .row .value.total {
                font-size: 16px !important;
                color: #000 !important;
            }
            
            .order-item {
                padding: 4px 0 !important;
                font-size: 12px !important;
                border-bottom: 1px solid #eee !important;
            }
            
            .order-item .name {
                color: #000 !important;
            }
            
            .order-item .price {
                color: #000 !important;
            }
            
            .status-banner {
                border: 1px solid #ddd !important;
                background: #f5f5f5 !important;
                color: #000 !important;
            }
            
            .status-banner.paid {
                background: #f0f8f0 !important;
                color: #000 !important;
                border-color: #2e7d32 !important;
            }
            
            .status-banner.credit {
                background: #f8f0f0 !important;
                color: #000 !important;
                border-color: #c62828 !important;
            }
            
            .status-banner.pending {
                background: #f8f0e0 !important;
                color: #000 !important;
                border-color: #e65100 !important;
            }
            
            .paid-badge {
                background: #f0f8f0 !important;
                color: #000 !important;
                border: 1px solid #2e7d32 !important;
            }
            
            .credit-badge {
                background: #f8f0f0 !important;
                color: #000 !important;
                border: 1px solid #c62828 !important;
            }
            
            .pending-badge {
                background: #f8f0e0 !important;
                color: #000 !important;
                border: 1px solid #e65100 !important;
            }
            
            .points-used-box {
                background: #fff8e1 !important;
                border: 1px solid #f9a825 !important;
                color: #000 !important;
            }
            
            .points-used-box strong {
                color: #000 !important;
            }
            
            .success-card h2 {
                font-size: 20px !important;
                color: #000 !important;
                text-align: center !important;
            }
            
            .success-card .subtitle {
                font-size: 13px !important;
                color: #555 !important;
                text-align: center !important;
            }
            
            .success-icon {
                font-size: 48px !important;
                display: block !important;
                text-align: center !important;
            }
            
            .success-icon.paid {
                color: #2e7d32 !important;
            }
            
            .success-icon.credit {
                color: #c62828 !important;
            }
            
            .order-info,
            .order-items,
            .status-banner,
            .points-used-box,
            .customer-info,
            .invoice-header {
                page-break-inside: avoid !important;
            }
            
            a {
                color: #000 !important;
                text-decoration: none !important;
            }
            
            .order-items {
                border: 1px solid #ddd !important;
                padding: 5px 10px !important;
                border-radius: 5px !important;
            }
            
            .print-footer {
                text-align: center;
                font-size: 10px;
                color: #999;
                margin-top: 20px;
                padding-top: 10px;
                border-top: 1px solid #ddd;
            }
            
            .print-footer .company-name {
                font-weight: bold;
                color: #333;
            }
        }

        .print-footer {
            display: none;
        }
        
        @media print {
            .print-footer {
                display: block !important;
            }
        }
        
        @media (max-width: 600px) {
            .success-card { padding: 20px; }
            .order-info .row { flex-wrap: wrap; gap: 5px; }
            .btn-actions { flex-direction: column; }
            .btn-actions .btn { width: 100%; justify-content: center; }
            .status-banner { font-size: 15px; padding: 12px; }
            .customer-info { flex-direction: column; align-items: flex-start; }
            .invoice-header .company-name { font-size: 22px; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="success-container">
            <div class="success-card">
                <!-- ============================================ -->
                <!-- ✅ ترويسة الفاتورة -->
                <!-- ============================================ -->
                <div class="invoice-header">
                    <div class="company-name">
                        🛒 <span><?php echo htmlspecialchars($system_name); ?></span>
                    </div>
                    <div class="company-details">
                        <?php 
                        $phone = $store_settings['store_phone'] ?? '';
                        $email = $store_settings['store_email'] ?? '';
                        $address = $store_settings['store_address'] ?? '';
                        ?>
                        <?php if (!empty($phone)): ?>
                            <i class="fas fa-phone"></i> <?php echo htmlspecialchars($phone); ?>
                        <?php endif; ?>
                        <?php if (!empty($email)): ?>
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($email); ?>
                        <?php endif; ?>
                        <?php if (!empty($address)): ?>
                            <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($address); ?>
                        <?php endif; ?>
                    </div>
                    <div class="invoice-title">
                        <?php echo $is_paid ? 'إيصال دفع' : 'إيصال طلب'; ?>
                        <span style="font-size:13px;color:#6c757d;font-weight:normal;display:block;margin-top:3px;">
                            رقم الفاتورة: <?php echo $order['invoice_no']; ?>
                        </span>
                    </div>
                </div>
                
                <!-- ✅ أيقونة حسب طريقة الدفع -->
                <span class="success-icon <?php echo $icon_color; ?>">
                    <?php echo $icon_symbol; ?>
                </span>
                
                <h2><?php echo $title_message; ?></h2>
                <p class="subtitle">
                    <?php echo $subtitle_message; ?>
                </p>
                
                <!-- ✅ عرض معلومات العميل -->
                <div class="customer-info">
                    <div class="info-item">
                        <i class="fas fa-user"></i>
                        <span class="label-text">العميل:</span>
                        <span class="value-text"><?php echo htmlspecialchars($order['customer_name'] ?? $_SESSION['store_customer_name'] ?? 'غير محدد'); ?></span>
                    </div>
                    <div class="info-item">
                        <i class="fas fa-phone"></i>
                        <span class="label-text">الهاتف:</span>
                        <span class="value-text"><?php echo htmlspecialchars($order['customer_phone'] ?? $_SESSION['store_customer_phone'] ?? 'غير محدد'); ?></span>
                    </div>
                    <?php if (!empty($order['address'])): ?>
                    <div class="info-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <span class="label-text">العنوان:</span>
                        <span class="value-text"><?php echo htmlspecialchars($order['address']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- ✅ بنر الحالة -->
                <div class="status-banner <?php echo $is_paid ? 'paid' : ($payment_method == 'vodafone' || $payment_method == 'instapay' ? 'pending' : 'credit'); ?>">
                    <?php if ($is_paid): ?>
                        ✅ <strong>الفاتورة مدفوعة بالكامل</strong>
                        <?php if ($points_used > 0): ?>
                            <br><small style="font-weight:normal;">
                                تم الدفع باستخدام <strong><?php echo number_format($points_used); ?></strong> نقطة
                            </small>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($payment_method == 'cod'): ?>
                            📝 <strong>الفاتورة آجلة</strong>
                            <br><small style="font-weight:normal;">
                                المبلغ المتبقي: <?php echo number_format($order['remaining_amount'] ?? 0, 2) . ' ' . $currency_name; ?>
                            </small>
                        <?php elseif ($payment_method == 'vodafone' || $payment_method == 'instapay'): ?>
                            ⏳ <strong>في انتظار تأكيد الدفع</strong>
                            <br><small style="font-weight:normal;">
                                المبلغ المحول: <?php echo number_format($grand_total, 2) . ' ' . $currency_name; ?>
                            </small>
                        <?php else: ?>
                            📝 <strong>الفاتورة آجلة</strong>
                            <br><small style="font-weight:normal;">
                                المبلغ المتبقي: <?php echo number_format($order['remaining_amount'] ?? 0, 2) . ' ' . $currency_name; ?>
                            </small>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                
                <!-- ✅ عرض النقاط المستخدمة -->
                <?php if ($points_used > 0): ?>
                    <div class="points-used-box">
                        <i class="fas fa-star"></i> 
                        تم استخدام <strong><?php echo number_format($points_used); ?></strong> نقطة 
                        بقيمة <strong><?php echo number_format($points_discount, 2) . ' ' . $currency_name; ?></strong>
                        <?php if ($is_paid): ?>
                            ✅ (تم دفع الفاتورة بالكامل)
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <div class="order-info">
                    <div class="row">
                        <span class="label">📄 رقم الفاتورة</span>
                        <span class="value"><?php echo $order['invoice_no']; ?></span>
                    </div>
                    <div class="row">
                        <span class="label">📅 التاريخ</span>
                        <span class="value"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></span>
                    </div>
                    
                    <div class="row">
                        <span class="label">💰 المجموع الفرعي</span>
                        <span class="value"><?php echo number_format($subtotal, 2) . ' ' . $currency_name; ?></span>
                    </div>
                    
                    <?php if ($points_discount > 0): ?>
                    <div class="row" style="color:#f7971e;">
                        <span class="label">⭐ خصم النقاط</span>
                        <span class="value">- <?php echo number_format($points_discount, 2) . ' ' . $currency_name; ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <!-- ✅ عرض الضريبة (إذا كانت موجودة) -->
                    <?php if ($tax > 0): ?>
                    <div class="row tax-row">
                        <span class="label">الضريبة</span>
                        <span class="value"><?php echo number_format($tax, 2) . ' ' . $currency_name; ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="row" style="border-top: 2px solid #e9ecef; padding-top: 10px; margin-top: 5px;">
                        <span class="label" style="font-size: 16px; font-weight: bold;">💰 الإجمالي النهائي</span>
                        <span class="value total"><?php echo number_format($display_total, 2) . ' ' . $currency_name; ?></span>
                    </div>
                    
                    <!-- ✅ النقاط المستخدمة -->
                    <?php if ($points_used > 0): ?>
                    <div class="row">
                        <span class="label">⭐ نقاط مستخدمة</span>
                        <span class="value points"><?php echo number_format($points_used); ?> نقطة</span>
                    </div>
                    <?php endif; ?>
                    
                    <!-- ✅ حالة الدفع -->
                    <div class="row">
                        <span class="label">📊 الحالة</span>
                        <span class="value <?php echo $is_paid ? 'paid-status' : 'credit-status'; ?>">
                            <?php if ($is_paid): ?>
                                <span class="paid-badge">✅ مدفوعة</span>
                            <?php else: ?>
                                <?php if ($payment_method == 'cod'): ?>
                                    <span class="credit-badge">📝 آجل</span>
                                <?php elseif ($payment_method == 'vodafone' || $payment_method == 'instapay'): ?>
                                    <span class="pending-badge">⏳ قيد المراجعة</span>
                                <?php else: ?>
                                    <span class="credit-badge">📝 آجل</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    
                    <!-- ✅ طريقة الدفع -->
                    <div class="row">
                        <span class="label">💳 طريقة الدفع</span>
                        <span class="value">
                            <?php echo $payment_display; ?>
                        </span>
                    </div>
                    
                    <!-- ✅ المبلغ المدفوع (إذا كان هناك دفع) -->
                    <?php if ($order['paid_amount'] > 0): ?>
                    <div class="row" style="color:#28a745;">
                        <span class="label">💳 المبلغ المدفوع</span>
                        <span class="value"><?php echo number_format($order['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <!-- ✅ المبلغ المتبقي (إذا كان هناك متبقي) -->
                    <?php if (!$is_paid && $order['remaining_amount'] > 0): ?>
                    <div class="row" style="color:#dc3545;">
                        <span class="label">📊 المبلغ المتبقي</span>
                        <span class="value"><?php echo number_format($order['remaining_amount'], 2) . ' ' . $currency_name; ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <h4 style="text-align:right;color:#1a1a2e;margin:15px 0 10px;">📋 تفاصيل الطلب</h4>
                <div class="order-items">
                    <?php foreach ($items as $item): ?>
                        <div class="order-item">
                            <span class="name"><?php echo htmlspecialchars($item['product_name'] ?? 'منتج غير معروف'); ?> × <?php echo $item['quantity']; ?></span>
                            <span class="price"><?php echo number_format($item['subtotal'], 2) . ' ' . $currency_name; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <?php if ($order['notes']): ?>
                    <div style="background:#f8f9fa;padding:10px;border-radius:8px;margin-top:10px;font-size:14px;color:#6c757d;">
                        📝 <strong>ملاحظات:</strong> <?php echo htmlspecialchars($order['notes']); ?>
                    </div>
                <?php endif; ?>
                
                <!-- ✅ تذييل الطباعة -->
                <div class="print-footer">
                    <span class="company-name"><?php echo htmlspecialchars($system_name); ?></span>
                    <br>
                    تم الطباعة في <?php echo date('Y-m-d H:i'); ?>
                    <br>
                    شكراً لتسوقك معنا
                </div>
                
                <div class="btn-actions no-print">
                    <a href="index.php" class="btn btn-primary"><i class="fas fa-arrow-right"></i> متابعة التسوق</a>
                    <a href="profile.php" class="btn btn-outline"><i class="fas fa-user"></i> ملفي</a>
                    <button onclick="window.print()" class="btn btn-success"><i class="fas fa-print"></i> طباعة</button>
                </div>
            </div>
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
</body>
</html>