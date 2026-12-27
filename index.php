<?php
/**
 * صفحة تسجيل الدخول الرئيسية
 * المسار: index.php
 * ✅ دعم تسجيل الدخول بالبريد الإلكتروني أو اسم المستخدم
 * ✅ CSRF + Rate Limiting + password_hash
 */

// بدء الجلسة
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// التحقق من وجود ملف التثبيت
if (!file_exists('config/config.php') || !file_exists('config/install.lock')) {
    header('Location: install/');
    exit;
}

// التحقق من تسجيل الدخول
if (isset($_SESSION['user_id'])) {
    header('Location: admin/index.php');
    exit;
}

// تضمين قاعدة البيانات والمصادقة
require_once 'includes/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

$error = '';

// ============================================
// ✅ التحقق من Rate Limiting
// ============================================
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
checkRateLimit($pdo, $ip);

// ============================================
// معالجة تسجيل الدخول (مع CSRF + Rate Limiting)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // ✅ التحقق من CSRF
    if (!verifyCSRFToken()) {
        $error = '❌ خطأ أمني: توكن غير صالح. يرجى تحديث الصفحة والمحاولة مرة أخرى.';
    } else {
        $login = trim($_POST['login'] ?? ''); // اسم المستخدم أو البريد الإلكتروني
        $password = trim($_POST['password'] ?? '');
        
        if (!empty($login) && !empty($password)) {
            try {
                // ✅ البحث عن المستخدم بالبريد الإلكتروني أو اسم المستخدم
                $stmt = $pdo->prepare("
                    SELECT * FROM users 
                    WHERE username = ? OR email = ?
                ");
                $stmt->execute([$login, $login]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $password_verified = password_verify($password, $user['password']);
                    
                    // ✅ للتوافق مع MD5 القديم
                    if (!$password_verified && $user['password'] === md5($password)) {
                        $new_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                        $updateStmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                        $updateStmt->execute([$new_hash, $user['id']]);
                        $password_verified = true;
                    }
                    
                    if ($password_verified) {
                        // ✅ تسجيل محاولة ناجحة
                        logLoginAttempt($pdo, $user['username'], true);
                        
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['user_fullname'] = $user['full_name'];
                        $_SESSION['user_role'] = $user['role'];
                        $_SESSION['system_name'] = SYSTEM_NAME;
                        $_SESSION['currency'] = SYSTEM_CURRENCY;
                        $_SESSION['language'] = SYSTEM_LANG;
                        $_SESSION['theme'] = THEME;
                        
                        // ✅ تجديد توكن CSRF
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        // التوجيه حسب الدور
                        if ($user['role'] === 'admin') {
                            if ($user['is_activated'] == 1 && $user['activation_expiry'] && strtotime($user['activation_expiry']) > time()) {
                                $_SESSION['activated'] = true;
                                $_SESSION['expiry'] = $user['activation_expiry'];
                                $_SESSION['days_left'] = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
                                header('Location: admin/index.php');
                                exit;
                            }
                            if ($user['trial_expiry'] && strtotime($user['trial_expiry']) > time()) {
                                $_SESSION['trial'] = true;
                                $_SESSION['expiry'] = $user['trial_expiry'];
                                $_SESSION['days_left'] = ceil((strtotime($user['trial_expiry']) - time()) / 86400);
                                header('Location: admin/index.php');
                                exit;
                            }
                            header('Location: admin/activate.php');
                            exit;
                        }
                        
                        if (in_array($user['role'], ['manager', 'cashier'])) {
                            if ($user['is_activated'] == 1 && $user['activation_expiry'] && strtotime($user['activation_expiry']) > time()) {
                                $_SESSION['activated'] = true;
                                $_SESSION['expiry'] = $user['activation_expiry'];
                                $_SESSION['days_left'] = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
                                header('Location: admin/index.php');
                                exit;
                            }
                            if ($user['trial_expiry'] && strtotime($user['trial_expiry']) > time()) {
                                $_SESSION['trial'] = true;
                                $_SESSION['expiry'] = $user['trial_expiry'];
                                $_SESSION['days_left'] = ceil((strtotime($user['trial_expiry']) - time()) / 86400);
                                header('Location: admin/index.php');
                                exit;
                            }
                            $error = '❌ النظام غير مفعل، يرجى التواصل مع المدير';
                        }
                        
                        if ($user['role'] === 'user') {
                            header('Location: points_portal.php');
                            exit;
                        }
                        
                    } else {
                        // ✅ تسجيل محاولة فاشلة
                        logLoginAttempt($pdo, $login, false);
                        $error = '❌ اسم المستخدم / البريد الإلكتروني أو كلمة المرور غير صحيحة';
                    }
                } else {
                    // ✅ تسجيل محاولة فاشلة
                    logLoginAttempt($pdo, $login, false);
                    $error = '❌ اسم المستخدم / البريد الإلكتروني أو كلمة المرور غير صحيحة';
                }
            } catch (PDOException $e) {
                $error = '❌ خطأ في الاتصال بقاعدة البيانات: ' . $e->getMessage();
            }
        } else {
            $error = '❌ الرجاء إدخال اسم المستخدم / البريد الإلكتروني وكلمة المرور';
        }
        
        // ✅ تجديد توكن CSRF بعد كل محاولة
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

// ✅ توليد توكن CSRF للصفحة
$csrf_token = generateCSRFToken();

$system_name = defined('SYSTEM_NAME') ? SYSTEM_NAME : 'نظام المبيعات';
$currency = defined('SYSTEM_CURRENCY') ? SYSTEM_CURRENCY : 'ريال';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $system_name; ?> - تسجيل الدخول</title>
    <link rel="icon" href="assets/images/favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Tahoma', 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .login-container {
            background: #ffffff;
            border-radius: 15px;
            padding: 40px;
            max-width: 420px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            animation: fadeInUp 0.5s ease;
        }
        @keyframes fadeInUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .logo { text-align: center; margin-bottom: 30px; }
        .logo img { max-width: 100px; height: auto; margin-bottom: 10px; }
        .logo h1 { font-size: 32px; font-weight: 900; color: #1a1a2e; letter-spacing: 1px; }
        .logo h1 span { color: #e74c3c; }
        .logo .subtitle { font-size: 13px; color: #999; margin-top: 3px; }
        .logo .store-name {
            display: inline-block;
            background: #f8f9fa;
            padding: 4px 18px;
            border-radius: 20px;
            font-size: 12px;
            color: #666;
            margin-top: 8px;
        }
        .form-group { margin-bottom: 18px; position: relative; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: #555; font-size: 14px; }
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            padding-right: 45px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
            background: #f8f9fa;
        }
        .form-group input:focus {
            border-color: #1a1a2e;
            outline: none;
            box-shadow: 0 0 0 3px rgba(26, 26, 46, 0.1);
            background: #ffffff;
        }
        .form-group .input-icon {
            position: absolute;
            right: 15px;
            top: 42px;
            color: #999;
        }
        .form-group .hint {
            font-size: 11px;
            color: #999;
            margin-top: 3px;
            display: block;
        }
        .btn-login {
            width: 100%;
            padding: 14px;
            background: #1a1a2e;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-login:hover {
            background: #2d2d4a;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(26, 26, 46, 0.3);
        }
        .btn-login:active { transform: scale(0.98); }
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
            text-align: center;
        }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .footer-text { text-align: center; margin-top: 20px; font-size: 12px; color: #999; }
        .footer-text a { color: #1a1a2e; text-decoration: none; }
        .footer-text a:hover { text-decoration: underline; }
        .system-info {
            text-align: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            font-size: 11px;
            color: #bbb;
        }
        .csrf-hidden { display: none; }
        @media (max-width: 480px) {
            .login-container { padding: 25px; }
            .logo h1 { font-size: 26px; }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <img src="assets/images/no-image.png" alt="Logo" onerror="this.style.display='none'">
            <h1>DIV<span>POINT</span></h1>
            <div class="subtitle">نقطة تطوير .. طور حياتك</div>
            <div class="store-name"><?php echo $system_name; ?></div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label>👤 اسم المستخدم أو البريد الإلكتروني</label>
                <input type="text" name="login" placeholder="اسم المستخدم أو البريد الإلكتروني" required autofocus>
                <span class="input-icon"><i class="fas fa-user"></i></span>
                <span class="hint">يمكنك استخدام اسم المستخدم أو البريد الإلكتروني</span>
            </div>
            <div class="form-group">
                <label>🔑 كلمة المرور</label>
                <input type="password" name="password" placeholder="أدخل كلمة المرور" required>
                <span class="input-icon"><i class="fas fa-lock"></i></span>
            </div>
            <button type="submit" class="btn-login">🚀 تسجيل الدخول</button>
        </form>
        
        <div class="footer-text">
            <a href="forgot_password.php">🔑 نسيت كلمة المرور؟</a>
        </div>
        <div class="system-info">
            <?php echo $system_name; ?> - الإصدار 2.0.0
        </div>
    </div>
</body>
</html>