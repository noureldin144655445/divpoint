<?php
/**
 * إدارة الموردين
 * المسار: admin/suppliers.php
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

// حذف مورد
if ($action == 'delete' && $id > 0) {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        // ✅ جلب بيانات المورد قبل الحذف لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        $supplier = $stmt->fetch();
        
        // ✅ تسجيل نشاط الحذف
        logActivity($pdo, 'delete', 'supplier', $id, $supplier['name'], json_encode($supplier), null, 'تم حذف المورد');
        
        $stmt = $pdo->prepare("DELETE FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: suppliers.php?msg=deleted');
        exit;
    }
}

// إضافة/تعديل مورد
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $address = trim($_POST['address']);
    
    if ($action == 'edit' && $id > 0) {
        // ✅ جلب البيانات القديمة لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        $old_data = $stmt->fetch();
        
        $stmt = $pdo->prepare("UPDATE suppliers SET name=?, phone=?, email=?, address=? WHERE id=?");
        $stmt->execute([$name, $phone, $email, $address, $id]);
        
        // ✅ تسجيل نشاط التعديل
        logActivity($pdo, 'edit', 'supplier', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات المورد');
        
        header('Location: suppliers.php?msg=updated');
    } else {
        $stmt = $pdo->prepare("INSERT INTO suppliers (name, phone, email, address) VALUES (?,?,?,?)");
        $stmt->execute([$name, $phone, $email, $address]);
        $supplier_id = $pdo->lastInsertId();
        
        // ✅ تسجيل نشاط الإضافة
        logActivity($pdo, 'add', 'supplier', $supplier_id, $name, null, json_encode($_POST), 'تم إضافة مورد جديد');
        
        header('Location: suppliers.php?msg=added');
    }
    exit;
}

// جلب المورد للتعديل
$supplier = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->execute([$id]);
    $supplier = $stmt->fetch();
}

// جلب قائمة الموردين
$suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY id DESC")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الموردين - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .suppliers-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        @media (max-width: 768px) { .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="suppliers-container">
            <div class="header-actions">
                <h2><i class="fas fa-truck"></i> إدارة الموردين</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchSupplier" placeholder="🔍 بحث عن مورد..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterSuppliers(this.value)">
                    <button class="btn btn-primary" onclick="openModal('add')"><i class="fas fa-plus"></i> إضافة مورد</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'added') echo '✅ تم إضافة المورد بنجاح';
                    elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث المورد بنجاح';
                    elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف المورد بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead><tr><th>#</th><th>الاسم</th><th>الهاتف</th><th>البريد الإلكتروني</th><th>العنوان</th><th>الإجراءات</th></tr></thead>
                    <tbody id="suppliersTable">
                        <?php if (count($suppliers) > 0): ?>
                            <?php foreach ($suppliers as $index => $s): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($s['name']); ?></strong></td>
                                    <td><?php echo $s['phone']; ?></td>
                                    <td><?php echo $s['email']; ?></td>
                                    <td><?php echo mb_strlen($s['address']) > 30 ? mb_substr($s['address'], 0, 30) . '...' : $s['address']; ?></td>
                                    <td>
                                        <button class="btn btn-warning" style="padding:5px 10px;font-size:12px;" onclick="openModal('edit', <?php echo $s['id']; ?>)"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-danger" style="padding:5px 10px;font-size:12px;" onclick="confirmDelete(<?php echo $s['id']; ?>)"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-truck-loading" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد موردين مسجلين</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal" id="supplierModal">
        <div class="modal-content">
            <h3 id="modalTitle"><i class="fas fa-plus"></i> إضافة مورد جديد</h3>
            <form method="POST" id="supplierForm">
                <input type="hidden" name="id" id="supplierId">
                <div class="form-group"><label>اسم المورد *</label><input type="text" name="name" id="supplierName" required></div>
                <div class="form-group"><label>رقم الهاتف *</label><input type="tel" name="phone" id="supplierPhone" required></div>
                <div class="form-group"><label>البريد الإلكتروني</label><input type="email" name="email" id="supplierEmail"></div>
                <div class="form-group"><label>العنوان</label><textarea name="address" id="supplierAddress" rows="3"></textarea></div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;">💾 حفظ</button>
                    <button type="button" class="btn btn-danger" onclick="closeModal()" style="flex:1;">إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(action, id = null) {
            const modal = document.getElementById('supplierModal');
            const form = document.getElementById('supplierForm');
            const title = document.getElementById('modalTitle');
            if (action === 'add') {
                title.innerHTML = '<i class="fas fa-plus"></i> إضافة مورد جديد';
                form.action = 'suppliers.php?action=add';
                document.getElementById('supplierId').value = '';
                document.getElementById('supplierName').value = '';
                document.getElementById('supplierPhone').value = '';
                document.getElementById('supplierEmail').value = '';
                document.getElementById('supplierAddress').value = '';
            } else if (action === 'edit' && id) {
                title.innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات المورد';
                form.action = 'suppliers.php?action=edit&id=' + id;
                fetch('ajax/get_supplier.php?id=' + id).then(r=>r.json()).then(data=>{
                    document.getElementById('supplierId').value = data.id;
                    document.getElementById('supplierName').value = data.name;
                    document.getElementById('supplierPhone').value = data.phone;
                    document.getElementById('supplierEmail').value = data.email;
                    document.getElementById('supplierAddress').value = data.address;
                });
            }
            modal.classList.add('active');
            modal.style.display = 'flex';
        }
        function closeModal() {
            document.getElementById('supplierModal').classList.remove('active');
            document.getElementById('supplierModal').style.display = 'none';
        }
        function confirmDelete(id) {
            if (confirm('هل أنت متأكد من حذف هذا المورد؟')) {
                window.location.href = 'suppliers.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        function filterSuppliers(query) {
            const rows = document.querySelectorAll('#suppliersTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => { row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none'; });
        }
        window.onclick = function(event) { const modal = document.getElementById('supplierModal'); if (event.target === modal) { closeModal(); } }
    </script>
</body>
</html>