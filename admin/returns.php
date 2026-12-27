<?php
/**
 * نظام المرتجعات مع إمكانية التعديل وتحديث طرق الدفع
 * المسار: admin/returns.php
 * ✅ تسجيل النشاطات (حذف مرتجع)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();

// ============================================
// ✅ حذف مرتجع مع تحديث الأرصدة وطرق الدفع
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id']) && isset($_GET['type'])) {
    $id = intval($_GET['id']);
    $type = $_GET['type'];
    
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            $pdo->beginTransaction();
            
            if ($type == 'sales') {
                // جلب بيانات المرتجع
                $stmt = $pdo->prepare("SELECT * FROM sales_returns WHERE id = ?");
                $stmt->execute([$id]);
                $return = $stmt->fetch();
                
                if ($return) {
                    // ✅ تسجيل نشاط الحذف
                    logActivity($pdo, 'delete', 'return', $id, $return['return_no'], json_encode($return), null, 'تم حذف مرتجع مبيعات');
                    
                    // جلب تفاصيل المرتجع
                    $stmt = $pdo->prepare("SELECT * FROM sales_return_items WHERE return_id = ?");
                    $stmt->execute([$id]);
                    $items = $stmt->fetchAll();
                    
                    // خصم المنتجات من المخزون (عكس المرتجع)
                    foreach ($items as $item) {
                        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                        $stmt->execute([$item['quantity'], $item['product_id']]);
                    }
                    
                    // ✅ تحديث رصيد طريقة الدفع (حذف مرتجع مبيعات = إضافة للرصيد - عكس العملية)
                    if ($return['total'] > 0) {
                        updateBalanceAfterDelete(
                            $pdo, 
                            1, // كاش افتراضي
                            $return['total'], 
                            'add',        // حذف مرتجع مبيعات = إضافة للرصيد
                            'sales_return_delete', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    }
                    
                    // حذف التفاصيل والمرتجع
                    $pdo->prepare("DELETE FROM sales_return_items WHERE return_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM sales_returns WHERE id = ?")->execute([$id]);
                }
                
            } else {
                // مرتجع مشتريات
                $stmt = $pdo->prepare("SELECT * FROM purchase_returns WHERE id = ?");
                $stmt->execute([$id]);
                $return = $stmt->fetch();
                
                if ($return) {
                    // ✅ تسجيل نشاط الحذف
                    logActivity($pdo, 'delete', 'return', $id, $return['return_no'], json_encode($return), null, 'تم حذف مرتجع مشتريات');
                    
                    // جلب تفاصيل المرتجع
                    $stmt = $pdo->prepare("SELECT * FROM purchase_return_items WHERE return_id = ?");
                    $stmt->execute([$id]);
                    $items = $stmt->fetchAll();
                    
                    // إعادة المنتجات للمخزون (عكس المرتجع)
                    foreach ($items as $item) {
                        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                        $stmt->execute([$item['quantity'], $item['product_id']]);
                    }
                    
                    // ✅ تحديث رصيد طريقة الدفع (حذف مرتجع مشتريات = خصم من الرصيد - عكس العملية)
                    if ($return['total'] > 0) {
                        updateBalanceAfterDelete(
                            $pdo, 
                            1, // كاش افتراضي
                            $return['total'], 
                            'subtract',   // حذف مرتجع مشتريات = خصم من الرصيد
                            'purchase_return_delete', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    }
                    
                    // حذف التفاصيل والمرتجع
                    $pdo->prepare("DELETE FROM purchase_return_items WHERE return_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM purchase_returns WHERE id = ?")->execute([$id]);
                }
            }
            
            $pdo->commit();
            header('Location: returns.php?msg=deleted');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ جلب قائمة المرتجعات (مبيعات)
// ============================================
$salesReturns = $pdo->query("
    SELECT sr.*, c.name as customer_name, u.full_name as user_name, i.invoice_no 
    FROM sales_returns sr
    LEFT JOIN customers c ON sr.customer_id = c.id
    LEFT JOIN users u ON sr.user_id = u.id
    LEFT JOIN invoices i ON sr.invoice_id = i.id
    ORDER BY sr.id DESC
")->fetchAll();

// ============================================
// ✅ جلب قائمة مرتجعات المشتريات
// ============================================
$purchaseReturns = $pdo->query("
    SELECT pr.*, s.name as supplier_name, u.full_name as user_name, pi.invoice_no 
    FROM purchase_returns pr
    LEFT JOIN suppliers s ON pr.supplier_id = s.id
    LEFT JOIN users u ON pr.user_id = u.id
    LEFT JOIN purchase_invoices pi ON pr.purchase_invoice_id = pi.id
    ORDER BY pr.id DESC
")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المرتجعات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .returns-container { padding: 20px; }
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
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .section-title { font-size: 16px; font-weight: bold; color: var(--text-primary); margin: 15px 0 10px; display: flex; align-items: center; gap: 10px; }
        .section-title .line { flex: 1; height: 1px; background: var(--border-color); }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .btn-edit-return { background: #17a2b8; color: #fff; }
        .btn-edit-return:hover { background: #138496; }
        @media (max-width: 768px) { .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } .btn-group { flex-direction: column; } .btn-group .btn { width: 100%; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="returns-container">
            <div class="header-actions">
                <h2><i class="fas fa-undo"></i> نظام المرتجعات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="add_return.php?type=sales" class="btn btn-primary"><i class="fas fa-undo"></i> مرتجع مبيعات</a>
                    <a href="add_return.php?type=purchase" class="btn btn-warning"><i class="fas fa-undo"></i> مرتجع مشتريات</a>
                </div>
            </div>
            
            <!-- ===== رسائل النجاح ===== -->
            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success" style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;border:1px solid #c3e6cb;">
                    <?php 
                        if ($_GET['msg'] == 'added') echo '✅ تم إضافة المرتجع بنجاح';
                        elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث المرتجع بنجاح';
                        elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف المرتجع بنجاح';
                    ?>
                </div>
            <?php endif; ?>
            
            <!-- ===== مرتجعات المبيعات ===== -->
            <div class="section-title"><span>🔄 مرتجعات المبيعات</span><span class="line"></span></div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم المرتجع</th>
                            <th>الفاتورة الأصلية</th>
                            <th>العميل</th>
                            <th>الإجمالي</th>
                            <th>الحالة</th>
                            <th>التاريخ</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($salesReturns) > 0): ?>
                            <?php foreach ($salesReturns as $index => $r): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo $r['return_no']; ?></strong></td>
                                    <td><?php echo $r['invoice_no'] ?? '-'; ?></td>
                                    <td><?php echo htmlspecialchars($r['customer_name'] ?? 'غير محدد'); ?></td>
                                    <td><?php echo number_format($r['total'], 2) . ' ' . $currency_name; ?></td>
                                    <td>
                                        <?php if ($r['status'] == 'approved'): ?>
                                            <span class="badge badge-success">✅ معتمد</span>
                                        <?php elseif ($r['status'] == 'pending'): ?>
                                            <span class="badge badge-warning">⏳ معلق</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ ملغي</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($r['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <!-- ===== زر تعديل المرتجع ===== -->
                                            <a href="edit_return.php?id=<?php echo $r['id']; ?>&type=sales" 
                                               class="btn btn-info btn-sm btn-edit-return" 
                                               title="تعديل المرتجع">
                                                <i class="fas fa-edit"></i> تعديل
                                            </a>
                                            <!-- ===== طباعة ===== -->
                                            <button class="btn btn-secondary btn-sm" onclick="printReturn('<?php echo $r['return_no']; ?>', 'sales')">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <!-- ===== حذف ===== -->
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $r['id']; ?>, 'sales')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--text-muted);">لا توجد مرتجعات مبيعات</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- ===== مرتجعات المشتريات ===== -->
            <div class="section-title"><span>🔄 مرتجعات المشتريات</span><span class="line"></span></div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم المرتجع</th>
                            <th>الفاتورة الأصلية</th>
                            <th>المورد</th>
                            <th>الإجمالي</th>
                            <th>الحالة</th>
                            <th>التاريخ</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($purchaseReturns) > 0): ?>
                            <?php foreach ($purchaseReturns as $index => $r): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo $r['return_no']; ?></strong></td>
                                    <td><?php echo $r['invoice_no'] ?? '-'; ?></td>
                                    <td><?php echo htmlspecialchars($r['supplier_name'] ?? 'غير محدد'); ?></td>
                                    <td><?php echo number_format($r['total'], 2) . ' ' . $currency_name; ?></td>
                                    <td>
                                        <?php if ($r['status'] == 'approved'): ?>
                                            <span class="badge badge-success">✅ معتمد</span>
                                        <?php elseif ($r['status'] == 'pending'): ?>
                                            <span class="badge badge-warning">⏳ معلق</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ ملغي</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($r['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <!-- ===== زر تعديل المرتجع ===== -->
                                            <a href="edit_return.php?id=<?php echo $r['id']; ?>&type=purchase" 
                                               class="btn btn-info btn-sm btn-edit-return" 
                                               title="تعديل المرتجع">
                                                <i class="fas fa-edit"></i> تعديل
                                            </a>
                                            <!-- ===== طباعة ===== -->
                                            <button class="btn btn-secondary btn-sm" onclick="printReturn('<?php echo $r['return_no']; ?>', 'purchase')">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <!-- ===== حذف ===== -->
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $r['id']; ?>, 'purchase')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--text-muted);">لا توجد مرتجعات مشتريات</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function confirmDelete(id, type) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذا المرتجع؟\nسيتم تحديث المخزون والأرصدة المالية تلقائياً.')) {
                window.location.href = 'returns.php?action=delete&id=' + id + '&type=' + type + '&confirm=1';
            }
        }
        
        function printReturn(returnNo, type) {
            window.open('ajax/get_return_data.php?no=' + returnNo + '&type=' + type, '_blank', 'width=800,height=600');
        }
    </script>
</body>
</html>