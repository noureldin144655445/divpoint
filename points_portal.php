<?php
/**
 * بوابة العميل - متابعة النقاط والتحقق من الخصم
 * المسار: points_portal.php
 * ✅ مع رابط لصفحة توليد كود الخصم المنفصلة
 * ✅ جلسة منفصلة للعملاء
 * ✅ لا تظهر النقاط المخصومة في سجل النقاط إلا بعد تأكيد الدفع
 */

// ✅ تغيير اسم الجلسة لتكون منفصلة عن جلسة النظام
session_name('CUSTOMER_SESSION');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== تسجيل خروج العميل فقط (لا يؤثر على جلسة النظام) =====
if (isset($_GET['logout'])) {
    // ✅ إزالة بيانات العميل فقط من الجلسة
    unset($_SESSION['customer_portal_id']);
    unset($_SESSION['customer_portal_name']);
    unset($_SESSION['customer_phone']);
    
    // ✅ توجيه العميل إلى صفحة تسجيل الدخول
    header('Location: points_portal.php');
    exit();
}

require_once 'includes/database.php';
require_once 'includes/functions.php';

// ============================================
// ✅ استخدام اسم العملة بدلاً من الرمز
// ============================================
$currency_name = getCurrencySymbol();
if (!function_exists('getCurrencySymbol')) {
    $currency_name = defined('SYSTEM_CURRENCY') ? SYSTEM_CURRENCY : 'ريال';
}

$error = '';
$success = '';
$customer = null;
$points_history = [];
$pending_requests = [];
$customer_name = '';
$is_logged_in = false;
$customer_id = null;

// ============================================
// ✅ دالة التحقق من وجود كلمة سر للعميل
// ============================================
function hasSecretCode($pdo, $customer_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM customer_secrets WHERE customer_id = ?");
    $stmt->execute([$customer_id]);
    return $stmt->fetchColumn() > 0;
}

// ============================================
// ===== معالجة تسجيل الدخول =====
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    
    // ============================================
    // ✅ 1. تسجيل الدخول العادي
    // ============================================
    if ($action == 'login') {
        $secret = trim($_POST['secret'] ?? '');
        
        if (empty($phone) || empty($secret)) {
            $error = '❌ الرجاء إدخال رقم الهاتف والرقم السري';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ?");
            $stmt->execute([$phone]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                $error = '❌ لا يوجد عميل بهذا الرقم';
            } else {
                $stmt = $pdo->prepare("SELECT * FROM customer_secrets WHERE customer_id = ?");
                $stmt->execute([$customer['id']]);
                $secretRecord = $stmt->fetch();
                
                if (!$secretRecord) {
                    $error = '⚠️ لا يوجد رقم سري لهذا العميل، برجاء إنشاء رقم سري جديد';
                } elseif (!password_verify($secret, $secretRecord['secret_code'])) {
                    $error = '❌ الرقم السري غير صحيح';
                } else {
                    // ✅ تسجيل الدخول ناجح
                    $is_logged_in = true;
                    $customer_id = $customer['id'];
                    $customer_name = $customer['name'];
                    $_SESSION['customer_portal_id'] = $customer['id'];
                    $_SESSION['customer_portal_name'] = $customer['name'];
                    $_SESSION['customer_phone'] = $customer['phone'];
                    
                    // ✅ جلب سجل النقاط (فقط النقاط التي تم تأكيدها)
                    $stmt = $pdo->prepare("
                        SELECT * FROM points_log 
                        WHERE customer_id = ? 
                        AND (
                            type != 'used' 
                            OR (type = 'used' AND reference_type = 'invoice')
                        )
                        ORDER BY id DESC LIMIT 50
                    ");
                    $stmt->execute([$customer['id']]);
                    $points_history = $stmt->fetchAll();
                    
                    // جلب طلبات الخصم المنتظرة
                    $stmt = $pdo->prepare("
                        SELECT pv.*, i.invoice_no, i.grand_total 
                        FROM points_verification pv
                        LEFT JOIN invoices i ON pv.invoice_id = i.id
                        WHERE pv.customer_id = ? AND pv.status = 'pending' AND pv.expires_at > NOW()
                        ORDER BY pv.created_at DESC
                    ");
                    $stmt->execute([$customer['id']]);
                    $pending_requests = $stmt->fetchAll();
                    
                    $success = '✅ مرحباً بك ' . $customer_name;
                }
            }
        }
    }
    
    // ============================================
    // ✅ 2. إنشاء رقم سري جديد (مع سؤال الأمان)
    // ============================================
    if ($action == 'create_secret') {
        $new_secret = trim($_POST['new_secret'] ?? '');
        $confirm_secret = trim($_POST['confirm_secret'] ?? '');
        $security_question = trim($_POST['security_question'] ?? '');
        $security_answer = trim($_POST['security_answer'] ?? '');
        
        if (empty($phone) || empty($new_secret) || empty($confirm_secret)) {
            $error = '❌ الرجاء ملء جميع الحقول';
        } elseif (strlen($new_secret) < 4) {
            $error = '❌ الرقم السري يجب أن يكون 4 أرقام على الأقل';
        } elseif ($new_secret !== $confirm_secret) {
            $error = '❌ الرقم السري غير مطابق';
        } elseif (empty($security_question)) {
            $error = '❌ الرجاء اختيار سؤال أمان';
        } elseif (empty($security_answer) || strlen($security_answer) < 2) {
            $error = '❌ الرجاء إدخال إجابة سؤال الأمان (حرفين على الأقل)';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ?");
            $stmt->execute([$phone]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                $error = '❌ لا يوجد عميل بهذا الرقم';
            } else {
                // ✅ التحقق من وجود كلمة سر مسبقاً
                if (hasSecretCode($pdo, $customer['id'])) {
                    $error = '❌ هذا العميل لديه رقم سري بالفعل. استخدم "نسيت كلمة السر" لإعادة تعيينها';
                } else {
                    // ✅ إنشاء رقم سري جديد
                    $hashed = password_hash($new_secret, PASSWORD_BCRYPT, ['cost' => 12]);
                    $hashed_answer = password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]);
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO customer_secrets 
                        (customer_id, secret_code, security_question, security_answer, created_ip) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $customer['id'], 
                        $hashed, 
                        $security_question, 
                        $hashed_answer,
                        $ip
                    ]);
                    
                    $success = '✅ تم إنشاء الرقم السري بنجاح! يمكنك الآن تسجيل الدخول.';
                    
                    // ✅ تسجيل في سجل النشاط (نوع adjusted لا يظهر في سجل العميل)
                    $stmt = $pdo->prepare("
                        INSERT INTO points_log 
                        (customer_id, points, type, notes) 
                        VALUES (?, 0, 'adjusted', 'تم إنشاء رقم سري جديد للعميل')
                    ");
                    $stmt->execute([$customer['id']]);
                }
            }
        }
    }
    
    // ============================================
    // ✅ 3. تأكيد طلب الخصم
    // ============================================
    if ($action == 'confirm_points') {
        $request_id = intval($_POST['request_id'] ?? 0);
        if (!$request_id) {
            $error = '❌ طلب غير صحيح';
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM points_verification 
                WHERE id = ? AND customer_id = ? AND status = 'pending' AND expires_at > NOW()
            ");
            $stmt->execute([$request_id, $_SESSION['customer_portal_id']]);
            $request = $stmt->fetch();
            
            if (!$request) {
                $error = '❌ هذا الطلب غير موجود أو منتهي الصلاحية';
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("
                        UPDATE points_verification 
                        SET status = 'verified', verified_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$request_id]);
                    
                    $stmt = $pdo->prepare("
                        UPDATE customers 
                        SET points = points - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$request['points_used'], $request['customer_id']]);
                    
                    // ✅ تسجيل في سجل النقاط (نوع used مع reference_type = 'verification')
                    // 🔒 هذا السجل لن يظهر في points_portal.php لأنه reference_type != 'invoice'
                    $stmt = $pdo->prepare("
                        INSERT INTO points_log 
                        (customer_id, points, type, reference_id, reference_type, notes) 
                        VALUES (?, ?, 'used', ?, 'verification', 'تأكيد خصم نقاط عبر البوابة')
                    ");
                    $stmt->execute([
                        $request['customer_id'], 
                        -$request['points_used'], 
                        $request['invoice_id']
                    ]);
                    
                    $pdo->commit();
                    
                    // ✅ تحديث الفاتورة إذا كانت موجودة
                    if ($request['invoice_id']) {
                        $stmt = $pdo->prepare("
                            UPDATE invoices 
                            SET points_used = points_used + ?, 
                                points_discount = points_discount + (? * ?),
                                grand_total = grand_total - (? * ?)
                            WHERE id = ?
                        ");
                        $points_value_local = 0.10;
                        $stmt->execute([
                            $request['points_used'],
                            $request['points_used'],
                            $points_value_local,
                            $request['points_used'],
                            $points_value_local,
                            $request['invoice_id']
                        ]);
                    }
                    
                    $success = '✅ تم تأكيد خصم ' . $request['points_used'] . ' نقطة بنجاح!';
                    
                    // تحديث البيانات
                    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
                    $stmt->execute([$_SESSION['customer_portal_id']]);
                    $customer = $stmt->fetch();
                    
                    $stmt = $pdo->prepare("
                        SELECT pv.*, i.invoice_no, i.grand_total 
                        FROM points_verification pv
                        LEFT JOIN invoices i ON pv.invoice_id = i.id
                        WHERE pv.customer_id = ? AND pv.status = 'pending' AND pv.expires_at > NOW()
                        ORDER BY pv.created_at DESC
                    ");
                    $stmt->execute([$_SESSION['customer_portal_id']]);
                    $pending_requests = $stmt->fetchAll();
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = '❌ حدث خطأ: ' . $e->getMessage();
                }
            }
        }
    }

    // ============================================
    // ✅ 4. إلغاء طلب الخصم
    // ============================================
    if ($action == 'cancel_request') {
        $request_id = intval($_POST['request_id'] ?? 0);
        if ($request_id) {
            $stmt = $pdo->prepare("
                UPDATE points_verification 
                SET status = 'cancelled' 
                WHERE id = ? AND customer_id = ? AND status = 'pending'
            ");
            $stmt->execute([$request_id, $_SESSION['customer_portal_id']]);
            $success = '✅ تم إلغاء الطلب بنجاح';
            
            $stmt = $pdo->prepare("
                SELECT pv.*, i.invoice_no, i.grand_total 
                FROM points_verification pv
                LEFT JOIN invoices i ON pv.invoice_id = i.id
                WHERE pv.customer_id = ? AND pv.status = 'pending' AND pv.expires_at > NOW()
                ORDER BY pv.created_at DESC
            ");
            $stmt->execute([$_SESSION['customer_portal_id']]);
            $pending_requests = $stmt->fetchAll();
        }
    }
}

// ===== استعادة الجلسة =====
if (isset($_SESSION['customer_portal_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$_SESSION['customer_portal_id']]);
    $customer = $stmt->fetch();
    
    if ($customer) {
        $is_logged_in = true;
        $customer_id = $customer['id'];
        $customer_name = $customer['name'];
        
        // ✅ جلب سجل النقاط (فقط النقاط التي تم تأكيدها عبر الفواتير)
        $stmt = $pdo->prepare("
            SELECT * FROM points_log 
            WHERE customer_id = ? 
            AND (
                type != 'used' 
                OR (type = 'used' AND reference_type = 'invoice')
            )
            ORDER BY id DESC LIMIT 50
        ");
        $stmt->execute([$customer['id']]);
        $points_history = $stmt->fetchAll();
        
        $stmt = $pdo->prepare("
            SELECT pv.*, i.invoice_no, i.grand_total 
            FROM points_verification pv
            LEFT JOIN invoices i ON pv.invoice_id = i.id
            WHERE pv.customer_id = ? AND pv.status = 'pending' AND pv.expires_at > NOW()
            ORDER BY pv.created_at DESC
        ");
        $stmt->execute([$customer['id']]);
        $pending_requests = $stmt->fetchAll();
    } else {
        unset($_SESSION['customer_portal_id']);
        unset($_SESSION['customer_portal_name']);
        unset($_SESSION['customer_phone']);
        $is_logged_in = false;
    }
}

// جلب إعدادات النقاط
$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$points_value = $settings['points_value'] ?? 0.10;
$min_points_redeem = $settings['min_points_redeem'] ?? 10;

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بوابة النقاط - <?php echo $system_name; ?></title>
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
        .portal-container { 
            background: #fff; 
            border-radius: 20px; 
            padding: 35px; 
            max-width: 800px; 
            width: 100%; 
            box-shadow: 0 25px 80px rgba(0,0,0,0.6);
            animation: fadeIn 0.5s ease;
        }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
        
        .logo { text-align: center; margin-bottom: 25px; }
        .logo h1 { font-size: 30px; color: #0f0c29; margin: 0; }
        .logo h1 span { color: #f7971e; }
        .logo .subtitle { color: #999; font-size: 14px; }
        
        .alert { padding: 12px 18px; border-radius: 10px; margin-bottom: 15px; text-align: center; font-weight: 500; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-info { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #374151; font-size: 14px; }
        .form-group input, .form-group select { 
            width: 100%; 
            padding: 12px 16px; 
            border: 2px solid #e5e7eb; 
            border-radius: 10px; 
            font-size: 16px; 
            transition: all 0.3s;
        }
        .form-group input:focus, .form-group select:focus { border-color: #302b63; outline: none; box-shadow: 0 0 0 4px rgba(48, 43, 99, 0.1); }
        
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
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .btn-primary { background: linear-gradient(145deg, #302b63, #0f0c29); color: #fff; }
        .btn-primary:hover { background: linear-gradient(145deg, #0f0c29, #000); }
        .btn-success { background: linear-gradient(145deg, #22c55e, #16a34a); color: #fff; }
        .btn-success:hover { background: linear-gradient(145deg, #16a34a, #15803d); }
        .btn-danger { background: linear-gradient(145deg, #ef4444, #dc2626); color: #fff; }
        .btn-danger:hover { background: linear-gradient(145deg, #dc2626, #b91c1c); }
        .btn-warning { background: linear-gradient(145deg, #f59e0b, #d97706); color: #fff; }
        .btn-warning:hover { background: linear-gradient(145deg, #d97706, #b45309); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-outline { background: transparent; border: 2px solid #302b63; color: #302b63; }
        .btn-outline:hover { background: #302b63; color: #fff; }
        .btn-sm { padding: 6px 16px; font-size: 13px; }
        .btn-block { width: 100%; justify-content: center; }
        .btn-link { background: none; border: none; color: #302b63; cursor: pointer; font-size: 14px; text-decoration: underline; padding: 8px; }
        .btn-link:hover { color: #0f0c29; }
        
        .card { background: #f8fafc; border-radius: 12px; padding: 20px; margin-top: 15px; border: 1px solid #e5e7eb; }
        .points-display { 
            text-align: center; 
            padding: 25px; 
            background: linear-gradient(135deg, #0f0c29 0%, #302b63 100%); 
            border-radius: 12px; 
            color: #fff; 
        }
        .points-display .number { font-size: 52px; font-weight: 800; }
        .points-display .label { font-size: 16px; opacity: 0.8; }
        .points-display .value { font-size: 18px; margin-top: 10px; opacity: 0.9; }
        
        .pending-request { 
            background: #fff; 
            border: 2px solid #fcd34d; 
            border-radius: 12px; 
            padding: 16px 20px; 
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            transition: all 0.3s;
        }
        .pending-request:hover { border-color: #f59e0b; box-shadow: 0 4px 15px rgba(245, 158, 11, 0.15); }
        .pending-request .info .points { font-size: 22px; font-weight: 700; color: #f59e0b; }
        .pending-request .info .details { font-size: 13px; color: #6b7280; }
        .pending-request .info .expires { font-size: 12px; color: #ef4444; }
        
        .table-container { overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #e5e7eb; padding: 10px; text-align: right; }
        td { padding: 10px; border-bottom: 1px solid #e5e7eb; }
        
        .badge { padding: 3px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-info { background: #dbeafe; color: #1e40af; }
        
        .flex { display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .flex-between { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .forgot-link {
            text-align: center;
            margin-top: 10px;
        }
        .forgot-link a {
            color: #6b7280;
            font-size: 13px;
            text-decoration: underline;
        }
        .forgot-link a:hover {
            color: #302b63;
        }
        
        .code-button-section {
            margin: 15px 0;
        }
        .code-button-section .btn {
            text-decoration: none;
            text-align: center;
            background: linear-gradient(145deg, #f59e0b, #d97706);
            color: #fff;
        }
        .code-button-section .btn:hover {
            background: linear-gradient(145deg, #d97706, #b45309);
        }
        
        @media (max-width: 600px) {
            .portal-container { padding: 20px; }
            .points-display .number { font-size: 36px; }
            .pending-request { flex-direction: column; align-items: stretch; }
            .pending-request .actions { display: flex; gap: 8px; }
            .pending-request .actions .btn { flex: 1; }
        }
    </style>
</head>
<body>
    <div class="portal-container">
        <div class="logo">
            <h1>⭐ <span>نقاطي</span></h1>
            <div class="subtitle">بوابة متابعة النقاط وتأكيد الخصم</div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!$is_logged_in): ?>
            <!-- ============================================ -->
            <!-- ✅ صفحة تسجيل الدخول -->
            <!-- ============================================ -->
            <div id="loginTab">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <!-- تسجيل الدخول -->
                    <div class="card" style="margin-top:0;">
                        <h4 style="margin-top:0;color:#302b63;">🔐 تسجيل الدخول</h4>
                        <form method="POST">
                            <input type="hidden" name="action" value="login">
                            <div class="form-group">
                                <label>📱 رقم الهاتف</label>
                                <input type="text" name="phone" placeholder="مثال: 0501234567" required>
                            </div>
                            <div class="form-group">
                                <label>🔑 الرقم السري</label>
                                <input type="password" name="secret" placeholder="أدخل الرقم السري" required maxlength="10">
                            </div>
                            <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-sign-in-alt"></i> دخول</button>
                        </form>
                        <div class="forgot-link">
                            <a href="forgot_customer_secret.php">
                                <i class="fas fa-key"></i> نسيت كلمة السر؟
                            </a>
                        </div>
                    </div>
                    
                    <!-- إنشاء رقم سري جديد -->
                    <div class="card" style="margin-top:0;">
                        <h4 style="margin-top:0;color:#f7971e;">🆕 إنشاء رقم سري</h4>
                        <p style="font-size:13px;color:#6b7280;margin-bottom:12px;">إذا لم يكن لديك رقم سري، قم بإنشاء واحد جديد مع سؤال أمان</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="create_secret">
                            <div class="form-group">
                                <label>📱 رقم الهاتف</label>
                                <input type="text" name="phone" placeholder="مثال: 0501234567" required>
                            </div>
                            <div class="form-group">
                                <label>🔑 الرقم السري الجديد</label>
                                <input type="password" name="new_secret" placeholder="4 أرقام على الأقل" required minlength="4" maxlength="10">
                            </div>
                            <div class="form-group">
                                <label>🔄 تأكيد الرقم السري</label>
                                <input type="password" name="confirm_secret" placeholder="أعد كتابة الرقم السري" required minlength="4" maxlength="10">
                            </div>
                            <div class="form-group">
                                <label>❓ سؤال الأمان</label>
                                <select name="security_question" required>
                                    <option value="">-- اختر سؤالاً --</option>
                                    <option value="ما هو اسم والدتك؟">ما هو اسم والدتك؟</option>
                                    <option value="ما هو اسم والدك؟">ما هو اسم والدك؟</option>
                                    <option value="ما هو اسم حيوانك الأليف الأول؟">ما هو اسم حيوانك الأليف الأول؟</option>
                                    <option value="ما هو اسم مدرستك الأولى؟">ما هو اسم مدرستك الأولى؟</option>
                                    <option value="ما هي المدينة التي ولدت فيها؟">ما هي المدينة التي ولدت فيها؟</option>
                                    <option value="ما هو اسم صديقك المفضل في الطفولة؟">ما هو اسم صديقك المفضل في الطفولة؟</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>🔑 إجابة سؤال الأمان</label>
                                <input type="text" name="security_answer" placeholder="أدخل إجابة سؤال الأمان" required minlength="2">
                                <small style="color:#6b7280;font-size:12px;">سيتم تشفير الإجابة بشكل آمن</small>
                            </div>
                            <button type="submit" class="btn btn-warning btn-block"><i class="fas fa-key"></i> إنشاء</button>
                        </form>
                    </div>
                </div>
            </div>
            
        <?php else: ?>
            <!-- ============================================ -->
            <!-- ✅ لوحة العميل (بعد تسجيل الدخول) -->
            <!-- ============================================ -->
            <div class="points-display">
                <div class="label">👤 <?php echo htmlspecialchars($customer_name); ?></div>
                <div class="number"><?php echo number_format($customer['points']); ?></div>
                <div class="label">⭐ النقاط المتاحة</div>
                <div class="value">
                    💰 تساوي <?php echo number_format($customer['points'] * $points_value, 2) . ' ' . $currency_name; ?>
                    <br>
                    <small style="opacity:0.6;">كل <?php echo $min_points_redeem; ?> نقاط = <?php echo number_format($min_points_redeem * $points_value, 2) . ' ' . $currency_name; ?></small>
                </div>
            </div>
            
            <!-- ===== زر توليد كود خصم النقاط ===== -->
            <div class="code-button-section">
                <a href="customer_points_code.php" class="btn btn-block" style="text-decoration:none;text-align:center;background:linear-gradient(145deg,#f59e0b,#d97706);color:#fff;border-radius:10px;padding:14px 20px;font-size:16px;font-weight:700;display:flex;align-items:center;justify-content:center;gap:10px;">
                    <i class="fas fa-qrcode" style="font-size:20px;"></i> 
                    🔑 توليد كود خصم النقاط
                    <span style="font-size:12px;background:rgba(255,255,255,0.2);padding:2px 12px;border-radius:20px;">صلاحية دقيقة واحدة</span>
                </a>
            </div>
            
            <!-- ===== طلبات الخصم المنتظرة ===== -->
            <?php if (count($pending_requests) > 0): ?>
                <div class="card" style="border-color:#fcd34d;background:#fffbeb;">
                    <h4 style="margin-top:0;color:#92400e;">⏳ طلبات خصم النقاط المنتظرة</h4>
                    <p style="font-size:13px;color:#6b7280;margin-bottom:12px;">قم بتأكيد الطلبات التالية لخصم النقاط</p>
                    <?php foreach ($pending_requests as $request): ?>
                        <div class="pending-request">
                            <div class="info">
                                <div class="points">⭐ <?php echo $request['points_used']; ?> نقطة</div>
                                <div class="details">
                                    <?php if ($request['invoice_no']): ?>
                                        فاتورة رقم: <?php echo htmlspecialchars($request['invoice_no']); ?>
                                    <?php else: ?>
                                        طلب خصم نقاط
                                    <?php endif; ?>
                                </div>
                                <div class="expires">⏰ ينتهي في: <?php echo date('Y-m-d H:i', strtotime($request['expires_at'])); ?></div>
                            </div>
                            <div class="actions">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="confirm_points">
                                    <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> تأكيد</button>
                                </form>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء هذا الطلب؟')">
                                    <input type="hidden" name="action" value="cancel_request">
                                    <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> إلغاء</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-info" style="margin-top:15px;">
                    <i class="fas fa-info-circle"></i> اهلاً وسهلا بك عملينا العزيز 
                </div>
            <?php endif; ?>
            
            <!-- ===== سجل النقاط ===== -->
            <div class="card">
                <div class="flex-between">
                    <h4 style="margin:0;">📋 سجل النقاط</h4>
                    <a href="?logout=1" class="btn btn-outline btn-sm" onclick="return confirm('هل تريد تسجيل الخروج من بوابة النقاط؟')">
                        <i class="fas fa-sign-out-alt"></i> خروج
                    </a>
                </div>
                <?php if (count($points_history) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>النقاط</th>
                                    <th>النوع</th>
                                    <th>البيان</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($points_history as $index => $log): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><strong style="color:<?php echo $log['points'] > 0 ? '#16a34a' : '#dc2626'; ?>;">
                                            <?php echo $log['points'] > 0 ? '+' : ''; ?><?php echo $log['points']; ?>
                                        </strong></td>
                                        <td>
                                            <?php if ($log['type'] == 'earned'): ?>
                                                <span class="badge badge-success">✅ مكتسبة</span>
                                            <?php elseif ($log['type'] == 'used' && $log['reference_type'] == 'invoice'): ?>
                                                <span class="badge badge-danger">❌ مستخدمة</span>
                                            <?php elseif ($log['type'] == 'used' && $log['reference_type'] == 'verification'): ?>
                                                <span class="badge badge-warning">⏳ قيد الانتظار</span>
                                            <?php elseif ($log['type'] == 'expired'): ?>
                                                <span class="badge badge-warning">⏳ منتهية</span>
                                            <?php else: ?>
                                                <span class="badge badge-info">🔄 تعديل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($log['notes'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div style="text-align:center;color:#999;padding:20px;">
                        <i class="fas fa-history" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                        لا توجد سجلات نقاط
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
    </div>

    <script>
        // ============================================
        // ✅ Auto-hide alerts after 5 seconds
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.5s';
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 500);
                }, 5000);
            });
        });
    </script>
</body>
</html>