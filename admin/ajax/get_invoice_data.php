<?php
/**
 * جلب بيانات الفاتورة للطباعة (مبيعات + مشتريات)
 * المسار: admin/ajax/get_invoice_data.php
 * ✅ عرض آخر مبلغ مدفوع (آخر سند صرف)
 * ✅ الرصيد السابق والمتبقي
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : 'sales';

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
    
    // ============================================
    // ✅ متغيرات الرصيد
    // ============================================
    $previous_balance = 0;
    $paid_amount = 0;
    $remaining_balance = 0;
    $balance_type = 'مستقر';
    $balance_class = 'secondary';
    
    // ✅ متغيرات آخر مبلغ مدفوع
    $last_payment_amount = 0;
    $last_payment_date = '';
    
    if ($type == 'sales') {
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
        
        $type_label = 'فاتورة بيع';
        $party_name = $invoice['customer_name'] ?? 'عميل غير محدد';
        $party_phone = $invoice['customer_phone'] ?? '-';
        $party_address = $invoice['customer_address'] ?? '-';
        $party_label = '👤 العميل';
        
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
        
        $paid_amount = floatval($invoice['paid_amount'] ?? 0);
        
        // ============================================
        // ✅ حساب الرصيد السابق للعميل
        // ============================================
        if ($invoice['customer_id']) {
            // 1️⃣ إجمالي فواتير المبيعات السابقة
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(grand_total), 0) as total_sales
                FROM invoices 
                WHERE customer_id = ? AND id < ?
            ");
            $stmt->execute([$invoice['customer_id'], $id]);
            $total_sales = floatval($stmt->fetchColumn());
            
            // 2️⃣ إجمالي سندات القبض (العميل دفع لنا)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0) as total_receipts
                FROM receipt_vouchers 
                WHERE customer_id = ? AND status = 'completed'
            ");
            $stmt->execute([$invoice['customer_id']]);
            $total_receipts = floatval($stmt->fetchColumn());
            
            // 3️⃣ إجمالي سندات الصرف (دفعنا للعميل)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0) as total_payments
                FROM payment_vouchers 
                WHERE customer_id = ? AND status = 'completed'
            ");
            $stmt->execute([$invoice['customer_id']]);
            $total_payments = floatval($stmt->fetchColumn());
            
            // ✅ الرصيد السابق = المبيعات السابقة - سندات القبض + سندات الصرف
            $previous_balance = $total_sales - $total_receipts + $total_payments;
            
            // ✅ المتبقي = الرصيد السابق + قيمة الفاتورة الحالية - المدفوع الحالي
            $remaining_balance = $previous_balance + $invoice['grand_total'] - $invoice['paid_amount'];
            
            if ($remaining_balance > 0.01) {
                $balance_type = 'مدين';
                $balance_class = 'danger';
            } elseif ($remaining_balance < -0.01) {
                $balance_type = 'دائن';
                $balance_class = 'success';
            } else {
                $balance_type = 'مستقر';
                $balance_class = 'secondary';
            }
            
            // ✅ جلب آخر سند صرف للعميل
            $stmt = $pdo->prepare("
                SELECT amount, created_at 
                FROM payment_vouchers 
                WHERE customer_id = ? AND status = 'completed'
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $stmt->execute([$invoice['customer_id']]);
            $last_payment = $stmt->fetch();
            if ($last_payment) {
                $last_payment_amount = floatval($last_payment['amount']);
                $last_payment_date = $last_payment['created_at'];
            }
        }
        
    } else {
        // ===== فاتورة شراء =====
        $stmt = $pdo->prepare("
            SELECT p.*, s.name as supplier_name, s.phone as supplier_phone,
                   u.full_name as user_name
            FROM purchase_invoices p
            LEFT JOIN suppliers s ON p.supplier_id = s.id
            LEFT JOIN users u ON p.user_id = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$id]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$invoice) {
            die('❌ الفاتورة غير موجودة');
        }
        
        // ✅ جلب تفاصيل الفاتورة
        $stmt = $pdo->prepare("
            SELECT pi.*, pr.name as product_name, pr.sku
            FROM purchase_invoice_items pi
            LEFT JOIN products pr ON pi.product_id = pr.id
            WHERE pi.purchase_invoice_id = ?
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();
        
        $type_label = 'فاتورة شراء';
        $party_name = $invoice['supplier_name'] ?? 'مورد غير محدد';
        $party_phone = $invoice['supplier_phone'] ?? '-';
        $party_address = '';
        $party_label = '🏢 المورد';
        
        $discount_percent = 0;
        $discount_amount = floatval($invoice['discount'] ?? 0);
        $points_used = 0;
        $points_discount = 0;
        $total_discount = $discount_amount;
        $after_discount = ($invoice['total'] ?? 0) - $total_discount;
        
        $paid_amount = floatval($invoice['paid_amount'] ?? 0);
        
        // ============================================
        // ✅ حساب الرصيد السابق للمورد
        // ============================================
        if ($invoice['supplier_id']) {
            // 1️⃣ إجمالي فواتير الشراء السابقة
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(grand_total), 0) as total_purchases
                FROM purchase_invoices 
                WHERE supplier_id = ? AND id < ?
            ");
            $stmt->execute([$invoice['supplier_id'], $id]);
            $total_purchases = floatval($stmt->fetchColumn());
            
            // 2️⃣ إجمالي سندات الصرف (دفعنا للمورد - تقلل الدين)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0) as total_payments
                FROM payment_vouchers 
                WHERE supplier_id = ? AND status = 'completed'
            ");
            $stmt->execute([$invoice['supplier_id']]);
            $total_payments = floatval($stmt->fetchColumn());
            
            // 3️⃣ إجمالي سندات القبض (المورد دفع لنا - تزيد الدين)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0) as total_receipts
                FROM receipt_vouchers 
                WHERE supplier_id = ? AND status = 'completed'
            ");
            $stmt->execute([$invoice['supplier_id']]);
            $total_receipts = floatval($stmt->fetchColumn());
            
            // ✅ الرصيد السابق = المشتريات السابقة - سندات الصرف + سندات القبض
            $previous_balance = $total_purchases - $total_payments + $total_receipts;
            
            // ✅ المتبقي = الرصيد السابق + قيمة الفاتورة الحالية - المدفوع الحالي
            $remaining_balance = $previous_balance + $invoice['grand_total'] - $invoice['paid_amount'];
            
            if ($remaining_balance > 0.01) {
                $balance_type = 'مدين';
                $balance_class = 'danger';
            } elseif ($remaining_balance < -0.01) {
                $balance_type = 'دائن';
                $balance_class = 'success';
            } else {
                $balance_type = 'مستقر';
                $balance_class = 'secondary';
            }
            
            // ============================================
            // ✅ جلب آخر مبلغ مدفوع (آخر سند صرف للمورد)
            // ============================================
            $stmt = $pdo->prepare("
                SELECT amount, created_at 
                FROM payment_vouchers 
                WHERE supplier_id = ? AND status = 'completed'
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $stmt->execute([$invoice['supplier_id']]);
            $last_payment = $stmt->fetch();
            if ($last_payment) {
                $last_payment_amount = floatval($last_payment['amount']);
                $last_payment_date = $last_payment['created_at'];
            }
        }
    }
    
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
        .totals .row.points-row { color: #dc3545; font-weight: bold; border-top: 1px dashed #e9ecef; padding-top: <?php echo ($print_size == 'receipt') ? '3px' : '5px'; ?>; margin-top: <?php echo ($print_size == 'receipt') ? '2px' : '5px'; ?>; }
        .totals .row.points-row .value { color: #dc3545; }
        .totals .row.grand { font-size: <?php echo ($print_size == 'receipt') ? '11px' : '18px'; ?>; font-weight: bold; color: #28a745; border-top: 2px solid #ddd; padding-top: <?php echo ($print_size == 'receipt') ? '4px' : '10px'; ?>; margin-top: 2px; }
        
        /* ===== تنسيق الرصيد ===== */
        .balance-section { 
            background: #f8f9fa; 
            border-radius: <?php echo ($print_size == 'receipt') ? '0' : '8px'; ?>; 
            padding: <?php echo ($print_size == 'receipt') ? '6px 8px' : '12px 15px'; ?>; 
            margin: <?php echo ($print_size == 'receipt') ? '6px 0 0 0' : '15px 0 0 0'; ?>; 
            border: 2px solid #ddd; 
        }
        .balance-section .row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: <?php echo ($print_size == 'receipt') ? '2px 0' : '4px 0'; ?>;
            font-size: <?php echo ($print_size == 'receipt') ? '8px' : '13px'; ?>;
            border-bottom: 1px dashed #e9ecef;
        }
        .balance-section .row:last-child {
            border-bottom: none;
        }
        .balance-section .label { font-weight: bold; color: #495057; }
        .balance-section .value { font-weight: bold; }
        .balance-section .value.positive { color: #28a745; }
        .balance-section .value.negative { color: #dc3545; }
        .balance-section .value.zero { color: #6c757d; }
        .balance-section .title {
            font-size: <?php echo ($print_size == 'receipt') ? '10px' : '16px'; ?>;
            font-weight: bold;
            color: #1a1a2e;
            text-align: center;
            padding-bottom: <?php echo ($print_size == 'receipt') ? '4px' : '8px'; ?>;
            border-bottom: 2px solid #333;
            margin-bottom: <?php echo ($print_size == 'receipt') ? '4px' : '8px'; ?>;
        }
        .balance-section .total-row {
            border-top: 2px solid #333;
            padding-top: <?php echo ($print_size == 'receipt') ? '4px' : '8px'; ?>;
            margin-top: <?php echo ($print_size == 'receipt') ? '2px' : '4px'; ?>;
        }
        .balance-section .total-row .label {
            font-size: <?php echo ($print_size == 'receipt') ? '9px' : '13px'; ?>;
        }
        .balance-section .total-row .value {
            font-size: <?php echo ($print_size == 'receipt') ? '12px' : '18px'; ?>;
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
                <?php if ($points_used > 0): ?>
                    <strong>⭐ نقاط مستخدمة:</strong> <?php echo number_format($points_used); ?> نقطة
                <?php endif; ?>
            </div>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>المنتج</th>
                    <?php if ($type == 'purchase'): ?>
                    <th>سعر الشراء</th>
                    <?php else: ?>
                    <th>السعر</th>
                    <?php endif; ?>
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
                            <?php if ($type == 'purchase'): ?>
                            <td><?php echo number_format($item['purchase_price'] ?? 0, 2) . ' ' . $currency_name; ?></td>
                            <?php else: ?>
                            <td><?php echo number_format($item['price'] ?? 0, 2) . ' ' . $currency_name; ?></td>
                            <?php endif; ?>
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
                <span>المجموع الفرعي</span>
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
            
            <?php if ($points_discount > 0): ?>
                <div class="row points-row">
                    <span>⭐ خصم النقاط</span>
                    <span class="value">- <?php echo number_format($points_discount, 2) . ' ' . $currency_name; ?></span>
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
            
            <?php if (!empty($invoice['notes'])): ?>
            <div class="row" style="font-size:<?php echo ($print_size == 'receipt') ? '7px' : '12px'; ?>;color:#666;border-top:1px solid #ddd;padding-top:5px;margin-top:3px;">
                <span>📝 ملاحظات:</span>
                <span><?php echo htmlspecialchars($invoice['notes']); ?></span>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- ============================================ -->
        <!-- ✅ الرصيد (مطابق لكشف الحساب) -->
        <!-- ============================================ -->
        <div class="balance-section">
            <div class="title">📊 إجمالي الرصيد السابق</div>
            
            <div class="row">
                <span class="label">📊 الرصيد السابق :</span>
                <span class="value <?php echo $previous_balance > 0 ? 'negative' : ($previous_balance < 0 ? 'positive' : 'zero'); ?>">
                    <?php echo number_format(abs($previous_balance), 2) . ' ' . $currency_name; ?>
                    <?php if ($previous_balance > 0): ?>
                        (دائن)
                    <?php elseif ($previous_balance < 0): ?>
                        (مدين)
                    <?php else: ?>
                        (تصفير الحساب)
                    <?php endif; ?>
                </span>
            </div>
            
            <div class="row">
                <span class="label">💰 آخر مبلغ مدفوع :</span>
                <span class="value positive">
                    <?php echo number_format($last_payment_amount, 2) . ' ' . $currency_name; ?>
                    <?php if ($last_payment_date): ?>
                        <span style="font-size:10px;color:#999;display:block;font-weight:normal;">
                            <?php echo date('Y-m-d H:i', strtotime($last_payment_date)); ?>
                        </span>
                    <?php endif; ?>
  </div>
  </div>

        
        <div class="invoice-footer">
            <p><?php echo $system_name; ?> - شكراً لك على التعامل معنا</p>
            <p style="font-size:<?php echo ($print_size == 'receipt') ? '6px' : '11px'; ?>;color:#bbb;margin-top:2px;">تم إنشاء هذه الفاتورة بواسطة نظام المبيعات المتكامل</p>
        </div>
    </div>
    
    <button class="btn-print" onclick="window.print()">🖨️ طباعة الفاتورة</button>
</body>
</html>