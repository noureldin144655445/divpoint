<?php
/**
 * كشف حساب المصروفات
 * المسار: admin/expenses.php
 * ✅ تسجيل النشاطات (حذف مصروف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ج.م';

// ============================================
// ✅ جلب قائمة المصروفات
// ============================================
$expenses = $pdo->query("
    SELECT e.*, 
           pm.name as payment_method_name,
           u.full_name as created_by_name
    FROM expenses e
    LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id
    LEFT JOIN users u ON e.created_by = u.id
    ORDER BY e.id DESC
")->fetchAll();

// ============================================
// ✅ جلب إجماليات المصروفات
// ============================================
$total_expenses = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'completed'")->fetchColumn();
$total_pending = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'pending'")->fetchColumn();

// ============================================
// ✅ جلب المصروفات مجمعة حسب الفئة
// ============================================
$category_totals = $pdo->query("
    SELECT category, COUNT(*) as count, COALESCE(SUM(amount), 0) as total
    FROM expenses
    WHERE status = 'completed'
    GROUP BY category
    ORDER BY total DESC
")->fetchAll();

// ============================================
// ✅ حذف مصروف
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = ?");
            $stmt->execute([$id]);
            $expense = $stmt->fetch();
            
            if ($expense) {
                // ✅ تسجيل نشاط الحذف
                logActivity($pdo, 'delete', 'expense', $id, $expense['expense_no'], json_encode($expense), null, 'تم حذف مصروف');
                
                $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ?");
                $stmt->execute([$id]);
                
                $stmt = $pdo->prepare("UPDATE payment_balances SET balance = balance + ? WHERE payment_method_id = ?");
                $stmt->execute([$expense['amount'], $expense['payment_method_id']]);
            }
            
            $pdo->commit();
            header('Location: expenses.php?msg=deleted');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ تغيير حالة المصروف
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'status' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $status = isset($_GET['status']) ? $_GET['status'] : 'completed';
    
    try {
        $stmt = $pdo->prepare("UPDATE expenses SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);
        header('Location: expenses.php?msg=updated');
        exit;
    } catch (Exception $e) {
        $error = '❌ حدث خطأ: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب المصروفات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .expenses-container { padding: 20px; }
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
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: var(--bg-card); border-radius: 10px; padding: 18px; box-shadow: var(--shadow); text-align: center; border: 1px solid var(--border-color); }
        .stat-card .number { font-size: 24px; font-weight: bold; color: #dc3545; }
        .stat-card .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 400px; border: 1px solid var(--border-color); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-header h3 { margin: 0; color: var(--text-primary); }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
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
        <div class="expenses-container">
            <div class="header-actions">
                <h2><i class="fas fa-money-bill-wave"></i> كشف حساب المصروفات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchExpense" placeholder="🔍 بحث عن مصروف..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterExpenses(this.value)">
                    <a href="add_payment.php" class="btn btn-primary"><i class="fas fa-plus"></i> إضافة مصروف</a>
                </div>
            </div>
            
            <!-- ===== الإحصائيات ===== -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="number"><?php echo $currency_symbol . ' ' . number_format($total_expenses, 2); ?></div>
                    <div class="label">💰 إجمالي المصروفات</div>
                </div>
                <div class="stat-card">
                    <div class="number"><?php echo $currency_symbol . ' ' . number_format($total_pending, 2); ?></div>
                    <div class="label">⏳ مصروفات معلقة</div>
                </div>
                <div class="stat-card">
                    <div class="number"><?php echo count($category_totals); ?></div>
                    <div class="label">📂 عدد الفئات</div>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success">
                    <?php 
                        if ($_GET['msg'] == 'added') echo '✅ تم إضافة المصروف بنجاح';
                        elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث المصروف بنجاح';
                        elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف المصروف بنجاح'; 
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم المصروف</th>
                            <th>الفئة</th>
                            <th>المبلغ</th>
                            <th>طريقة الدفع</th>
                            <th>التاريخ</th>
                            <th>الحالة</th>
                            <th>بواسطة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="expensesTable">
                        <?php if (count($expenses) > 0): ?>
                            <?php foreach ($expenses as $index => $e): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo $e['expense_no']; ?></strong></td>
                                    <td><span class="badge badge-info"><?php echo htmlspecialchars($e['category']); ?></span></td>
                                    <td><strong><?php echo $currency_symbol . ' ' . number_format($e['amount'], 2); ?></strong></td>
                                    <td><?php echo htmlspecialchars($e['payment_method_name'] ?? '-'); ?></td>
                                    <td><?php echo date('Y-m-d', strtotime($e['date'])); ?></td>
                                    <td>
                                        <?php if ($e['status'] == 'completed'): ?>
                                            <span class="badge badge-success">✅ منتهي</span>
                                        <?php elseif ($e['status'] == 'pending'): ?>
                                            <span class="badge badge-warning">⏳ معلق</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ ملغي</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($e['created_by_name'] ?? '-'); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-secondary btn-sm" onclick="printExpense('<?php echo $e['expense_no']; ?>')" title="طباعة">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <button class="btn btn-info btn-sm" onclick="changeStatus(<?php echo $e['id']; ?>)" title="تغيير الحالة">
                                                <i class="fas fa-exchange-alt"></i>
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $e['id']; ?>)" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" style="text-align:center;padding:40px;color:var(--text-muted);">
                                    <i class="fas fa-money-bill-wave" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                    لا توجد مصروفات مسجلة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ===== مودال تغيير الحالة ===== -->
    <div class="modal" id="statusModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exchange-alt"></i> تغيير حالة المصروف</h3>
                <button class="modal-close" onclick="closeStatusModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="statusForm">
                    <input type="hidden" id="statusExpenseId">
                    <div class="form-group">
                        <label>الحالة الجديدة</label>
                        <select id="newStatus">
                            <option value="completed">✅ منتهي</option>
                            <option value="pending">⏳ معلق</option>
                            <option value="cancelled">❌ ملغي</option>
                        </select>
                    </div>
                    <div style="display:flex;gap:10px;margin-top:15px;">
                        <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                        <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeStatusModal()"><i class="fas fa-times"></i> إلغاء</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function filterExpenses(query) {
            const rows = document.querySelectorAll('#expensesTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        
        function printExpense(no) {
            window.open('ajax/get_expense_data.php?no=' + no, '_blank', 'width=800,height=600');
        }
        
        function confirmDelete(id) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذا المصروف؟\nسيتم تحديث الرصيد تلقائياً.\nهذا الإجراء لا يمكن التراجع عنه!')) {
                window.location.href = 'expenses.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        function changeStatus(id) {
            document.getElementById('statusExpenseId').value = id;
            document.getElementById('statusModal').classList.add('active');
            document.getElementById('statusModal').style.display = 'flex';
        }
        
        function closeStatusModal() {
            document.getElementById('statusModal').classList.remove('active');
            document.getElementById('statusModal').style.display = 'none';
        }
        
        document.getElementById('statusForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const id = document.getElementById('statusExpenseId').value;
            const status = document.getElementById('newStatus').value;
            window.location.href = 'expenses.php?action=status&id=' + id + '&status=' + status;
        });
        
        window.onclick = function(event) {
            const modal = document.getElementById('statusModal');
            if (event.target === modal) { closeStatusModal(); }
        }
    </script>
</body>
</html>