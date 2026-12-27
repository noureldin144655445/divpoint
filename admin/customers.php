<?php
/**
 * إدارة العملاء مع كشف حساب
 * المسار: admin/customers.php
 * ✅ تم حذف حقل النقاط من نموذج الإضافة والتعديل
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// حذف عميل
if ($action == 'delete' && $id > 0) {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        // ✅ جلب بيانات العميل قبل الحذف لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $customer = $stmt->fetch();
        
        // ✅ تسجيل نشاط الحذف
        logActivity($pdo, 'delete', 'customer', $id, $customer['name'], json_encode($customer), null, 'تم حذف العميل');
        
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: customers.php?msg=deleted');
        exit;
    }
}

// إضافة/تعديل عميل
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $address = trim($_POST['address']);
    
    if ($action == 'edit' && $id > 0) {
        // ✅ جلب البيانات القديمة لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $old_data = $stmt->fetch();
        
        $stmt = $pdo->prepare("UPDATE customers SET name=?, phone=?, email=?, address=? WHERE id=?");
        $stmt->execute([$name, $phone, $email, $address, $id]);
        
        // ✅ تسجيل نشاط التعديل
        logActivity($pdo, 'edit', 'customer', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات العميل');
        
        header('Location: customers.php?msg=updated');
    } else {
        $stmt = $pdo->prepare("INSERT INTO customers (name, phone, email, address) VALUES (?,?,?,?)");
        $stmt->execute([$name, $phone, $email, $address]);
        $customer_id = $pdo->lastInsertId();
        
        // ✅ تسجيل نشاط الإضافة
        logActivity($pdo, 'add', 'customer', $customer_id, $name, null, json_encode($_POST), 'تم إضافة عميل جديد');
        
        header('Location: customers.php?msg=added');
    }
    exit;
}

// جلب العميل للتعديل
$customer = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$id]);
    $customer = $stmt->fetch();
}

// جلب قائمة العملاء مع إجمالي المتبقي لكل عميل
try {
    $customers = $pdo->query("
        SELECT c.*,
               COALESCE((SELECT SUM(remaining_amount) FROM invoices WHERE customer_id = c.id AND status IN ('partial', 'credit')), 0) as total_remaining
        FROM customers c
        ORDER BY c.id DESC
    ")->fetchAll();
} catch (PDOException $e) {
    // لو العمود مش موجود، استخدم طريقة بديلة
    $customers = $pdo->query("
        SELECT c.*,
               COALESCE((SELECT SUM(grand_total - paid_amount) FROM invoices WHERE customer_id = c.id AND status IN ('partial', 'credit')), 0) as total_remaining
        FROM customers c
        ORDER BY c.id DESC
    ")->fetchAll();
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ر.س';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>العملاء - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .customers-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="customers-container">
            <div class="header-actions">
                <h2><i class="fas fa-users"></i> إدارة العملاء</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchCustomer" placeholder="🔍 بحث عن عميل..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterCustomers(this.value)">
                    <button class="btn btn-primary" onclick="openModal('add')"><i class="fas fa-plus"></i> إضافة عميل</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'added') echo '✅ تم إضافة العميل بنجاح';
                    elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث العميل بنجاح';
                    elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف العميل بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم</th>
                            <th>الهاتف</th>
                            <th>البريد الإلكتروني</th>
                            <th>العنوان</th>
                            <th>النقاط</th>
                            <th>المتبقي</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="customersTable">
                        <?php if (count($customers) > 0): ?>
                            <?php foreach ($customers as $index => $c): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($c['name']); ?></strong></td>
                                    <td><?php echo $c['phone']; ?></td>
                                    <td><?php echo $c['email']; ?></td>
                                    <td><?php echo mb_strlen($c['address']) > 30 ? mb_substr($c['address'], 0, 30) . '...' : $c['address']; ?></td>
                                    <td><span class="badge badge-success"><?php echo $c['points']; ?></span></td>
                                    <td>
                                        <?php if ($c['total_remaining'] > 0): ?>
                                            <span class="badge badge-danger"><?php echo $currency_symbol . ' ' . number_format($c['total_remaining'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-success">0.00</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="customer_statement.php?id=<?php echo $c['id']; ?>" class="btn btn-info btn-sm" title="كشف حساب">
                                                <i class="fas fa-file-invoice"></i>
                                            </a>
                                            <button class="btn btn-warning btn-sm" onclick="openModal('edit', <?php echo $c['id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $c['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);;"><i class="fas fa-user-plus" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد عملاء مسجلين</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal" id="customerModal">
        <div class="modal-content">
            <h3 id="modalTitle"><i class="fas fa-plus"></i> إضافة عميل جديد</h3>
            <form method="POST" id="customerForm">
                <input type="hidden" name="id" id="customerId">
                <div class="form-group"><label>اسم العميل *</label><input type="text" name="name" id="customerName" required></div>
                <div class="form-group"><label>رقم الهاتف *</label><input type="tel" name="phone" id="customerPhone" required></div>
                <div class="form-group"><label>البريد الإلكتروني</label><input type="email" name="email" id="customerEmail"></div>
                <div class="form-group"><label>العنوان</label><textarea name="address" id="customerAddress" rows="3"></textarea></div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;">💾 حفظ</button>
                    <button type="button" class="btn btn-danger" onclick="closeModal()" style="flex:1;">إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(action, id = null) {
            const modal = document.getElementById('customerModal');
            const form = document.getElementById('customerForm');
            const title = document.getElementById('modalTitle');
            if (action === 'add') {
                title.innerHTML = '<i class="fas fa-plus"></i> إضافة عميل جديد';
                form.action = 'customers.php?action=add';
                document.getElementById('customerId').value = '';
                document.getElementById('customerName').value = '';
                document.getElementById('customerPhone').value = '';
                document.getElementById('customerEmail').value = '';
                document.getElementById('customerAddress').value = '';
            } else if (action === 'edit' && id) {
                title.innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات العميل';
                form.action = 'customers.php?action=edit&id=' + id;
                fetch('ajax/get_customer.php?id=' + id).then(r=>r.json()).then(data=>{
                    document.getElementById('customerId').value = data.id;
                    document.getElementById('customerName').value = data.name;
                    document.getElementById('customerPhone').value = data.phone;
                    document.getElementById('customerEmail').value = data.email;
                    document.getElementById('customerAddress').value = data.address;
                });
            }
            modal.classList.add('active');
            modal.style.display = 'flex';
        }
        function closeModal() {
            document.getElementById('customerModal').classList.remove('active');
            document.getElementById('customerModal').style.display = 'none';
        }
        function confirmDelete(id) {
            if (confirm('هل أنت متأكد من حذف هذا العميل؟')) {
                window.location.href = 'customers.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        function filterCustomers(query) {
            const rows = document.querySelectorAll('#customersTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        window.onclick = function(event) {
            const modal = document.getElementById('customerModal');
            if (event.target === modal) { closeModal(); }
        }
    </script>
</body>
</html>