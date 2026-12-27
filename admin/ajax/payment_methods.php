<?php
/**
 * إدارة طرق الدفع مع الأرصدة
 * المسار: admin/payment_methods.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';

// جلب قائمة طرق الدفع مع أرصدتها
$methods = $pdo->query("
    SELECT pm.*, COALESCE(pb.balance, 0) as balance
    FROM payment_methods pm
    LEFT JOIN payment_balances pb ON pm.id = pb.payment_method_id
    ORDER BY pm.sort_order ASC
")->fetchAll();

// جلب سجل الحركات
$transactions = [];
if (isset($_GET['show_transactions']) && $_GET['show_transactions'] > 0) {
    $method_id = intval($_GET['show_transactions']);
    $stmt = $pdo->prepare("
        SELECT pt.*, u.full_name as user_name, pm.name as method_name
        FROM payment_transactions pt
        LEFT JOIN users u ON pt.created_by = u.id
        LEFT JOIN payment_methods pm ON pt.payment_method_id = pm.id
        WHERE pt.payment_method_id = ?
        ORDER BY pt.id DESC LIMIT 50
    ");
    $stmt->execute([$method_id]);
    $transactions = $stmt->fetchAll();
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ر.س';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طرق الدفع - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .payment-container { padding: 20px; }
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
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .balance-positive { color: #28a745; font-weight: bold; }
        .balance-negative { color: #dc3545; font-weight: bold; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="payment-container">
            <div class="header-actions">
                <h2><i class="fas fa-credit-card"></i> طرق الدفع والأرصدة</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button class="btn btn-primary" onclick="openAddModal()"><i class="fas fa-plus"></i> إضافة طريقة دفع</button>
                    <button class="btn btn-success" onclick="openDepositModal()"><i class="fas fa-money-bill-wave"></i> إيداع</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'added') echo '✅ تم إضافة طريقة الدفع بنجاح';
                    elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث طريقة الدفع بنجاح';
                    elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف طريقة الدفع بنجاح';
                    elseif ($_GET['msg'] == 'deposit') echo '✅ تم إيداع المبلغ بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <!-- ===== جدول طرق الدفع ===== -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم</th>
                            <th>النوع</th>
                            <th>رقم الحساب</th>
                            <th>اسم الحساب</th>
                            <th>الرصيد</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($methods) > 0): ?>
                            <?php foreach ($methods as $index => $m): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($m['name']); ?></strong></td>
                                    <td>
                                        <?php if ($m['type'] == 'cash'): ?>💰 نقدي
                                        <?php elseif ($m['type'] == 'instapay'): ?>📱 انستا باي
                                        <?php elseif ($m['type'] == 'vodafone'): ?>📱 فودافون كاش
                                        <?php elseif ($m['type'] == 'bank'): ?>🏦 تحويل بنكي
                                        <?php else: ?>🔹 أخرى<?php endif; ?>
                                    </td>
                                    <td><?php echo $m['account_number'] ?? '-'; ?></td>
                                    <td><?php echo $m['account_name'] ?? '-'; ?></td>
                                    <td>
                                        <span class="<?php echo $m['balance'] >= 0 ? 'balance-positive' : 'balance-negative'; ?>">
                                            <?php echo $currency_symbol . ' ' . number_format($m['balance'], 2); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($m['is_active']): ?>
                                            <span class="badge badge-success">✅ نشط</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ غير نشط</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-info btn-sm" onclick="showTransactions(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-history"></i>
                                            </button>
                                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-success btn-sm" onclick="openDepositModal(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-credit-card" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد طرق دفع</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- ===== سجل الحركات ===== -->
            <?php if (count($transactions) > 0): ?>
                <div class="card">
                    <div class="card-title">
                        📋 سجل حركات طريقة الدفع
                        <a href="payment_methods.php" class="btn btn-secondary btn-sm">إخفاء</a>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المبلغ</th>
                                    <th>النوع</th>
                                    <th>البيان</th>
                                    <th>بواسطة</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $index => $t): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <span class="<?php echo $t['type'] == 'deposit' ? 'balance-positive' : 'balance-negative'; ?>">
                                                <?php echo ($t['type'] == 'deposit' ? '+' : '-') . $currency_symbol . ' ' . number_format($t['amount'], 2); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($t['type'] == 'deposit'): ?>
                                                <span class="badge badge-success">✅ إيداع</span>
                                            <?php elseif ($t['type'] == 'withdraw'): ?>
                                                <span class="badge badge-danger">❌ صرف</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">🔄 تعديل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($t['notes'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($t['user_name'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($t['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== مودال إضافة/تعديل ===== -->
    <div class="modal" id="paymentModal">
        <div class="modal-content">
            <h3 id="modalTitle"><i class="fas fa-plus"></i> إضافة طريقة دفع</h3>
            <form id="paymentForm">
                <input type="hidden" id="paymentId">
                <div class="form-group">
                    <label>الاسم *</label>
                    <input type="text" id="paymentName" placeholder="مثال: انستا باي" required>
                </div>
                <div class="form-group">
                    <label>النوع *</label>
                    <select id="paymentType" required>
                        <option value="cash">💰 نقدي</option>
                        <option value="instapay">📱 انستا باي</option>
                        <option value="vodafone">📱 فودافون كاش</option>
                        <option value="bank">🏦 تحويل بنكي</option>
                        <option value="other">🔹 أخرى</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>رقم الحساب</label>
                    <input type="text" id="paymentAccount" placeholder="رقم الحساب أو المحفظة">
                </div>
                <div class="form-group">
                    <label>اسم الحساب</label>
                    <input type="text" id="paymentAccountName" placeholder="اسم صاحب الحساب">
                </div>
                <div class="form-group">
                    <label>حالة التفعيل</label>
                    <select id="paymentStatus">
                        <option value="1">✅ نشط</option>
                        <option value="0">❌ غير نشط</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال الإيداع ===== -->
    <div class="modal" id="depositModal">
        <div class="modal-content">
            <h3><i class="fas fa-money-bill-wave"></i> إيداع مبلغ</h3>
            <form id="depositForm">
                <div class="form-group">
                    <label>طريقة الدفع *</label>
                    <select id="depositMethodId" required>
                        <option value="">-- اختر طريقة الدفع --</option>
                        <?php foreach ($methods as $m): ?>
                            <option value="<?php echo $m['id']; ?>"><?php echo htmlspecialchars($m['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>المبلغ *</label>
                    <input type="number" id="depositAmount" step="0.01" placeholder="0.00" required>
                </div>
                <div class="form-group">
                    <label>البيان</label>
                    <input type="text" id="depositNotes" placeholder="سبب الإيداع...">
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> إيداع</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeDepositModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() {
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-plus"></i> إضافة طريقة دفع';
            document.getElementById('paymentId').value = '';
            document.getElementById('paymentName').value = '';
            document.getElementById('paymentType').value = 'cash';
            document.getElementById('paymentAccount').value = '';
            document.getElementById('paymentAccountName').value = '';
            document.getElementById('paymentStatus').value = '1';
            document.getElementById('paymentModal').classList.add('active');
            document.getElementById('paymentModal').style.display = 'flex';
        }
        
        function openEditModal(id) {
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> تعديل طريقة الدفع';
            document.getElementById('paymentId').value = id;
            
            fetch('ajax/get_payment_method.php?id=' + id)
                .then(r => r.json())
                .then(data => {
                    document.getElementById('paymentName').value = data.name;
                    document.getElementById('paymentType').value = data.type;
                    document.getElementById('paymentAccount').value = data.account_number || '';
                    document.getElementById('paymentAccountName').value = data.account_name || '';
                    document.getElementById('paymentStatus').value = data.is_active ? '1' : '0';
                    document.getElementById('paymentModal').classList.add('active');
                    document.getElementById('paymentModal').style.display = 'flex';
                });
        }
        
        function closeModal() {
            document.getElementById('paymentModal').classList.remove('active');
            document.getElementById('paymentModal').style.display = 'none';
        }
        
        function openDepositModal(methodId = null) {
            document.getElementById('depositMethodId').value = methodId || '';
            document.getElementById('depositAmount').value = '';
            document.getElementById('depositNotes').value = '';
            document.getElementById('depositModal').classList.add('active');
            document.getElementById('depositModal').style.display = 'flex';
        }
        
        function closeDepositModal() {
            document.getElementById('depositModal').classList.remove('active');
            document.getElementById('depositModal').style.display = 'none';
        }
        
        function confirmDelete(id) {
            if (confirm('هل أنت متأكد من حذف طريقة الدفع هذه؟')) {
                window.location.href = 'payment_methods.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        function showTransactions(id) {
            window.location.href = 'payment_methods.php?show_transactions=' + id;
        }
        
        document.getElementById('paymentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const id = document.getElementById('paymentId').value;
            const data = {
                name: document.getElementById('paymentName').value.trim(),
                type: document.getElementById('paymentType').value,
                account: document.getElementById('paymentAccount').value.trim(),
                accountName: document.getElementById('paymentAccountName').value.trim(),
                isActive: document.getElementById('paymentStatus').value === '1' ? 1 : 0
            };
            
            if (!data.name) { showToast('❌ الرجاء إدخال اسم طريقة الدفع', 'error'); return; }
            
            const url = id ? 'ajax/update_payment_method.php?id=' + id : 'ajax/add_payment_method.php';
            
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ ' + result.message, 'success');
                    setTimeout(() => window.location.href = 'payment_methods.php?msg=' + (id ? 'updated' : 'added'), 1000);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        });
        
        document.getElementById('depositForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const methodId = document.getElementById('depositMethodId').value;
            const amount = parseFloat(document.getElementById('depositAmount').value);
            const notes = document.getElementById('depositNotes').value.trim();
            
            if (!methodId) { showToast('❌ الرجاء اختيار طريقة الدفع', 'error'); return; }
            if (!amount || amount <= 0) { showToast('❌ الرجاء إدخال مبلغ صحيح', 'error'); return; }
            
            fetch('ajax/add_payment_balance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'method_id=' + methodId + '&amount=' + amount + '&notes=' + encodeURIComponent(notes)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم إيداع المبلغ بنجاح', 'success');
                    setTimeout(() => window.location.href = 'payment_methods.php?msg=deposit', 1000);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        });
        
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
        
        window.onclick = function(event) {
            const modal1 = document.getElementById('paymentModal');
            const modal2 = document.getElementById('depositModal');
            if (event.target === modal1) { closeModal(); }
            if (event.target === modal2) { closeDepositModal(); }
        }
    </script>
</body>
</html>