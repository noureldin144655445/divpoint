<?php
/**
 * بوابة النقاط - نسخة مدمجة للمتجر
 * المسار: store/points.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';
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
// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    header('Location: login.php?redirect=points');
    exit;
}

$customer_id = $_SESSION['store_customer_id'];
$customer_name = $_SESSION['store_customer_name'];
$currency_name = getCurrencySymbol();

// جلب بيانات العميل
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// جلب إعدادات النقاط
$points_value = 0.10;
$min_points_redeem = 10;
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('points_value', 'min_points_redeem')");
while ($row = $stmt->fetch()) {
    if ($row['setting_key'] == 'points_value') {
        $points_value = floatval($row['setting_value']);
    }
    if ($row['setting_key'] == 'min_points_redeem') {
        $min_points_redeem = intval($row['setting_value']);
    }
}

// جلب سجل النقاط
$points_history = $pdo->prepare("
    SELECT * FROM points_log 
    WHERE customer_id = ? 
    ORDER BY id DESC LIMIT 30
");
$points_history->execute([$customer_id]);
$points_history = $points_history->fetchAll();

// توليد كود خصم
$generated_code = '';
$generated_points = 0;
$code_error = '';
$code_success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['generate_code'])) {
    $points_to_use = intval($_POST['points_to_use'] ?? 0);
    
    if ($points_to_use <= 0) {
        $code_error = '❌ الرجاء إدخال عدد النقاط';
    } elseif ($points_to_use > $customer['points']) {
        $code_error = '❌ نقاط غير كافية (المتاح: ' . number_format($customer['points']) . ')';
    } elseif ($points_to_use < $min_points_redeem) {
        $code_error = '❌ الحد الأدنى ' . $min_points_redeem . ' نقطة';
    } else {
        // توليد كود عشوائي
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
            $customer['phone'],
            $expires_at
        ]);
        
        if ($stmt->rowCount() > 0) {
            $generated_code = $verification_code;
            $generated_points = $points_to_use;
            $code_success = '✅ تم توليد الكود بنجاح! صلاحية دقيقة واحدة.';
            
            // حفظ في localStorage للاستخدام في POS
            echo '<script>
                localStorage.setItem("pending_points_code", "' . $verification_code . '");
                localStorage.setItem("pending_points_amount", "' . $points_to_use . '");
                localStorage.setItem("pending_customer_id", "' . $customer_id . '");
            </script>';
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بوابة النقاط - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .points-container {
            max-width: 800px;
            margin: 20px auto;
        }
        .points-card {
            background: #fff;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            margin-bottom: 20px;
        }
        .points-card h3 {
            margin-top: 0;
            color: #1a1a2e;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 10px;
        }
        .points-balance {
            text-align: center;
            padding: 25px;
            background: linear-gradient(135deg, #0f0c29, #302b63);
            border-radius: 12px;
            color: #fff;
        }
        .points-balance .number {
            font-size: 52px;
            font-weight: 800;
        }
        .points-balance .label {
            font-size: 16px;
            opacity: 0.8;
        }
        .points-balance .value {
            font-size: 18px;
            margin-top: 10px;
            opacity: 0.9;
        }
        .code-box {
            background: #fff;
            border: 4px solid #302b63;
            border-radius: 16px;
            padding: 25px;
            text-align: center;
            margin: 15px 0;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { border-color: #302b63; }
            50% { border-color: #f7971e; }
        }
        .code-box .code-number {
            font-size: 48px;
            font-weight: 900;
            color: #302b63;
            font-family: 'Courier New', monospace;
            letter-spacing: 8px;
            background: #f0f0f0;
            padding: 10px 20px;
            border-radius: 10px;
            display: inline-block;
            user-select: all;
            cursor: pointer;
        }
        .code-box .copy-btn {
            background: #302b63;
            color: #fff;
            border: none;
            padding: 8px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            margin-top: 10px;
            transition: all 0.3s;
        }
        .code-box .copy-btn:hover {
            background: #0f0c29;
        }
        .code-box .points-info {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
        }
        .code-box .points-info strong {
            color: #f7971e;
        }
        .code-box .timer {
            font-size: 14px;
            color: #6b7280;
            margin-top: 8px;
        }
        .code-box .timer .seconds {
            font-size: 20px;
            font-weight: bold;
            color: #dc3545;
        }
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
        .code-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            border-bottom: 1px solid #e9ecef;
            font-size: 13px;
        }
        .code-item .code-text {
            font-family: 'Courier New', monospace;
            font-weight: 700;
            font-size: 16px;
            color: #302b63;
        }
        .code-item .status {
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
        }
        .code-item .status.used {
            background: #d4edda;
            color: #155724;
        }
        .code-item .status.expired {
            background: #f8d7da;
            color: #721c24;
        }
        .code-item .status.pending {
            background: #fff3cd;
            color: #856404;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #495057;
            font-size: 14px;
        }
        .form-group input {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 15px;
        }
        .form-group input:focus {
            border-color: #302b63;
            outline: none;
        }
        .btn-generate {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            font-weight: bold;
            background: linear-gradient(145deg, #f59e0b, #d97706);
            color: #fff;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-generate:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(245,158,11,0.3);
        }
        .btn-generate:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
            text-align: center;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .no-codes {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            border: 2px dashed #e9ecef;
            border-radius: 12px;
        }
        .no-codes i {
            font-size: 36px;
            display: block;
            margin-bottom: 10px;
            color: #dee2e6;
        }
        .points-hint {
            background: #e8f4fd;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid #b8daff;
            color: #0c5460;
            font-size: 13px;
            margin-top: 5px;
        }
        .flex-between {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .btn-sm {
            padding: 6px 16px;
            font-size: 13px;
        }
        @media (max-width: 600px) {
            .points-card { padding: 18px; }
            .points-balance .number { font-size: 36px; }
            .code-box .code-number { font-size: 32px; letter-spacing: 4px; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="points-container">
            
            <!-- ===== رصيد النقاط ===== -->
            <div class="points-card">
                <div class="points-balance">
                    <div class="label">⭐ رصيد النقاط</div>
                    <div class="number"><?php echo number_format($customer['points']); ?></div>
                    <div class="label"><?php echo htmlspecialchars($customer['name']); ?></div>
                    <div class="value">
                        💰 تساوي <?php echo number_format($customer['points'] * $points_value, 2); ?> <?php echo $currency_name; ?>
                    </div>
                </div>
            </div>
            
            <!-- ===== توليد كود خصم ===== -->
            <div class="points-card">
                <h3>🆕 توليد كود خصم</h3>
                
                <?php if ($code_error): ?>
                    <div class="alert alert-danger"><?php echo $code_error; ?></div>
                <?php endif; ?>
                <?php if ($code_success): ?>
                    <div class="alert alert-success"><?php echo $code_success; ?></div>
                <?php endif; ?>
                
                <?php if ($generated_code): ?>
                    <div class="code-box">
                        <span class="status-badge">✅ كود نشط</span>
                        <div class="points-info">⭐ <strong><?php echo number_format($generated_points); ?></strong> نقطة</div>
                        <div class="code-number" id="generatedCode" onclick="copyCode()">
                            <?php echo $generated_code; ?>
                            <span style="font-size:12px;display:block;color:#999;">👆 انقر لنسخ الكود</span>
                        </div>
                        <button class="copy-btn" onclick="copyCode()">📋 نسخ الكود</button>
                        <div class="timer">⏰ يتبقى: <span class="seconds" id="timerDisplay">60</span> ثانية</div>
                        <div class="hint-box">
                            📋 <strong>انسخ الكود</strong> واعطه للكاشير عند الشراء<br>
                            ⚠️ <strong>الصلاحية: دقيقة واحدة فقط</strong>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="POST">
                        <div class="form-group">
                            <label>⭐ عدد النقاط المطلوب خصمها</label>
                            <input type="number" name="points_to_use" min="<?php echo $min_points_redeem; ?>" max="<?php echo $customer['points']; ?>" 
                                   value="<?php echo min($customer['points'], 100); ?>" required>
                            <small style="color:#6b7280;font-size:12px;">
                                الحد الأدنى: <?php echo $min_points_redeem; ?> نقطة | الحد الأقصى: <?php echo number_format($customer['points']); ?> نقطة
                            </small>
                        </div>
                        <button type="submit" name="generate_code" class="btn-generate" <?php echo $customer['points'] < $min_points_redeem ? 'disabled' : ''; ?>>
                            <i class="fas fa-qrcode"></i> توليد كود خصم
                        </button>
                    </form>
                <?php endif; ?>
                
                <div class="points-hint" style="margin-top:10px;">
                    <strong>ℹ️ كيف يعمل:</strong><br>
                    1️⃣ حدد عدد النقاط المطلوب خصمها<br>
                    2️⃣ اضغط "توليد كود خصم" - سيظهر كود مكون من 5 أرقام<br>
                    3️⃣ <strong>انسخ الكود</strong> واعطه للكاشير عند الشراء<br>
                    4️⃣ الكاشير يدخل الكود في نظام البيع لخصم النقاط
                </div>
            </div>
            
            <!-- ===== سجل النقاط ===== -->
            <div class="points-card">
                <div class="flex-between">
                    <h3 style="margin:0;">📋 سجل النقاط</h3>
                    <a href="profile.php" class="btn btn-sm btn-primary">👤 ملفي</a>
                </div>
                
                <?php if (count($points_history) > 0): ?>
                    <?php foreach ($points_history as $log): ?>
                        <div class="code-item">
                            <div>
                                <span style="font-weight:bold;color:<?php echo $log['points'] > 0 ? '#28a745' : '#dc3545'; ?>;">
                                    <?php echo $log['points'] > 0 ? '+' : ''; ?><?php echo $log['points']; ?> نقطة
                                </span>
                                <span style="font-size:12px;color:#6b7280;margin-right:10px;">
                                    <?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?>
                                </span>
                            </div>
                            <span class="status <?php echo $log['type']; ?>">
                                <?php 
                                $types = [
                                    'earned' => '✅ مكتسبة',
                                    'used' => '❌ مستخدمة',
                                    'expired' => '⏳ منتهية',
                                    'adjusted' => '🔄 تعديل'
                                ];
                                echo $types[$log['type']] ?? $log['type'];
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-codes">
                        <i class="fas fa-history"></i>
                        <p>لا توجد سجلات نقاط</p>
                    </div>
                <?php endif; ?>
            </div>
            
        </div>
    </div>

    <script>
        <?php if ($generated_code): ?>
        // ============================================
        // ✅ عداد تنازلي للكود
        // ============================================
        let timeLeft = 60;
        const timerDisplay = document.getElementById('timerDisplay');
        
        const interval = setInterval(function() {
            timeLeft--;
            if (timerDisplay) {
                timerDisplay.textContent = timeLeft;
                if (timeLeft <= 10) {
                    timerDisplay.style.color = '#dc3545';
                }
            }
            if (timeLeft <= 0) {
                clearInterval(interval);
                if (timerDisplay) {
                    timerDisplay.textContent = '0';
                    timerDisplay.style.color = '#dc3545';
                }
                setTimeout(function() {
                    location.reload();
                }, 1000);
            }
        }, 1000);
        <?php endif; ?>

        // ============================================
        // ✅ نسخ الكود
        // ============================================
        function copyCode() {
            const codeElement = document.getElementById('generatedCode');
            if (!codeElement) return;
            
            let codeText = codeElement.textContent.trim();
            codeText = codeText.replace('👆 انقر لنسخ الكود', '').trim();
            
            if (navigator.clipboard) {
                navigator.clipboard.writeText(codeText).then(() => {
                    showToast('✅ تم نسخ الكود: ' + codeText, 'success');
                }).catch(() => fallbackCopy(codeText));
            } else {
                fallbackCopy(codeText);
            }
        }

        function fallbackCopy(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            showToast('✅ تم نسخ الكود: ' + text, 'success');
        }

        // ============================================
        // ✅ Toast
        // ============================================
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            toast.className = 'store-toast show ' + type;
            const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
            toast.innerHTML = `
                <span style="font-size:20px;">${icons[type] || 'ℹ️'}</span>
                <span style="flex:1;">${message}</span>
                <button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:rgba(255,255,255,0.6);">✕</button>
            `;
            container.appendChild(toast);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;max-width:380px;width:100%;';
            document.body.appendChild(container);
            return container;
        }
    </script>
</body>
</html>