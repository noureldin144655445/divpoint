<?php
/**
 * صفحة تفعيل النظام - شركة نقطة تطوير
 * المسار: admin/activate.php
 * ✅ تسجيل النشاطات (تفعيل النظام - بدء الفترة التجريبية)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/auth.php';
require_once '../includes/encryption.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';

// ============================================
// ✅ التحقق من تسجيل الدخول وصلاحية المدير
// ============================================
if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$license = new LicenseEncryption();

// ============================================
// ✅ توليد البصمة
// ============================================
$fingerprint = $license->generateFingerprint($_SERVER['HTTP_HOST'], $_SERVER['SERVER_ADDR']);

$message = '';
$message_type = '';

// ============================================
// ✅ جلب بيانات المستخدم المدير
// ============================================
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// ============================================
// ✅ التحقق من حالة التفعيل
// ============================================
$isActivated = false;
$isTrial = false;
$trialUsed = false;
$trialRecord = null;
$daysLeft = 0;
$expiryDate = '';

// التحقق من التفعيل الكامل
if ($user['is_activated'] == 1 && $user['activation_expiry']) {
    if (strtotime($user['activation_expiry']) > time()) {
        $isActivated = true;
        $daysLeft = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
        $expiryDate = $user['activation_expiry'];
        $_SESSION['activated'] = true;
        $_SESSION['expiry'] = $expiryDate;
        $_SESSION['days_left'] = $daysLeft;
        $_SESSION['trial_used'] = $user['trial_used'] == 1;
    } else {
        $stmt = $pdo->prepare("UPDATE users SET is_activated = 0, activation_expiry = NULL WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        unset($_SESSION['activated']);
    }
}

// ============================================
// ✅ التحقق من الفترة التجريبية (مع نظام المرة الواحدة)
// ============================================
if (!$isActivated) {
    // التحقق مما إذا كانت الفترة التجريبية مستخدمة على هذه البصمة
    $stmt = $pdo->prepare("
        SELECT * FROM trial_log 
        WHERE fingerprint = ? 
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$fingerprint]);
    $trialRecord = $stmt->fetch();
    
    if ($trialRecord) {
        $trialUsed = true;
        $_SESSION['trial_used'] = true;
        
        // إذا كانت الفترة التجريبية لا تزال سارية
        if ($trialRecord['status'] == 'active' && strtotime($trialRecord['trial_end']) > time()) {
            $isTrial = true;
            $daysLeft = ceil((strtotime($trialRecord['trial_end']) - time()) / 86400);
            $expiryDate = $trialRecord['trial_end'];
            $_SESSION['trial'] = true;
            $_SESSION['expiry'] = $expiryDate;
            $_SESSION['days_left'] = $daysLeft;
        } else {
            // الفترة التجريبية انتهت أو تم استخدامها
            if ($trialRecord['status'] == 'active') {
                $stmt = $pdo->prepare("UPDATE trial_log SET status = 'expired' WHERE id = ?");
                $stmt->execute([$trialRecord['id']]);
            }
        }
    } else {
        // ✅ لم يتم استخدام الفترة التجريبية على هذه البصمة من قبل
        $trialUsed = false;
        $_SESSION['trial_used'] = false;
    }
}

// ============================================
// ✅ معالجة الطلبات
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // ============================================
    // 1️⃣ تفعيل الفترة التجريبية (مرة واحدة فقط)
    // ============================================
    if (isset($_POST['trial']) && !$isActivated) {
        
        // ✅ التحقق مما إذا كانت الفترة التجريبية مستخدمة على هذه البصمة
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM trial_log WHERE fingerprint = ?");
        $stmt->execute([$fingerprint]);
        $trialCount = $stmt->fetchColumn();
        
        if ($trialCount > 0) {
            // ❌ تم استخدام الفترة التجريبية على هذه البصمة من قبل
            $message = '❌ لا يمكن استخدام الفترة التجريبية أكثر من مرة على نفس الخادم/الدومين.';
            $message_type = 'error';
        } else {
            // ✅ تفعيل الفترة التجريبية لأول مرة
            $trialDays = 30;
            $expiry = date('Y-m-d', strtotime("+$trialDays days"));
            $trialStart = date('Y-m-d');
            
            // ✅ تسجيل نشاط بدء الفترة التجريبية
            logActivity($pdo, 'trial', 'system', null, null, null, null, 'تم بدء الفترة التجريبية (30 يوم)');
            
            // تحديث جدول users
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    trial_expiry = ?, 
                    trial_used = 1,
                    trial_fingerprint = ?,
                    trial_attempts = trial_attempts + 1,
                    trial_start_date = ?,
                    trial_end_date = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $expiry,
                $fingerprint,
                $trialStart,
                $expiry,
                $_SESSION['user_id']
            ]);
            
            // ✅ تسجيل المحاولة في سجل التجارب
            $stmt = $pdo->prepare("
                INSERT INTO trial_log 
                (user_id, fingerprint, domain, ip_address, trial_start, trial_end, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'active')
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $fingerprint,
                $_SERVER['HTTP_HOST'],
                $_SERVER['SERVER_ADDR'],
                $trialStart,
                $expiry
            ]);
            
            // ✅ تحديث جميع المستخدمين الآخرين
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    trial_expiry = ?, 
                    trial_used = 1,
                    trial_fingerprint = ?,
                    trial_start_date = ?,
                    trial_end_date = ?
                WHERE role IN ('manager', 'cashier')
            ");
            $stmt->execute([$expiry, $fingerprint, $trialStart, $expiry]);
            
            $_SESSION['trial'] = true;
            $_SESSION['expiry'] = $expiry;
            $_SESSION['days_left'] = $trialDays;
            $_SESSION['trial_used'] = true;
            
            $message = '✅ تم تفعيل الفترة التجريبية لمدة 30 يوم (مرة واحدة فقط)';
            $message_type = 'success';
            echo '<meta http-equiv="refresh" content="2;url=pos.php">';
            exit;
        }
    }
    
    // ============================================
    // 2️⃣ تفعيل النظام بكود التفعيل
    // ============================================
    if (isset($_POST['activation_code']) && !empty($_POST['activation_code'])) {
        $code = trim($_POST['activation_code']);
        $result = $license->verifyActivationCode($code, $fingerprint);
        
        if ($result !== false && isset($result['valid']) && $result['valid'] === true) {
            $expiry = $result['expiry'];
            
            // ✅ تسجيل نشاط تفعيل النظام
            logActivity($pdo, 'activate', 'system', null, null, null, null, 'تم تفعيل النظام بنجاح');
            
            // ✅ حفظ التفعيل في قاعدة البيانات للمدير
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    is_activated = 1, 
                    activation_expiry = ?, 
                    trial_expiry = NULL,
                    fingerprint = ? 
                WHERE id = ?
            ");
            $stmt->execute([$expiry, $fingerprint, $_SESSION['user_id']]);
            
            // ✅ تحديث جميع المستخدمين الآخرين
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    is_activated = 1, 
                    activation_expiry = ?, 
                    trial_expiry = NULL 
                WHERE role IN ('manager', 'cashier')
            ");
            $stmt->execute([$expiry]);
            
            // ✅ تحديث حالة سجل التجربة إلى 'used'
            $stmt = $pdo->prepare("
                UPDATE trial_log 
                SET status = 'used' 
                WHERE fingerprint = ? AND status = 'active'
            ");
            $stmt->execute([$fingerprint]);
            
            $_SESSION['activated'] = true;
            $_SESSION['expiry'] = $expiry;
            $_SESSION['days_left'] = $result['days_left'];
            $_SESSION['trial_used'] = true;
            
            $message = '✅ تم تفعيل النظام بنجاح!';
            $message_type = 'success';
            echo '<meta http-equiv="refresh" content="2;url=pos.php">';
            exit;
        } else {
            $message = '❌ كود التفعيل غير صالح أو منتهي الصلاحية';
            $message_type = 'error';
        }
    }
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$install_domain = $_SERVER['HTTP_HOST'];
$install_ip = $_SERVER['SERVER_ADDR'];

// ============================================
// ✅ التحقق من وجود سجل تجربة على هذه البصمة
// ============================================
$stmt = $pdo->prepare("SELECT * FROM trial_log WHERE fingerprint = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$fingerprint]);
$trialRecord = $stmt->fetch();
$trialExists = $trialRecord ? true : false;

?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تفعيل النظام - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .activation-container { max-width: 600px; margin: 40px auto; padding: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 30px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        .card-title { font-size: 20px; font-weight: bold; text-align: center; margin-bottom: 20px; color: var(--text-primary); }
        
        .fingerprint-box { background: var(--bg-secondary); border-radius: 8px; padding: 15px; margin-bottom: 20px; border: 1px solid var(--border-color); }
        .fingerprint-box .label { font-size: 13px; color: var(--text-muted); text-align: center; margin-bottom: 8px; }
        .fingerprint-box .code { font-family: monospace; font-size: 12px; word-break: break-all; text-align: center; padding: 10px; background: var(--bg-card); border-radius: 5px; border: 1px solid var(--border-color); color: var(--text-primary); }
        
        .btn { padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; justify-content: center; transition: all 0.3s; width: 100%; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-disabled:hover { transform: none !important; box-shadow: none !important; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); font-size: 14px; }
        .form-group input { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); text-align: center; font-family: monospace; }
        .form-group input:focus { border-color: var(--primary-color); outline: none; }
        
        .divider { display: flex; align-items: center; margin: 20px 0; color: var(--text-muted); font-size: 13px; }
        .divider::before, .divider::after { content: ''; flex: 1; height: 1px; background: var(--border-color); }
        .divider::before { margin-left: 15px; }
        .divider::after { margin-right: 15px; }
        
        .status-box { text-align: center; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .status-box.active { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .status-box.trial { background: #fff3cd; border: 1px solid #ffeeba; color: #856404; }
        .status-box.inactive { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
        .status-box.trial-used { background: #e2e3e5; border: 1px solid #d6d8db; color: #383d41; }
        .status-box .icon { font-size: 40px; display: block; margin-bottom: 5px; }
        .status-box .text { font-size: 16px; font-weight: bold; }
        .status-box .sub { font-size: 13px; }
        
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 15px; text-align: center; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        
        .info-note { background: #d1ecf1; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
        .info-note strong { color: #0c5460; }
        
        .btn-copy { background: none; border: none; color: var(--primary-color); cursor: pointer; font-size: 13px; display: block; margin: 8px auto 0; }
        .btn-copy:hover { text-decoration: underline; }
        
        .fingerprint-details { background: var(--bg-secondary); border-radius: 8px; padding: 15px; margin: 15px 0; border: 1px solid var(--border-color); }
        .fingerprint-details .row { display: flex; justify-content: space-between; padding: 5px 0; font-size: 13px; border-bottom: 1px solid var(--border-color); }
        .fingerprint-details .row:last-child { border-bottom: none; }
        .fingerprint-details .row .label { color: var(--text-muted); }
        .fingerprint-details .row .value { font-weight: bold; color: var(--text-primary); }
        
        .trial-warning { background: #fff3cd; padding: 10px; border-radius: 5px; border: 1px solid #ffc107; color: #856404; margin-top: 10px; text-align: center; }
        
        @media (max-width: 480px) { .activation-container { padding: 10px; } .card { padding: 20px; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="activation-container">
            <div class="card">
                <div class="card-title">🔐 تفعيل النظام</div>
                
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <!-- ===== حالة النظام ===== -->
                <div class="status-box <?php 
                    if ($isActivated) echo 'active'; 
                    elseif ($isTrial) echo 'trial'; 
                    elseif ($trialUsed) echo 'trial-used';
                    else echo 'inactive'; 
                ?>">
                    <?php if ($isActivated): ?>
                        <span class="icon">✅</span>
                        <div class="text">النظام مفعل</div>
                        <div class="sub">ينتهي في: <?php echo $expiryDate; ?> (متبقي <?php echo $daysLeft; ?> يوم)</div>
                        <div class="sub">🌐 الموقع: <?php echo $install_domain; ?></div>
                        <div class="sub">📶 IP: <?php echo $install_ip; ?></div>
                        
                    <?php elseif ($isTrial): ?>
                        <span class="icon">⏳</span>
                        <div class="text">الفترة التجريبية (مرة واحدة فقط)</div>
                        <div class="sub">متبقي <?php echo $daysLeft; ?> يوم</div>
                        <div class="sub">ينتهي في: <?php echo $expiryDate; ?></div>
                        <div class="sub">🌐 الموقع: <?php echo $install_domain; ?></div>
                        <div class="sub">📶 IP: <?php echo $install_ip; ?></div>
                        <div style="margin-top:10px;">
                            <a href="activate.php?force=1" class="btn btn-warning" style="width:auto;padding:8px 20px;display:inline-block;">
                                🔄 تجديد التفعيل
                            </a>
                        </div>
                        
                    <?php elseif ($trialUsed): ?>
                        <span class="icon">🔒</span>
                        <div class="text">⚠️ تم استخدام الفترة التجريبية مسبقاً</div>
                        <div class="sub">هذا الخادم/الدومين استخدم الفترة التجريبية من قبل</div>
                        <?php if ($trialRecord): ?>
                            <div class="sub">📅 تم الاستخدام في: <?php echo date('Y-m-d', strtotime($trialRecord['trial_start'])); ?></div>
                        <?php endif; ?>
                        <div class="sub">🌐 الموقع: <?php echo $install_domain; ?></div>
                        <div class="sub">📶 IP: <?php echo $install_ip; ?></div>
                        <div class="trial-warning">
                            ⚠️ تم انتهاء الفتره التجريبية نتمنا ان يكون النظام حصل علي رضاكم ونال اعجابكم ولا يمكن تمديدها لفتره اضافيه .
                            <br>
                            <small>برجاء التواصل مع شركة نقطة تطوير على واتساب (01032559257) لتفعيل النظام </small>
                        </div>
                        
                    <?php else: ?>
                        <span class="icon">🔒</span>
                        <div class="text">النظام غير مفعل</div>
                        <div class="sub">يرجى التفعيل أو بدء الفترة التجريبية</div>
                        <div class="sub">🌐 الموقع: <?php echo $install_domain; ?></div>
                        <div class="sub">📶 IP: <?php echo $install_ip; ?></div>
                    <?php endif; ?>
                </div>
                
                <!-- ===== إشعار ===== -->
                <div class="info-note">
                    <strong>ℹ️ ملاحظة:</strong> قم بنسخ البصمة وأرسلها إلى شركة نقطة تطوير على واتساب 
                    <strong>(01032559257)</strong> للحصول على كود التفعيل.
                    <br>
                    <small style="color:#dc3545;">⚠️لا تعطي بصمك جهازك او كود التعفيل لاي احد .</small>
                </div>
                
                <!-- ===== البصمة ===== -->
                <div class="fingerprint-box">
                    <div class="label">🔐 بصمة الخادم (أرسلها للإدارة للحصول على كود التفعيل)</div>
                    <div class="code" id="fingerprintCode"><?php echo $fingerprint; ?></div>
                    <button class="btn-copy" onclick="copyFingerprint()">📋 نسخ البصمة</button>
                </div>
                
                <!-- ===== معلومات التثبيت ===== -->
                <div class="fingerprint-details">
                    <div class="row">
                        <span class="label">🌐 الموقع:</span>
                        <span class="value"><?php echo $install_domain; ?></span>
                    </div>
                    <div class="row">
                        <span class="label">📶 IP:</span>
                        <span class="value"><?php echo $install_ip; ?></span>
                    </div>
                    <?php if ($isActivated || $isTrial): ?>
                        <div class="row">
                            <span class="label">📅 تاريخ الانتهاء:</span>
                            <span class="value"><?php echo date('Y-m-d', strtotime($expiryDate)); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($trialUsed && $trialRecord): ?>
                        <div class="row">
                            <span class="label">📅 تاريخ التفعيل - الانتهاء:</span>
                            <span class="value"><?php echo date('Y-m-d', strtotime($trialRecord['trial_start'])); ?> - <?php echo date('Y-m-d', strtotime($trialRecord['trial_end'])); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- ===== نموذج التفعيل ===== -->
                <?php if (!$isActivated): ?>
                    <form method="POST">
                        <div class="form-group">
                            <label>📄 أدخل كود التفعيل</label>
                            <input type="text" name="activation_code" placeholder="أدخل كود التفعيل" required>
                        </div>
                        <button type="submit" class="btn btn-primary">🔓 تفعيل النظام</button>
                    </form>
                    
                    <div class="divider">أو</div>
                    
                    <?php if (!$trialUsed && !$isTrial): ?>
                        <!-- ✅ زر تجربة النظام - متاح فقط إذا لم يتم استخدامه مسبقاً -->
                        <form method="POST">
                            <button type="submit" name="trial" value="1" class="btn btn-success">
                                🎯 تجربة النظام لمدة 30 يوم (مرة واحدة فقط)
                            </button>
                            <p style="text-align:center;font-size:12px;color:var(--text-muted);margin-top:5px;">
                                ⚠️ يمكنك  تفعيل النظام اذا انتهت فترتك التجريبيه ... شكرا لك 
                            </p>
                        </form>
                    <?php else: ?>
                        <!-- ❌ تم استخدام الفترة التجريبية -->
                        <div style="text-align:center;padding:10px;background:#e2e3e5;border-radius:5px;color:#383d41;">
                            <i class="fas fa-lock" style="font-size:24px;display:block;margin-bottom:5px;"></i>
                            <strong>⛔ تم استخدام الفترة التجريبية مسبقاً</strong>
                            <br>
                            <small>لا يمكن استخدام الفترة التجريبية مره اخري .</small>
                            <br>
                            <small>برجاء التواصل مع شركة نقطة تطوير وتفعيل النظام ... شكراً لكم</small>
                        </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <!-- ===== النظام مفعل ===== -->
                    <div style="margin-top: 15px;">
                        <a href="pos.php" class="btn btn-success">🚀 الذهاب إلى نقطة البيع</a>
                    </div>
                <?php endif; ?>
                
                <div style="text-align:center;margin-top:15px;">
                    <a href="../logout.php" style="color:var(--text-muted);font-size:12px;">🚪 تسجيل الخروج</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function copyFingerprint() {
            const code = document.getElementById('fingerprintCode');
            const text = code.textContent;
            
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(() => {
                    showToast('✅ تم نسخ البصمة بنجاح', 'success');
                }).catch(() => fallbackCopy(text));
            } else {
                fallbackCopy(text);
            }
        }
        
        function fallbackCopy(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            showToast('✅ تم نسخ البصمة بنجاح', 'success');
        }
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 20px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:10px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);';
            toast.innerHTML = '<span style="font-size:20px;">' + (type === 'success' ? '✅' : 'ℹ️') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:20px;left:20px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
    </script>
</body>
</html>