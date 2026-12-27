<?php
/**
 * فواتير المشتريات (عرض)
 * المسار: admin/purchases.php
 * ✅ عرض المبلغ المتبقي / الفائض بشكل صحيح مطابق لكشف الحساب
 * ✅ إذا كان الرصيد التراكمي المدفوع > إجمالي الفواتير يظهر الفائض
 * ✅ إذا كان الرصيد التراكمي المدفوع >= إجمالي الفواتير تظهر جميع الفواتير مسددة
 * ✅ حذف حالة السداد (مدفوع / غير مدفوع / مدفوع جزئياً)
 * ✅ حذف عمود المدفوع والمتبقي/الفائض وطريقة الدفع والحالة
 * ✅ تسجيل النشاطات (حذف فاتورة شراء)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

// ============================================
// ✅ معالجة حذف فاتورة شراء
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = intval($_GET['id'] ?? 0);
    $confirm = isset($_GET['confirm']) ? $_GET['confirm'] : 0;
    
    if ($id > 0 && $confirm == 1) {
        try {
            // ✅ جلب بيانات الفاتورة قبل الحذف لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM purchase_invoices WHERE id = ?");
            $stmt->execute([$id]);
            $invoice = $stmt->fetch();
            
            // ✅ تسجيل نشاط الحذف
            logActivity($pdo, 'delete', 'purchase_invoice', $id, $invoice['invoice_no'], json_encode($invoice), null, 'تم حذف فاتورة شراء');
            
            // حذف تفاصيل الفاتورة أولاً
            $stmt = $pdo->prepare("DELETE FROM purchase_invoice_items WHERE purchase_invoice_id = ?");
            $stmt->execute([$id]);
            
            // ثم حذف الفاتورة
            $stmt = $pdo->prepare("DELETE FROM purchase_invoices WHERE id = ?");
            $stmt->execute([$id]);
            
            header('Location: purchases.php?msg=deleted');
            exit;
        } catch (Exception $e) {
            header('Location: purchases.php?msg=error');
            exit;
        }
    } else {
        header('Location: purchases.php');
        exit;
    }
}

// جلب اسم العملة
$currency_name = getCurrencySymbol();

// جلب قائمة فواتير المشتريات
$purchases = $pdo->query("
    SELECT p.*, s.name as supplier_name, u.full_name as user_name 
    FROM purchase_invoices p 
    LEFT JOIN suppliers s ON p.supplier_id = s.id 
    LEFT JOIN users u ON p.user_id = u.id 
    ORDER BY p.id DESC
")->fetchAll();

// ============================================
// ✅ حساب الرصيد التراكمي لكل مورد (مطابق لكشف الحساب)
// ============================================
$supplier_balances = [];
$total_overall_balance = 0;

foreach ($purchases as $p) {
    $supplier_id = $p['supplier_id'];
    if (!isset($supplier_balances[$supplier_id])) {
        // حساب إجمالي مشتريات المورد
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(grand_total), 0) as total_purchases
            FROM purchase_invoices 
            WHERE supplier_id = ?
        ");
        $stmt->execute([$supplier_id]);
        $total_purchases = floatval($stmt->fetchColumn());
        
        // حساب إجمالي سندات الصرف للمورد (دفعنا للمورد)
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) as total_payments
            FROM payment_vouchers 
            WHERE supplier_id = ?
        ");
        $stmt->execute([$supplier_id]);
        $total_payments = floatval($stmt->fetchColumn());
        
        // حساب إجمالي سندات القبض من المورد (المورد دفع لنا)
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) as total_receipts
            FROM receipt_vouchers 
            WHERE supplier_id = ?
        ");
        $stmt->execute([$supplier_id]);
        $total_receipts = floatval($stmt->fetchColumn());
        
        // الرصيد التراكمي للمورد = إجمالي المشتريات - سندات الصرف + سندات القبض
        $balance = $total_purchases - $total_payments + $total_receipts;
        
        $supplier_balances[$supplier_id] = [
            'total_purchases' => $total_purchases,
            'total_payments' => $total_payments,
            'total_receipts' => $total_receipts,
            'balance' => $balance,
            'is_settled' => ($balance <= 0.01)
        ];
        
        $total_overall_balance += $balance;
    }
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>فواتير المشتريات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .purchases-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        
        /* ===== تنسيق ملخص الرصيد الإجمالي ===== */
        .total-balance-box {
            background: var(--bg-secondary);
            border-radius: 8px;
            padding: 12px 20px;
            margin-bottom: 20px;
            border: 2px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .total-balance-box .label {
            font-size: 15px;
            font-weight: bold;
            color: var(--text-secondary);
        }
        .total-balance-box .amount {
            font-size: 22px;
            font-weight: bold;
        }
        .total-balance-box .amount.positive { color: #dc3545; }
        .total-balance-box .amount.negative { color: #28a745; }
        .total-balance-box .amount.zero { color: #6c757d; }
        .total-balance-box .status-text {
            font-size: 13px;
            font-weight: bold;
            padding: 4px 16px;
            border-radius: 20px;
        }
        .total-balance-box .status-text.debt { background: #f8d7da; color: #721c24; }
        .total-balance-box .status-text.credit { background: #d4edda; color: #155724; }
        .total-balance-box .status-text.settled { background: #d1ecf1; color: #0c5460; }
        
        @media (max-width: 768px) { 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; }
            .total-balance-box { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="purchases-container">
            <div class="header-actions">
                <h2><i class="fas fa-file-invoice"></i> فواتير المشتريات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchPurchase" placeholder="🔍 بحث عن فاتورة..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterPurchases(this.value)">
                    <a href="add_purchase.php" class="btn btn-primary"><i class="fas fa-plus"></i> إضافة فاتورة شراء</a>
                    <a href="supplier_statement.php" class="btn btn-info"><i class="fas fa-file-invoice"></i> كشف حساب الموردين</a>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;border-radius:5px;margin-bottom:20px;text-align:center;font-weight:bold;">
                    <?php 
                        if ($_GET['msg'] == 'added') {
                            echo '<div style="background:#d4edda;color:#155724;padding:15px;border-radius:5px;">✅ تم إضافة فاتورة الشراء بنجاح</div>';
                        } elseif ($_GET['msg'] == 'updated') {
                            echo '<div style="background:#d4edda;color:#155724;padding:15px;border-radius:5px;">✅ تم تحديث الفاتورة بنجاح</div>';
                        } elseif ($_GET['msg'] == 'deleted') {
                            echo '<div style="background:#d4edda;color:#155724;padding:15px;border-radius:5px;">✅ تم حذف الفاتورة بنجاح</div>';
                        } elseif ($_GET['msg'] == 'error') {
                            echo '<div style="background:#f8d7da;color:#721c24;padding:15px;border-radius:5px;">❌ حدث خطأ أثناء الحذف</div>';
                        }
                    ?>
                </div>
            <?php endif; ?>
            
            <!-- ============================================ -->
            <!-- ✅ ملخص الرصيد الإجمالي (مطابق لكشف الحساب) -->
            <!-- ============================================ -->
            <div class="total-balance-box">
                <span class="label">📊 المبلغ المتبقي الإجمالي:</span>
                <div>
                    <span class="amount <?php echo $total_overall_balance > 0 ? 'positive' : ($total_overall_balance < 0 ? 'negative' : 'zero'); ?>">
                        <?php echo number_format(abs($total_overall_balance), 2) . ' ' . $currency_name; ?>
                    </span>
                    <span class="status-text <?php echo $total_overall_balance > 0 ? 'debt' : ($total_overall_balance < 0 ? 'credit' : 'settled'); ?>">
                        <?php if ($total_overall_balance > 0): ?>
                            ⚠️ (مدين للمورد)
                        <?php elseif ($total_overall_balance < 0): ?>
                            ✅ (دائن للمورد - فائض مدفوع)
                        <?php else: ?>
                            ✅ (مستقر - جميع الفواتير مسددة)
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            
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
                    <tbody id="purchasesTable">
                        <?php if (count($purchases) > 0): ?>
                            <?php foreach ($purchases as $index => $p): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo $p['invoice_no']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($p['supplier_name'] ?? 'غير محدد'); ?></td>
                                    <td><?php echo number_format($p['grand_total'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo date('Y-m-d', strtotime($p['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <!-- ===== طباعة ===== -->
                                            <button class="btn btn-secondary btn-sm" onclick="printPurchase(<?php echo $p['id']; ?>)">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <!-- ===== تعديل كامل الفاتورة ===== -->
                                            <a href="edit_purchase.php?id=<?php echo $p['id']; ?>" class="btn btn-warning btn-sm">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <!-- ===== حذف ===== -->
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $p['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted);">
                                    <i class="fas fa-file-invoice" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                    لا توجد فواتير شراء
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // ===== حذف الفاتورة =====
        function confirmDelete(id) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذه الفاتورة؟\nهذا الإجراء لا يمكن التراجع عنه!')) {
                window.location.href = 'purchases.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        // ===== طباعة الفاتورة =====
        function printPurchase(id) {
            window.open('ajax/get_invoice_data.php?id=' + id + '&type=purchase', '_blank', 'width=800,height=600');
        }
        
        // ===== البحث عن الفواتير =====
        function filterPurchases(query) {
            const rows = document.querySelectorAll('#purchasesTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        
        // ===== Toast Notifications =====
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;';
            toast.innerHTML = '<span>' + (type === 'success' ? '✅' : '❌') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:15px;left:15px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
    </script>
</body>
</html>