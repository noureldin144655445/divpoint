<?php
/**
 * صفحة استعادة كلمة السر للعملاء
 * المسار: forgot_customer_secret.php
 * ✅ مع سؤال الأمان + حد 3 محاولات في الساعة
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once 'includes/database.php';
require_once 'includes/functions.php';

$error = '';
$success = '';
$step = 'ask_phone'; // ask_phone | show_question | reset_secret | success

// ============================================
// ✅ دالة التحقق من محاولات إعادة تعيين كلمة السر
// ============================================
function canResetSecret($pdo, $customer_id) {
    $stmt = $pdo->prepare("
        SELECT reset_attempts, last_reset_attempt 
        FROM customer_secrets 
        WHERE customer_id = ?
    ");
    $stmt->execute([$customer_id]);
    $data = $stmt->fetch();
    
    if (!$data) return true;
    
    // الحد الأقصى 3 محاولات في الساعة
    if ($data['reset_attempts'] >= 3) {
        $last_attempt = strtotime($data['last_reset_attempt']);
        $hour_ago = time() - 3600;
        if ($last_attempt > $hour_ago) {
            return false;
        } else {
            // إعادة تعيين المحاولات بعد ساعة
            $stmt = $pdo->prepare("
                UPDATE customer_secrets 
                SET reset_attempts = 0 
                WHERE customer_id = ?
            ");
            $stmt->execute([$customer_id]);
            return true;
        }
    }
    return true;
}

// ============================================
// ✅ دالة تسجيل محاولة إعادة تعيين
// ============================================
function logResetAttempt($pdo, $customer_id) {
    $stmt = $pdo->prepare("
        UPDATE customer_secrets 
        SET reset_attempts = reset_attempts + 1,
            last_reset_attempt = NOW()
        WHERE customer_id = ?
    ");
    $stmt->execute([$customer_id]);
}

// ============================================
// ✅ معالجة الطلبات
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    
    // ============================================
    // الخطوة 1: إدخال رقم الهاتف
    // ============================================
    if ($action == 'check_phone') {
        if (empty($phone)) {
            $error = '❌ الرجاء إدخال رقم الهاتف';
        } else {
            $stmt = $pdo->prepare("
                SELECT c.id, c.name, cs.security_question 
                FROM customers c
                JOIN customer_secrets cs ON c.id = cs.customer_id
                WHERE c.phone = ?
            ");
            $stmt->execute([$phone]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                $error = '❌ لا يوجد عميل بهذا الرقم أو ليس لديه رقم سري';
            } else {
                // ✅ التحقق من عدد المحاولات
                if (!canResetSecret($pdo, $customer['id'])) {
                    $error = '❌ لقد تجاوزت الحد الأقصى من المحاولات (3 محاولات في الساعة). حاول بعد ساعة.';
                } else {
                    $_SESSION['reset_customer_id'] = $customer['id'];
                    $_SESSION['reset_customer_name'] = $customer['name'];
                    $_SESSION['reset_security_question'] = $customer['security_question'];
                    $_SESSION['reset_phone'] = $phone;
                    $step = 'show_question';
                    $success = '🔐 أجب على سؤال الأمان لتأكيد هويتك';
                }
            }
        }
    }
    
    // ============================================
    // الخطوة 2: التحقق من إجابة سؤال الأمان
    // ============================================
    if ($action == 'verify_answer') {
        $security_answer = trim($_POST['security_answer'] ?? '');
        $customer_id = $_SESSION['reset_customer_id'] ?? 0;
        
        if (empty($security_answer)) {
            $error = '❌ الرجاء إدخال إجابة سؤال الأمان';
        } elseif ($customer_id == 0) {
            $error = '❌ جلسة غير صالحة، يرجى المحاولة مرة أخرى';
            $step = 'ask_phone';
        } else {
            // ✅ التحقق من الإجابة
            $stmt = $pdo->prepare("
                SELECT security_answer FROM customer_secrets WHERE customer_id = ?
            ");
            $stmt->execute([$customer_id]);
            $record = $stmt->fetch();
            
            if ($record && password_verify($security_answer, $record['security_answer'])) {
                // ✅ إجابة صحيحة
                $_SESSION['reset_allowed'] = true;
                $step = 'reset_secret';
                $success = '✅ تم التحقق من هويتك بنجاح. قم بتعيين رقم سري جديد.';
                
                // ✅ إعادة تعيين محاولات الفشل
                $stmt = $pdo->prepare("
                    UPDATE customer_secrets 
                    SET reset_attempts = 0 
                    WHERE customer_id = ?
                ");
                $stmt->execute([$customer_id]);
                
            } else {
                // ✅ إجابة خاطئة
                logResetAttempt($pdo, $customer_id);
                $error = '❌ إجابة سؤال الأمان غير صحيحة';
                
                // التحقق من عدد المحاولات المتبقية
                $stmt = $pdo->prepare("
                    SELECT reset_attempts FROM customer_secrets WHERE customer_id = ?
                ");
                $stmt->execute([$customer_id]);
                $attempts = $stmt->fetchColumn();
                $remaining = max(0, 3 - $attempts);
                
                if ($remaining > 0) {
                    $error .= " (متبقي $remaining محاولة)";
                } else {
                    $error .= " ⚠️ لقد تجاوزت الحد الأقصى. حاول بعد ساعة.";
                    $step = 'ask_phone';
                    unset($_SESSION['reset_customer_id']);
                    unset($_SESSION['reset_security_question']);
                }
            }
        }
    }
    
    // ============================================
    // الخطوة 3: إعادة تعيين كلمة السر
    // ============================================
    if ($action == 'reset_password') {
        $new_secret = trim($_POST['new_secret'] ?? '');
        $confirm_secret = trim($_POST['confirm_secret'] ?? '');
        $customer_id = $_SESSION['reset_customer_id'] ?? 0;
        
        if (!isset($_SESSION['reset_allowed']) || $_SESSION['reset_allowed'] !== true) {
            $error = '❌ غير مصرح لك بإعادة تعيين كلمة السر. يرجى التحقق من هويتك أولاً.';
            $step = 'ask_phone';
        } elseif (empty($new_secret) || strlen($new_secret) < 4) {
            $error = '❌ الرقم السري يجب أن يكون 4 أرقام على الأقل';
        } elseif ($new_secret !== $confirm_secret) {
            $error = '❌ الرقم السري غير مطابق';
        } else {
            // ✅ تحديث كلمة السر
            $hashed = password_hash($new_secret, PASSWORD_BCRYPT, ['cost' => 12]);
            $stmt = $pdo->prepare("
                UPDATE customer_secrets 
                SET secret_code = ?,
                    reset_attempts = 0
                WHERE customer_id = ?
            ");
            $stmt->execute([$hashed, $customer_id]);
            
            // ✅ تنظيف الجلسة
            unset($_SESSION['reset_customer_id']);
            unset($_SESSION['reset_customer_name']);
            unset($_SESSION['reset_security_question']);
            unset($_SESSION['reset_phone']);
            unset($_SESSION['reset_allowed']);
            
            $step = 'success';
            $success = '✅ تم تغيير الرقم السري بنجاح! يمكنك الآن تسجيل الدخول.';
        }
    }
}

// ============================================
// ✅ عرض الصفحة حسب الخطوة
// ============================================
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استعادة كلمة السر - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: 'Tahoma', Arial, sans-serif; }
        body { 
            background: linear-gradient(135deg, #0f0c29 0%, #302b63 50%, #24243e 100%); 
            min-height: 100vh; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            padding: 20px; 
        }
        .forgot-container { 
            background: #fff; 
            border-radius: 20px; 
            padding: 35px; 
            max-width: 480px; 
            width: 100%; 
            box-shadow: 0 25px 80px rgba(0,0,0,0.6);
            animation: fadeIn 0.5s ease;
        }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
        
        .logo { text-align: center; margin-bottom: 25px; }
        .logo h1 { font-size: 28px; color: #0f0c29; margin: 0; }
        .logo h1 span { color: #f7971e; }
        .logo .subtitle { color: #999; font-size: 13px; }
        
        .alert { padding: 12px 18px; border-radius: 10px; margin-bottom: 15px; text-align: center; font-weight: 500; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-info { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #374151; font-size: 14px; }
        .form-group input { 
            width: 100%; 
            padding: 12px 16px; 
            border: 2px solid #e5e7eb; 
            border-radius: 10px; 
            font-size: 16px; 
            transition: all 0.3s;
        }
        .form-group input:focus { border-color: #302b63; outline: none; box-shadow: 0 0 0 4px rgba(48, 43, 99, 0.1); }
        
        .btn { 
            padding: 12px 28px; 
            border: none; 
            border-radius: 10px; 
            font-size: 16px; 
            font-weight: 700; 
            cursor: pointer; 
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            justify-content: center;
            width: 100%;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .btn-primary { background: linear-gradient(145deg, #302b63, #0f0c29); color: #fff; }
        .btn-primary:hover { background: linear-gradient(145deg, #0f0c29, #000); }
        .btn-success { background: linear-gradient(145deg, #22c55e, #16a34a); color: #fff; }
        .btn-success:hover { background: linear-gradient(145deg, #16a34a, #15803d); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        
        .security-box {
            background: #fef3c7;
            border: 2px solid #f59e0b;
            border-radius: 12px;
            padding: 20px;
            margin: 15px 0;
        }
        .security-box .question {
            font-size: 18px;
            font-weight: 700;
            color: #92400e;
            text-align: center;
            padding: 10px;
        }
        .security-box .hint {
            font-size: 13px;
            color: #92400e;
            text-align: center;
        }
        
        .back-link {
            text-align: center;
            margin-top: 15px;
        }
        .back-link a {
            color: #6b7280;
            text-decoration: none;
            font-size: 14px;
        }
        .back-link a:hover {
            color: #302b63;
            text-decoration: underline;
        }
        
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        .step-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #e5e7eb;
            transition: all 0.3s;
        }
        .step-dot.active {
            background: #302b63;
            transform: scale(1.2);
        }
        .step-dot.completed {
            background: #22c55e;
        }
        
        .success-icon { font-size: 64px; color: #22c55e; display: block; margin: 0 auto 15px; text-align: center; }
        
        @media (max-width: 480px) {
            .forgot-container { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="forgot-container">
        <div class="logo">
            <h1>🔑 <span>استعادة</span> كلمة السر</h1>
            <div class="subtitle">بوابة العملاء - <?php echo $system_name; ?></div>
        </div>
        
        <!-- ===== مؤشر الخطوات ===== -->
        <?php if ($step != 'success'): ?>
        <div class="step-indicator">
            <div class="step-dot <?php echo ($step == 'ask_phone') ? 'active' : 'completed'; ?>"></div>
            <div class="step-dot <?php echo ($step == 'show_question') ? 'active' : (($step == 'reset_secret') ? 'completed' : ''); ?>"></div>
            <div class="step-dot <?php echo ($step == 'reset_secret') ? 'active' : ''; ?>"></div>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success && $step != 'success'): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- ============================================ -->
        <!-- ✅ الخطوة 1: إدخال رقم الهاتف -->
        <!-- ============================================ -->
        <?php if ($step == 'ask_phone'): ?>
            <div class="card" style="background:#f8fafc;border-radius:12px;padding:20px;border:1px solid #e5e7eb;">
                <h4 style="margin-top:0;color:#302b63;">📱 أدخل رقم هاتفك</h4>
                <p style="font-size:14px;color:#6b7280;margin-bottom:15px;">
                    سوف نعرض لك سؤال الأمان لتأكيد هويتك
                </p>
                <form method="POST">
                    <input type="hidden" name="action" value="check_phone">
                    <div class="form-group">
                        <label>📱 رقم الهاتف</label>
                        <input type="text" name="phone" placeholder="مثال: 0501234567" required autofocus>
                        <small style="color:#6b7280;font-size:12px;">⚠️ لديك 3 محاولات فقط في الساعة</small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-question-circle"></i> عرض سؤال الأمان
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <!-- ============================================ -->
        <!-- ✅ الخطوة 2: سؤال الأمان -->
        <!-- ============================================ -->
        <?php if ($step == 'show_question'): ?>
            <div class="security-box">
                <div class="question">
                    ❓ <?php echo htmlspecialchars($_SESSION['reset_security_question'] ?? 'سؤال الأمان'); ?>
                </div>
                <div class="hint">أجب على سؤال الأمان لتأكيد هويتك</div>
            </div>
            
            <div class="card" style="background:#f8fafc;border-radius:12px;padding:20px;border:1px solid #e5e7eb;">
                <h4 style="margin-top:0;color:#302b63;">🔑 تأكيد الهوية</h4>
                <p style="font-size:14px;color:#6b7280;margin-bottom:15px;">
                    مرحباً <strong><?php echo htmlspecialchars($_SESSION['reset_customer_name'] ?? ''); ?></strong>
                </p>
                <form method="POST">
                    <input type="hidden" name="action" value="verify_answer">
                    <div class="form-group">
                        <label>🔑 إجابة سؤال الأمان</label>
                        <input type="text" name="security_answer" placeholder="أدخل إجابة سؤال الأمان" required autofocus>
                        <small style="color:#6b7280;font-size:12px;">⚠️ إجابة خاطئة = محاولة محسوبة</small>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check"></i> التحقق
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <!-- ============================================ -->
        <!-- ✅ الخطوة 3: إعادة تعيين كلمة السر -->
        <!-- ============================================ -->
        <?php if ($step == 'reset_secret'): ?>
            <div class="alert alert-success" style="text-align:center;">
                ✅ تم التحقق من هويتك بنجاح
            </div>
            
            <div class="card" style="background:#f8fafc;border-radius:12px;padding:20px;border:1px solid #e5e7eb;">
                <h4 style="margin-top:0;color:#302b63;">🔐 رقم سري جديد</h4>
                <p style="font-size:14px;color:#6b7280;margin-bottom:15px;">
                    قم بتعيين رقم سري جديد لحسابك
                </p>
                <form method="POST">
                    <input type="hidden" name="action" value="reset_password">
                    <div class="form-group">
                        <label>🔑 الرقم السري الجديد</label>
                        <input type="password" name="new_secret" placeholder="4 أرقام على الأقل" required minlength="4" maxlength="10">
                    </div>
                    <div class="form-group">
                        <label>🔄 تأكيد الرقم السري</label>
                        <input type="password" name="confirm_secret" placeholder="أعد كتابة الرقم السري" required minlength="4" maxlength="10">
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save"></i> تغيير الرقم السري
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <!-- ============================================ -->
        <!-- ✅ صفحة النجاح -->
        <!-- ============================================ -->
        <?php if ($step == 'success'): ?>
            <div style="text-align:center;padding:20px 0;">
                <span class="success-icon"><i class="fas fa-check-circle"></i></span>
                <h3 style="color:#166534;">✅ تم تغيير الرقم السري بنجاح!</h3>
                <p style="color:#6b7280;margin:15px 0;">
                    يمكنك الآن تسجيل الدخول باستخدام الرقم السري الجديد.
                </p>
                <a href="points_portal.php" class="btn btn-primary">
                    <i class="fas fa-sign-in-alt"></i> تسجيل الدخول
                </a>
            </div>
        <?php endif; ?>
        
        <!-- ===== رابط العودة ===== -->
        <div class="back-link">
            <a href="points_portal.php">
                <i class="fas fa-arrow-right"></i> العودة إلى بوابة النقاط
            </a>
        </div>
    </div>
</body>
</html>