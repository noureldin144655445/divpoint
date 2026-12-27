<?php
/**
 * صفحة تسجيل الدخول للمتجر - دعم الموظفين والعملاء
 * المسار: store/login.php
 * ✅ جلسة منفصلة للعملاء (STORE_SESSION)
 * ✅ جلسة منفصلة للموظفين (STORE_SESSION)
 * ✅ توجيه الموظفين إلى store_dashboard.php
 */

// ✅ استخدام اسم جلسة منفصل للمتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

$error = '';
$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : 'index';
// stie name
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $system_name = $row['setting_value'];
}

$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}
// ✅ إذا كان المستخدم مسجل دخول بالفعل
if (isset($_SESSION['store_user_id']) || isset($_SESSION['store_customer_id'])) {
    // ✅ إذا كان موظف → توجيه إلى لوحة التحكم
    if (isset($_SESSION['store_user_id']) && in_array($_SESSION['store_user_role'], ['admin', 'manager', 'cashier'])) {
        header('Location: store_dashboard.php');
        exit;
    }
    // ✅ إذا كان عميل → توجيه إلى الصفحة المطلوبة
    if (isset($_SESSION['store_customer_id'])) {
        header('Location: ' . $redirect . '.php');
        exit;
    }
}

// معالجة تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $login = trim($_POST['login']);
    $password = trim($_POST['password']);
    $login_type = $_POST['login_type'] ?? 'customer'; // customer / staff
    
    if (empty($login) || empty($password)) {
        $error = '❌ الرجاء إدخال البيانات المطلوبة';
    } else {
        if ($login_type == 'staff') {
            // ============================================
            // ✅ تسجيل دخول الموظفين (مدير / كاشير / مشرف)
            // ============================================
            $stmt = $pdo->prepare("
                SELECT * FROM users 
                WHERE username = ? OR email = ?
            ");
            $stmt->execute([$login, $login]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                // ✅ التحقق من أن المستخدم له صلاحية (مدير / مدير فرع / كاشير)
                if (!in_array($user['role'], ['admin', 'manager', 'cashier'])) {
                    $error = '❌ ليس لديك صلاحية للدخول إلى لوحة تحكم المتجر';
                } else {
                    // ✅ تجديد معرف الجلسة للأمان
                    session_regenerate_id(true);
                    
                    // ✅ تخزين بيانات الموظف في جلسة المتجر
                    $_SESSION['store_user_id'] = $user['id'];
                    $_SESSION['store_user_name'] = $user['full_name'];
                    $_SESSION['store_user_role'] = $user['role'];
                    $_SESSION['store_user_username'] = $user['username'];
                    
                    // ✅ توجيه إلى لوحة تحكم المتجر
                    header('Location: store_dashboard.php');
                    exit;
                }
            } else {
                $error = '❌ اسم المستخدم أو كلمة المرور غير صحيحة';
            }
            
        } else {
            // ============================================
            // ✅ تسجيل دخول العملاء
            // ============================================
            // البحث عن العميل برقم الهاتف
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ?");
            $stmt->execute([$login]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                $error = '❌ لا يوجد عميل بهذا الرقم';
            } else {
                // التحقق من الرقم السري
                $stmt = $pdo->prepare("SELECT * FROM customer_secrets WHERE customer_id = ?");
                $stmt->execute([$customer['id']]);
                $secretRecord = $stmt->fetch();
                
                if (!$secretRecord) {
                    $error = '⚠️ لا يوجد رقم سري لهذا العميل. الرجاء إنشاء حساب جديد.';
                } elseif (!password_verify($password, $secretRecord['secret_code'])) {
                    $error = '❌ الرقم السري غير صحيح';
                } else {
                    // ✅ تجديد معرف الجلسة للأمان
                    session_regenerate_id(true);
                    
                    // ✅ تسجيل الدخول في جلسة العملاء
                    $_SESSION['store_customer_id'] = $customer['id'];
                    $_SESSION['store_customer_name'] = $customer['name'];
                    $_SESSION['store_customer_phone'] = $customer['phone'];
                    $_SESSION['store_security_question'] = $secretRecord['security_question'];
                    
                    // ✅ إعادة التوجيه إلى الصفحة المطلوبة
                    header('Location: ' . $redirect . '.php');
                    exit;
                }
            }
        }
    }
}

$redirect_page = isset($_GET['redirect']) ? $_GET['redirect'] : 'index';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .auth-container { max-width: 450px; margin: 40px auto; background: #fff; border-radius: 16px; padding: 35px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: 1px solid #e9ecef; }
        .auth-container h2 { text-align: center; color: #1a1a2e; margin-bottom: 5px; }
        .auth-container .subtitle { text-align: center; color: #6c757d; font-size: 14px; margin-bottom: 25px; }
        .auth-container .form-group { margin-bottom: 15px; }
        .auth-container .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #495057; font-size: 14px; }
        .auth-container .form-group input { width: 100%; padding: 10px 14px; border: 2px solid #e9ecef; border-radius: 8px; font-size: 15px; transition: all 0.3s; }
        .auth-container .form-group input:focus { border-color: #1a1a2e; outline: none; box-shadow: 0 0 0 3px rgba(26,26,46,0.1); }
        .auth-container .btn { width: 100%; padding: 12px; font-size: 16px; font-weight: 700; border: none; border-radius: 8px; cursor: pointer; transition: all 0.3s; }
        .auth-container .btn-primary { background: #1a1a2e; color: #fff; }
        .auth-container .btn-primary:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .auth-container .btn-success { background: #28a745; color: #fff; }
        .auth-container .btn-success:hover { background: #218838; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(40,167,69,0.3); }
        .auth-container .btn-warning { background: #ffc107; color: #000; }
        .auth-container .btn-warning:hover { background: #e0a800; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(255,193,7,0.3); }
        .auth-container .auth-links { text-align: center; margin-top: 20px; font-size: 14px; color: #6c757d; }
        .auth-container .auth-links a { color: #1a1a2e; font-weight: 600; text-decoration: none; }
        .auth-container .auth-links a:hover { text-decoration: underline; }
        .alert { padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; font-size: 14px; text-align: center; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .forgot-link { text-align: center; margin-top: 10px; }
        .forgot-link a { color: #6c757d; font-size: 13px; text-decoration: none; }
        .forgot-link a:hover { text-decoration: underline; color: #1a1a2e; }
        .back-to-store { text-align: center; margin-top: 15px; }
        .back-to-store a { color: #6c757d; font-size: 13px; text-decoration: none; }
        .back-to-store a:hover { color: #1a1a2e; text-decoration: underline; }
        .login-tabs { display: flex; gap: 10px; margin-bottom: 20px; }
        .login-tab { flex: 1; padding: 10px; text-align: center; border: 2px solid #e9ecef; border-radius: 10px; cursor: pointer; font-weight: 600; transition: all 0.3s; background: #f8f9fa; color: #6c757d; }
        .login-tab:hover { border-color: #1a1a2e; }
        .login-tab.active { border-color: #1a1a2e; background: #1a1a2e; color: #fff; }
        .login-tab .icon { font-size: 20px; display: block; margin-bottom: 3px; }
        .login-tab .label { font-size: 13px; }
        .session-info { text-align: center; font-size: 11px; color: #999; margin-top: 10px; padding: 5px; background: #f8f9fa; border-radius: 5px; }
        .staff-hint { background: #fff3cd; padding: 8px 12px; border-radius: 5px; font-size: 12px; color: #856404; margin-top: 10px; text-align: center; }
        @media (max-width: 480px) { .auth-container { padding: 20px; } .login-tabs { flex-direction: column; } }
    </style>
</head>
<body>
    <div class="store-container">
        <div class="auth-container">
            <h2>🔐 تسجيل الدخول</h2>
            <div class="subtitle">اختر نوع الحساب للدخول</div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- ===== أزرار اختيار نوع الدخول ===== -->
            <div class="login-tabs" id="loginTabs">
                <div class="login-tab active" data-type="customer" onclick="switchTab('customer')">
                    <span class="icon">👤</span>
                    <span class="label">عميل</span>
                </div>
                <div class="login-tab" data-type="staff" onclick="switchTab('staff')">
                    <span class="icon">👔</span>
                    <span class="label">موظف</span>
                </div>
            </div>
            
            <!-- ===== نموذج تسجيل الدخول ===== -->
            <form method="POST" id="loginForm">
                <input type="hidden" name="login_type" id="loginType" value="customer">
                <input type="hidden" name="redirect" value="<?php echo $redirect_page; ?>">
                
                <div class="form-group">
                    <label id="loginLabel">📱 رقم الهاتف</label>
                    <input type="text" id="loginInput" name="login" placeholder="أدخل رقم الهاتف" required autofocus>
                </div>
                
                <div class="form-group">
                    <label>🔑 كلمة المرور / الرقم السري</label>
                    <input type="password" name="password" placeholder="أدخل كلمة المرور" required>
                </div>
                
                <button type="submit" class="btn btn-primary" id="loginBtn">🚀 دخول</button>
            </form>
            
            <!-- ===== روابط إضافية ===== -->
            <div class="staff-hint" id="staffHint" style="display:none;">
                👔 <strong>للموظفين:</strong> استخدم اسم المستخدم وكلمة المرور الخاصة بك
            </div>
            
            <div class="forgot-link" id="forgotLink">
                <a href="/divpointpos/forgot_customer_secret.php">🔑 نسيت كلمة المرور؟</a>
            </div>
            
            <div class="auth-links" id="registerLink">
                ليس لديك حساب؟ <a href="register.php?redirect=<?php echo $redirect_page; ?>">إنشاء حساب جديد</a>
            </div>
            
            <div class="back-to-store">
                <a href="<?php echo $redirect_page; ?>.php">← العودة للمتجر</a>
            </div>
        </div>
    </div>

    <script>
        function switchTab(type) {
            // تحديث الأزرار
            document.querySelectorAll('.login-tab').forEach(tab => {
                tab.classList.toggle('active', tab.dataset.type === type);
            });
            
            // تحديث الحقل المخفي
            document.getElementById('loginType').value = type;
            
            // تحديث الحقول
            const loginInput = document.getElementById('loginInput');
            const loginLabel = document.getElementById('loginLabel');
            const forgotLink = document.getElementById('forgotLink');
            const registerLink = document.getElementById('registerLink');
            const staffHint = document.getElementById('staffHint');
            const loginBtn = document.getElementById('loginBtn');
            
            if (type === 'staff') {
                loginLabel.textContent = '👔 اسم المستخدم أو البريد الإلكتروني';
                loginInput.placeholder = 'أدخل اسم المستخدم أو البريد الإلكتروني';
                forgotLink.style.display = 'none';
                registerLink.style.display = 'none';
                staffHint.style.display = 'block';
                loginBtn.textContent = '🚀 دخول كموظف';
            } else {
                loginLabel.textContent = '📱 رقم الهاتف';
                loginInput.placeholder = 'أدخل رقم الهاتف';
                forgotLink.style.display = 'block';
                registerLink.style.display = 'block';
                staffHint.style.display = 'none';
                loginBtn.textContent = '🚀 دخول';
            }
        }
    </script>
</body>
</html>