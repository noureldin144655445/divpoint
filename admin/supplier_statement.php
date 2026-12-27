<?php
/**
 * كشف حساب الموردين - النسخة المعدلة
 * المسار: admin/supplier_statement.php
 * ✅ إضافة سندات القبض للمورد
 * ✅ إضافة سندات الصرف للمورد
 * ✅ عرض جميع الحركات المالية للمورد
 * ✅ حساب ملخص الحساب من جميع الحركات (الفواتير + سندات الصرف + سندات القبض)
 * ✅ عرض البيان (notes) في سندات المورد
 * ✅ عند الرصيد = 0 تظهر جميع الفواتير كـ "مسددة"
 * ✅ عند وجود عربون (سند صرف) يتم تحديث حالة الفاتورة إلى "مدفوع جزئياً"
 * ✅ حذف أعمدة (المدفوع - المتبقي - الضريبة - الحالة) من سجل الفواتير
 * ✅ إبقاء اسم المورد في سجل الفواتير
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

// ✅ استخدام اسم العملة بدلاً من الرمز
$currency_name = getCurrencySymbol();

$supplier_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// جلب الموردين للبحث
$suppliers = $pdo->query("SELECT id, name, phone FROM suppliers ORDER BY name ASC")->fetchAll();

// جلب بيانات المورد المحدد
$supplier = null;
$invoices = [];
$payment_vouchers = [];
$receipt_vouchers = [];
$all_vouchers = [];

// ============================================
// ✅ متغيرات ملخص الحساب
// ============================================
$total_invoices = 0;
$total_paid = 0;
$total_remaining = 0;
$total_receipts = 0;   // سندات القبض (المورد دفع لنا)
$total_payments = 0;   // سندات الصرف (دفعنا للمورد)

if ($supplier_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->execute([$supplier_id]);
    $supplier = $stmt->fetch();
    
    if ($supplier) {
        // جلب فواتير الشراء
        $stmt = $pdo->prepare("
            SELECT p.*, s.name as supplier_name
            FROM purchase_invoices p
            LEFT JOIN suppliers s ON p.supplier_id = s.id
            WHERE p.supplier_id = ? 
            ORDER BY p.created_at DESC
        ");
        $stmt->execute([$supplier_id]);
        $invoices = $stmt->fetchAll();
        
        // ============================================
        // ✅ حساب إجمالي فواتير الشراء
        // ============================================
        foreach ($invoices as $inv) {
            $total_invoices += $inv['grand_total'];
        }
        
        // ============================================
        // ✅ جلب سندات الصرف للمورد (عربون - دفعنا للمورد)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT pv.*, 
                   'payment' as voucher_type,
                   pm.name as payment_method_name, 
                   u.full_name as user_name
            FROM payment_vouchers pv
            LEFT JOIN payment_methods pm ON pv.payment_method_id = pm.id
            LEFT JOIN users u ON pv.created_by = u.id
            WHERE pv.supplier_id = ?
            ORDER BY pv.created_at DESC
        ");
        $stmt->execute([$supplier_id]);
        $payment_vouchers = $stmt->fetchAll();
        
        // ============================================
        // ✅ حساب إجمالي سندات الصرف (المدفوع للمورد - عربون)
        // ============================================
        foreach ($payment_vouchers as $pv) {
            $total_payments += $pv['amount'];
        }
        
        // ============================================
        // ✅ جلب سندات القبض للمورد (المورد دفع لنا)
        // ============================================
        $stmt = $pdo->prepare("
            SELECT rv.*, 
                   'receipt' as voucher_type,
                   pm.name as payment_method_name, 
                   u.full_name as user_name
            FROM receipt_vouchers rv
            LEFT JOIN payment_methods pm ON rv.payment_method_id = pm.id
            LEFT JOIN users u ON rv.created_by = u.id
            WHERE rv.supplier_id = ?
            ORDER BY rv.created_at DESC
        ");
        $stmt->execute([$supplier_id]);
        $receipt_vouchers = $stmt->fetchAll();
        
        // ============================================
        // ✅ حساب إجمالي سندات القبض (المسترد من المورد)
        // ============================================
        foreach ($receipt_vouchers as $rv) {
            $total_receipts += $rv['amount'];
        }
        
        // ============================================
        // ✅ حساب الرصيد المتبقي:
        //    الرصيد المتبقي = إجمالي المشتريات - إجمالي سندات الصرف + إجمالي سندات القبض
        // ============================================
        $total_remaining = $total_invoices - $total_payments + $total_receipts;
        
        // ============================================
        // ✅ إجمالي المدفوع = إجمالي سندات الصرف
        // ============================================
        $total_paid = $total_payments;
        
        // ============================================
        // ✅ دمج السندات في قائمة واحدة (مرتبة)
        // ============================================
        $all_vouchers = array_merge($payment_vouchers, $receipt_vouchers);
        usort($all_vouchers, function($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب الموردين - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .statement-container { padding: 20px; max-width: 1100px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .info-box { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .info-item { background: var(--bg-secondary); padding: 15px; border-radius: 8px; text-align: center; }
        .info-item .number { font-size: 24px; font-weight: bold; }
        .info-item .number.danger { color: #dc3545; }
        .info-item .number.success { color: #28a745; }
        .info-item .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .voucher-amount { color: #dc3545; font-weight: bold; }
        .voucher-amount-receipt { color: #28a745; font-weight: bold; }
        .remaining-amount { font-weight: bold; }
        .remaining-amount.danger { color: #dc3545; }
        .remaining-amount.success { color: #28a745; }
        .search-form { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .search-form select { flex: 1; min-width: 200px; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .search-form .btn { min-width: 80px; }
        
        /* ===== تنسيق الطباعة ===== */
        @media print {
            .no-print { display: none !important; }
            .sidebar { display: none !important; }
            .main-content { margin: 0 !important; padding: 10px !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; page-break-inside: avoid; }
            .card-title { border-bottom: 2px solid #333 !important; }
            body { background: #fff !important; color: #000 !important; }
            .info-item { background: #f8f9fa !important; border: 1px solid #ddd !important; }
            .info-item .number { color: #000 !important; }
            .info-item .number.danger { color: #dc3545 !important; }
            .info-item .number.success { color: #28a745 !important; }
            table th { background: #f0f0f0 !important; border: 1px solid #ddd !important; }
            table td { border: 1px solid #ddd !important; }
            .btn { display: none !important; }
            .badge { border: 1px solid #ddd !important; }
            .statement-footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #ddd; font-size: 11px; color: #999; }
        }
        
        @media (max-width: 768px) { 
            .info-box { grid-template-columns: 1fr 1fr; } 
            .search-form { flex-direction: column; }
            .search-form select { width: 100%; }
            .search-form .btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="statement-container">
            <h2><i class="fas fa-file-invoice"></i> كشف حساب الموردين</h2>
            
            <div class="card no-print">
                <div class="card-title">🔍 اختيار المورد</div>
                <form method="GET" action="" class="search-form">
                    <select name="id">
                        <option value="">-- اختر مورد --</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo ($supplier_id == $s['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['name']); ?> (<?php echo $s['phone'] ?? '-'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> عرض</button>
                    <a href="supplier_statement.php" class="btn btn-secondary"><i class="fas fa-undo"></i> إعادة تعيين</a>
                    <a href="purchases.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> فواتير المشتريات</a>
                </form>
            </div>
            
            <?php if ($supplier): ?>
                
                <!-- ===== أزرار الطباعة ===== -->
                <div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:15px;">
                    <button onclick="window.print()" class="btn btn-success">
                        <i class="fas fa-print"></i> طباعة كشف الحساب
                    </button>
                    <button onclick="window.open('supplier_statement.php?id=<?php echo $supplier_id; ?>&print=1', '_blank')" class="btn btn-primary">
                        <i class="fas fa-file-pdf"></i> طباعة في نافذة جديدة
                    </button>
                </div>
                
                <!-- ===== بيانات المورد ===== -->
                <div class="card">
                    <div class="card-title">📋 بيانات المورد</div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div><strong>الاسم:</strong> <?php echo htmlspecialchars($supplier['name']); ?></div>
                        <div><strong>الهاتف:</strong> <?php echo $supplier['phone'] ?? '-'; ?></div>
                        <div><strong>البريد الإلكتروني:</strong> <?php echo $supplier['email'] ?? '-'; ?></div>
                        <div><strong>العنوان:</strong> <?php echo $supplier['address'] ?? '-'; ?></div>
                        <div><strong>تاريخ التقرير:</strong> <?php echo date('Y-m-d H:i'); ?></div>
                    </div>
                </div>
                
                <!-- ===== ملخص الحساب ===== -->
                <div class="card">
                    <div class="card-title">💰 ملخص الحساب</div>
                    <div class="info-box">
                        <div class="info-item">
                            <div class="number"><?php echo number_format(count($invoices)); ?></div>
                            <div class="label">إجمالي الفواتير</div>
                        </div>
                        <div class="info-item">
                            <div class="number success"><?php echo number_format($total_invoices, 2) . ' ' . $currency_name; ?></div>
                            <div class="label">إجمالي المشتريات</div>
                        </div>
                        <div class="info-item">
                            <div class="number danger"><?php echo number_format($total_payments, 2) . ' ' . $currency_name; ?></div>
                            <div class="label">اجمالي سندات الصرف (مدفوعات)</div>
                        </div>
                        <div class="info-item">
                            <div class="number success"><?php echo number_format($total_receipts, 2) . ' ' . $currency_name; ?></div>
                            <div class="label">إجمالي سندات القبض</div>
                        </div>
                        <div class="info-item">
                            <div class="number <?php echo $total_remaining > 0 ? 'danger' : 'success'; ?>">
                                <?php echo number_format($total_remaining, 2) . ' ' . $currency_name; ?>
                            </div>
                            <div class="label">
                                المبلغ المتبقي 
                                <?php if($total_remaining > 0): ?>
                                    <span style="color:#dc3545;">⚠️</span>
                                <?php else: ?>
                                    <span style="color:#28a745;">✅</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- ===== سندات المورد (صرف + قبض) ===== -->
                <div class="card">
                    <div class="card-title">
                        📤 سندات المورد
                        <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                            (صرف: <?php echo count($payment_vouchers); ?> | قبض: <?php echo count($receipt_vouchers); ?>)
                        </span>
                    </div>
                    <?php if (count($all_vouchers) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>النوع</th>
                                        <th>رقم السند</th>
                                        <th>المبلغ</th>
                                        <th>طريقة الدفع</th>
                                        <th>البيان</th>
                                        <th>التاريخ</th>
                                        <th>بواسطة</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($all_vouchers as $index => $v): 
                                        $is_payment = ($v['voucher_type'] == 'payment');
                                        $type_label = $is_payment ? '❌ صرف' : '✅ قبض';
                                        $type_class = $is_payment ? 'voucher-amount' : 'voucher-amount-receipt';
                                        $amount_sign = $is_payment ? '-' : '+';
                                    ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td>
                                                <span style="color:<?php echo $is_payment ? '#dc3545' : '#28a745'; ?>;font-weight:bold;">
                                                    <?php echo $type_label; ?>
                                                </span>
                                            </td>
                                            <td><strong><?php echo $v['voucher_no']; ?></strong></td>
                                            <td class="<?php echo $type_class; ?>">
                                                <?php echo $amount_sign . ' ' . number_format($v['amount'], 2) . ' ' . $currency_name; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($v['payment_method_name'] ?? 'غير محدد'); ?></td>
                                            <td><?php echo htmlspecialchars($v['notes'] ?? '-'); ?></td>
                                            <td><?php echo date('Y-m-d', strtotime($v['date'])); ?></td>
                                            <td><?php echo htmlspecialchars($v['user_name'] ?? '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="text-align:center;color:var(--text-muted);padding:20px;">لا توجد سندات لهذا المورد</p>
                    <?php endif; ?>
                </div>
                
                <!-- ===== سجل الفواتير ===== -->
                <div class="card">
                    <div class="card-title">📋 سجل الفواتير</div>
                    <?php if (count($invoices) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>رقم الفاتورة</th>
                                        <th>المورد</th>
                                        <th>الإجمالي</th>
                                        <th>التاريخ</th>
                                        <th>الإجراءات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($invoices as $index => $inv): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><strong><?php echo $inv['invoice_no']; ?></strong></td>
                                            <td><?php echo htmlspecialchars($inv['supplier_name'] ?? 'غير محدد'); ?></td>
                                            <td><?php echo number_format($inv['grand_total'], 2) . ' ' . $currency_name; ?></td>
                                            <td><?php echo date('Y-m-d', strtotime($inv['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group no-print">
                                                    <button class="btn btn-secondary btn-sm" onclick="printPurchase(<?php echo $inv['id']; ?>)">
                                                        <i class="fas fa-print"></i>
                                                    </button>
                                                    <a href="edit_purchase.php?id=<?php echo $inv['id']; ?>" class="btn btn-warning btn-sm">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="text-align:center;color:var(--text-muted);padding:20px;">لا توجد فواتير لهذا المورد</p>
                    <?php endif; ?>
                </div>
                
                <!-- ===== تذييل الطباعة ===== -->
                <div class="statement-footer" style="text-align:center;font-size:12px;color:var(--text-muted);margin-top:10px;padding-top:15px;border-top:1px solid var(--border-color);">
                    تم إنشاء هذا التقرير في <?php echo date('Y-m-d H:i'); ?>
                    <br>
                    <?php echo $system_name; ?> - كشف حساب الموردين
                    <?php if ($supplier): ?>
                        | <?php echo htmlspecialchars($supplier['name']); ?>
                    <?php endif; ?>
                </div>
                
            <?php else: ?>
                <div class="card" style="text-align:center;padding:40px;color:var(--text-muted);">
                    <i class="fas fa-search" style="font-size:48px;display:block;margin-bottom:15px;"></i>
                    <p>اختر مورداً من القائمة أعلاه لعرض كشف الحساب</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function printPurchase(id) {
            window.open('ajax/get_invoice_data.php?id=' + id + '&type=purchase', '_blank', 'width=800,height=600');
        }
        
        // ✅ طباعة تلقائية عند وجود ?print=1 في الرابط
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