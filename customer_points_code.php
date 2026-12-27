<?php
/**
 * صفحة توليد كود خصم النقاط للعميل
 * المسار: customer_points_code.php
 * ✅ مع استمرار الموقت حتى بعد إغلاق الصفحة
 * ✅ استخدام الوقت المتبقي من قاعدة البيانات
 * ✅ حفظ الكود و customer_id في localStorage
 */

// ✅ تغيير اسم الجلسة
session_name('CUSTOMER_SESSION');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ التحقق من تسجيل دخول العميل
if (!isset($_SESSION['customer_portal_id'])) {
    header('Location: points_portal.php');
    exit();
}

require_once 'includes/database.php';
require_once 'includes/functions.php';

$customer_id = $_SESSION['customer_portal_id'];
$customer_name = $_SESSION['customer_portal_name'] ?? 'عميل';
$customer_phone = $_SESSION['customer_phone'] ?? '';

// ============================================
// ✅ جلب نقاط العميل
// ============================================
$stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();
$points = $customer['points'] ?? 0;

// ============================================
// ✅ جلب إعدادات النقاط
// ============================================
$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$points_value = $settings['points_value'] ?? 0.10;
$min_points_redeem = $settings['min_points_redeem'] ?? 10;

// ============================================
// ✅ جلب الكود النشط الحالي
// ============================================
$active_code = null;
$time_left = 0;
$expires_at_timestamp = 0;

$stmt = $pdo->prepare("
    SELECT *, 
           TIMESTAMPDIFF(SECOND, NOW(), expires_at) as seconds_left
    FROM points_verification 
    WHERE customer_id = ? AND status = 'pending' AND expires_at > NOW()
    ORDER BY created_at DESC LIMIT 1
");
$stmt->execute([$customer_id]);
$active_code = $stmt->fetch();

if ($active_code) {
    $time_left = max(0, intval($active_code['seconds_left']));
    $expires_at_timestamp = strtotime($active_code['expires_at']);
    
    if ($time_left <= 0) {
        $stmt = $pdo->prepare("UPDATE points_verification SET status = 'expired' WHERE id = ?");
        $stmt->execute([$active_code['id']]);
        $active_code = null;
        $time_left = 0;
    }
}

$error = '';
$success = '';
$generated_code = '';
$generated_points = 0;
$can_generate = ($active_code === null);

// ============================================
// ✅ معالجة توليد كود جديد
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['generate_code'])) {
    $points_to_use = intval($_POST['points_to_use'] ?? 0);
    
    if ($active_code) {
        $error = '⚠️ لديك كود فعال غير مستخدم. انتظر حتى ينتهي صلاحيته.';
    } elseif ($points_to_use <= 0) {
        $error = '❌ الرجاء إدخال عدد النقاط المطلوب';
    } elseif ($points_to_use > $points) {
        $error = '❌ نقاط غير كافية (المتاح: ' . number_format($points) . ')';
    } elseif ($points_to_use < $min_points_redeem) {
        $error = '❌ الحد الأدنى ' . $min_points_redeem . ' نقطة';
    } else {
        $verification_code = str_pad(random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
        $expires_at = date('Y-m-d H:i:s', strtotime('+60 seconds'));
        
        $stmt = $pdo->prepare("
            INSERT INTO points_verification 
            (customer_id, verification_code, points_used, phone, status, expires_at) 
            VALUES (?, ?, ?, ?, 'pending', ?)
        ");
        $stmt->execute([
            $customer_id,
            $verification_code,
            $points_to_use,
            $customer_phone,
            $expires_at
        ]);
        
        if ($stmt->rowCount() > 0) {
            $generated_code = $verification_code;
            $generated_points = $points_to_use;
            $time_left = 60;
            $success = '✅ تم توليد الكود بنجاح!';
            $can_generate = false;
            
            $stmt = $pdo->prepare("
                SELECT *, 
                       TIMESTAMPDIFF(SECOND, NOW(), expires_at) as seconds_left
                FROM points_verification 
                WHERE customer_id = ? AND status = 'pending' AND expires_at > NOW()
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$customer_id]);
            $active_code = $stmt->fetch();
            
            if ($active_code) {
                $time_left = max(0, intval($active_code['seconds_left']));
                $expires_at_timestamp = strtotime($active_code['expires_at']);
                
                echo '<script>
                    setTimeout(function() {
                        const code = "' . $verification_code . '";
                        const points = "' . $points_to_use . '";
                        const customerId = "' . $customer_id . '";
                        localStorage.setItem("pending_points_code", code);
                        localStorage.setItem("pending_points_amount", points);
                        localStorage.setItem("pending_customer_id", customerId);
                        console.log("✅ تم حفظ الكود في localStorage:", code, "للعميل:", customerId);
                    }, 500);
                </script>';
            }
            
            header('Location: customer_points_code.php?code=' . $verification_code . '&t=' . time());
            exit();
        } else {
            $error = '❌ حدث خطأ في توليد الكود';
        }
    }
}

// ============================================
// ✅ إذا كان هناك كود في الرابط
// ============================================
if (isset($_GET['code']) && !$active_code) {
    $code_from_url = $_GET['code'];
    $stmt = $pdo->prepare("
        SELECT *, 
               TIMESTAMPDIFF(SECOND, NOW(), expires_at) as seconds_left
        FROM points_verification 
        WHERE verification_code = ? AND customer_id = ? AND status = 'pending'
    ");
    $stmt->execute([$code_from_url, $customer_id]);
    $code_data = $stmt->fetch();
    if ($code_data) {
        $active_code = $code_data;
        $time_left = max(0, intval($code_data['seconds_left']));
        $expires_at_timestamp = strtotime($code_data['expires_at']);
        $generated_code = $code_data['verification_code'];
        $generated_points = $code_data['points_used'];
        
        echo '<script>
            setTimeout(function() {
                const code = "' . $generated_code . '";
                const points = "' . $generated_points . '";
                const customerId = "' . $customer_id . '";
                localStorage.setItem("pending_points_code", code);
                localStorage.setItem("pending_points_amount", points);
                localStorage.setItem("pending_customer_id", customerId);
                console.log("✅ تم حفظ الكود في localStorage:", code, "للعميل:", customerId);
            }, 500);
        </script>';
    }
}

// ============================================
// ✅ جلب الكودات السابقة
// ============================================
$used_codes = [];
$stmt = $pdo->prepare("
    SELECT * FROM points_verification 
    WHERE customer_id = ? AND status IN ('verified', 'expired') 
    ORDER BY created_at DESC LIMIT 10
");
$stmt->execute([$customer_id]);
$used_codes = $stmt->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>توليد كود خصم النقاط - <?php echo $system_name; ?></title>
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
        .code-container { 
            background: #fff; 
            border-radius: 20px; 
            padding: 35px; 
            max-width: 550px; 
            width: 100%; 
            box-shadow: 0 25px 80px rgba(0,0,0,0.6);
        }
        .logo { text-align: center; margin-bottom: 25px; }
        .logo h1 { font-size: 28px; color: #0f0c29; margin: 0; }
        .logo h1 span { color: #f7971e; }
        .logo .subtitle { color: #999; font-size: 13px; }
        
        .alert { padding: 12px 18px; border-radius: 10px; margin-bottom: 15px; text-align: center; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .alert-info { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #374151; font-size: 14px; }
        .form-group input { 
            width: 100%; 
            padding: 12px 16px; 
            border: 2px solid #e5e7eb; 
            border-radius: 10px; 
            font-size: 16px; 
        }
        .form-group input:focus { border-color: #302b63; outline: none; }
        .form-group input:disabled { opacity: 0.5; cursor: not-allowed; }
        
        .btn { 
            padding: 12px 28px; 
            border: none; 
            border-radius: 10px; 
            font-size: 16px; 
            font-weight: 700; 
            cursor: pointer; 
            transition: all 0.3s ease;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none !important; }
        .btn-primary { background: linear-gradient(145deg, #302b63, #0f0c29); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-sm { padding: 6px 16px; font-size: 13px; width: auto; }
        
        .card { background: #f8fafc; border-radius: 12px; padding: 20px; margin-top: 15px; border: 1px solid #e5e7eb; }
        
        .points-display { 
            text-align: center; 
            padding: 20px; 
            background: linear-gradient(135deg, #0f0c29 0%, #302b63 100%); 
            border-radius: 12px; 
            color: #fff; 
        }
        .points-display .number { font-size: 40px; font-weight: 800; }
        .points-display .label { font-size: 14px; opacity: 0.8; }
        .points-display .value { font-size: 16px; margin-top: 5px; opacity: 0.9; }
        
        .code-box {
            background: #ffffff;
            border: 4px solid #302b63;
            border-radius: 16px;
            padding: 25px;
            text-align: center;
            margin: 15px 0;
            animation: pulse 2s infinite;
            position: relative;
        }
        @keyframes pulse {
            0%, 100% { border-color: #302b63; }
            50% { border-color: #f7971e; }
        }
        .code-box .code-number {
            font-size: 52px;
            font-weight: 900;
            color: #302b63;
            font-family: 'Courier New', monospace;
            letter-spacing: 10px;
            background: #f0f0f0;
            padding: 10px 20px;
            border-radius: 10px;
            display: inline-block;
            user-select: all;
            cursor: pointer;
        }
        .code-box .code-number:hover {
            background: #e0e0e0;
        }
        .code-box .code-number .copy-hint {
            font-size: 12px;
            color: #999;
            display: block;
            margin-top: 5px;
            font-family: 'Tahoma', Arial, sans-serif;
            letter-spacing: 1px;
        }
        .code-box .points-info { font-size: 14px; color: #6b7280; margin-bottom: 8px; }
        .code-box .points-info strong { color: #f7971e; font-size: 18px; }
        .code-box .timer { font-size: 16px; font-weight: 700; color: #302b63; margin-top: 8px; }
        .code-box .timer .seconds { font-size: 28px; color: #dc3545; }
        .code-box .timer .seconds.warning { color: #f7971e; }
        .code-box .timer .seconds.danger { color: #dc3545; }
        .code-box .copy-btn {
            background: none;
            border: 2px solid #302b63;
            border-radius: 8px;
            color: #302b63;
            cursor: pointer;
            padding: 6px 20px;
            font-size: 13px;
            margin-top: 8px;
            transition: all 0.3s;
        }
        .code-box .copy-btn:hover { background: #302b63; color: #fff; }
        .code-box .hint-box {
            margin-top: 10px;
            padding: 10px;
            background: #fef3c7;
            border-radius: 8px;
            font-size: 13px;
            color: #92400e;
        }
        .code-box .status-badge {
            display: inline-block;
            padding: 4px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            background: #f59e0b;
            color: #fff;
            margin-bottom: 10px;
        }
        
        .countdown-bar {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            margin-top: 12px;
            overflow: hidden;
        }
        .countdown-bar .fill {
            height: 100%;
            border-radius: 4px;
            transition: width 1s linear;
            width: 100%;
        }
        .countdown-bar .fill.success { background: linear-gradient(90deg, #22c55e, #22c55e); }
        .countdown-bar .fill.warning { background: linear-gradient(90deg, #f59e0b, #f59e0b); }
        .countdown-bar .fill.danger { background: linear-gradient(90deg, #dc3545, #dc3545); }
        
        .code-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 13px;
        }
        .code-item .code-text { 
            font-family: 'Courier New', monospace;
            font-weight: 700;
            font-size: 18px;
            color: #302b63;
        }
        .code-item .status { 
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
        }
        .code-item .status.used { background: #dcfce7; color: #166534; }
        .code-item .status.expired { background: #fee2e2; color: #991b1b; }
        
        .flex-between { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .points-hint {
            background: #e8f4fd;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid #b8daff;
            color: #0c5460;
            font-size: 13px;
            margin-top: 5px;
        }
        
        .no-code {
            text-align: center;
            padding: 25px;
            color: #999;
            border: 2px dashed #e5e7eb;
            border-radius: 12px;
            margin: 15px 0;
        }
        .no-code i { font-size: 48px; display: block; margin-bottom: 10px; color: #ccc; }
        .no-code p { font-size: 16px; font-weight: 600; }
        
        .copy-code-btn {
            background: linear-gradient(145deg, #22c55e, #16a34a);
            color: #fff;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 8px;
        }
        .copy-code-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(34,197,94,0.3);
        }
        .copy-code-btn i { font-size: 18px; }
        
        .toast-copy {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: #1a1a2e;
            color: #fff;
            padding: 12px 30px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            box-shadow: 0 8px 30px rgba(0,0,0,0.3);
            z-index: 9999;
            animation: fadeInUp 0.3s ease;
            display: none;
            text-align: center;
        }
        .toast-copy.show { display: block; }
        @keyframes fadeInUp {
            from { transform: translateX(-50%) translateY(20px); opacity: 0; }
            to { transform: translateX(-50%) translateY(0); opacity: 1; }
        }
        
        @media (max-width: 480px) {
            .code-container { padding: 20px; }
            .code-box .code-number { font-size: 34px; letter-spacing: 5px; padding: 8px 15px; }
        }
    </style>
</head>
<body>
    <div class="code-container">
        <div class="logo">
            <h1>🔑 <span>كود</span> الخصم</h1>
            <div class="subtitle">توليد كود لخصم النقاط من الفاتورة</div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <div class="points-display">
            <div class="label">👤 <?php echo htmlspecialchars($customer_name); ?></div>
            <div class="number"><?php echo number_format($points); ?></div>
            <div class="label">⭐ النقاط المتاحة</div>
            <div class="value">
                💰 تساوي <?php echo number_format($points * $points_value, 2) . ' ' . $currency_name; ?>
            </div>
        </div>
        
        <?php if ($active_code): ?>
            <div class="code-box" id="codeBox">
                <span class="status-badge">✅ كود نشط</span>
                <div class="points-info">⭐ <strong><?php echo number_format($active_code['points_used']); ?></strong> نقطة</div>
                <div class="code-number" id="generatedCode" onclick="copyCodeDirect()">
                    <?php echo $active_code['verification_code']; ?>
                    <span class="copy-hint">👆 انقر لنسخ الكود</span>
                </div>
                <button class="copy-code-btn" onclick="copyCodeDirect()"><i class="fas fa-copy"></i> 📋 نسخ الكود</button>
                <div class="timer">⏰ يتبقى: <span class="seconds" id="timerDisplay"><?php echo $time_left; ?></span> ثانية</div>
                <div class="countdown-bar"><div class="fill" id="timerBar" style="width: <?php echo ($time_left / 60) * 100; ?>%;"></div></div>
                <div style="font-size:13px;color:#6b7280;margin-top:8px;">⏰ ينتهي في: <?php echo date('Y-m-d H:i:s', strtotime($active_code['expires_at'])); ?></div>
                <div class="hint-box">📋 <strong>انسخ الكود</strong> واعطه للكاشير لتطبيق الخصم<br>⚠️ <strong>الصلاحية: دقيقة واحدة فقط - يستخدم مرة واحدة</strong></div>
            </div>
        <?php else: ?>
            <div class="no-code"><i class="fas fa-qrcode"></i><p>لا يوجد كود نشط</p><small>قم بتوليد كود جديد من الأسفل</small></div>
        <?php endif; ?>
        
        <div class="card">
            <h4 style="margin-top:0;color:#302b63;">🆕 توليد كود جديد</h4>
            <?php if ($active_code): ?>
                <div class="alert alert-warning">⚠️ لديك كود فعال غير مستخدم.<br><small>انتظر حتى ينتهي صلاحيته (<?php echo $time_left; ?> ثانية) أو استخدمه أولاً.</small></div>
            <?php endif; ?>
            <form method="POST" id="generateForm">
                <div class="form-group">
                    <label>⭐ عدد النقاط المطلوب خصمها</label>
                    <input type="number" name="points_to_use" id="pointsToUse" min="<?php echo $min_points_redeem; ?>" max="<?php echo $points; ?>" value="<?php echo min($points, 100); ?>" <?php echo $active_code ? 'disabled' : ''; ?> required>
                    <small style="color:#6b7280;font-size:12px;">الحد الأدنى: <?php echo $min_points_redeem; ?> نقطة | الحد الأقصى: <?php echo number_format($points); ?> نقطة</small>
                </div>
                <button type="submit" name="generate_code" class="btn btn-primary" id="generateBtn" <?php echo $active_code ? 'disabled' : ''; ?>><i class="fas fa-qrcode"></i> <?php echo $active_code ? '⏳ انتظر انتهاء الكود الحالي' : 'توليد كود'; ?></button>
            </form>
            <div class="points-hint">
                <strong>ℹ️ كيف يعمل:</strong><br>
                1️⃣ حدد عدد النقاط التي تريد استخدامها<br>
                2️⃣ اضغط "توليد كود" - سيظهر لك كود مكون من 5 أرقام<br>
                3️⃣ <strong>انسخ الكود</strong> واعطه للكاشير عند الشراء<br>
                4️⃣ الكاشير يدخل الكود في نظام البيع لخصم النقاط<br>
                ⚠️ <strong>الصلاحية: دقيقة واحدة فقط - الكود يستخدم مرة واحدة</strong>
            </div>
        </div>
        
        <div class="card">
            <div class="flex-between">
                <h4 style="margin:0;color:#302b63;">📋 سجل الكودات</h4>
                <a href="points_portal.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-right"></i> العودة</a>
            </div>
            <?php if (!empty($used_codes) || $active_code): ?>
                <div class="code-list">
                    <?php foreach ($used_codes as $code): ?>
                        <div class="code-item">
                            <div>
                                <span class="code-text" style="color:#6b7280;"><?php echo $code['verification_code']; ?></span>
                                <span style="font-size:12px;color:#6b7280;margin-right:10px;">⭐ <?php echo number_format($code['points_used']); ?> نقطة</span>
                                <span style="font-size:11px;color:#6b7280;"><?php echo date('Y-m-d H:i', strtotime($code['created_at'])); ?></span>
                            </div>
                            <span class="status <?php echo $code['status'] == 'verified' ? 'used' : 'expired'; ?>"><?php echo $code['status'] == 'verified' ? '✅ مستخدم' : '⏰ منتهي'; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div style="text-align:center;color:#999;padding:20px;"><i class="fas fa-history" style="font-size:28px;display:block;margin-bottom:8px;"></i>لا توجد كودات سابقة</div>
            <?php endif; ?>
        </div>
        
        <div class="toast-copy" id="copyToast"><i class="fas fa-check-circle" style="color:#22c55e;"></i> ✅ تم نسخ الكود: <span id="copiedCodeText"></span></div>
    </div>
    
    <script>
        <?php if ($active_code && $time_left > 0): ?>
        let timeLeft = <?php echo $time_left; ?>;
        const timerDisplay = document.getElementById('timerDisplay');
        const timerBar = document.getElementById('timerBar');
        if (timerDisplay && timerBar) {
            const savedTime = localStorage.getItem('points_code_timeleft');
            if (savedTime) {
                const saved = parseInt(savedTime);
                if (saved > 0 && saved < timeLeft) { timeLeft = saved; }
            }
            const interval = setInterval(function() {
                timeLeft--;
                localStorage.setItem('points_code_timeleft', timeLeft);
                if (timeLeft <= 0) {
                    clearInterval(interval);
                    timerDisplay.textContent = '0';
                    timerBar.style.width = '0%';
                    localStorage.removeItem('points_code_timeleft');
                    setTimeout(function() { location.reload(); }, 1000);
                    return;
                }
                timerDisplay.textContent = timeLeft;
                const percentage = (timeLeft / 60) * 100;
                timerBar.style.width = percentage + '%';
                timerDisplay.className = 'seconds';
                if (timeLeft <= 10) {
                    timerDisplay.classList.add('danger');
                    timerBar.className = 'fill danger';
                } else if (timeLeft <= 30) {
                    timerDisplay.classList.add('warning');
                    timerBar.className = 'fill warning';
                } else {
                    timerBar.className = 'fill success';
                }
            }, 1000);
        }
        <?php endif; ?>
        
        function copyCodeDirect() {
            const codeElement = document.getElementById('generatedCode');
            if (!codeElement) return;
            let codeText = codeElement.textContent.trim();
            codeText = codeText.replace('👆 انقر لنسخ الكود', '').trim();
            if (navigator.clipboard) {
                navigator.clipboard.writeText(codeText).then(() => { showCopyToast('✅ تم نسخ الكود: ' + codeText); }).catch(() => fallbackCopyCode(codeText));
            } else {
                fallbackCopyCode(codeText);
            }
        }
        
        function fallbackCopyCode(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            showCopyToast('✅ تم نسخ الكود: ' + text);
        }
        
        function showCopyToast(message) {
            const toast = document.getElementById('copyToast');
            const textSpan = document.getElementById('copiedCodeText');
            textSpan.textContent = message.replace('✅ تم نسخ الكود: ', '');
            toast.classList.add('show');
            clearTimeout(window.copyToastTimeout);
            window.copyToastTimeout = setTimeout(function() { toast.classList.remove('show'); }, 3000);
        }
        
        function storeCodeForPOS() {
            const codeElement = document.getElementById('generatedCode');
            if (!codeElement) return;
            let codeText = codeElement.textContent.trim();
            codeText = codeText.replace('👆 انقر لنسخ الكود', '').trim();
            const pointsElement = document.querySelector('.points-info strong');
            const points = pointsElement ? pointsElement.textContent.replace(/,/g, '') : '0';
            const customerId = '<?php echo $customer_id; ?>';
            localStorage.setItem('pending_points_code', codeText);
            localStorage.setItem('pending_points_amount', points);
            localStorage.setItem('pending_customer_id', customerId);
            console.log('✅ تم حفظ الكود في localStorage:', codeText, 'للعميل:', customerId);
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($active_code): ?>
            const savedTime = localStorage.getItem('points_code_timeleft');
            if (savedTime && timerDisplay) {
                const saved = parseInt(savedTime);
                if (saved > 0 && saved < <?php echo $time_left; ?>) { timerDisplay.textContent = saved; }
            }
            setTimeout(function() { storeCodeForPOS(); }, 1000);
            <?php endif; ?>
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.5s';
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 500);
                }, 5000);
            });
        });
        
        window.addEventListener('beforeunload', function() {
            <?php if ($active_code): ?>
            const currentTime = document.getElementById('timerDisplay');
            if (currentTime) { localStorage.setItem('points_code_timeleft', currentTime.textContent); }
            <?php endif; ?>
        });
    </script>
</body>
</html>