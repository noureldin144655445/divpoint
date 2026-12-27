<?php
/**
 * كشف حساب العميل
 * المسار: admin/customer_statement.php
 * ✅ عرض اسم العملة بدلاً من رمزها
 * ✅ إضافة زر طباعة كشف الحساب
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

// ✅ استخدام اسم العملة بدلاً من الرمز
$currency_name = getCurrencySymbol();

$customer_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($customer_id == 0) {
    header('Location: customers.php');
    exit;
}

// جلب بيانات العميل
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    header('Location: customers.php');
    exit;
}

// جلب فواتير العميل
$stmt = $pdo->prepare("
    SELECT * FROM invoices 
    WHERE customer_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$customer_id]);
$invoices = $stmt->fetchAll();

// حساب الإجماليات
$total_invoices = count($invoices);
$total_paid = 0;
$total_remaining = 0;
$total_credit = 0;

foreach ($invoices as $inv) {
    if ($inv['status'] == 'paid') {
        $total_paid += $inv['grand_total'];
    } elseif ($inv['status'] == 'partial') {
        $total_paid += $inv['paid_amount'];
        $total_remaining += $inv['remaining_amount'];
    } elseif ($inv['status'] == 'credit') {
        $total_credit += $inv['grand_total'];
        $total_remaining += $inv['grand_total'];
    }
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب - <?php echo htmlspecialchars($customer['name']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .statement-container { padding: 20px; max-width: 1000px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .customer-info { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }
        .info-box { background: var(--bg-secondary); padding: 15px; border-radius: 8px; text-align: center; }
        .info-box .number { font-size: 24px; font-weight: bold; color: #28a745; }
        .info-box .number.danger { color: #dc3545; }
        .info-box .number.warning { color: #ffc107; }
        .info-box .label { font-size: 13px; color: var(--text-muted); margin-top: 5px; }
        
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        .btn { padding: 6px 12px; border: none; border-radius: 5px; cursor: pointer; font-size: 12px; display: inline-flex; align-items: center; gap: 5px; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-primary:hover { background: var(--primary-hover); }
        
        /* تنسيق الطباعة */
        @media print {
            .no-print { display: none !important; }
            .sidebar { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; page-break-inside: avoid; }
            .card-title { border-bottom: 2px solid #333 !important; }
            body { background: #fff !important; color: #000 !important; }
            table th { background: #f0f0f0 !important; }
            .info-box { background: #f8f9fa !important; border: 1px solid #ddd !important; }
            .btn { display: none !important; }
        }
        
        @media (max-width: 768px) {
            .customer-info { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="statement-container">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:20px;">
                <h2><i class="fas fa-file-invoice"></i> كشف حساب: <?php echo htmlspecialchars($customer['name']); ?></h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button onclick="window.print()" class="btn btn-primary no-print"><i class="fas fa-print"></i> طباعة كشف الحساب</button>
                    <a href="customers.php" class="btn btn-secondary no-print"><i class="fas fa-arrow-right"></i> رجوع للعملاء</a>
                </div>
            </div>
            
            <!-- معلومات العميل -->
            <div class="card">
                <div class="card-title">📋 معلومات العميل</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div><strong>الاسم:</strong> <?php echo htmlspecialchars($customer['name']); ?></div>
                    <div><strong>الهاتف:</strong> <?php echo $customer['phone'] ?? '-'; ?></div>
                    <div><strong>البريد الإلكتروني:</strong> <?php echo $customer['email'] ?? '-'; ?></div>
                    <div><strong>العنوان:</strong> <?php echo $customer['address'] ?? '-'; ?></div>
                    <div><strong>النقاط:</strong> <?php echo $customer['points'] ?? 0; ?></div>
                </div>
            </div>
            
            <!-- الملخص -->
            <div class="card">
                <div class="card-title">💰 ملخص الحساب</div>
                <div class="customer-info">
                    <div class="info-box">
                        <div class="number"><?php echo $total_invoices; ?></div>
                        <div class="label">إجمالي الفواتير</div>
                    </div>
                    <div class="info-box">
                        <div class="number"><?php echo number_format($total_paid, 2) . ' ' . $currency_name; ?></div>
                        <div class="label">إجمالي المدفوع</div>
                    </div>
                    <div class="info-box">
                        <div class="number <?php echo $total_remaining > 0 ? 'danger' : ''; ?>">
                            <?php echo number_format($total_remaining, 2) . ' ' . $currency_name; ?>
                        </div>
                        <div class="label">المبلغ المتبقي <?php if($total_remaining > 0) echo '⚠️'; ?></div>
                    </div>
                </div>
            </div>
            
            <!-- قائمة الفواتير -->
            <div class="card">
                <div class="card-title">📋 سجل الفواتير</div>
                <?php if (count($invoices) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>رقم الفاتورة</th>
                                <th>الإجمالي</th>
                                <th>المدفوع</th>
                                <th>المتبقي</th>
                                <th>الحالة</th>
                                <th>التاريخ</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoices as $index => $inv): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo $inv['invoice_no']; ?></td>
                                    <td><?php echo number_format($inv['grand_total'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo number_format($inv['paid_amount'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo number_format($inv['remaining_amount'], 2) . ' ' . $currency_name; ?></td>
                                    <td>
                                        <?php if ($inv['status'] == 'paid'): ?>
                                            <span class="badge badge-success">✅ مدفوع</span>
                                        <?php elseif ($inv['status'] == 'partial'): ?>
                                            <span class="badge badge-warning">⏳ مدفوع جزئياً</span>
                                        <?php elseif ($inv['status'] == 'credit'): ?>
                                            <span class="badge badge-danger">📝 آجل</span>
                                        <?php else: ?>
                                            <span class="badge badge-info">⏳ معلق</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($inv['created_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-secondary" onclick="printInvoice(<?php echo $inv['id']; ?>)"><i class="fas fa-print"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">لا توجد فواتير لهذا العميل</p>
                <?php endif; ?>
            </div>
            
            <div style="margin-top:15px;font-size:12px;color:var(--text-muted);text-align:center;">
                تم إنشاء هذا التقرير في <?php echo date('Y-m-d H:i'); ?>
            </div>
        </div>
    </div>
    
    <script>
        function printInvoice(id) {
            window.open('ajax/get_sales_invoice.php?id=' + id + '&type=sales', '_blank', 'width=400,height=600');
        }
    </script>
</body>
</html>