<?php
/**
 * جلب بيانات السند للطباعة
 * المسار: admin/ajax/get_voucher_data.php
 * ✅ معدل: استخدام اسم العملة بدلاً من الرمز + دعم الأطراف العامة
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$no = isset($_GET['no']) ? $_GET['no'] : '';
$type = isset($_GET['type']) ? $_GET['type'] : 'receipt';

if (empty($no)) {
    die('❌ رقم السند غير صحيح');
}

try {
    // ✅ استخدام اسم العملة بدلاً من الرمز
    $currency_name = getCurrencySymbol();
    
    if ($type == 'receipt') {
        $stmt = $pdo->prepare("
            SELECT r.*, 
                   c.name as customer_name, 
                   s.name as supplier_name,
                   pt.name as party_name,
                   pm.name as payment_method_name, 
                   u.full_name as created_by_name
            FROM receipt_vouchers r
            LEFT JOIN customers c ON r.customer_id = c.id
            LEFT JOIN suppliers s ON r.supplier_id = s.id
            LEFT JOIN parties pt ON r.party_id = pt.id
            LEFT JOIN payment_methods pm ON r.payment_method_id = pm.id
            LEFT JOIN users u ON r.created_by = u.id
            WHERE r.voucher_no = ?
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT p.*, 
                   c.name as customer_name, 
                   s.name as supplier_name,
                   pt.name as party_name,
                   pm.name as payment_method_name, 
                   u.full_name as created_by_name
            FROM payment_vouchers p
            LEFT JOIN customers c ON p.customer_id = c.id
            LEFT JOIN suppliers s ON p.supplier_id = s.id
            LEFT JOIN parties pt ON p.party_id = pt.id
            LEFT JOIN payment_methods pm ON p.payment_method_id = pm.id
            LEFT JOIN users u ON p.created_by = u.id
            WHERE p.voucher_no = ?
        ");
    }
    
    $stmt->execute([$no]);
    $voucher = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$voucher) {
        die('❌ السند غير موجود');
    }
    
    // ✅ تحديد اسم الطرف بشكل صحيح (مع دعم الأطراف العامة)
    $party_name = 'غير محدد';
    $party_type = '';
    if ($voucher['customer_id']) {
        $party_name = $voucher['customer_name'] ?? 'غير محدد';
        $party_type = 'عميل';
    } elseif ($voucher['supplier_id']) {
        $party_name = $voucher['supplier_name'] ?? 'غير محدد';
        $party_type = 'مورد';
    } elseif ($voucher['party_id']) {
        $party_name = $voucher['party_name'] ?? 'غير محدد';
        $party_type = 'طرف عام';
    }
    
    $system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
    
    $type_label = $type == 'receipt' ? 'سند قبض' : 'سند صرف';
    $type_icon = $type == 'receipt' ? '💰' : '💸';
    
    ?>
    <!DOCTYPE html>
    <html dir="rtl" lang="ar">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo $voucher['voucher_no']; ?> - <?php echo $system_name; ?></title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: 'Tahoma', 'Arial', sans-serif; padding: 40px; direction: rtl; background: #fff; color: #333; }
            .voucher-container { max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            .voucher-header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
            .voucher-header h1 { font-size: 24px; color: #1a1a2e; margin: 0; }
            .voucher-header .subtitle { font-size: 14px; color: #999; margin-top: 5px; }
            .voucher-header .voucher-info { display: flex; justify-content: space-between; margin-top: 10px; font-size: 13px; color: #666; flex-wrap: wrap; }
            .voucher-details { margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px; font-size: 14px; }
            .voucher-details .row { display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #ddd; }
            .voucher-details .row:last-child { border-bottom: none; }
            .voucher-details .label { color: #666; }
            .voucher-details .value { font-weight: bold; color: #333; }
            .voucher-details .value.amount { font-size: 22px; color: #28a745; }
            .voucher-footer { text-align: center; margin-top: 25px; padding-top: 15px; border-top: 1px solid #ddd; font-size: 12px; color: #999; }
            .btn-print { display: block; margin: 20px auto 0; padding: 10px 30px; background: #1a1a2e; color: #fff; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; transition: all 0.3s; }
            .btn-print:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
            .status-badge { display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; }
            .status-completed { background: #d4edda; color: #155724; }
            .status-pending { background: #fff3cd; color: #856404; }
            .status-cancelled { background: #f8d7da; color: #721c24; }
            .party-type-tag {
                display: inline-block;
                padding: 2px 10px;
                border-radius: 12px;
                font-size: 11px;
                font-weight: 600;
                background: #e8d5b7;
                color: #5d4037;
            }
            @media print { body { padding: 0; } .voucher-container { border: none; box-shadow: none; padding: 20px; } .btn-print { display: none; } }
            @media (max-width: 600px) { .voucher-container { padding: 15px; } }
        </style>
    </head>
    <body>
        <div class="voucher-container">
            <div class="voucher-header">
                <h1><?php echo $system_name; ?></h1>
                <div class="subtitle"><?php echo $type_icon; ?> <?php echo $type_label; ?></div>
                <div class="voucher-info">
                    <span><strong>رقم السند:</strong> <?php echo $voucher['voucher_no']; ?></span>
                    <span><strong>التاريخ:</strong> <?php echo date('Y-m-d', strtotime($voucher['date'])); ?></span>
                    <span><strong>بواسطة:</strong> <?php echo htmlspecialchars($voucher['created_by_name'] ?? 'غير محدد'); ?></span>
                </div>
            </div>
            
            <div class="voucher-details">
                <div class="row">
                    <span class="label">👤 الطرف</span>
                    <span class="value">
                        <?php echo htmlspecialchars($party_name); ?>
                        <?php if (!empty($party_type)): ?>
                            <span class="party-type-tag"><?php echo $party_type; ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="row">
                    <span class="label">💰 المبلغ</span>
                    <span class="value amount"><?php echo number_format($voucher['amount'], 2) . ' ' . $currency_name; ?></span>
                </div>
                <div class="row">
                    <span class="label">🏦 طريقة الدفع</span>
                    <span class="value"><?php echo htmlspecialchars($voucher['payment_method_name'] ?? 'غير محدد'); ?></span>
                </div>
                <?php if (!empty($voucher['notes'])): ?>
                <div class="row">
                    <span class="label">📝 البيان</span>
                    <span class="value"><?php echo htmlspecialchars($voucher['notes']); ?></span>
                </div>
                <?php endif; ?>
                <div class="row">
                    <span class="label">📊 الحالة</span>
                    <span class="value">
                        <span class="status-badge status-<?php echo $voucher['status']; ?>">
                            <?php if ($voucher['status'] == 'completed'): ?>✅ منتهي
                            <?php elseif ($voucher['status'] == 'pending'): ?>⏳ معلق
                            <?php else: ?>❌ ملغي<?php endif; ?>
                        </span>
                    </span>
                </div>
            </div>
            
            <div class="voucher-footer">
                <p><?php echo $system_name; ?> - شكراً لك على التعامل معنا</p>
                <p style="font-size:11px;color:#bbb;margin-top:3px;">تم إنشاء هذا السند بواسطة نظام المبيعات المتكامل</p>
            </div>
        </div>
        
        <button class="btn-print" onclick="window.print()">🖨️ طباعة السند</button>
    </body>
    </html>
    <?php
    
} catch (Exception $e) {
    die('❌ خطأ: ' . $e->getMessage());
}
?>