<?php
/**
 * إدارة الأقسام (Categories)
 * المسار: admin/categories.php
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف قسم)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// فقط المدير يمكنه إدارة الأقسام
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$message = '';
$message_type = '';

// ============================================
// ✅ إضافة قسم جديد
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_category'])) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $icon = trim($_POST['icon']);
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($name)) {
        $message = '❌ الرجاء إدخال اسم القسم';
        $message_type = 'error';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO categories (name, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $description, $icon, $sort_order, $is_active]);
            $id = $pdo->lastInsertId();
            
            // ✅ تسجيل نشاط إضافة قسم
            logActivity($pdo, 'add', 'category', $id, $name, null, json_encode($_POST), 'تم إضافة قسم جديد');
            
            $message = '✅ تم إضافة القسم بنجاح';
            $message_type = 'success';
        } catch (Exception $e) {
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ تعديل قسم
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_category'])) {
    $id = intval($_POST['category_id']);
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $icon = trim($_POST['icon']);
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($name) || $id == 0) {
        $message = '❌ بيانات غير صالحة';
        $message_type = 'error';
    } else {
        try {
            // ✅ جلب البيانات القديمة لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            $old_data = $stmt->fetch();
            
            $stmt = $pdo->prepare("UPDATE categories SET name = ?, description = ?, icon = ?, sort_order = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$name, $description, $icon, $sort_order, $is_active, $id]);
            
            // ✅ تسجيل نشاط تعديل قسم
            logActivity($pdo, 'edit', 'category', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات القسم');
            
            $message = '✅ تم تحديث القسم بنجاح';
            $message_type = 'success';
        } catch (Exception $e) {
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ حذف قسم
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            // ✅ جلب بيانات القسم قبل الحذف لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            $category = $stmt->fetch();
            
            // التحقق من وجود منتجات في هذا القسم
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $stmt->execute([$id]);
            $count = $stmt->fetchColumn();
            
            if ($count > 0) {
                $message = '❌ لا يمكن حذف هذا القسم لأنه يحتوي على ' . $count . ' منتج';
                $message_type = 'error';
            } else {
                // ✅ تسجيل نشاط حذف قسم
                logActivity($pdo, 'delete', 'category', $id, $category['name'], json_encode($category), null, 'تم حذف القسم');
                
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$id]);
                $message = '✅ تم حذف القسم بنجاح';
                $message_type = 'success';
            }
        } catch (Exception $e) {
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ جلب بيانات قسم للتعديل (AJAX)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'get_category' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    $category = $stmt->fetch();
    header('Content-Type: application/json');
    echo json_encode($category);
    exit;
}

// ============================================
// ✅ جلب جميع الأقسام
// ============================================
$categories = $pdo->query("
    SELECT *, 
    (SELECT COUNT(*) FROM products WHERE category_id = categories.id) as product_count 
    FROM categories 
    ORDER BY sort_order ASC, name ASC
")->fetchAll();

?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الأقسام - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .categories-container { padding: 20px; }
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
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .icon-preview { font-size: 24px; }
        @media (max-width: 768px) { 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="categories-container">
            <div class="header-actions">
                <h2><i class="fas fa-folder"></i> إدارة الأقسام</h2>
                <button class="btn btn-primary" onclick="openAddModal()"><i class="fas fa-plus"></i> إضافة قسم جديد</button>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الأيقونة</th>
                            <th>اسم القسم</th>
                            <th>الوصف</th>
                            <th>عدد المنتجات</th>
                            <th>الترتيب</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($categories) > 0): ?>
                            <?php foreach ($categories as $index => $cat): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><span class="icon-preview"><i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?>"></i></span></td>
                                    <td><strong><?php echo htmlspecialchars($cat['name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($cat['description'] ?? '-'); ?></td>
                                    <td><span class="badge badge-info"><?php echo $cat['product_count']; ?></span></td>
                                    <td><?php echo $cat['sort_order']; ?></td>
                                    <td>
                                        <?php if ($cat['is_active']): ?>
                                            <span class="badge badge-success">✅ نشط</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ غير نشط</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $cat['id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($cat['id'] > 1): // منع حذف الأقسام الأساسية ?>
                                                <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $cat['id']; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-folder-open" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد أقسام</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ===== مودال إضافة قسم ===== -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;padding-bottom:10px;border-bottom:2px solid var(--border-color);">
                <h3 style="margin:0;color:var(--text-primary);"><i class="fas fa-plus"></i> إضافة قسم جديد</h3>
                <button class="modal-close" onclick="closeAddModal()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="add_category" value="1">
                <div class="form-group">
                    <label>اسم القسم *</label>
                    <input type="text" name="name" placeholder="مثال: ملابس" required>
                </div>
                <div class="form-group">
                    <label>الوصف</label>
                    <textarea name="description" rows="2" placeholder="وصف القسم"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>الأيقونة</label>
                        <input type="text" name="icon" placeholder="fa-tshirt" value="fa-folder">
                        <small style="color:var(--text-muted);font-size:11px;">مثال: fa-tshirt, fa-laptop, fa-gem</small>
                    </div>
                    <div class="form-group">
                        <label>ترتيب العرض</label>
                        <input type="number" name="sort_order" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" checked> 
                        مفعل
                    </label>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال تعديل قسم ===== -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;padding-bottom:10px;border-bottom:2px solid var(--border-color);">
                <h3 style="margin:0;color:var(--text-primary);"><i class="fas fa-edit"></i> تعديل القسم</h3>
                <button class="modal-close" onclick="closeEditModal()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="edit_category" value="1">
                <input type="hidden" name="category_id" id="editCategoryId">
                <div class="form-group">
                    <label>اسم القسم *</label>
                    <input type="text" name="name" id="editName" required>
                </div>
                <div class="form-group">
                    <label>الوصف</label>
                    <textarea name="description" id="editDescription" rows="2"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>الأيقونة</label>
                        <input type="text" name="icon" id="editIcon" value="fa-folder">
                    </div>
                    <div class="form-group">
                        <label>ترتيب العرض</label>
                        <input type="number" name="sort_order" id="editSortOrder" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" id="editIsActive" checked> 
                        مفعل
                    </label>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> تحديث</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeEditModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() {
            document.getElementById('addModal').classList.add('active');
            document.getElementById('addModal').style.display = 'flex';
            document.querySelector('#addModal input[name="name"]').value = '';
            document.querySelector('#addModal textarea[name="description"]').value = '';
            document.querySelector('#addModal input[name="icon"]').value = 'fa-folder';
            document.querySelector('#addModal input[name="sort_order"]').value = '0';
            document.querySelector('#addModal input[name="is_active"]').checked = true;
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
            document.getElementById('addModal').style.display = 'none';
        }
        
        function openEditModal(id) {
            fetch('categories.php?action=get_category&id=' + id)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('editCategoryId').value = data.id;
                    document.getElementById('editName').value = data.name;
                    document.getElementById('editDescription').value = data.description || '';
                    document.getElementById('editIcon').value = data.icon || 'fa-folder';
                    document.getElementById('editSortOrder').value = data.sort_order || 0;
                    document.getElementById('editIsActive').checked = data.is_active == 1;
                    
                    document.getElementById('editModal').classList.add('active');
                    document.getElementById('editModal').style.display = 'flex';
                })
                .catch(() => {
                    alert('❌ حدث خطأ في جلب بيانات القسم');
                });
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
            document.getElementById('editModal').style.display = 'none';
        }
        
        function confirmDelete(id) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذا القسم؟\nسيتم حذف جميع المنتجات المرتبطة به.')) {
                window.location.href = 'categories.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        window.onclick = function(event) {
            const addModal = document.getElementById('addModal');
            const editModal = document.getElementById('editModal');
            if (event.target === addModal) { closeAddModal(); }
            if (event.target === editModal) { closeEditModal(); }
        }
    </script>
</body>
</html>