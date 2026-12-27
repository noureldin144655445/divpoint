<?php
/**
 * جلب بيانات فاتورة المبيعات للطباعة
 * المسار: admin/ajax/get_sales_invoice.php
 * ✅ حذف خصم النقاط من أسفل المجموع الفرعي فقط
 * ✅ إبقاء باقي خصومات النقاط
 * ✅ إضافة النقاط الحالية للعميل بعد هذه الفاتورة في أسفل الفاتورة
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id == 0) {
    die('❌ رقم الفاتورة غير صحيح');
}

$print_size = 'receipt';
try {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'print_invoice_size'");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) {
        $print_size = $result['setting_value'];
    }
} catch (Exception $e) {
    $print_size = 'receipt';
}

try {
    $currency_name = getCurrencySymbol();
    $system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
    
    $logo_html = '';
    $logo_path = __DIR__ . '/../../assets/images/logo.*';
    $logo_files = glob($logo_path);
    if (count($logo_files) > 0) {
        $logo_file = $logo_files[0];
        $logo_data = file_get_contents($logo_file);
        $logo_base64 = base64_encode($logo_data);
        $logo_ext = pathinfo($logo_file, PATHINFO_EXTENSION);
        $logo_html = '<img src="data:image/' . $logo_ext . ';base64,' . $logo_base64 . '" style="max-width:60px;height:auto;margin-bottom:5px;display:block;margin:0 auto 5px;">';
    }
    
    // ===== فاتورة مبيعات =====
    $stmt = $pdo->prepare("
        SELECT i.*, c.name as customer_name, c.phone as customer_phone, c.address as customer_address,
               u.full_name as user_name
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id
        LEFT JOIN users u ON i.user_id = u.id
        WHERE i.id = ?
    ");
    $stmt->execute([$id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$invoice) {
        die('❌ الفاتورة غير موجودة');
    }
    
    $stmt = $pdo->prepare("
        SELECT ii.*, p.name as product_name, p.sku
        FROM invoice_items ii
        LEFT JOIN products p ON ii.product_id = p.id
        WHERE ii.invoice_id = ?
    ");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
    
    // ============================================
    // ✅ جلب نقاط العميل الحالية بعد هذه الفاتورة
    // ============================================
    $current_points = 0;
    $points_earned = 0;
    if ($invoice['customer_id']) {
        // جلب نقاط العميل الحالية
        $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
        $stmt->execute([$invoice['customer_id']]);
        $customer_points = $stmt->fetch();
        $current_points = $customer_points ? intval($customer_points['points']) : 0;
        
        // حساب النقاط المكتسبة من هذه الفاتورة
        $settings = [];
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        $points_enabled = $settings['points_enabled'] ?? 1;
        $points_per_pound = $settings['points_per_pound'] ?? 1;
        
        if ($points_enabled && $invoice['status'] == 'paid' && $invoice['grand_total'] > 0) {
            $points_earned = floor($invoice['grand_total'] * $points_per_pound);
        }
    }
    
    $type_label = 'فاتورة بيع';
    $party_name = $invoice['customer_name'] ?? 'عميل غير محدد';
    $party_phone = $invoice['customer_phone'] ?? '-';
    $party_address = $invoice['customer_address'] ?? '-';
    $party_label = '👤 العميل';
    $status_label = $invoice['status'] == 'paid' ? '✅ مدفوع' : ($invoice['status'] == 'partial' ? '⏳ مدفوع جزئياً' : ($invoice['status'] == 'credit' ? '📝 آجل' : '❌ معلق'));
    $status_color = $invoice['status'] == 'paid' ? '#28a745' : ($invoice['status'] == 'partial' ? '#ffc107' : ($invoice['status'] == 'credit' ? '#dc3545' : '#dc3545'));
    
    $discount_percent = floatval($invoice['discount_percent'] ?? 0);
    $discount_amount = floatval($invoice['discount_amount'] ?? 0);
    $points_used = intval($invoice['points_used'] ?? 0);
    $points_discount = floatval($invoice['points_discount'] ?? 0);
    
    $total_discount = $discount_amount + $points_discount;
    if ($discount_percent > 0) {
        $discount_from_percent = ($invoice['subtotal'] ?? 0) * ($discount_percent / 100);
        $total_discount += $discount_from_percent;
    }
    $after_discount = ($invoice['subtotal'] ?? 0) - $total_discount;
    
} catch (Exception $e) {
    die('❌ خطأ: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $invoice['invoice_no']; ?> - <?php echo $system_name; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Tahoma', 'Arial', sans-serif; padding: 20px; direction: rtl; background: #fff; color: #333; }
        .invoice-container { max-width: <?php echo ($print_size == 'receipt') ? '80mm' : '210mm'; ?>; margin: 0 auto; border: 1px solid #ddd; border-radius: <?php echo ($print_size == 'receipt') ? '0' : '10px'; ?>; padding: <?php echo ($print_size == 'receipt') ? '6px' : '30px'; ?>; box-shadow: <?php echo ($print_size == 'receipt') ? 'none' : '0 2px 10px rgba(0,0,0,0.1)'; ?>; }
        .invoice-header { text-align: center; border-bottom: 2px solid #333; padding-bottom: <?php echo ($print_size == 'receipt') ? '6px' : '15px'; ?>; margin-bottom: <?php echo ($print_size == 'receipt') ? '6px' : '20px'; ?>; }
        .invoice-header img { max-width: 60px; height: auto; margin-bottom: 5px; }
        .invoice-header h1 { font-size: <?php echo ($print_size == 'receipt') ? '14px' : '24px'; ?>; color: #1a1a2e; margin: 0; }
        .invoice-header .subtitle { font-size: <?php echo ($print_size == 'receipt') ? '9px' : '14px'; ?>; color: #999; margin-top: 2px; }
        .invoice-header .invoice-info { display: flex; justify-content: space-between; margin-top: <?php echo ($print_size == 'receipt') ? '4px' : '10px'; ?>; font-size: <?php echo ($print_size == 'receipt') ? '8px' : '13px'; ?>; color: #666; flex-wrap: wrap; }
        .invoice-details { display: flex; justify-content: space-between; margin-bottom: <?php echo ($print_size == 'receipt') ? '6px' : '20px'; ?>; padding: <?php echo ($print_size == 'receipt') ? '4px 6px' : '10px'; ?>; background: #f8f9fa; border-radius: <?php echo ($print_size == 'receipt') ? '0' : '8px'; ?>; font-size: <?php echo ($print_size == 'receipt') ? '8px' : '13px'; ?>; flex-wrap: wrap; }
        .invoice-details .left { text-align: left; }
        .invoice-details .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; margin: <?php echo ($print_size == 'receipt') ? '4px 0' : '15px 0'; ?>; }
        table th { background: #f0f0f0; padding: <?php echo ($print_size == 'receipt') ? '3px 3px' : '10px 12px'; ?>; text-align: center; border: 1px solid #ddd; font-size: <?php echo ($print_size == 'receipt') ? '7px' : '13px'; ?>; }
        table td { padding: <?php echo ($print_size == 'receipt') ? '2px 3px' : '8px 12px'; ?>; text-align: center; border: 1px solid #ddd; font-size: <?php echo ($print_size == 'receipt') ? '7px' : '13px'; ?>; }
        table tr:nth-child(even) { background: #f9f9f9; }
        .totals { margin-top: <?php echo ($print_size == 'receipt') ? '6px' : '15px'; ?>; padding-top: <?php echo ($print_size == 'receipt') ? '6px' : '15px'; ?>; border-top: 2px solid #333; width: 100%; }
        .totals .row { display: flex; justify-content: space-between; padding: <?php echo ($print_size == 'receipt') ? '2px 0' : '5px 0'; ?>; font-size: <?php echo ($print_size == 'receipt') ? '8px' : '14px'; ?>; }
        .totals .row.discount-row { color: #dc3545; font-weight: bold; border-top: 1px dashed #ddd; padding-top: <?php echo ($print_size == 'receipt') ? '3px' : '5px'; ?>; margin-top: <?php echo ($print_size == 'receipt') ? '2px' : '5px'; ?>; }
        .totals .row.discount-row .value { color: #dc3545; }
        .totals .row.grand { font-size: <?php echo ($print_size == 'receipt') ? '11px' : '18px'; ?>; font-weight: bold; color: #28a745; border-top: 2px solid #ddd; padding-top: <?php echo ($print_size == 'receipt') ? '4px' : '10px'; ?>; margin-top: 2px; }
        
        /* ===== تنسيق النقاط ===== */
        .points-section {
            margin-top: <?php echo ($print_size == 'receipt') ? '6px' : '15px'; ?>;
            padding-top: <?php echo ($print_size == 'receipt') ? '6px' : '10px'; ?>;
            border-top: 2px solid #333;
            text-align: center;
            font-size: <?php echo ($print_size == 'receipt') ? '8px' : '13px'; ?>;
        }
        .points-section .points-number {
            font-size: <?php echo ($print_size == 'receipt') ? '14px' : '22px'; ?>;
            font-weight: bold;
            color: #f7971e;
        }
        .points-section .points-label {
            color: #666;
        }
        
        .invoice-footer { text-align: center; margin-top: <?php echo ($print_size == 'receipt') ? '8px' : '25px'; ?>; padding-top: <?php echo ($print_size == 'receipt') ? '6px' : '15px'; ?>; border-top: 1px solid #ddd; font-size: <?php echo ($print_size == 'receipt') ? '7px' : '12px'; ?>; color: #999; }
        .btn-print { display: block; margin: 20px auto 0; padding: 10px 30px; background: #1a1a2e; color: #fff; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; transition: all 0.3s; }
        .btn-print:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        @media print { .btn-print { display: none !important; } body { padding: 0 !important; margin: 0 !important; background: #fff; } .invoice-container { border: none !important; box-shadow: none !important; border-radius: 0 !important; max-width: 100% !important; padding: <?php echo ($print_size == 'receipt') ? '2px' : '20px'; ?> !important; } @page { size: <?php echo ($print_size == 'receipt') ? '80mm 297mm' : '210mm 297mm'; ?>; margin: <?php echo ($print_size == 'receipt') ? '2mm' : '10mm'; ?>; } }
    </style>
</head>
<body>
    <div class="invoice-container">
        <div class="invoice-header">
            <?php echo $logo_html; ?>
            <h1><?php echo $system_name; ?></h1>
            <div class="subtitle"><?php echo $type_label; ?></div>
            <div class="invoice-info">
                <span><strong>رقم:</strong> <?php echo $invoice['invoice_no']; ?></span>
                <span><strong>التاريخ:</strong> <?php echo date('Y-m-d H:i', strtotime($invoice['created_at'])); ?></span>
                <span><strong>بواسطة:</strong> <?php echo htmlspecialchars($invoice['user_name'] ?? 'غير محدد'); ?></span>
            </div>
        </div>
        
        <div class="invoice-details">
            <div class="right">
                <strong><?php echo $party_label; ?></strong><br>
                <?php echo htmlspecialchars($party_name); ?><br>
                <strong>📞 الهاتف:</strong> <?php echo $party_phone; ?>
                <?php if ($party_address): ?>
                    <br><strong>📍 العنوان:</strong> <?php echo htmlspecialchars($party_address); ?>
                <?php endif; ?>
            </div>
            <div class="left">
                <strong>الحالة:</strong> 
                <span style="color:<?php echo $status_color; ?>;"><?php echo $status_label; ?></span>
                <br>
                <strong>طريقة الدفع:</strong> 
                <?php 
                    $methods = [
                        'cash' => '💰 نقدي',
                        'card' => '💳 بطاقة',
                        'instapay' => '📱 انستا باي',
                        'vodafone' => '📱 فودافون كاش',
                        'bank' => '🏦 تحويل بنكي'
                    ];
                    echo $methods[$invoice['payment_method']] ?? $invoice['payment_method'] ?? '-';
                ?>
                <?php if (($invoice['paid_amount'] ?? 0) > 0): ?>
                    <br><strong>💳 المدفوع:</strong> <?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?>
                <?php endif; ?>
                <?php if ($points_used > 0): ?>
                    <br><strong>⭐ نقاط مستخدمة:</strong> <?php echo number_format($points_used); ?> نقطة
                <?php endif; ?>
            </div>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>المنتج</th>
                    <th>السعر</th>
                    <th>الكمية</th>
                    <th>الإجمالي</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($items) > 0): ?>
                    <?php $i = 1; foreach ($items as $item): ?>
                        <tr>
                            <td><?php echo $i++; ?></td>
                            <td><?php echo htmlspecialchars($item['product_name'] ?? 'منتج غير معروف'); ?></td>
                            <td><?php echo number_format($item['price'] ?? 0, 2) . ' ' . $currency_name; ?></td>
                            <td><?php echo $item['quantity'] ?? 0; ?></td>
                            <td><?php echo number_format($item['subtotal'] ?? 0, 2) . ' ' . $currency_name; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align:center;color:#999;padding:20px;">لا توجد منتجات</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="totals">
            <div class="row">
                <span>إجمالي الفاتورة</span>
                <span><?php echo number_format($invoice['subtotal'] ?? 0, 2) . ' ' . $currency_name; ?></span>
            </div>
            
            <?php if ($discount_percent > 0 || $discount_amount > 0 || $points_discount > 0): ?>
                <div class="row discount-row">
                    <span>
                        <?php 
                        $discount_label = '';
                        if ($discount_percent > 0 && $discount_amount > 0 && $points_discount > 0) {
                            $discount_label = 'خصم (' . $discount_percent . '% + ' . number_format($discount_amount, 2) . ' ' . $currency_name . ' + نقاط)';
                        } elseif ($discount_percent > 0 && $discount_amount > 0) {
                            $discount_label = 'خصم (' . $discount_percent . '% + ' . number_format($discount_amount, 2) . ' ' . $currency_name . ')';
                        } elseif ($discount_percent > 0 && $points_discount > 0) {
                            $discount_label = 'خصم (' . $discount_percent . '% + نقاط)';
                        } elseif ($discount_amount > 0 && $points_discount > 0) {
                            $discount_label = 'خصم (' . number_format($discount_amount, 2) . ' ' . $currency_name . ' + نقاط)';
                        } elseif ($discount_percent > 0) {
                            $discount_label = 'خصم (' . $discount_percent . '%)';
                        } elseif ($discount_amount > 0) {
                            $discount_label = 'خصم مبلغ';
                        } elseif ($points_discount > 0) {
                            $discount_label = '⭐ خصم نقاط';
                        }
                        echo $discount_label;
                        ?>
                    </span>
                    <span class="value">- <?php echo number_format($total_discount, 2) . ' ' . $currency_name; ?></span>
                </div>
            <?php endif; ?>
            
            <?php if ($total_discount > 0): ?>
                <div class="row" style="border-top: 1px dashed #ddd; padding-top: <?php echo ($print_size == 'receipt') ? '3px' : '5px'; ?>; margin-top: <?php echo ($print_size == 'receipt') ? '2px' : '5px'; ?>;">
                    <span>المجموع بعد الخصم</span>
                    <span><?php echo number_format($after_discount, 2) . ' ' . $currency_name; ?></span>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <span>الضريبة</span>
                <span><?php echo number_format($invoice['tax'] ?? 0, 2) . ' ' . $currency_name; ?></span>
            </div>
            <div class="row grand">
                <span>الإجمالي النهائي</span>
                <span><?php echo number_format($invoice['grand_total'] ?? 0, 2) . ' ' . $currency_name; ?></span>
            </div>
            <?php if (($invoice['paid_amount'] ?? 0) > 0): ?>
            <div class="row" style="color:#28a745;">
                <span>المدفوع</span>
                <span><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($invoice['notes'])): ?>
            <div class="row" style="font-size:<?php echo ($print_size == 'receipt') ? '7px' : '12px'; ?>;color:#666;border-top:1px solid #ddd;padding-top:5px;margin-top:3px;">
                <span>📝 ملاحظات:</span>
                <span><?php echo htmlspecialchars($invoice['notes']); ?></span>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- ============================================ -->
        <!-- ✅ نقاط العميل الحالية بعد هذه الفاتورة -->
        <!-- ============================================ -->
        <div class="points-section">
            <div class="points-label">⭐ النقاط الحالية للعميل</div>
            <div class="points-number"><?php echo number_format($current_points); ?></div>
            <?php if ($points_earned > 0): ?>
                <div style="font-size:<?php echo ($print_size == 'receipt') ? '7px' : '11px'; ?>;color:#28a745;margin-top:2px;">
                    (+ <?php echo number_format($points_earned); ?> نقطة مكتسبة من هذه الفاتورة)
                </div>
            <?php endif; ?>
            <?php if ($points_used > 0): ?>
                <div style="font-size:<?php echo ($print_size == 'receipt') ? '7px' : '11px'; ?>;color:#dc3545;margin-top:2px;">
                    (- <?php echo number_format($points_used); ?> نقطة مستخدمة في هذه الفاتورة)
                </div>
            <?php endif; ?>
        </div>
        
        <div class="invoice-footer">
            <p><?php echo $system_name; ?> - شكراً لك على التعامل معنا</p>
            <p style="font-size:<?php echo ($print_size == 'receipt') ? '6px' : '11px'; ?>;color:#bbb;margin-top:2px;">تم إنشاء هذه الفاتورة بواسطة نظام المبيعات المتكامل</p>
        </div>
    </div>
    
    <button class="btn-print" onclick="window.print()">🖨️ طباعة الفاتورة</button>
</body>
</html>