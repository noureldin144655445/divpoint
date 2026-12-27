<?php
/**
 * الخطوة 4: إعداد المدير وإنهاء التثبيت
 * المسار: install/step4.php
 * ✅ إضافة البريد الإلكتروني وسؤال الأمان
 */

// بدء الجلسة
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// التحقق من اكتمال الخطوات السابقة
if (!isset($_SESSION['db_name']) || !isset($_SESSION['system_name'])) {
    echo '<script>window.location.href="index.php?step=1";</script>';
    exit;
}

$error = '';
$install_success = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // حفظ بيانات المدير
    $admin_username = trim($_POST['admin_username']);
    $admin_email = trim($_POST['admin_email']);
    $admin_password = trim($_POST['admin_password']);
    $admin_fullname = trim($_POST['admin_fullname']);
    $security_question = trim($_POST['security_question']);
    $security_answer = trim($_POST['security_answer']);
    $language = trim($_POST['language']);
    $currency = trim($_POST['currency']);
    $theme = trim($_POST['theme']);
    
    // التحقق من صحة البيانات
    $errors = [];
    
    if (empty($admin_username)) {
        $errors[] = 'اسم المستخدم مطلوب';
    }
    if (empty($admin_email) || !filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'البريد الإلكتروني غير صحيح';
    }
    if (empty($admin_password) || strlen($admin_password) < 6) {
        $errors[] = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل';
    }
    if (empty($admin_fullname)) {
        $errors[] = 'الاسم الكامل مطلوب';
    }
    if (empty($security_question)) {
        $errors[] = 'سؤال الأمان مطلوب';
    }
    if (empty($security_answer) || strlen($security_answer) < 3) {
        $errors[] = 'إجابة سؤال الأمان مطلوبة (3 أحرف على الأقل)';
    }
    if (empty($currency)) {
        $errors[] = 'العملة مطلوبة';
    }
    
    if (!empty($errors)) {
        $error = '❌ ' . implode('<br>', $errors);
    } else {
        try {
            $pdo = new PDO(
                "mysql:host={$_SESSION['db_host']};dbname={$_SESSION['db_name']};charset=utf8mb4",
                $_SESSION['db_user'],
                $_SESSION['db_pass']
            );
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // ✅ تشفير كلمة المرور باستخدام password_hash
            $hashed_password = password_hash($admin_password, PASSWORD_BCRYPT, ['cost' => 12]);
            
            // ✅ تشفير إجابة سؤال الأمان
            $hashed_answer = password_hash($security_answer, PASSWORD_BCRYPT, ['cost' => 12]);
            
            // ✅ تحديث بيانات المدير مع البريد الإلكتروني وسؤال الأمان
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    username = ?, 
                    email = ?,
                    password = ?, 
                    full_name = ?, 
                    role = 'admin',
                    security_question = ?,
                    security_answer = ?,
                    password_changed_at = NOW()
                WHERE id = 1
            ");
            $stmt->execute([
                $admin_username,
                $admin_email,
                $hashed_password,
                $admin_fullname,
                $security_question,
                $hashed_answer
            ]);
            
            // ✅ حفظ العملة في قاعدة البيانات
            $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'system_currency'");
            $stmt->execute([$currency]);
            
            // حذف رمز العملة القديم
            $pdo->exec("DELETE FROM settings WHERE setting_key = 'currency_symbol'");
            
            // ✅ حفظ الشعار
            $logo_name = 'logo.png';
            if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] == 0) {
                $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif','svg','webp'])) {
                    $dir = '../assets/images/';
                    if (!is_dir($dir)) { mkdir($dir, 0777, true); }
                    move_uploaded_file($_FILES['logo']['tmp_name'], $dir . 'logo.' . $ext);
                    $logo_name = 'logo.' . $ext;
                }
            }
            
            // ✅ إنشاء ملف config.php
            $domain = $_SERVER['HTTP_HOST'];
            $ip = $_SERVER['SERVER_ADDR'];
            $install_date = date('Y-m-d H:i:s');
            $encryption_key = md5(uniqid() . time() . rand());
            $fingerprint = hash('sha256', $domain . '|' . $ip . '|' . $install_date . '|' . $encryption_key);
            $expiry_date = date('Y-m-d H:i:s', strtotime('+1 year'));
            
            $configContent = "<?php\n";
            $configContent .= "// ============================================\n";
            $configContent .= "// تم إنشاؤه تلقائياً بواسطة نظام التثبيت\n";
            $configContent .= "// تاريخ التثبيت: " . date('Y-m-d H:i:s') . "\n";
            $configContent .= "// ============================================\n\n";
            
            $configContent .= "// ===== قاعدة البيانات =====\n";
            $configContent .= "define('DB_HOST', '{$_SESSION['db_host']}');\n";
            $configContent .= "define('DB_NAME', '{$_SESSION['db_name']}');\n";
            $configContent .= "define('DB_USER', '{$_SESSION['db_user']}');\n";
            $configContent .= "define('DB_PASS', '{$_SESSION['db_pass']}');\n\n";
            
            $configContent .= "// ===== بيانات النشاط التجاري =====\n";
            $configContent .= "define('SYSTEM_NAME', '" . addslashes($_SESSION['system_name']) . "');\n";
            $configContent .= "define('BUSINESS_TYPE', '{$_SESSION['business_type']}');\n";
            $configContent .= "define('SYSTEM_LOGO', '{$logo_name}');\n\n";
            
            $configContent .= "// ===== إعدادات النظام =====\n";
            $configContent .= "define('SYSTEM_LANG', '{$language}');\n";
            $configContent .= "if (!defined('SYSTEM_CURRENCY')) {\n";
            $configContent .= "    define('SYSTEM_CURRENCY', '" . addslashes($currency) . "');\n";
            $configContent .= "}\n";
            $configContent .= "define('THEME', '{$theme}');\n";
            $configContent .= "define('TRIAL_DAYS', 30);\n\n";
            
            $configContent .= "// ===== 🔐 نظام التفعيل =====\n";
            $configContent .= "define('ENCRYPTION_KEY', '{$encryption_key}');\n";
            $configContent .= "define('INSTALL_DATE', '{$install_date}');\n";
            $configContent .= "define('INSTALL_DOMAIN', '{$domain}');\n";
            $configContent .= "define('INSTALL_IP', '{$ip}');\n";
            $configContent .= "define('INSTALL_FINGERPRINT', '{$fingerprint}');\n";
            $configContent .= "define('ACTIVATION_EXPIRY', '{$expiry_date}');\n";
            $configContent .= "define('APP_VERSION', '2.0.0');\n";
            $configContent .= "?>";
            
            file_put_contents('../config/config.php', $configContent);
            file_put_contents('../config/install.lock', 'LOCKED - ' . date('Y-m-d H:i:s'));
            
            // تخزين بيانات الجلسة
            $_SESSION['user_id'] = 1;
            $_SESSION['username'] = $admin_username;
            $_SESSION['user_email'] = $admin_email;
            $_SESSION['user_role'] = 'admin';
            $_SESSION['system_name'] = $_SESSION['system_name'];
            $_SESSION['language'] = $language;
            $_SESSION['currency'] = $currency;
            $_SESSION['theme'] = $theme;
            
            $install_success = true;
            
        } catch (PDOException $e) {
            $error = '❌ خطأ في قاعدة البيانات: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعداد المدير -  شركة نقطه تطوير - نظام المبيعات</title>
    <style>
        .success-box { background: #d4edda; color: #155724; padding: 20px; border-radius: 8px; margin: 20px 0; border: 1px solid #c3e6cb; }
        .credentials-box { background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 15px 0; border-right: 4px solid #28a745; }
        .credentials-box p { margin: 8px 0; }
        .btn-dashboard { background: #28a745; color: #fff; padding: 15px 40px; border: none; border-radius: 8px; font-size: 18px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-dashboard:hover { background: #218838; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: #555; }
        .form-group input, .form-group select { width: 100%; padding: 10px 15px; border: 2px solid #e9ecef; border-radius: 8px; font-size: 14px; transition: all 0.3s; }
        .form-group input:focus, .form-group select:focus { border-color: #1a1a2e; outline: none; box-shadow: 0 0 0 3px rgba(26,26,46,0.1); }
        .btn { padding: 12px 30px; border: none; border-radius: 8px; font-size: 16px; font-weight: bold; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-group { display: flex; gap: 10px; margin-top: 20px; flex-wrap: wrap; }
        .alert-danger { background: #f8d7da; color: #721c24; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .info-box { background: #d1ecf1; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 14px; }
        .currency-hint { font-size: 12px; color: #999; margin-top: 3px; display: block; }
        .security-box { background: #fff3cd; padding: 15px; border-radius: 8px; border: 1px solid #ffc107; margin-bottom: 15px; }
        .security-box label { color: #856404; }
        .security-box .form-group { margin-bottom: 12px; }
        .required-star { color: #dc3545; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .btn-group { flex-direction: column; } .btn-group .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <div style="max-width: 650px; margin: 0 auto; padding: 20px;">
        <?php if ($install_success): ?>
            <div class="success-box">
                <h2>✅ تم تثبيت النظام بنجاح!</h2>
                <p>تهانينا! تم تثبيت نظام المبيعات المتكامل بنجاح.</p>
                
                <div class="credentials-box">
                    <p><strong>👤 اسم المستخدم:</strong> <?php echo htmlspecialchars($admin_username); ?></p>
                    <p><strong>📧 البريد الإلكتروني:</strong> <?php echo htmlspecialchars($admin_email); ?></p>
                    <p><strong>🔑 كلمة المرور:</strong> <?php echo htmlspecialchars($admin_password); ?></p>
                    <p><strong>🏢 اسم النظام:</strong> <?php echo htmlspecialchars($_SESSION['system_name']); ?></p>
                    <p><strong>💰 العملة:</strong> <?php echo htmlspecialchars($currency); ?></p>
                    <p style="color: #856404; background: #fff3cd; padding: 10px; border-radius: 5px; margin-top: 10px;">⚠️ يرجى حفظ بيانات الدخول في مكان آمن</p>
                </div>
                
                <div class="info-box">
                    <strong>🔐 سيتم توجيهك الآن إلى صفحة التفعيل</strong><br>
                    يمكنك اختيار:<br>
                    ✅ <strong>تفعيل النظام</strong> باستخدام كود التفعيل<br>
                    ✅ <strong>تجربة النظام</strong> لمدة 30 يوم مجاناً
                </div>
                
                <p style="margin: 20px 0;">
                    <a href="../admin/activate.php" class="btn-dashboard">🔐 الذهاب إلى صفحة التفعيل</a>
                </p>
            </div>
        <?php elseif (!empty($error)): ?>
            <div class="alert-danger">
                <h3>❌ حدث خطأ</h3>
                <p><?php echo $error; ?></p>
                <a href="index.php?step=3" class="btn btn-secondary" style="margin-top: 10px;">↩ العودة</a>
            </div>
        <?php else: ?>
            <div style="padding: 10px 0;">
                <h3 style="font-size: 20px; color: #333; margin-bottom: 5px;">👤 إعداد المدير</h3>
                <p style="color: #999; font-size: 14px; margin-bottom: 20px;">الرجاء إعداد بيانات المدير وإعدادات النظام الأساسية</p>
                
                <div class="info-box">
                    <strong>🔐 بعد التثبيت سيتم توجيهك إلى صفحة التفعيل</strong><br>
                    يمكنك اختيار تفعيل النظام أو تجربته لمدة 30 يوم
                </div>
                
                <form method="POST" enctype="multipart/form-data">
                    <!-- ===== بيانات المدير ===== -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>👤 اسم المستخدم <span class="required-star">*</span></label>
                            <input type="text" name="admin_username" value="admin" required>
                        </div>
                        <div class="form-group">
                            <label>📧 البريد الإلكتروني <span class="required-star">*</span></label>
                            <input type="email" name="admin_email" value="admin@divpoint.me" required>
                            <small style="color: #999;">سيستخدم لتسجيل الدخول واستعادة كلمة المرور</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>🔑 كلمة المرور <span class="required-star">*</span></label>
                            <input type="password" name="admin_password" value="123456" required minlength="6">
                            <small style="color: #999;">يُفضل استخدام كلمة مرور قوية (6 أحرف على الأقل)</small>
                        </div>
                        <div class="form-group">
                            <label>👤 الاسم الكامل <span class="required-star">*</span></label>
                            <input type="text" name="admin_fullname" value="مدير النظام" required>
                        </div>
                    </div>
                    
                    <!-- ===== سؤال الأمان ===== -->
                    <div class="security-box">
                        <h4 style="margin-bottom: 10px; color: #856404;">🔐 سؤال الأمان لاستعادة كلمة المرور</h4>
                        <p style="font-size: 13px; color: #856404; margin-bottom: 10px;">
                            سيستخدم هذا السؤال لاستعادة كلمة المرور في حال نسيانها
                        </p>
                        
                        <div class="form-group">
                            <label>❓ سؤال الأمان <span class="required-star">*</span></label>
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
                            <label>🔑 إجابة سؤال الأمان <span class="required-star">*</span></label>
                            <input type="text" name="security_answer" placeholder="أدخل إجابة سؤال الأمان" required minlength="3">
                            <small style="color: #856404;">تاكد من حفظ هذه البيانات في مكان امن لانها مهمه جداً</small>
                        </div>
                    </div>
                    
                    <!-- ===== إعدادات النظام ===== -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>🌐 اللغة الافتراضية</label>
                            <select name="language">
                                <option value="ar">العربية</option>
                                <option value="en">English</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>💰 العملة <span class="required-star">*</span></label>
                            <input type="text" id="currencyInput" name="currency" value="جنيه مصري" placeholder="مثال: ريال, جنيه مصري, دولار" required>
                            <small class="currency-hint">أدخل اسم العملة (سيظهر في جميع العمليات المالية)</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>🖼️ شعار النظام</label>
                            <input type="file" name="logo" accept="image/*">
                            <small style="color: #999;">سيظهر الشعار على الفواتير وفي واجهة النظام</small>
                        </div>
                        <div class="form-group">
                            <label>🎨 الثيم الافتراضي</label>
                            <select name="theme">
                                <option value="default">افتراضي</option>
                                <option value="fashion">أزياء</option>
                                <option value="restaurant">مطاعم</option>
                                <option value="cafe">كافيه</option>
                                <option value="jewelry">مجوهرات</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-success">✅ إنهاء التثبيت</button>
                        <a href="index.php?step=3" class="btn btn-secondary">↩ رجوع</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>