<?php
/**
 * إدارة الأطراف العامة (للقبض والصرف)
 * المسار: admin/parties.php
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف طرف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../includes/auth.php';
checkLogin();
checkActivation();
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php'; // ✅ إضافة هذا السطر

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol(); // ✅ أصبحت معرفة الآن

// ============================================
// ✅ إضافة طرف جديد
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $type = $_POST['type'] ?? 'general';
    
    if (empty($name)) {
        $error = '❌ الرجاء إدخال اسم الطرف';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO parties (name, phone, address, type, created_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $phone, $address, $type, $_SESSION['user_id']]);
            $id = $pdo->lastInsertId();
            
            // ✅ تسجيل نشاط إضافة طرف
            logActivity($pdo, 'add', 'party', $id, $name, null, json_encode($_POST), 'تم إضافة طرف عام جديد');
            
            header('Location: parties.php?msg=added');
            exit;
        } catch (Exception $e) {
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ تعديل طرف
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id = intval($_POST['party_id']);
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $type = $_POST['type'] ?? 'general';
    
    if (empty($name)) {
        $error = '❌ الرجاء إدخال اسم الطرف';
    } else {
        try {
            // ✅ جلب البيانات القديمة لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM parties WHERE id = ?");
            $stmt->execute([$id]);
            $old_data = $stmt->fetch();
            
            $stmt = $pdo->prepare("UPDATE parties SET name = ?, phone = ?, address = ?, type = ? WHERE id = ?");
            $stmt->execute([$name, $phone, $address, $type, $id]);
            
            // ✅ تسجيل نشاط تعديل طرف
            logActivity($pdo, 'edit', 'party', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات الطرف العام');
            
            header('Location: parties.php?msg=updated');
            exit;
        } catch (Exception $e) {
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ حذف طرف
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            // ✅ جلب بيانات الطرف قبل الحذف لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM parties WHERE id = ?");
            $stmt->execute([$id]);
            $party = $stmt->fetch();
            
            // ✅ تسجيل نشاط حذف طرف
            logActivity($pdo, 'delete', 'party', $id, $party['name'], json_encode($party), null, 'تم حذف الطرف العام');
            
            $stmt = $pdo->prepare("DELETE FROM parties WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: parties.php?msg=deleted');
            exit;
        } catch (Exception $e) {
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ جلب بيانات طرف للتعديل (AJAX)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'get_party' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM parties WHERE id = ?");
    $stmt->execute([$id]);
    $party = $stmt->fetch();
    header('Content-Type: application/json');
    echo json_encode($party);
    exit;
}

// ============================================
// ✅ جلب قائمة الأطراف مع إجمالي المعاملات
// ============================================
$parties = $pdo->query("
    SELECT p.*, u.full_name as created_by_name,
           COALESCE((SELECT SUM(amount) FROM receipt_vouchers WHERE party_id = p.id), 0) as total_receipts,
           COALESCE((SELECT SUM(amount) FROM payment_vouchers WHERE party_id = p.id), 0) as total_payments,
           (COALESCE((SELECT SUM(amount) FROM receipt_vouchers WHERE party_id = p.id), 0) - 
            COALESCE((SELECT SUM(amount) FROM payment_vouchers WHERE party_id = p.id), 0)) as balance
    FROM parties p
    LEFT JOIN users u ON p.created_by = u.id
    ORDER BY p.id DESC
")->fetchAll();

$types = [
    'general' => 'عام',
    'customer' => 'عميل',
    'supplier' => 'مورد'
];
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الأطراف - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .parties-container { padding: 20px; }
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
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .balance-positive { color: #28a745; font-weight: bold; }
        .balance-negative { color: #dc3545; font-weight: bold; }
        .balance-zero { color: #999; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        @media (max-width: 768px) { 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="parties-container">
            <div class="header-actions">
                <h2><i class="fas fa-users"></i> إدارة الأطراف</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchParty" placeholder="🔍 بحث عن طرف..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterParties(this.value)">
                    <button class="btn btn-primary" onclick="openAddModal()"><i class="fas fa-plus"></i> إضافة طرف</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success">
                    <?php 
                        if ($_GET['msg'] == 'added') echo '✅ تم إضافة الطرف بنجاح';
                        elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث الطرف بنجاح';
                        elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف الطرف بنجاح'; 
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم</th>
                            <th>الهاتف</th>
                            <th>العنوان</th>
                            <th>النوع</th>
                            <th>المقبوضات</th>
                            <th>المصروفات</th>
                            <th>الرصيد</th>
                            <th>تاريخ الإضافة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="partiesTable">
                        <?php if (count($parties) > 0): ?>
                            <?php foreach ($parties as $index => $p): 
                                $balance = floatval($p['balance']);
                                $balance_class = $balance > 0 ? 'balance-positive' : ($balance < 0 ? 'balance-negative' : 'balance-zero');
                                $balance_text = $balance > 0 ? '(' . number_format($balance, 2) . ' دائن)' : ($balance < 0 ? '(' . number_format(abs($balance), 2) . ' مدين)' : '(مستقر)');
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($p['name']); ?></strong></td>
                                    <td><?php echo $p['phone'] ?? '-'; ?></td>
                                    <td><?php echo $p['address'] ?? '-'; ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $p['type'] == 'general' ? 'info' : ($p['type'] == 'customer' ? 'success' : 'warning'); ?>">
                                            <?php echo $types[$p['type']] ?? $p['type']; ?>
                                        </span>
                                    </td>
                                    <td><?php echo number_format($p['total_receipts'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo number_format($p['total_payments'], 2) . ' ' . $currency_name; ?></td>
                                    <td>
                                        <span class="<?php echo $balance_class; ?>">
                                            <?php echo number_format($balance, 2) . ' ' . $currency_name; ?>
                                            <small style="font-size:10px;display:block;"><?php echo $balance_text; ?></small>
                                        </span>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($p['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="party_statement.php?id=<?php echo $p['id']; ?>" class="btn btn-info btn-sm" title="كشف حساب">
                                                <i class="fas fa-file-invoice"></i>
                                            </a>
                                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $p['id']; ?>)" title="تعديل">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $p['id']; ?>)" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align:center;padding:40px;color:var(--text-muted);">
                                    <i class="fas fa-users" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                    لا توجد أطراف مسجلة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ===== مودال إضافة طرف ===== -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;padding-bottom:10px;border-bottom:2px solid var(--border-color);">
                <h3 style="margin:0;color:var(--text-primary);"><i class="fas fa-user-plus"></i> إضافة طرف جديد</h3>
                <button class="modal-close" onclick="closeAddModal()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted);">&times;</button>
            </div>
            <form method="POST" id="addForm">
                <input type="hidden" name="action" value="add">
                <div class="form-group">
                    <label>الاسم *</label>
                    <input type="text" name="name" id="addName" placeholder="مثال: صديق - جمعية - شركة" required>
                </div>
                <div class="form-group">
                    <label>رقم الهاتف</label>
                    <input type="text" name="phone" id="addPhone" placeholder="رقم الهاتف">
                </div>
                <div class="form-group">
                    <label>العنوان</label>
                    <textarea name="address" id="addAddress" rows="2" placeholder="العنوان"></textarea>
                </div>
                <div class="form-group">
                    <label>النوع</label>
                    <select name="type" id="addType">
                        <option value="general">عام</option>
                        <option value="customer">عميل</option>
                        <option value="supplier">مورد</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال تعديل طرف ===== -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;padding-bottom:10px;border-bottom:2px solid var(--border-color);">
                <h3 style="margin:0;color:var(--text-primary);"><i class="fas fa-edit"></i> تعديل بيانات الطرف</h3>
                <button class="modal-close" onclick="closeEditModal()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted);">&times;</button>
            </div>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="party_id" id="editPartyId">
                <div class="form-group">
                    <label>الاسم *</label>
                    <input type="text" name="name" id="editName" placeholder="اسم الطرف" required>
                </div>
                <div class="form-group">
                    <label>رقم الهاتف</label>
                    <input type="text" name="phone" id="editPhone" placeholder="رقم الهاتف">
                </div>
                <div class="form-group">
                    <label>العنوان</label>
                    <textarea name="address" id="editAddress" rows="2" placeholder="العنوان"></textarea>
                </div>
                <div class="form-group">
                    <label>النوع</label>
                    <select name="type" id="editType">
                        <option value="general">عام</option>
                        <option value="customer">عميل</option>
                        <option value="supplier">مورد</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> تحديث</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeEditModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ===== فتح مودال الإضافة =====
        function openAddModal() {
            document.getElementById('addModal').classList.add('active');
            document.getElementById('addModal').style.display = 'flex';
            document.getElementById('addName').value = '';
            document.getElementById('addPhone').value = '';
            document.getElementById('addAddress').value = '';
            document.getElementById('addType').value = 'general';
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
            document.getElementById('addModal').style.display = 'none';
        }
        
        // ===== فتح مودال التعديل =====
        function openEditModal(id) {
            // جلب بيانات الطرف
            fetch('parties.php?action=get_party&id=' + id)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('editPartyId').value = data.id;
                    document.getElementById('editName').value = data.name;
                    document.getElementById('editPhone').value = data.phone || '';
                    document.getElementById('editAddress').value = data.address || '';
                    document.getElementById('editType').value = data.type || 'general';
                    
                    document.getElementById('editModal').classList.add('active');
                    document.getElementById('editModal').style.display = 'flex';
                })
                .catch(error => {
                    alert('❌ حدث خطأ في جلب بيانات الطرف');
                    console.error('Error:', error);
                });
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
            document.getElementById('editModal').style.display = 'none';
        }
        
        // ===== حذف طرف =====
        function confirmDelete(id) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذا الطرف؟')) {
                window.location.href = 'parties.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        // ===== البحث عن الأطراف =====
        function filterParties(query) {
            const rows = document.querySelectorAll('#partiesTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        
        // ===== إغلاق المودال بالضغط خارجها =====
        window.onclick = function(event) {
            const addModal = document.getElementById('addModal');
            const editModal = document.getElementById('editModal');
            if (event.target === addModal) { closeAddModal(); }
            if (event.target === editModal) { closeEditModal(); }
        }
    </script>
</body>
</html>