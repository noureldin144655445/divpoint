<?php
session_start();
require_once 'includes/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$message = '';

// ============================================
// تحديث السؤال المرجعي
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_security'])) {
    $question = trim($_POST['security_question']);
    $answer = trim($_POST['security_answer']);
    
    if (!empty($question) && !empty($answer)) {
        $hashedAnswer = md5($answer);
        $stmt = $pdo->prepare("UPDATE users SET security_question = ?, security_answer = ? WHERE id = ?");
        $stmt->execute([$question, $hashedAnswer, $userId]);
        $message = '✅ تم تحديث السؤال المرجعي بنجاح';
    } else {
        $message = '❌ الرجاء إدخال السؤال والإجابة';
    }
}

// ============================================
// تفعيل/إلغاء البصمة
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_biometric'])) {
    $enabled = isset($_POST['biometric_enabled']) ? 1 : 0;
    
    if ($enabled == 1) {
        // توليد مفتاح بصمة وهمي (في الواقع سيتم من الجهاز)
        $biometricKey = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare("UPDATE users SET biometric_enabled = 1, biometric_key = ? WHERE id = ?");
        $stmt->execute([$biometricKey, $userId]);
        $message = '✅ تم تفعيل البصمة بنجاح';
    } else {
        $stmt = $pdo->prepare("UPDATE users SET biometric_enabled = 0, biometric_key = NULL WHERE id = ?");
        $stmt->execute([$userId]);
        $message = '✅ تم إلغاء تفعيل البصمة';
    }
}

// جلب بيانات المستخدم
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعدادات الأمان</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Tahoma', 'Segoe UI', Arial, sans-serif;
            background: #f5f5f5;
            padding: 20px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        h2 { color: #1a1a2e; margin-bottom: 20px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: #555; }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 15px;
        }
        .form-group input:focus {
            border-color: #1a1a2e;
            outline: none;
        }
        .btn {
            padding: 12px 30px;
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
        }
        .btn-success { background: #28a745; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: #dc3545; }
        .btn-danger:hover { background: #c82333; }
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .section { 
            background: #f8f9fa; 
            padding: 20px; 
            border-radius: 10px; 
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        .section-title {
            font-size: 18px;
            font-weight: bold;
            color: #1a1a2e;
            margin-bottom: 15px;
        }
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 34px;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        .slider:before {
            position: absolute;
            content: "";
            height: 26px;
            width: 26px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        input:checked + .slider { background-color: #28a745; }
        input:checked + .slider:before { transform: translateX(26px); }
        .biometric-status {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-top: 10px;
        }
        .biometric-status .status-text {
            font-size: 14px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>🔐 إعدادات الأمان</h2>
        <p style="color:#666;margin-bottom:20px;">مرحباً <strong><?php echo htmlspecialchars($_SESSION['user_fullname'] ?? $_SESSION['username']); ?></strong></p>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <!-- ========================================== -->
        <!-- السؤال المرجعي -->
        <!-- ========================================== -->
        <div class="section">
            <div class="section-title">❓ السؤال المرجعي</div>
            <p style="color:#666;font-size:13px;margin-bottom:15px;">استخدم هذا السؤال لاستعادة كلمة المرور في حال نسيانها</p>
            
            <form method="POST">
                <div class="form-group">
                    <label>السؤال المرجعي</label>
                    <select name="security_question" required>
                        <option value="">-- اختر سؤالاً --</option>
                        <option value="ما هو اسم والدتك؟" <?php echo ($user['security_question'] == 'ما هو اسم والدتك؟') ? 'selected' : ''; ?>>ما هو اسم والدتك؟</option>
                        <option value="ما هو اسم والدك؟" <?php echo ($user['security_question'] == 'ما هو اسم والدك؟') ? 'selected' : ''; ?>>ما هو اسم والدك؟</option>
                        <option value="ما هو اسم حيوانك الأليف؟" <?php echo ($user['security_question'] == 'ما هو اسم حيوانك الأليف؟') ? 'selected' : ''; ?>>ما هو اسم حيوانك الأليف؟</option>
                        <option value="ما هو اسم مدرستك الأولى؟" <?php echo ($user['security_question'] == 'ما هو اسم مدرستك الأولى؟') ? 'selected' : ''; ?>>ما هو اسم مدرستك الأولى؟</option>
                        <option value="ما هي المدينة التي ولدت فيها؟" <?php echo ($user['security_question'] == 'ما هي المدينة التي ولدت فيها؟') ? 'selected' : ''; ?>>ما هي المدينة التي ولدت فيها؟</option>
                        <option value="ما هو اسم صديقك المفضل؟" <?php echo ($user['security_question'] == 'ما هو اسم صديقك المفضل؟') ? 'selected' : ''; ?>>ما هو اسم صديقك المفضل؟</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>الإجابة</label>
                    <input type="text" name="security_answer" placeholder="أدخل الإجابة" required>
                    <div style="font-size:12px;color:#999;margin-top:5px;">الإجابة ستُشفر وتُخزن بشكل آمن</div>
                </div>
                <button type="submit" name="update_security" class="btn">💾 حفظ السؤال المرجعي</button>
            </form>
        </div>
        
        <!-- ========================================== -->
        <!-- البصمة -->
        <!-- ========================================== -->
        <div class="section">
            <div class="section-title">🖐️ البصمة البيومترية</div>
            <p style="color:#666;font-size:13px;margin-bottom:15px;">استخدم بصمتك لتسجيل الدخول أو استعادة كلمة المرور بسرعة</p>
            
            <form method="POST">
                <div class="biometric-status">
                    <label class="toggle-switch">
                        <input type="checkbox" name="biometric_enabled" <?php echo ($user['biometric_enabled'] == 1) ? 'checked' : ''; ?> onchange="this.form.submit()">
                        <span class="slider"></span>
                    </label>
                    <span class="status-text">
                        <?php echo ($user['biometric_enabled'] == 1) ? '✅ مفعلة' : '❌ غير مفعلة'; ?>
                    </span>
                </div>
                <input type="hidden" name="toggle_biometric" value="1">
            </form>
            
            <?php if ($user['biometric_enabled'] == 1): ?>
                <div style="margin-top:15px;padding:10px;background:#d4edda;border-radius:5px;font-size:13px;color:#155724;">
                    ✅ البصمة مفعلة. يمكنك استخدامها لاستعادة كلمة المرور.
                </div>
            <?php else: ?>
                <div style="margin-top:15px;padding:10px;background:#f8d7da;border-radius:5px;font-size:13px;color:#721c24;">
                    ⚠️ البصمة غير مفعلة. قم بتفعيلها لاستخدامها كطريقة استعادة.
                </div>
            <?php endif; ?>
        </div>
        
        <!-- ========================================== -->
        <!-- سجل المحاولات -->
        <!-- ========================================== -->
        <div class="section">
            <div class="section-title">📋 سجل محاولات استعادة كلمة المرور</div>
            <?php
            $stmt = $pdo->prepare("SELECT * FROM password_reset_attempts WHERE user_id = ? OR email = (SELECT email FROM users WHERE id = ?) ORDER BY attempt_time DESC LIMIT 10");
            $stmt->execute([$userId, $userId]);
            $attempts = $stmt->fetchAll();
            
            if (count($attempts) > 0):
            ?>
                <table style="width:100%;font-size:13px;border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:2px solid #dee2e6;">
                            <th style="padding:8px;text-align:right;">التاريخ</th>
                            <th style="padding:8px;text-align:right;">النوع</th>
                            <th style="padding:8px;text-align:right;">الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attempts as $attempt): ?>
                            <tr style="border-bottom:1px solid #eee;">
                                <td style="padding:8px;"><?php echo date('Y-m-d H:i', strtotime($attempt['attempt_time'])); ?></td>
                                <td style="padding:8px;">
                                    <?php 
                                    $types = [
                                        'security_question' => '❓ سؤال مرجعي',
                                        'biometric' => '🖐️ بصمة',
                                        'email' => '📧 بريد إلكتروني'
                                    ];
                                    echo $types[$attempt['attempt_type']] ?? $attempt['attempt_type'];
                                    ?>
                                </td>
                                <td style="padding:8px;">
                                    <?php echo $attempt['success'] ? '✅ نجاح' : '❌ فشل'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="color:#666;font-size:13px;">لا توجد محاولات سابقة</p>
            <?php endif; ?>
        </div>
        
        <div style="text-align:center;margin-top:20px;">
            <a href="admin/index.php" style="color:#1a1a2e;text-decoration:none;">← العودة إلى لوحة التحكم</a>
        </div>
    </div>
</body>
</html>