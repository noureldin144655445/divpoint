<?php
/**
 * صفحة استعادة كلمة المرور - باستخدام البريد الإلكتروني + سؤال الأمان
 * المسار: forgot_password.php
 * ✅ دعم البريد الإلكتروني + سؤال الأمان
 */

session_start();
require_once 'includes/database.php';
require_once 'includes/functions.php';

$error = '';
$success = '';
$step = 'ask_email'; // ask_email | ask_security | reset_password | success
$user_data = null;

// ============================================
// ✅ الخطوة 1: إدخال البريد الإلكتروني
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '❌ الرجاء إدخال بريد إلكتروني صحيح';
    } else {
        $stmt = $pdo->prepare("
            SELECT id, username, full_name, email, security_question, security_answer 
            FROM users 
            WHERE email = ?
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user) {
            // ✅ التحقق من وجود سؤال أمان
            if (empty($user['security_question']) || empty($user['security_answer'])) {
                $error = '❌ لم يتم تعيين سؤال أمان لهذا الحساب. يرجى التواصل مع المدير.';
            } else {
                $_SESSION['reset_user_id'] = $user['id'];
                $_SESSION['reset_username'] = $user['username'];
                $_SESSION['reset_email'] = $user['email'];
                $_SESSION['reset_fullname'] = $user['full_name'];
                $_SESSION['reset_security_question'] = $user['security_question'];
                $_SESSION['reset_security_answer'] = $user['security_answer'];
                
                $step = 'ask_security';
                $user_data = $user;
                $success = '✅ تم العثور على الحساب. الرجاء الإجابة على سؤال الأمان.';
            }
        } else {
            $error = '❌ البريد الإلكتروني غير موجود في النظام';
        }
    }
}

// ============================================
// ✅ الخطوة 2: الإجابة على سؤال الأمان
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['security_answer'])) {
    $answer = trim($_POST['security_answer']);
    $user_id = $_SESSION['reset_user_id'] ?? 0;
    
    if (empty($answer)) {
        $error = '❌ الرجاء إدخال إجابة سؤال الأمان';
    } elseif ($user_id == 0) {
        $error = '❌ جلسة غير صالحة، يرجى المحاولة مرة أخرى';
        $step = 'ask_email';
    } else {
        // ✅ التحقق من الإجابة (مشفر)
        $stmt = $pdo->prepare("SELECT security_answer FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($answer, $user['security_answer'])) {
            $step = 'reset_password';
            $success = '✅ تم التحقق من هويتك بنجاح. قم بتعيين كلمة مرور جديدة.';
        } else {
            $error = '❌ إجابة سؤال الأمان غير صحيحة';
            
            // ✅ تسجيل محاولة فاشلة (اختياري)
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO login_attempts (username, ip_address, success) 
                    VALUES (?, ?, 0)
                ");
                $stmt->execute([
                    $_SESSION['reset_username'] ?? 'unknown',
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                ]);
            } catch (Exception $e) {
                // تجاهل
            }
        }
    }
}

// ============================================
// ✅ الخطوة 3: تعيين كلمة مرور جديدة
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['new_password']) && isset($_POST['confirm_password'])) {
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);
    $user_id = $_SESSION['reset_user_id'] ?? 0;
    
    if ($user_id == 0) {
        $error = '❌ جلسة غير صالحة، يرجى المحاولة مرة أخرى';
        $step = 'ask_email';
    } elseif (strlen($new_password) < 6) {
        $error = '❌ كلمة المرور يجب أن تكون 6 أحرف على الأقل';
    } elseif ($new_password !== $confirm_password) {
        $error = '❌ كلمة المرور غير متطابقة';
    } else {
        try {
            // ✅ تشفير كلمة المرور الجديدة
            $hashed_password = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);
            
            // ✅ تحديث كلمة المرور
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    password = ?,
                    password_changed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$hashed_password, $user_id]);
            
            // ✅ تسجيل محاولة ناجحة
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO login_attempts (username, ip_address, success) 
                    VALUES (?, ?, 1)
                ");
                $stmt->execute([
                    $_SESSION['reset_username'] ?? 'unknown',
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                ]);
            } catch (Exception $e) {
                // تجاهل
            }
            
            $step = 'success';
            $success = '✅ تم تغيير كلمة المرور بنجاح! يمكنك الآن تسجيل الدخول.';
            
            // ✅ تنظيف الجلسة
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_username']);
            unset($_SESSION['reset_email']);
            unset($_SESSION['reset_fullname']);
            unset($_SESSION['reset_security_question']);
            unset($_SESSION['reset_security_answer']);
            
        } catch (PDOException $e) {
            $error = '❌ حدث خطأ في قاعدة البيانات: ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ التحقق من وجود user_id في الجلسة
// ============================================
if (!isset($_SESSION['reset_user_id']) && $step != 'ask_email' && $step != 'success') {
    $step = 'ask_email';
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
            max-width: 500px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            animation: fadeInUp 0.5s ease;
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
        .btn-outline {
            background: transparent;
            color: #1a1a2e;
            border: 2px solid #1a1a2e;
        }
        .btn-outline:hover {
            background: #1a1a2e;
            color: #fff;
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
        .security-question-box {
            background: #fff3cd;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ffc107;
            margin-bottom: 20px;
        }
        .security-question-box .question {
            font-size: 16px;
            font-weight: bold;
            color: #856404;
            text-align: center;
        }
        .security-question-box .hint {
            font-size: 12px;
            color: #856404;
            text-align: center;
            margin-top: 5px;
        }
        .success-icon {
            font-size: 80px;
            color: #28a745;
            display: block;
            text-align: center;
            margin-bottom: 15px;
        }
        @media (max-width: 480px) {
            .container { padding: 25px; }
            .step-dot { width: 32px; height: 32px; font-size: 12px; }
            .step-line { width: 15px; }
            .step-label { font-size: 9px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <h1>DIV <span>POINT</span></h1>
            <div class="subtitle">نقطة تطوير .. طور حياتك</div>
        </div>

        <!-- ===== مؤشر الخطوات ===== -->
        <?php if ($step != 'success'): ?>
        <div class="step-indicator">
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'ask_email') ? 'active' : 'completed'; ?>">1</div>
                <span class="step-label <?php echo ($step == 'ask_email') ? 'active' : 'completed'; ?>">البريد</span>
            </div>
            <div class="step-line <?php echo ($step != 'ask_email') ? 'completed' : ''; ?>"></div>
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'ask_security') ? 'active' : (($step == 'reset_password') ? 'completed' : ''); ?>">
                    <?php echo ($step == 'reset_password') ? '✓' : '2'; ?>
                </div>
                <span class="step-label <?php echo ($step == 'ask_security') ? 'active' : (($step == 'reset_password') ? 'completed' : ''); ?>">
                    السؤال
                </span>
            </div>
            <div class="step-line <?php echo ($step == 'reset_password') ? 'completed' : ''; ?>"></div>
            <div class="step-item">
                <div class="step-dot <?php echo ($step == 'reset_password') ? 'active' : ''; ?>">3</div>
                <span class="step-label <?php echo ($step == 'reset_password') ? 'active' : ''; ?>">تغيير</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- ===== Title ===== -->
        <h2><?php 
            if ($step == 'ask_email') echo '🔑 استعادة كلمة المرور';
            elseif ($step == 'ask_security') echo '❓ سؤال الأمان';
            elseif ($step == 'reset_password') echo '🔐 كلمة مرور جديدة';
            elseif ($step == 'success') echo '✅ تم التغيير بنجاح';
        ?></h2>
        <div class="subtitle-text">
            <?php 
            if ($step == 'ask_email') echo 'أدخل بريدك الإلكتروني للتحقق من هويتك';
            elseif ($step == 'ask_security') echo 'أجب على سؤال الأمان لتأكيد هويتك';
            elseif ($step == 'reset_password') echo 'أدخل كلمة مرور قوية جديدة';
            elseif ($step == 'success') echo 'تم تغيير كلمة المرور بنجاح';
            ?>
        </div>

        <!-- ===== رسائل التنبيه ===== -->
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success && $step != 'success'): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- المحتوى حسب الخطوة -->
        <!-- ========================================== -->
        <?php if ($step != 'success'): ?>

            <!-- ===== الخطوة 1: إدخال البريد الإلكتروني ===== -->
            <?php if ($step == 'ask_email'): ?>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>📧 البريد الإلكتروني</label>
                        <input type="email" name="email" placeholder="أدخل بريدك الإلكتروني" required autofocus>
                        <div class="hint">سيتم إرسال رابط إعادة التعيين إلى هذا البريد</div>
                    </div>
                    <button type="submit" class="btn">📝 التحقق من البريد</button>
                </form>
            <?php endif; ?>

            <!-- ===== الخطوة 2: سؤال الأمان ===== -->
            <?php if ($step == 'ask_security'): ?>
                <div class="user-info">
                    👋 مرحباً <strong><?php echo htmlspecialchars($_SESSION['reset_fullname'] ?? $_SESSION['reset_username']); ?></strong>
                    <br>
                    <small style="color:#999;">قم بالإجابة على سؤال الأمان لتأكيد هويتك</small>
                </div>
                
                <div class="security-question-box">
                    <div class="question">❓ <?php echo htmlspecialchars($_SESSION['reset_security_question'] ?? 'سؤال الأمان'); ?></div>
                    <div class="hint">أدخل إجابة هذا السؤال كما حددتها عند التسجيل</div>
                </div>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label>🔑 الإجابة</label>
                        <input type="text" name="security_answer" placeholder="أدخل إجابة سؤال الأمان" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-success">✅ التحقق</button>
                </form>
                
                <div class="back-link">
                    <a href="forgot_password.php">← العودة للبداية</a>
                </div>
            <?php endif; ?>

            <!-- ===== الخطوة 3: تعيين كلمة مرور جديدة ===== -->
            <?php if ($step == 'reset_password'): ?>
                <div class="alert alert-info">
                    👋 <strong><?php echo htmlspecialchars($_SESSION['reset_fullname'] ?? $_SESSION['reset_username']); ?></strong>
                    <br>قم بإدخال كلمة مرور جديدة لحسابك
                </div>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label>🔐 كلمة المرور الجديدة</label>
                        <input type="password" name="new_password" placeholder="أدخل كلمة المرور الجديدة" required minlength="6">
                        <div class="hint">يجب أن تكون 6 أحرف على الأقل</div>
                    </div>
                    <div class="form-group">
                        <label>✅ تأكيد كلمة المرور</label>
                        <input type="password" name="confirm_password" placeholder="أعد إدخال كلمة المرور" required>
                    </div>
                    <button type="submit" class="btn btn-success">✅ تغيير كلمة المرور</button>
                </form>
                
                <div class="back-link">
                    <a href="forgot_password.php">← العودة للبداية</a>
                </div>
            <?php endif; ?>

            <!-- ===== رابط العودة ===== -->
            <?php if ($step != 'success' && $step != 'ask_email'): ?>
                <div class="back-link">
                    <a href="index.php">← العودة إلى تسجيل الدخول</a>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- ===== صفحة النجاح ===== -->
            <div style="text-align:center;padding:20px 0;">
                <span class="success-icon">✅</span>
                <h3 style="color:#1a1a2e;margin-bottom:10px;">تم تغيير كلمة المرور</h3>
                <p style="color:#666;margin-bottom:20px;">يمكنك الآن تسجيل الدخول باستخدام كلمة المرور الجديدة</p>
                <a href="index.php" class="btn btn-success" style="display:inline-block;width:auto;padding:12px 40px;text-decoration:none;">
                    🚀 تسجيل الدخول الآن
                </a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>