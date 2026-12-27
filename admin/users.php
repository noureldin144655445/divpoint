<?php
/**
 * إدارة المستخدمين - معدل مع البريد الإلكتروني وسؤال الأمان
 * المسار: admin/users.php
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف مستخدم)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// التحقق من صلاحية المدير فقط
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// حذف مستخدم
if ($action == 'delete' && $id > 0 && $id != $_SESSION['user_id']) {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        // ✅ جلب بيانات المستخدم قبل الحذف لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        
        // ✅ تسجيل نشاط الحذف
        logActivity($pdo, 'delete', 'user', $id, $user['username'], json_encode($user), null, 'تم حذف المستخدم');
        
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: users.php?msg=deleted');
        exit;
    }
}

// ============================================
// ✅ التحقق من CSRF
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRFToken()) {
        $error = '❌ خطأ أمني: توكن غير صالح. يرجى تحديث الصفحة والمحاولة مرة أخرى.';
    } else {
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $full_name = trim($_POST['full_name']);
        $role = trim($_POST['role']);
        $password = trim($_POST['password']);
        $security_question = trim($_POST['security_question'] ?? '');
        $security_answer = trim($_POST['security_answer'] ?? '');
        
        // ✅ التحقق من البريد الإلكتروني
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '❌ البريد الإلكتروني غير صحيح';
        } else {
            // جلب حالة التفعيل من المدير
            $stmt = $pdo->prepare("SELECT is_activated, activation_expiry, trial_expiry FROM users WHERE role = 'admin' LIMIT 1");
            $stmt->execute();
            $admin = $stmt->fetch();
            
            $is_activated = 0;
            $activation_expiry = null;
            $trial_expiry = null;
            
            if ($admin) {
                if ($admin['is_activated'] == 1 && $admin['activation_expiry']) {
                    if (strtotime($admin['activation_expiry']) > time()) {
                        $is_activated = 1;
                        $activation_expiry = $admin['activation_expiry'];
                    }
                }
                if ($admin['trial_expiry']) {
                    if (strtotime($admin['trial_expiry']) > time()) {
                        $trial_expiry = $admin['trial_expiry'];
                    }
                }
            }
            
            if ($action == 'edit' && $id > 0) {
                // ✅ جلب البيانات القديمة لتسجيل النشاط
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $old_data = $stmt->fetch();
                
                // ✅ التحقق من عدم تكرار البريد الإلكتروني
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $id]);
                if ($stmt->fetchColumn() > 0) {
                    $error = '❌ البريد الإلكتروني مستخدم من قبل';
                } else {
                    if (!empty($password)) {
                        $hashed_password = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                        $stmt = $pdo->prepare("
                            UPDATE users SET 
                                username = ?, 
                                email = ?,
                                full_name = ?, 
                                role = ?, 
                                password = ?,
                                security_question = ?,
                                security_answer = ?
                            WHERE id = ?
                        ");
                        $hashed_answer = !empty($security_answer) ? password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]) : null;
                        $stmt->execute([
                            $username, 
                            $email,
                            $full_name, 
                            $role, 
                            $hashed_password,
                            $security_question,
                            $hashed_answer,
                            $id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users SET 
                                username = ?, 
                                email = ?,
                                full_name = ?, 
                                role = ?,
                                security_question = ?,
                                security_answer = ?
                            WHERE id = ?
                        ");
                        $hashed_answer = !empty($security_answer) ? password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]) : null;
                        $stmt->execute([
                            $username, 
                            $email,
                            $full_name, 
                            $role,
                            $security_question,
                            $hashed_answer,
                            $id
                        ]);
                    }
                    
                    // ✅ تسجيل نشاط التعديل
                    logActivity($pdo, 'edit', 'user', $id, $username, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات المستخدم');
                    
                    header('Location: users.php?msg=updated');
                }
            } else {
                if (empty($password)) {
                    $error = '❌ كلمة المرور مطلوبة للمستخدم الجديد';
                } else {
                    // ✅ التحقق من عدم تكرار البريد الإلكتروني
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetchColumn() > 0) {
                        $error = '❌ البريد الإلكتروني مستخدم من قبل';
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                        $hashed_answer = !empty($security_answer) ? password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]) : null;
                        
                        $stmt = $pdo->prepare("
                            INSERT INTO users 
                            (username, email, password, full_name, role, is_activated, activation_expiry, trial_expiry, security_question, security_answer) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $username, 
                            $email,
                            $hashed_password, 
                            $full_name, 
                            $role, 
                            $is_activated, 
                            $activation_expiry, 
                            $trial_expiry,
                            $security_question,
                            $hashed_answer
                        ]);
                        $user_id = $pdo->lastInsertId();
                        
                        // ✅ تسجيل نشاط الإضافة
                        logActivity($pdo, 'add', 'user', $user_id, $username, null, json_encode($_POST), 'تم إضافة مستخدم جديد');
                        
                        header('Location: users.php?msg=added');
                    }
                }
            }
        }
    }
    exit;
}

// جلب المستخدم للتعديل
$user = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT id, username, email, full_name, role, security_question FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
}

// جلب قائمة المستخدمين
$users = $pdo->query("SELECT id, username, email, full_name, role, is_activated, activation_expiry, trial_expiry, created_at FROM users ORDER BY id DESC")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$error = $error ?? '';
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المستخدمين - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .users-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-admin { background: #dc3545; color: #fff; }
        .badge-manager { background: #ffc107; color: #000; }
        .badge-cashier { background: #28a745; color: #fff; }
        .badge-user { background: #17a2b8; color: #fff; }
        .badge-active { background: #28a745; color: #fff; }
        .badge-inactive { background: #f8d7da; color: #721c24; }
        .badge-trial { background: #fff3cd; color: #856404; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 550px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .info-note { background: #d1ecf1; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
        .info-note strong { color: #0c5460; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="users-container">
            <div class="header-actions">
                <h2><i class="fas fa-users-cog"></i> إدارة المستخدمين</h2>
                <button class="btn btn-primary" onclick="openModal('add')"><i class="fas fa-plus"></i> إضافة مستخدم</button>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'added') echo '✅ تم إضافة المستخدم بنجاح (مفعل تلقائياً)';
                    elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث المستخدم بنجاح';
                    elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف المستخدم بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div style="padding:15px;background:#f8d7da;color:#721c24;border-radius:5px;margin-bottom:20px;"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="info-note">
                <strong>🔐 الأمان:</strong> لا تعطي بياناتك الشخصيه لاي شخص <strong>حتي لا تتم سرقه الحساب</strong>.
                <br>
                <strong>📧 البريد الإلكتروني + سؤال الامان:</strong> يمكن استخدامه لتسجيل الدخول واستعادة كلمة المرور.تاكد من حفظهم في مكان امن
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم المستخدم</th>
                            <th>البريد الإلكتروني</th>
                            <th>الاسم الكامل</th>
                            <th>الدور</th>
                            <th>الحالة</th>
                            <th>تاريخ الإضافة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($users) > 0): ?>
                            <?php foreach ($users as $index => $u): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($u['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($u['email'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($u['full_name']); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $u['role']; ?>">
                                            <?php if ($u['role'] == 'admin') echo '👑 مدير';
                                            elseif ($u['role'] == 'manager') echo '📋 مدير فرع';
                                            elseif ($u['role'] == 'cashier') echo '💰 كاشير';
                                            else echo '👤 مستخدم'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($u['is_activated'] == 1 && $u['activation_expiry']): ?>
                                            <span class="badge badge-active">✅ مفعل</span>
                                        <?php elseif ($u['trial_expiry']): ?>
                                            <span class="badge badge-trial">⏳ تجريبي</span>
                                        <?php else: ?>
                                            <span class="badge badge-inactive">❌ غير مفعل</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($u['created_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-warning" style="padding:5px 10px;font-size:12px;" onclick="openModal('edit', <?php echo $u['id']; ?>)"><i class="fas fa-edit"></i></button>
                                        <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                            <button class="btn btn-danger" style="padding:5px 10px;font-size:12px;" onclick="confirmDelete(<?php echo $u['id']; ?>)"><i class="fas fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-user-plus" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد مستخدمين</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal" id="userModal">
        <div class="modal-content">
            <h3 id="modalTitle"><i class="fas fa-plus"></i> إضافة مستخدم جديد</h3>
            <form method="POST" id="userForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" id="userId">
                
                <div class="form-row">
                    <div class="form-group">
                        <label>👤 اسم المستخدم *</label>
                        <input type="text" name="username" id="username" required>
                    </div>
                    <div class="form-group">
                        <label>📧 البريد الإلكتروني *</label>
                        <input type="email" name="email" id="userEmail" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>👤 الاسم الكامل *</label>
                    <input type="text" name="full_name" id="fullName" required>
                </div>
                
                <div class="form-group">
                    <label>الدور *</label>
                    <select name="role" id="role" required>
                        <option value="admin">👑 مدير</option>
                        <option value="manager">📋 مدير فرع</option>
                        <option value="cashier">💰 كاشير</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>🔐 كلمة المرور <?php echo ($action == 'edit') ? '(اتركها فارغة لعدم التغيير)' : '*'; ?></label>
                    <input type="password" name="password" id="password" <?php echo ($action == 'add') ? 'required' : ''; ?>>
                    <small style="color:var(--text-muted);font-size:11px;">تاكد من حفظ كلمه السر في مكان امن</small>
                </div>
                
                <hr style="border-color:var(--border-color);margin:15px 0;">
                
                <div class="form-group">
                    <label>❓ سؤال الأمان</label>
                    <select name="security_question" id="userSecurityQuestion">
                        <option value="">-- اختر سؤالاً --</option>
                        <option value="ما هو اسم والدتك؟">ما هو اسم والدتك؟</option>
                        <option value="ما هو اسم والدك؟">ما هو اسم والدك؟</option>
                        <option value="ما هو اسم حيوانك الأليف الأول؟">ما هو اسم حيوانك الأليف الأول؟</option>
                        <option value="ما هو اسم مدرستك الأولى؟">ما هو اسم مدرستك الأولى؟</option>
                        <option value="ما هي المدينة التي ولدت فيها؟">ما هي المدينة التي ولدت فيها؟</option>
                        <option value="ما هو اسم صديقك المفضل في الطفولة؟">ما هو اسم صديقك المفضل في الطفولة؟</option>
                        <option value="ما هي وظيفة والدك؟">ما هي وظيفة والدك؟</option>
                        <option value="ما هو اسم جدك المفضل؟">ما هو اسم جدك المفضل؟</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>🔑 إجابة سؤال الأمان</label>
                    <input type="text" name="security_answer" id="userSecurityAnswer" placeholder="أدخل إجابة سؤال الأمان">
                    <small style="color:var(--text-muted);font-size:11px;">تاكد من حفظ سؤال الامان في مكان امن للتتمكن من استعاده كلمه المرور في حال نسيانها</small>
                </div>
                
                <div class="info-note" style="margin-top:10px;">
                    <strong>ℹ️ ملاحظة:</strong> سيتم تفعيل المستخدم الجديد تلقائياً (نفس حالة النظام الحالية)
                </div>
                
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(action, id = null) {
            const modal = document.getElementById('userModal');
            const form = document.getElementById('userForm');
            const title = document.getElementById('modalTitle');
            
            if (action === 'add') {
                title.innerHTML = '<i class="fas fa-plus"></i> إضافة مستخدم جديد';
                form.action = 'users.php?action=add';
                document.getElementById('userId').value = '';
                document.getElementById('username').value = '';
                document.getElementById('userEmail').value = '';
                document.getElementById('fullName').value = '';
                document.getElementById('role').value = 'cashier';
                document.getElementById('password').value = '';
                document.getElementById('password').required = true;
                document.getElementById('userSecurityQuestion').value = '';
                document.getElementById('userSecurityAnswer').value = '';
            } else if (action === 'edit' && id) {
                title.innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات المستخدم';
                form.action = 'users.php?action=edit&id=' + id;
                document.getElementById('password').required = false;
                
                fetch('ajax/get_user.php?id=' + id)
                    .then(r => r.json())
                    .then(data => {
                        document.getElementById('userId').value = data.id;
                        document.getElementById('username').value = data.username;
                        document.getElementById('userEmail').value = data.email || '';
                        document.getElementById('fullName').value = data.full_name;
                        document.getElementById('role').value = data.role;
                        document.getElementById('password').value = '';
                        document.getElementById('userSecurityQuestion').value = data.security_question || '';
                        document.getElementById('userSecurityAnswer').value = '';
                    });
            }
            modal.classList.add('active');
            modal.style.display = 'flex';
        }
        
        function closeModal() {
            document.getElementById('userModal').classList.remove('active');
            document.getElementById('userModal').style.display = 'none';
        }
        
        function confirmDelete(id) {
            if (confirm('هل أنت متأكد من حذف هذا المستخدم؟')) {
                window.location.href = 'users.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('userModal');
            if (event.target === modal) { closeModal(); }
        }
    </script>
</body>
</html>