<?php
/**
 * جلب بيانات المرتجع للطباعة
 * المسار: admin/ajax/get_return_data.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

$no = isset($_GET['no']) ? $_GET['no'] : '';
$type = isset($_GET['type']) ? $_GET['type'] : 'sales';

if (empty($no)) {
    die('❌ رقم المرتجع غير صحيح');
}

$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

try {
    if ($type == 'sales') {
        // ===== مرتجع مبيعات =====
        $stmt = $pdo->prepare("
            SELECT sr.*, c.name as customer_name, c.phone as customer_phone,
                   u.full_name as user_name, i.invoice_no
            FROM sales_returns sr
            LEFT JOIN customers c ON sr.customer_id = c.id
            LEFT JOIN users u ON sr.user_id = u.id
            LEFT JOIN invoices i ON sr.invoice_id = i.id
            WHERE sr.return_no = ?
        ");
        $stmt->execute([$no]);
        $return = $stmt->fetch();
        
        if (!$return) {
            die('❌ مرتجع المبيعات غير موجود');
        }
        
        // جلب تفاصيل المرتجع
        $stmt = $pdo->prepare("
            SELECT sri.*, p.name as product_name
            FROM sales_return_items sri
            LEFT JOIN products p ON sri.product_id = p.id
            WHERE sri.return_id = ?
        ");
        $stmt->execute([$return['id']]);
        $items = $stmt->fetchAll();
        
        $type_label = 'مرتجع مبيعات';
        $party_name = $return['customer_name'] ?? 'عميل غير محدد';
        $party_phone = $return['customer_phone'] ?? '-';
        $party_label = '👤 العميل';
        
        $status_label = $return['status'] == 'approved' ? '✅ معتمد' : 
                       ($return['status'] == 'pending' ? '⏳ معلق' : '❌ ملغي');
        $status_color = $return['status'] == 'approved' ? '#28a745' : 
                       ($return['status'] == 'pending' ? '#ffc107' : '#dc3545');
        
    } else {
        // ===== مرتجع مشتريات =====
        $stmt = $pdo->prepare("
            SELECT pr.*, s.name as supplier_name, s.phone as supplier_phone,
                   u.full_name as user_name, pi.invoice_no
            FROM purchase_returns pr
            LEFT JOIN suppliers s ON pr.supplier_id = s.id
            LEFT JOIN users u ON pr.user_id = u.id
            LEFT JOIN purchase_invoices pi ON pr.purchase_invoice_id = pi.id
            WHERE pr.return_no = ?
        ");
        $stmt->execute([$no]);
        $return = $stmt->fetch();
        
        if (!$return) {
            die('❌ مرتجع المشتريات غير موجود');
        }
        
        // جلب تفاصيل المرتجع
        $stmt = $pdo->prepare("
            SELECT pri.*, p.name as product_name
            FROM purchase_return_items pri
            LEFT JOIN products p ON pri.product_id = p.id
            WHERE pri.return_id = ?
        ");
        $stmt->execute([$return['id']]);
        $items = $stmt->fetchAll();
        
        $type_label = 'مرتجع مشتريات';
        $party_name = $return['supplier_name'] ?? 'مورد غير محدد';
        $party_phone = $return['supplier_phone'] ?? '-';
        $party_label = '🏢 المورد';
        
        $status_label = $return['status'] == 'approved' ? '✅ معتمد' : 
                       ($return['status'] == 'pending' ? '⏳ معلق' : '❌ ملغي');
        $status_color = $return['status'] == 'approved' ? '#28a745' : 
                       ($return['status'] == 'pending' ? '#ffc107' : '#dc3545');
    }
    
    // جلب الشعار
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
    
} catch (Exception $e) {
    die('❌ خطأ: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $return['return_no']; ?> - <?php echo $system_name; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Tahoma', 'Arial', sans-serif; padding: 40px; direction: rtl; background: #fff; color: #333; }
        .return-container { max-width: 650px; margin: 0 auto; border: 1px solid #ddd; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .return-header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
        .return-header h1 { font-size: 24px; color: #1a1a2e; margin: 0; }
        .return-header .subtitle { font-size: 14px; color: #999; margin-top: 5px; }
        .return-header .info { display: flex; justify-content: space-between; margin-top: 10px; font-size: 13px; color: #666; flex-wrap: wrap; }
        .return-details { display: flex; justify-content: space-between; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px; font-size: 13px; flex-wrap: wrap; }
        .return-details .left { text-align: left; }
        .return-details .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        table th { background: #f0f0f0; padding: 10px 12px; text-align: center; border: 1px solid #ddd; font-size: 13px; }
        table td { padding: 8px 12px; text-align: center; border: 1px solid #ddd; font-size: 13px; }
        table tr:nth-child(even) { background: #f9f9f9; }
        .totals { margin-top: 15px; padding-top: 15px; border-top: 2px solid #333; width: 100%; }
        .totals .row { display: flex; justify-content: space-between; padding: 5px 0; font-size: 14px; }
        .totals .row.grand { font-size: 18px; font-weight: bold; color: #28a745; border-top: 2px solid #ddd; padding-top: 10px; margin-top: 2px; }
        .return-footer { text-align: center; margin-top: 25px; padding-top: 15px; border-top: 1px solid #ddd; font-size: 12px; color: #999; }
        .btn-print { display: block; margin: 20px auto 0; padding: 10px 30px; background: #1a1a2e; color: #fff; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; transition: all 0.3s; }
        .btn-print:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .status-badge { display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .status-approved { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        @media print { body { padding: 0; } .return-container { border: none; box-shadow: none; padding: 20px; } .btn-print { display: none; } }
        @media (max-width: 600px) { .return-container { padding: 15px; } }
    </style>
</head>
<body>
    <div class="return-container">
        <div class="return-header">
            <?php echo $logo_html; ?>
            <h1><?php echo $system_name; ?></h1>
            <div class="subtitle">🔄 <?php echo $type_label; ?></div>
            <div class="info">
                <span><strong>رقم المرتجع:</strong> <?php echo $return['return_no']; ?></span>
                <span><strong>الفاتورة الأصلية:</strong> <?php echo $return['invoice_no'] ?? '-'; ?></span>
                <span><strong>التاريخ:</strong> <?php echo date('Y-m-d H:i', strtotime($return['created_at'])); ?></span>
                <span><strong>بواسطة:</strong> <?php echo htmlspecialchars($return['user_name'] ?? 'غير محدد'); ?></span>
            </div>
        </div>
        
        <div class="return-details">
            <div class="right">
                <strong><?php echo $party_label; ?></strong><br>
                <?php echo htmlspecialchars($party_name); ?><br>
                <strong>📞 الهاتف:</strong> <?php echo $party_phone; ?>
            </div>
            <div class="left">
                <strong>الحالة:</strong> 
                <span class="status-badge status-<?php echo $return['status']; ?>" style="color:<?php echo $status_color; ?>;">
                    <?php echo $status_label; ?>
                </span>
                <br>
                <strong>إجمالي المرتجع:</strong> 
                <?php echo number_format($return['total'], 2) . ' ' . $currency_name; ?>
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
                    <tr><td colspan="5" style="text-align:center;color:#999;padding:20px;">لا توجد منتجات</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="totals">
            <div class="row grand">
                <span>الإجمالي النهائي</span>
                <span><?php echo number_format($return['total'], 2) . ' ' . $currency_name; ?></span>
            </div>
            <?php if (!empty($return['notes'])): ?>
            <div class="row" style="font-size:12px;color:#666;border-top:1px solid #ddd;padding-top:5px;margin-top:3px;">
                <span>📝 ملاحظات:</span>
                <span><?php echo htmlspecialchars($return['notes']); ?></span>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="return-footer">
            <p><?php echo $system_name; ?> - شكراً لك على التعامل معنا</p>
            <p style="font-size:11px;color:#bbb;margin-top:3px;">تم إنشاء هذا المرتجع بواسطة نظام المبيعات المتكامل</p>
        </div>
    </div>
    
    <button class="btn-print" onclick="window.print()">🖨️ طباعة المرتجع</button>
</body>
</html>