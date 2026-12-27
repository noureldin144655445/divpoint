<?php
/**
 * سندات الصرف
 * المسار: admin/payment_vouchers.php
 * ✅ معدل: دعم الأطراف العامة + إضافة نوع الطرف + زر الحذف
 * ✅ تم إخفاء زر تغيير الحالة
 * ✅ تسجيل النشاطات (حذف سند صرف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();

// ============================================
// ✅ حذف سند صرف
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            $pdo->beginTransaction();
            
            // جلب بيانات السند قبل الحذف
            $stmt = $pdo->prepare("SELECT * FROM payment_vouchers WHERE id = ?");
            $stmt->execute([$id]);
            $voucher = $stmt->fetch();
            
            if ($voucher) {
                // ✅ تسجيل نشاط الحذف
                logActivity($pdo, 'delete', 'payment_voucher', $id, $voucher['voucher_no'], json_encode($voucher), null, 'تم حذف سند صرف');
                
                // ✅ إعادة الرصيد إلى طريقة الدفع (عكس عملية الصرف)
                if ($voucher['amount'] > 0 && $voucher['payment_method_id']) {
                    $stmt = $pdo->prepare("
                        UPDATE payment_balances 
                        SET balance = balance + ? 
                        WHERE payment_method_id = ?
                    ");
                    $stmt->execute([$voucher['amount'], $voucher['payment_method_id']]);
                    
                    // تسجيل حركة استرداد
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'deposit', 'payment_voucher_delete', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $voucher['payment_method_id'],
                        $voucher['amount'],
                        $id,
                        'استرداد بعد حذف سند صرف ' . $voucher['voucher_no'],
                        $_SESSION['user_id']
                    ]);
                }
                
                // حذف السند
                $stmt = $pdo->prepare("DELETE FROM payment_vouchers WHERE id = ?");
                $stmt->execute([$id]);
            }
            
            $pdo->commit();
            header('Location: payment_vouchers.php?msg=deleted');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ جلب قائمة سندات الصرف - مع دعم الأطراف العامة
// ============================================
$vouchers = $pdo->query("
    SELECT p.*, 
           COALESCE(
               c.name, 
               s.name, 
               pt.name,
               'غير محدد'
           ) as party_display,
           pm.name as payment_method_name,
           u.full_name as created_by_name,
           -- ✅ تحديد نوع الطرف
           CASE 
               WHEN p.customer_id IS NOT NULL THEN 'customer'
               WHEN p.supplier_id IS NOT NULL THEN 'supplier'
               WHEN p.party_id IS NOT NULL THEN 'party'
               ELSE 'unknown'
           END as party_type
    FROM payment_vouchers p
    LEFT JOIN customers c ON p.customer_id = c.id
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    LEFT JOIN parties pt ON p.party_id = pt.id
    LEFT JOIN payment_methods pm ON p.payment_method_id = pm.id
    LEFT JOIN users u ON p.created_by = u.id
    ORDER BY p.id DESC
")->fetchAll();

$total_payments = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment_vouchers WHERE status = 'completed'")->fetchColumn();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سندات الصرف - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .vouchers-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        .party-tag { 
            display: inline-block;
            padding: 2px 12px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .party-tag.customer { background: #d4edda; color: #155724; }
        .party-tag.supplier { background: #fff3cd; color: #856404; }
        .party-tag.party { background: #e8d5b7; color: #5d4037; }
        .party-tag.unknown { background: #f8f9fa; color: #6c757d; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: var(--bg-card); border-radius: 10px; padding: 18px; box-shadow: var(--shadow); text-align: center; border: 1px solid var(--border-color); }
        .stat-card .number { font-size: 24px; font-weight: bold; color: #dc3545; }
        .stat-card .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        @media (max-width: 768px) { 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="vouchers-container">
            <div class="header-actions">
                <h2><i class="fas fa-money-bill-wave"></i> سندات الصرف</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchVoucher" placeholder="🔍 بحث عن سند..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterVouchers(this.value)">
                    <a href="add_payment.php" class="btn btn-warning"><i class="fas fa-plus"></i> إضافة سند صرف</a>
                </div>
            </div>
            
            <!-- الإحصائيات -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="number"><?php echo number_format($total_payments, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">💰 إجمالي المصروفات</div>
                </div>
                <div class="stat-card">
                    <div class="number"><?php echo count($vouchers); ?></div>
                    <div class="label">📋 عدد السندات</div>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success">
                    <?php 
                        if ($_GET['msg'] == 'added') echo '✅ تم إضافة سند الصرف بنجاح';
                        elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث السند بنجاح';
                        elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف السند بنجاح'; 
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم السند</th>
                            <th>الطرف</th>
                            <th>نوع الطرف</th>
                            <th>المبلغ</th>
                            <th>طريقة الدفع</th>
                            <th>التاريخ</th>
                            <th>الحالة</th>
                            <th>بواسطة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="vouchersTable">
                        <?php if (count($vouchers) > 0): ?>
                            <?php foreach ($vouchers as $index => $v): 
                                $party_type_label = 'غير محدد';
                                $party_type_class = 'unknown';
                                
                                if ($v['party_type'] == 'customer') {
                                    $party_type_label = 'عميل';
                                    $party_type_class = 'customer';
                                } elseif ($v['party_type'] == 'supplier') {
                                    $party_type_label = 'مورد';
                                    $party_type_class = 'supplier';
                                } elseif ($v['party_type'] == 'party') {
                                    $party_type_label = 'طرف عام';
                                    $party_type_class = 'party';
                                }
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo $v['voucher_no']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($v['party_display']); ?></td>
                                    <td>
                                        <span class="party-tag <?php echo $party_type_class; ?>">
                                            <?php echo $party_type_label; ?>
                                        </span>
                                    </td>
                                    <td><strong><?php echo number_format($v['amount'], 2) . ' ' . $currency_name; ?></strong></td>
                                    <td><?php echo htmlspecialchars($v['payment_method_name'] ?? '-'); ?></td>
                                    <td><?php echo date('Y-m-d', strtotime($v['date'])); ?></td>
                                    <td>
                                        <?php if ($v['status'] == 'completed'): ?>
                                            <span class="badge badge-success">✅ منتهي</span>
                                        <?php elseif ($v['status'] == 'pending'): ?>
                                            <span class="badge badge-warning">⏳ معلق</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ ملغي</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($v['created_by_name'] ?? '-'); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <!-- ✅ زر التعديل -->
                                            <a href="edit_voucher.php?id=<?php echo $v['id']; ?>&type=payment" class="btn btn-warning btn-sm" title="تعديل">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <!-- ✅ زر الطباعة -->
                                            <button class="btn btn-secondary btn-sm" onclick="printVoucher('<?php echo $v['voucher_no']; ?>', 'payment')" title="طباعة">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <!-- ✅ زر الحذف -->
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $v['id']; ?>, 'payment')" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align:center;padding:40px;color:var(--text-muted);">
                                    <i class="fas fa-money-bill-wave" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                    لا توجد سندات صرف
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function filterVouchers(query) {
            const rows = document.querySelectorAll('#vouchersTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        
        function printVoucher(no, type) {
            window.open('ajax/get_voucher_data.php?no=' + no + '&type=' + type, '_blank', 'width=800,height=600');
        }
        
        // ✅ دالة تأكيد الحذف
        function confirmDelete(id, type) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذا السند؟\nسيتم استعادة الرصيد تلقائياً.\nهذا الإجراء لا يمكن التراجع عنه!')) {
                window.location.href = 'payment_vouchers.php?action=delete&id=' + id + '&confirm=1';
            }
        }
    </script>
</body>
</html>