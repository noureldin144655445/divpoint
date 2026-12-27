<?php
/**
 * صفحة استعادة كلمة المرور - عرض جميع الأرقام السرية
 * المسار: reset_password.php
 */

session_start();
require_once 'includes/database.php';

// ============================================
// ✅ التأكد من وجود جدول password_history (إنشاء تلقائي)
// ============================================
function ensurePasswordHistoryTable($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'password_history'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `password_history` (
                    `id` INT PRIMARY KEY AUTO_INCREMENT,
                    `user_id` INT NOT NULL,
                    `password_hash` VARCHAR(255) NOT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $pdo->exec("CREATE INDEX idx_user_id ON password_history(user_id)");
            return true;
        }
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// ✅ تنفيذ إنشاء الجدول إذا لم يكن موجوداً
ensurePasswordHistoryTable($pdo);

// ============================================
// المتغيرات العامة
// ============================================
$error = '';
$success = '';
$step = 'ask_username';
$user = null;
$password_history = [];

// ============================================
// دالة تسجيل محاولات إعادة التعيين
// ============================================
function logResetAttempt($pdo, $userId, $type, $ip, $success, $reason = null) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'password_reset_attempts'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `password_reset_attempts` (
                    `id` INT PRIMARY KEY AUTO_INCREMENT,
                    `user_id` INT NULL,
                    `attempt_type` VARCHAR(50) NOT NULL,
                    `ip_address` VARCHAR(50) NULL,
                    `user_agent` VARCHAR(255) NULL,
                    `success` TINYINT(1) DEFAULT 0,
                    `failure_reason` VARCHAR(255) NULL,
                    `attempt_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }
        
        $stmt = $pdo->prepare("INSERT INTO password_reset_attempts 
            (user_id, attempt_type, ip_address, user_agent, success, failure_reason) 
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $userId,
            $type,
            $ip,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            $success ? 1 : 0,
            $reason
        ]);
    } catch (Exception $e) {
        // تجاهل الأخطاء في التسجيل
    }
}

// ============================================
// الخطوة 1: إدخال اسم المستخدم
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['username'])) {
    $username = trim($_POST['username']);
    
    if (empty($username)) {
        $error = '❌ الرجاء إدخال اسم المستخدم';
    } else {
        $stmt = $pdo->prepare("SELECT 
            id, username, full_name, password, is_activated, activation_expiry, trial_expiry, role
            FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user) {
            // ✅ جلب الأرقام السرية السابقة
            try {
                $stmt = $pdo->prepare("
                    SELECT id, password_hash, created_at 
                    FROM password_history 
                    WHERE user_id = ? 
                    ORDER BY id DESC
                ");
                $stmt->execute([$user['id']]);
                $password_history = $stmt->fetchAll();
            } catch (Exception $e) {
                $password_history = [];
            }
            
            // ✅✅✅ إنشاء قائمة بجميع الأرقام السرية ✅✅✅
            $all_passwords = [];
            
            // ✅ 1. إضافة كلمة المرور الحالية كأول عنصر (الأحدث)
            $all_passwords[] = [
                'id' => 0,
                'password_hash' => $user['password'],
                'created_at' => date('Y-m-d H:i:s'),
                'is_current' => true,
                'label' => '🔵 الرقم السري الحالي'
            ];
            
            // ✅ 2. إضافة الأرقام السرية السابقة
            $counter = 0;
            foreach ($password_history as $pwd) {
                $counter++;
                $all_passwords[] = [
                    'id' => $pwd['id'],
                    'password_hash' => $pwd['password_hash'],
                    'created_at' => $pwd['created_at'],
                    'is_current' => false,
                    'label' => '🔄 رقم سري سابق #' . $counter
                ];
            }
            
            // تخزين البيانات في الجلسة
            $_SESSION['reset_user_id'] = $user['id'];
            $_SESSION['reset_username'] = $user['username'];
            $_SESSION['reset_fullname'] = $user['full_name'];
            $_SESSION['reset_all_passwords'] = $all_passwords;
            $_SESSION['reset_current_password'] = $user['password'];
            
            $step = 'show_history';
            logResetAttempt($pdo, $user['id'], 'view_history', $_SERVER['REMOTE_ADDR'], 1);
            
        } else {
            $error = '❌ اسم المستخدم غير موجود';
            logResetAttempt($pdo, null, 'view_history', $_SERVER['REMOTE_ADDR'], 0, 'User not found');
        }
    }
}

// ============================================
// الخطوة 2: اختيار رقم سري من التاريخ
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['use_password'])) {
    $password_id = intval($_POST['password_id']);
    $userId = $_SESSION['reset_user_id'] ?? null;
    
    if (empty($userId)) {
        $error = '❌ جلسة غير صالحة، يرجى المحاولة مرة أخرى';
        $step = 'ask_username';
    } else {
        if ($password_id == 0) {
            // ✅ استخدام كلمة المرور الحالية
            $step = 'success';
            $success = '✅ يمكنك تسجيل الدخول باستخدام كلمة المرور الحالية.';
            
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_username']);
            unset($_SESSION['reset_fullname']);
            unset($_SESSION['reset_all_passwords']);
            unset($_SESSION['reset_current_password']);
            
        } else {
            // ✅ جلب الرقم السري المختار من التاريخ
            try {
                $stmt = $pdo->prepare("
                    SELECT password_hash FROM password_history 
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([$password_id, $userId]);
                $selected_password = $stmt->fetch();
                
                if ($selected_password) {
                    // ✅ تحديث كلمة المرور
                    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->execute([$selected_password['password_hash'], $userId]);
                    
                    logResetAttempt($pdo, $userId, 'restore_old_password', $_SERVER['REMOTE_ADDR'], 1, 'Restored old password');
                    
                    $step = 'success';
                    $success = '✅ تم استعادة الرقم السري القديم بنجاح! يمكنك الآن تسجيل الدخول.';
                    
                    unset($_SESSION['reset_user_id']);
                    unset($_SESSION['reset_username']);
                    unset($_SESSION['reset_fullname']);
                    unset($_SESSION['reset_all_passwords']);
                    unset($_SESSION['reset_current_password']);
                    
                } else {
                    $error = '❌ الرقم السري غير موجود';
                    logResetAttempt($pdo, $userId, 'restore_old_password', $_SERVER['REMOTE_ADDR'], 0, 'Password not found');
                }
            } catch (Exception $e) {
                $error = '❌ حدث خطأ: ' . $e->getMessage();
            }
        }
    }
}

// ============================================
// الخطوة 3: إعادة تعيين كلمة مرور جديدة
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['new_password']) && isset($_POST['confirm_password'])) {
    $newPassword = trim($_POST['new_password']);
    $confirmPassword = trim($_POST['confirm_password']);
    $userId = $_SESSION['reset_user_id'] ?? 0;
    
    $errors = [];
    if (strlen($newPassword) < 6) {
        $errors[] = '6 أحرف على الأقل';
    }
    if (preg_match('/[0-9]/', $newPassword) === 0) {
        $errors[] = 'رقم واحد على الأقل';
    }
    if (preg_match('/[A-Za-z]/', $newPassword) === 0) {
        $errors[] = 'حرف واحد على الأقل';
    }
    
    if (empty($userId)) {
        $error = '❌ جلسة غير صالحة، يرجى المحاولة مرة أخرى';
        $step = 'ask_username';
    } elseif (!empty($errors)) {
        $error = '❌ كلمة المرور يجب أن تحتوي على: ' . implode('، ', $errors);
    } elseif ($newPassword !== $confirmPassword) {
        $error = '❌ كلمة المرور غير متطابقة.';
    } else {
        try {
            $hashedPassword = md5($newPassword);
            
            // حفظ كلمة المرور القديمة في سجل التاريخ
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $old_password = $stmt->fetchColumn();
            
            if ($old_password) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)");
                    $stmt->execute([$userId, $old_password]);
                } catch (Exception $e) {
                    // تجاهل
                }
            }
            
            // تحديث كلمة المرور
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashedPassword, $userId]);
            
            logResetAttempt($pdo, $userId, 'reset_password', $_SERVER['REMOTE_ADDR'], 1, 'Password reset successful');
            
            $success = '✅ تم تغيير كلمة المرور بنجاح! يمكنك الآن تسجيل الدخول.';
            $step = 'success';
            
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_username']);
            unset($_SESSION['reset_fullname']);
            unset($_SESSION['reset_all_passwords']);
            unset($_SESSION['reset_current_password']);
            
        } catch (PDOException $e) {
            $error = '❌ حدث خطأ في قاعدة البيانات: ' . $e->getMessage();
            logResetAttempt($pdo, $userId, 'reset_password', $_SERVER['REMOTE_ADDR'], 0, 'Database error: ' . $e->getMessage());
        }
    }
}

// ============================================
// التحقق من وجود user_id في الجلسة
// ============================================
if (!isset($_SESSION['reset_user_id']) && $step != 'ask_username' && $step != 'success') {
    $step = 'ask_username';
    $error = '⚠️ يرجى البدء من البداية';
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استعادة كلمة المرور</title>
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
        .container {
            background: #ffffff;
            border-radius: 15px;
            padding: 40px;
            max-width: 550px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            animation: fadeInUp 0.5s ease;
            position: relative;
            overflow: hidden;
        }
        .container::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(to left, #1a1a2e, #e74c3c);
        }
        @keyframes fadeInUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .logo { text-align: center; margin-bottom: 20px; }
        .logo h1 {
            font-size: 28px;
            font-weight: 900;
            color: #1a1a2e;
            letter-spacing: 1px;
        }
        .logo h1 span { color: #e74c3c; }
        .logo .subtitle {
            font-size: 13px;
            color: #999;
            margin-top: 3px;
        }
        h2 {
            text-align: center;
            color: #1a1a2e;
            font-size: 22px;
            margin-bottom: 5px;
        }
        .subtitle-text {
            text-align: center;
            color: #666;
            margin-bottom: 25px;
            font-size: 14px;
        }
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-bottom: 25px;
            padding: 10px 0;
        }
        .step-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }
        .step-dot {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #999;
            transition: all 0.5s;
            font-size: 14px;
            border: 2px solid transparent;
        }
        .step-dot.active {
            background: #1a1a2e;
            color: #fff;
            border-color: #1a1a2e;
            transform: scale(1.1);
        }
        .step-dot.completed {
            background: #28a745;
            color: #fff;
            border-color: #28a745;
        }
        .step-label {
            font-size: 10px;
            color: #999;
            transition: all 0.3s;
        }
        .step-label.active { color: #1a1a2e; font-weight: bold; }
        .step-label.completed { color: #28a745; }
        .step-line {
            width: 30px;
            height: 2px;
            background: #e9ecef;
            align-self: center;
            margin-bottom: 20px;
        }
        .step-line.completed { background: #28a745; }
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-weight: bold;
            margin-bottom: 5px;
            color: #555;
            font-size: 14px;
        }
        .form-group input {
            width: 100%;
            padding: 12px 15px;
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
        .form-group .hint {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }
        .btn {
            width: 100%;
            padding: 14px;
            background: #1a1a2e;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn:hover {
            background: #2d2d4a;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(26, 26, 46, 0.3);
        }
        .btn:active { transform: scale(0.98); }
        .btn-success {
            background: #28a745;
        }
        .btn-success:hover {
            background: #218838;
        }
        .btn-danger {
            background: #dc3545;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        .btn-outline {
            background: transparent;
            color: #1a1a2e;
            border: 2px solid #1a1a2e;
        }
        .btn-outline:hover {
            background: #1a1a2e;
            color: #fff;
        }
        .btn-sm {
            padding: 8px 15px;
            font-size: 13px;
            width: auto;
        }
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
            text-align: center;
            animation: slideDown 0.3s ease;
        }
        @keyframes slideDown {
            from { transform: translateY(-10px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .back-link {
            text-align: center;
            margin-top: 15px;
        }
        .back-link a {
            color: #1a1a2e;
            text-decoration: none;
            font-size: 14px;
            transition: all 0.3s;
        }
        .back-link a:hover {
            text-decoration: underline;
            color: #e74c3c;
        }
        .user-info {
            background: #f8f9fa;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
            border: 1px solid #e9ecef;
        }
        .user-info strong {
            color: #1a1a2e;
        }
        
        /* ===== قائمة الأرقام السرية ===== */
        .password-list {
            margin: 15px 0 20px;
            max-height: 350px;
            overflow-y: auto;
        }
        .password-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 18px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s;
            background: #f8f9fa;
        }
        .password-item:hover {
            border-color: #1a1a2e;
            background: #f0f0f0;
        }
        .password-item.current {
            border-color: #28a745;
            background: #d4edda;
            border-width: 2px;
        }
        .password-item .password-info {
            flex: 1;
        }
        .password-item .password-label {
            font-size: 14px;
            font-weight: bold;
            color: #1a1a2e;
        }
        .password-item .password-date {
            font-size: 12px;
            color: #999;
        }
        .password-item .btn-use {
            padding: 8px 20px;
            font-size: 13px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            background: #1a1a2e;
            color: #fff;
            font-weight: bold;
        }
        .password-item .btn-use:hover {
            background: #2d2d4a;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .password-item .btn-use.current-btn {
            background: #28a745;
        }
        .password-item .btn-use.current-btn:hover {
            background: #218838;
        }
        .password-item .current-badge {
            background: #28a745;
            color: #fff;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            display: inline-block;
        }
        .divider {
            display: flex;
            align-items: center;
            margin: 20px 0;
        }
        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e9ecef;
        }
        .divider span {
            padding: 0 15px;
            color: #999;
            font-size: 13px;
        }
        .no-passwords {
            text-align: center;
            padding: 30px;
            color: #999;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px dashed #ddd;
        }
        .no-passwords i {
            font-size: 48px;
            display: block;
            margin-bottom: 10px;
            color: #ddd;
        }
        
        @media (max-width: 480px) {
            .container { padding: 25px; }
            .step-dot { width: 32px; height: 32px; font-size: 12px; }
            .step-line { width: 15px; }
            .step-label { font-size: 9px; }
            .password-item { flex-direction: column; gap: 10px; text-align: center; }
            .password-item .btn-use { width: 100%; }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- ========================================== -->
        <!-- Header -->
        <!-- ========================================== -->
        <div class="logo">
            <h1>DIV <span>POINT</span></h1>
            <div class="subtitle">نقطة تطوير .. طور حياتك</div>
        </div>

        <!-- ========================================== -->
        <!-- مؤشر الخطوات -->
        <!-- ========================================== -->
        <?php if ($step != 'success'): ?>
        <div class="step-indicator">
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'ask_username') ? 'active' : 'completed'; ?>">1</div>
                <span class="step-label <?php echo ($step == 'ask_username') ? 'active' : 'completed'; ?>">المستخدم</span>
            </div>
            <div class="step-line <?php echo ($step != 'ask_username') ? 'completed' : ''; ?>"></div>
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'show_history') ? 'active' : (($step == 'reset_password') ? 'completed' : ''); ?>">
                    <?php echo ($step == 'reset_password') ? '✓' : '2'; ?>
                </div>
                <span class="step-label <?php echo ($step == 'show_history') ? 'active' : (($step == 'reset_password') ? 'completed' : ''); ?>">
                    الأرقام السرية
                </span>
            </div>
            <div class="step-line <?php echo ($step == 'reset_password') ? 'completed' : ''; ?>"></div>
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'reset_password') ? 'active' : ''; ?>">3</div>
                <span class="step-label <?php echo ($step == 'reset_password') ? 'active' : ''; ?>">تغيير</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- Title -->
        <!-- ========================================== -->
        <h2><?php 
            if ($step == 'ask_username') echo '🔑 استعادة كلمة المرور';
            elseif ($step == 'show_history') echo '📋 الأرقام السرية السابقة';
            elseif ($step == 'reset_password') echo '🔐 كلمة مرور جديدة';
            elseif ($step == 'success') echo '✅ تم التغيير بنجاح';
        ?></h2>
        <div class="subtitle-text">
            <?php 
            if ($step == 'ask_username') echo 'أدخل اسم المستخدم لعرض جميع الأرقام السرية السابقة';
            elseif ($step == 'show_history') echo 'اختر أحد الأرقام السرية السابقة أو أنشئ رقم سري جديد';
            elseif ($step == 'reset_password') echo 'أدخل كلمة مرور قوية جديدة';
            elseif ($step == 'success') echo 'تم تغيير كلمة المرور بنجاح';
            ?>
        </div>

        <!-- ========================================== -->
        <!-- رسائل التنبيه -->
        <!-- ========================================== -->
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- المحتوى حسب الخطوة -->
        <!-- ========================================== -->
        <?php if ($step != 'success'): ?>

            <!-- ========================================== -->
            <!-- الخطوة 1: إدخال اسم المستخدم -->
            <!-- ========================================== -->
            <?php if ($step == 'ask_username'): ?>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>👤 اسم المستخدم</label>
                        <input type="text" name="username" placeholder="أدخل اسم المستخدم" required autofocus>
                        <div class="hint">سيتم عرض جميع الأرقام السرية التي قمت بإنشائها سابقاً</div>
                    </div>
                    <button type="submit" class="btn">📝 عرض الأرقام السرية</button>
                </form>
            <?php endif; ?>

            <!-- ========================================== -->
            <!-- الخطوة 2: عرض جميع الأرقام السرية -->
            <!-- ========================================== -->
            <?php if ($step == 'show_history'): ?>
                <div class="user-info">
                    👋 مرحباً <strong><?php echo htmlspecialchars($_SESSION['reset_fullname'] ?? $_SESSION['reset_username']); ?></strong>
                    <br>
                    <small style="color:#999;">اختر أحد الأرقام السرية السابقة</small>
                </div>
                
                <?php 
                $passwords = $_SESSION['reset_all_passwords'] ?? [];
                $has_passwords = count($passwords) > 0;
                ?>
                
                <?php if ($has_passwords): ?>
                    <div class="password-list">
                        <?php foreach ($passwords as $pwd): 
                            $is_current = isset($pwd['is_current']) && $pwd['is_current'] === true;
                            $date = $pwd['created_at'] ?? date('Y-m-d H:i:s');
                            $label = $pwd['label'] ?? ($is_current ? '🔵 الرقم السري الحالي' : '🔄 رقم سري سابق');
                        ?>
                            <div class="password-item <?php echo $is_current ? 'current' : ''; ?>">
                                <div class="password-info">
                                    <div class="password-label">
                                        <?php echo $label; ?>
                                        <?php if ($is_current): ?>
                                            <span class="current-badge">✅ الحالي</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="password-date">📅 <?php echo date('Y-m-d H:i', strtotime($date)); ?></div>
                                    <?php if ($is_current): ?>
                                        <div style="font-size:12px;color:#28a745;margin-top:3px;">
                                            <i class="fas fa-check-circle"></i> هذا هو الرقم السري المعتمد حالياً
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="use_password" value="1">
                                    <input type="hidden" name="password_id" value="<?php echo $pwd['id'] ?? 0; ?>">
                                    <button type="submit" class="btn-use <?php echo $is_current ? 'current-btn' : ''; ?>">
                                        <?php echo $is_current ? '✅ استخدام الحالي' : '🔄 استعادة'; ?>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-passwords">
                        <i class="fas fa-history"></i>
                        <p>لا توجد أرقام سرية سابقة</p>
                        <p style="font-size:12px;color:#ccc;">يمكنك إنشاء رقم سري جديد</p>
                    </div>
                <?php endif; ?>
                
                <div class="divider">
                    <span>أو</span>
                </div>
                
                <div style="text-align:center;margin:10px 0;">
                    <a href="?step=reset_password" class="btn btn-success" style="display:inline-block;width:auto;padding:12px 30px;text-decoration:none;">
                        ✨ إنشاء رقم سري جديد
                    </a>
                </div>
                
                <div class="back-link">
                    <a href="?step=ask_username">← العودة لاسم المستخدم</a>
                </div>
            <?php endif; ?>

            <!-- ========================================== -->
            <!-- الخطوة 3: إعادة تعيين كلمة مرور جديدة -->
            <!-- ========================================== -->
            <?php if ($step == 'reset_password'): ?>
                <div class="alert alert-info">
                    👋 <strong><?php echo htmlspecialchars($_SESSION['reset_fullname'] ?? $_SESSION['reset_username']); ?></strong>
                    <br>قم بإدخال كلمة مرور جديدة لحسابك
                </div>
                
                <form method="POST" action="" onsubmit="return validatePassword()">
                    <div class="form-group">
                        <label>🔐 كلمة المرور الجديدة</label>
                        <input type="password" id="new_password" name="new_password" 
                               placeholder="أدخل كلمة المرور الجديدة" required minlength="6" 
                               onkeyup="checkPasswordStrength(this.value)">
                        <div class="password-strength" id="strengthBar"></div>
                        <ul class="requirements" id="requirements">
                            <li id="req_length" class="invalid">6 أحرف على الأقل</li>
                            <li id="req_number" class="invalid">رقم واحد على الأقل</li>
                            <li id="req_letter" class="invalid">حرف واحد على الأقل</li>
                        </ul>
                    </div>
                    <div class="form-group">
                        <label>✅ تأكيد كلمة المرور</label>
                        <input type="password" id="confirm_password" name="confirm_password" 
                               placeholder="أعد إدخال كلمة المرور" required>
                    </div>
                    <button type="submit" class="btn btn-success">✅ تغيير كلمة المرور</button>
                </form>
                
                <div class="back-link" style="margin-top:10px;">
                    <a href="?step=show_history">← العودة للأرقام السرية السابقة</a>
                </div>
            <?php endif; ?>

            <!-- ========================================== -->
            <!-- رابط العودة -->
            <!-- ========================================== -->
            <?php if ($step != 'success' && $step != 'ask_username'): ?>
                <div class="back-link">
                    <a href="index.php">← العودة إلى تسجيل الدخول</a>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- ========================================== -->
            <!-- صفحة النجاح -->
            <!-- ========================================== -->
            <div style="text-align:center;padding:20px 0;">
                <div style="font-size:80px;color:#28a745;margin-bottom:20px;">✅</div>
                <h3 style="color:#1a1a2e;margin-bottom:10px;">تم تغيير كلمة المرور</h3>
                <p style="color:#666;margin-bottom:20px;">يمكنك الآن تسجيل الدخول باستخدام كلمة المرور الجديدة</p>
                <a href="index.php" class="btn btn-success" style="display:inline-block;width:auto;padding:12px 40px;text-decoration:none;">
                    🚀 تسجيل الدخول الآن
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========================================== -->
    <!-- JavaScript -->
    <!-- ========================================== -->
    <script>
        // ============================================
        // التحقق من قوة كلمة المرور
        // ============================================
        function checkPasswordStrength(password) {
            const requirements = {
                length: password.length >= 6,
                number: /[0-9]/.test(password),
                letter: /[A-Za-z]/.test(password)
            };
            
            document.getElementById('req_length').className = requirements.length ? 'valid' : 'invalid';
            document.getElementById('req_length').textContent = requirements.length ? '6 أحرف على الأقل ✓' : '6 أحرف على الأقل ✗';
            
            document.getElementById('req_number').className = requirements.number ? 'valid' : 'invalid';
            document.getElementById('req_number').textContent = requirements.number ? 'رقم واحد على الأقل ✓' : 'رقم واحد على الأقل ✗';
            
            document.getElementById('req_letter').className = requirements.letter ? 'valid' : 'invalid';
            document.getElementById('req_letter').textContent = requirements.letter ? 'حرف واحد على الأقل ✓' : 'حرف واحد على الأقل ✗';
            
            const strength = Object.values(requirements).filter(Boolean).length;
            const bar = document.getElementById('strengthBar');
            bar.className = 'password-strength';
            if (strength === 0) bar.style.width = '0%';
            else if (strength === 1) { bar.classList.add('weak'); }
            else if (strength === 2) { bar.classList.add('medium'); }
            else if (strength === 3) { bar.classList.add('strong'); }
        }

        // ============================================
        // التحقق من تطابق كلمة المرور
        // ============================================
        function validatePassword() {
            const password = document.getElementById('new_password');
            const confirm = document.getElementById('confirm_password');
            
            if (password.value !== confirm.value) {
                alert('❌ كلمة المرور غير متطابقة!');
                confirm.focus();
                return false;
            }
            
            if (password.value.length < 6) {
                alert('❌ كلمة المرور يجب أن تكون 6 أحرف على الأقل!');
                password.focus();
                return false;
            }
            
            if (!/[0-9]/.test(password.value)) {
                alert('❌ كلمة المرور يجب أن تحتوي على رقم واحد على الأقل!');
                password.focus();
                return false;
            }
            
            if (!/[A-Za-z]/.test(password.value)) {
                alert('❌ كلمة المرور يجب أن تحتوي على حرف واحد على الأقل!');
                password.focus();
                return false;
            }
            
            return true;
        }
    </script>
</body>
</html>