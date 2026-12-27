<?php
/**
 * صفحة إنشاء حساب جديد - كاملة
 * المسار: store/register.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$error = '';
$success = '';

// إذا كان العميل مسجل دخول بالفعل
if (isset($_SESSION['store_customer_id'])) {
    header('Location: index.php');
    exit;
}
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
// معالجة تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? 'register';
    
    // ===== إنشاء حساب جديد =====
    if ($action == 'register') {
        $name = trim($_POST['name']);
        $phone = trim($_POST['phone']);
        $address = trim($_POST['address']);
        $secret = trim($_POST['secret']);
        $confirm_secret = trim($_POST['confirm_secret']);
        $security_question = trim($_POST['security_question']);
        $security_answer = trim($_POST['security_answer']);
        
        // التحقق من البيانات
        $errors = [];
        if (empty($name)) $errors[] = 'الاسم مطلوب';
        if (empty($phone)) $errors[] = 'رقم الهاتف مطلوب';
        if (strlen($secret) < 4) $errors[] = 'الرقم السري يجب أن يكون 4 أرقام على الأقل';
        if ($secret !== $confirm_secret) $errors[] = 'الرقم السري غير متطابق';
        if (empty($security_question)) $errors[] = 'سؤال الأمان مطلوب';
        if (empty($security_answer)) $errors[] = 'إجابة سؤال الأمان مطلوبة';
        
        // التحقق من عدم وجود رقم الهاتف مسبقاً
        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ?");
            $stmt->execute([$phone]);
            if ($stmt->fetch()) {
                $errors[] = 'رقم الهاتف مسجل مسبقاً. الرجاء تسجيل الدخول.';
            }
        }
        
        if (!empty($errors)) {
            $error = '❌ ' . implode('<br>', $errors);
        } else {
            try {
                $pdo->beginTransaction();
                
                // ✅ إنشاء العميل
                $stmt = $pdo->prepare("INSERT INTO customers (name, phone, address, points) VALUES (?, ?, ?, 0)");
                $stmt->execute([$name, $phone, $address]);
                $customer_id = $pdo->lastInsertId();
                
                // ✅ إنشاء الرقم السري مع سؤال الأمان
                $hashed_secret = password_hash($secret, PASSWORD_BCRYPT, ['cost' => 12]);
                $hashed_answer = password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]);
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                
                $stmt = $pdo->prepare("
                    INSERT INTO customer_secrets 
                    (customer_id, secret_code, security_question, security_answer, created_ip) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$customer_id, $hashed_secret, $security_question, $hashed_answer, $ip]);
                
                // ✅ تسجيل الدخول تلقائياً
                $_SESSION['store_customer_id'] = $customer_id;
                $_SESSION['store_customer_name'] = $name;
                $_SESSION['store_customer_phone'] = $phone;
                $_SESSION['store_security_question'] = $security_question;
                
                $pdo->commit();
                
                $success = '✅ تم إنشاء الحساب بنجاح! جاري تحويلك للمتجر...';
                echo '<meta http-equiv="refresh" content="2;url=index.php">';
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = '❌ حدث خطأ: ' . $e->getMessage();
            }
        }
    }
}


?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إنشاء حساب جديد - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .auth-container {
            max-width: 500px;
            margin: 40px auto;
            background: #fff;
            border-radius: 16px;
            padding: 35px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e9ecef;
        }
        .auth-container h2 {
            text-align: center;
            color: #1a1a2e;
            margin-bottom: 5px;
        }
        .auth-container .subtitle {
            text-align: center;
            color: #6c757d;
            font-size: 14px;
            margin-bottom: 25px;
        }
        .auth-container .form-group {
            margin-bottom: 15px;
        }
        .auth-container .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #495057;
            font-size: 14px;
        }
        .auth-container .form-group input,
        .auth-container .form-group select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
        }
        .auth-container .form-group input:focus,
        .auth-container .form-group select:focus {
            border-color: #1a1a2e;
            outline: none;
            box-shadow: 0 0 0 3px rgba(26,26,46,0.1);
        }
        .auth-container .form-group .hint {
            font-size: 12px;
            color: #6c757d;
            margin-top: 3px;
        }
        .auth-container .btn {
            width: 100%;
            padding: 12px;
            font-size: 16px;
        }
        .auth-container .btn-primary {
            background: #1a1a2e;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .auth-container .btn-primary:hover {
            background: #2d2d4a;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .auth-container .auth-links {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
            color: #6c757d;
        }
        .auth-container .auth-links a {
            color: #1a1a2e;
            font-weight: 600;
            text-decoration: none;
        }
        .auth-container .auth-links a:hover {
            text-decoration: underline;
        }
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
            text-align: center;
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
        .security-box {
            background: #fff3cd;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ffc107;
            margin: 15px 0;
        }
        .security-box .hint {
            color: #856404;
            font-size: 13px;
        }
        .back-to-store {
            text-align: center;
            margin-top: 15px;
        }
        .back-to-store a {
            color: #6c757d;
            font-size: 13px;
            text-decoration: none;
        }
        .back-to-store a:hover {
            color: #1a1a2e;
            text-decoration: underline;
        }
        @media (max-width: 480px) {
            .auth-container { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="store-container">
        <div class="auth-container">
            <h2>🛒 إنشاء حساب جديد</h2>
            <div class="subtitle">سجل الآن لتتمكن من الشراء ومتابعة نقاطك</div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="action" value="register">
                
                <div class="form-group">
                    <label>👤 الاسم الكامل *</label>
                    <input type="text" name="name" placeholder="أدخل اسمك الكامل" required>
                </div>
                
                <div class="form-group">
                    <label>📱 رقم الهاتف *</label>
                    <input type="text" name="phone" placeholder="مثال: 0501234567" required>
                    <div class="hint">سيستخدم هذا الرقم لتسجيل الدخول واستعادة كلمة المرور</div>
                </div>
                
                <div class="form-group">
                    <label>📍 العنوان</label>
                    <input type="text" name="address" placeholder="أدخل عنوانك">
                </div>
                
                <hr style="border-color:#e9ecef;margin:15px 0;">
                
                <div class="security-box">
                    <div class="hint"><strong>🔐 معلومات الأمان</strong><br>ستستخدم هذه المعلومات لتسجيل الدخول واستعادة كلمة المرور</div>
                </div>
                
                <div class="form-group">
                    <label>🔑 الرقم السري *</label>
                    <input type="password" name="secret" placeholder="4 أرقام على الأقل" required minlength="4" maxlength="10">
                    <div class="hint">استخدم أرقاماً فقط (4-10 أرقام)</div>
                </div>
                
                <div class="form-group">
                    <label>🔄 تأكيد الرقم السري *</label>
                    <input type="password" name="confirm_secret" placeholder="أعد كتابة الرقم السري" required>
                </div>
                
                <div class="form-group">
                    <label>❓ سؤال الأمان *</label>
                    <select name="security_question" required>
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
                    <label>🔑 إجابة سؤال الأمان *</label>
                    <input type="text" name="security_answer" placeholder="أدخل إجابة سؤال الأمان" required minlength="2">
                    <div class="hint">برجاء الاحتفاظ باجابه السؤال في مكان امن للتمكن من استعاده حسابك في حال نسيان كلمه السر</div>
                </div>
                
                <button type="submit" class="btn btn-primary">🚀 إنشاء الحساب</button>
            </form>
            
            <div class="auth-links">
                لديك حساب بالفعل؟ <a href="login.php">تسجيل الدخول</a>
            </div>
            
            <div class="back-to-store">
                <a href="index.php">← العودة للمتجر</a>
            </div>
        </div>
    </div>
</body>
</html>