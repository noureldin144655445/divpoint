<?php
/**
 * الإعدادات العامة مع إدارة الشعار
 * المسار: admin/settings.php
 * 🔐 معدل مع CSRF Protection
 * ✅ تسجيل النشاطات (تغيير الإعدادات - إعادة ضبط المنتجات - إعادة ضبط النظام)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// التحقق من صلاحية المدير
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$message = '';
$message_type = '';

// ============================================
// ✅ التحقق من CSRF
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $message = '❌ خطأ أمني: توكن غير صالح. يرجى تحديث الصفحة والمحاولة مرة أخرى.';
        $message_type = 'error';
    } else {
        // ============================================
        // ✅ معالجة رفع الشعار
        // ============================================
        if (isset($_POST['upload_logo'])) {
            
            if (!isset($_FILES['logo']) || $_FILES['logo']['error'] == UPLOAD_ERR_NO_FILE) {
                $message = '❌ الرجاء اختيار صورة أولاً';
                $message_type = 'error';
            } else {
                $file = $_FILES['logo'];
                
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $message = '❌ حدث خطأ في رفع الملف';
                    $message_type = 'error';
                } else {
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
                    
                    if (!in_array($ext, $allowed)) {
                        $message = '❌ نوع الملف غير مدعوم';
                        $message_type = 'error';
                    } elseif ($file['size'] > 2 * 1024 * 1024) {
                        $message = '❌ حجم الملف كبير جداً';
                        $message_type = 'error';
                    } else {
                        $target_dir = __DIR__ . '/../assets/images/';
                        if (!is_dir($target_dir)) {
                            mkdir($target_dir, 0777, true);
                        }
                        
                        foreach (glob($target_dir . 'logo.*') as $old) {
                            @unlink($old);
                        }
                        
                        $target_file = $target_dir . 'logo.' . $ext;
                        
                        if (move_uploaded_file($file['tmp_name'], $target_file)) {
                            $message = '✅ تم تحديث الشعار بنجاح';
                            $message_type = 'success';
                        } else {
                            $message = '❌ فشل رفع الشعار';
                            $message_type = 'error';
                        }
                    }
                }
            }
        }
        
        // ============================================
        // ✅ معالجة حذف الشعار
        // ============================================
        elseif (isset($_POST['delete_logo'])) {
            $target_dir = __DIR__ . '/../assets/images/';
            $deleted = false;
            foreach (glob($target_dir . 'logo.*') as $old) {
                if (is_file($old)) {
                    unlink($old);
                    $deleted = true;
                }
            }
            if ($deleted) {
                $message = '✅ تم حذف الشعار بنجاح';
                $message_type = 'success';
            } else {
                $message = '❌ لا يوجد شعار لحذفه';
                $message_type = 'error';
            }
        }
        
        // ============================================
        // ✅ معالجة حفظ الإعدادات العادية
        // ============================================
        else {
            if (isset($_POST['reset_products'])) {
                try {
                    // ✅ تسجيل نشاط إعادة ضبط المنتجات
                    logActivity($pdo, 'reset', 'products', null, null, null, null, 'تم إعادة ضبط جميع المنتجات');
                    
                    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    
                    if (in_array('inventory_logs', $tables)) {
                        $pdo->exec("DELETE FROM inventory_logs");
                    }
                    if (in_array('invoice_items', $tables)) {
                        $pdo->exec("DELETE FROM invoice_items");
                    }
                    if (in_array('purchase_invoice_items', $tables)) {
                        $pdo->exec("DELETE FROM purchase_invoice_items");
                    }
                    
                    $pdo->exec("DELETE FROM products");
                    $pdo->exec("ALTER TABLE products AUTO_INCREMENT = 1");
                    
                    $message = '✅ تم إعادة ضبط جميع المنتجات بنجاح';
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = '❌ حدث خطأ: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
            
            elseif (isset($_POST['reset_system'])) {
                try {
                    // ✅ تسجيل نشاط إعادة ضبط النظام
                    logActivity($pdo, 'reset', 'system', null, null, null, null, 'تم إعادة ضبط النظام بالكامل (باستثناء المستخدمين)');
                    
                    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    
                    $tablesToDelete = [
                        'sales_return_items', 'sales_returns', 
                        'purchase_return_items', 'purchase_returns',
                        'invoice_items', 'invoices',
                        'purchase_invoice_items', 'purchase_invoices',
                        'inventory_logs', 'points_log',
                        'suspended_invoices',
                        'receipt_vouchers', 'payment_vouchers',
                        'payment_transactions', 'payment_balances',
                        'expenses',
                        'parties'
                    ];
                    
                    foreach ($tablesToDelete as $table) {
                        if (in_array($table, $tables)) {
                            $pdo->exec("DELETE FROM $table");
                        }
                    }
                    
                    if (in_array('products', $tables)) {
                        $pdo->exec("DELETE FROM products");
                        $pdo->exec("ALTER TABLE products AUTO_INCREMENT = 1");
                    }
                    if (in_array('customers', $tables)) {
                        $pdo->exec("DELETE FROM customers");
                        $pdo->exec("ALTER TABLE customers AUTO_INCREMENT = 1");
                    }
                    if (in_array('suppliers', $tables)) {
                        $pdo->exec("DELETE FROM suppliers");
                        $pdo->exec("ALTER TABLE suppliers AUTO_INCREMENT = 1");
                    }
                    if (in_array('invoices', $tables)) {
                        $pdo->exec("ALTER TABLE invoices AUTO_INCREMENT = 1");
                    }
                    if (in_array('purchase_invoices', $tables)) {
                        $pdo->exec("ALTER TABLE purchase_invoices AUTO_INCREMENT = 1");
                    }
                    
                    $message = '✅ تم إعادة ضبط النظام بالكامل بنجاح (باستثناء المستخدمين)';
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = '❌ حدث خطأ: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
            
            else {
                // ✅ جلب الإعدادات القديمة لتسجيل النشاط
                $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
                $old_settings = [];
                while ($row = $stmt->fetch()) {
                    $old_settings[$row['setting_key']] = $row['setting_value'];
                }
                
                try {
                    $currency = trim($_POST['currency']);
                    $language = $_POST['language'] ?? 'ar';
                    
                    $updates = [
                        'system_currency' => $currency,
                        'system_lang' => $language,
                        'tax_rate' => floatval($_POST['tax_rate']),
                        'low_stock_alert' => intval($_POST['low_stock_alert']),
                        'date_format' => $_POST['date_format'],
                        'time_format' => $_POST['time_format'],
                        'print_invoice_size' => $_POST['print_invoice_size'] ?? 'receipt',
                        'print_barcode_paper_width' => $_POST['print_barcode_paper_width'] ?? '25',
                        'print_barcode_paper_height' => $_POST['print_barcode_paper_height'] ?? '38',
                        'print_barcode_width' => $_POST['print_barcode_width'] ?? 2,
                        'print_barcode_height' => $_POST['print_barcode_height'] ?? 1,
                        'print_barcode_per_row' => $_POST['print_barcode_per_row'] ?? 1,
                    ];
                    
                    $pdo->exec("DELETE FROM settings WHERE setting_key = 'currency_symbol'");
                    
                    foreach ($updates as $key => $value) {
                        $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
                        $stmt->execute([$value, $key]);
                    }
                    
                    // ✅ تسجيل نشاط تغيير الإعدادات
                    $new_settings = [];
                    foreach ($updates as $key => $value) {
                        if (isset($old_settings[$key]) && $old_settings[$key] != $value) {
                            $new_settings[$key] = $value;
                        }
                    }
                    if (!empty($new_settings)) {
                        logActivity($pdo, 'edit', 'settings', null, null, json_encode($old_settings), json_encode($new_settings), 'تم تغيير إعدادات النظام');
                    }
                    
                    $_SESSION['system_name'] = $_POST['system_name'];
                    $_SESSION['currency'] = $currency;
                    $_SESSION['language'] = $language;
                    
                    if (!defined('SYSTEM_CURRENCY')) {
                        define('SYSTEM_CURRENCY', $currency);
                    }
                    if (!defined('SYSTEM_LANG')) {
                        define('SYSTEM_LANG', $language);
                    }
                    
                    if (function_exists('opcache_reset')) {
                        @opcache_reset();
                    }
                    
                    $message = '✅ تم حفظ الإعدادات بنجاح';
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $message = '❌ حدث خطأ: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
        }
        
        // ✅ تجديد توكن CSRF بعد كل عملية
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

// جلب الإعدادات من قاعدة البيانات
$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// الإعدادات الافتراضية
$defaults = [
    'system_name' => $_SESSION['system_name'] ?? 'نظام المبيعات',
    'system_currency' => $settings['system_currency'] ?? 'ريال',
    'system_lang' => $settings['system_lang'] ?? 'ar',
    'tax_rate' => $settings['tax_rate'] ?? 15,
    'low_stock_alert' => $settings['low_stock_alert'] ?? 5,
    'date_format' => $settings['date_format'] ?? 'Y-m-d',
    'time_format' => $settings['time_format'] ?? 'H:i',
    'print_invoice_size' => $settings['print_invoice_size'] ?? 'receipt',
    'print_barcode_paper_width' => $settings['print_barcode_paper_width'] ?? '25',
    'print_barcode_paper_height' => $settings['print_barcode_paper_height'] ?? '38',
    'print_barcode_width' => $settings['print_barcode_width'] ?? 2,
    'print_barcode_height' => $settings['print_barcode_height'] ?? 1,
    'print_barcode_per_row' => $settings['print_barcode_per_row'] ?? 1,
];

// جلب قائمة اللغات المتاحة
$availableLanguages = [];
$langDir = __DIR__ . '/../languages/';
if (is_dir($langDir)) {
    $files = scandir($langDir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'php' && $file !== 'index.php') {
            $code = pathinfo($file, PATHINFO_FILENAME);
            $names = [
                'ar' => 'العربية',
                'en' => 'English',
                'fr' => 'Français',
                'es' => 'Español',
                'de' => 'Deutsch'
            ];
            $availableLanguages[$code] = $names[$code] ?? $code;
        }
    }
}
$current_lang = $_SESSION['language'] ?? $defaults['system_lang'] ?? 'ar';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();

// ============================================
// ✅ جلب الشعار الأحدث مع منع التخزين المؤقت
// ============================================
$logo_exists = false;
$logo_url = '';
$logo_files = glob(__DIR__ . '/../assets/images/logo.*');
if (count($logo_files) > 0) {
    usort($logo_files, function($a, $b) {
        return filemtime($b) - filemtime($a);
    });
    $logo_exists = true;
    $logo_path = str_replace(__DIR__ . '/..', '..', $logo_files[0]);
    $logo_url = $logo_path . '?v=' . time();
}

// ✅ توليد توكن CSRF
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الإعدادات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .settings-container { padding: 20px; max-width: 800px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; align-items: center; gap: 10px; }
        .card-title .icon { width: 35px; height: 35px; background: var(--primary-color); color: #fff; border-radius: 5px; display: flex; align-items: center; justify-content: center; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-group input[type="file"] { padding: 8px; border: 2px dashed var(--border-color); cursor: pointer; background: var(--bg-input); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .reset-section { border: 2px solid #dc3545; border-radius: 10px; padding: 20px; background: var(--bg-card); }
        .reset-section .warning { color: #dc3545; font-weight: bold; display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .info-text { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .logo-preview { 
            max-width: 120px; 
            max-height: 120px; 
            border-radius: 8px; 
            border: 2px solid var(--border-color); 
            padding: 5px; 
            margin: 5px 0;
            background: #fff;
            object-fit: contain;
        }
        .logo-box {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            padding: 10px;
            background: var(--bg-secondary);
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }
        .logo-upload-section {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid var(--border-color);
        }
        .logo-upload-section form {
            display: flex;
            gap: 10px;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        .logo-upload-section .form-group {
            flex: 1;
            min-width: 200px;
            margin-bottom: 0;
        }
        .no-cache {
            margin-top: 10px;
            font-size: 12px;
            color: #999;
        }
        .no-cache .badge {
            background: #17a2b8;
            color: #fff;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .csrf-hidden { display: none; }
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .btn { width: 100%; justify-content: center; }
            .logo-upload-section form { flex-direction: column; align-items: stretch; }
            .logo-upload-section .form-group { min-width: unset; }
        }
    </style>
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="settings-container">
            <h2><i class="fas fa-cog"></i> الإعدادات</h2>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <!-- ===== الإعدادات العامة ===== -->
            <div class="card">
                <div class="card-title"><span class="icon"><i class="fas fa-sliders-h"></i></span> الإعدادات العامة</div>
                
                <!-- ===== الفورم الرئيسي ===== -->
                <form method="POST" id="settingsForm">
                    <?php echo csrf_field(); ?>
                    
                    <!-- ===== صف 1: اسم النظام ===== -->
                    <div class="form-group">
                        <label>🏢 اسم النظام</label>
                        <input type="text" name="system_name" value="<?php echo htmlspecialchars($system_name); ?>" required>
                    </div>
                    
                    <!-- ===== صف 2: العملة + تنبيه المخزون المنخفض ===== -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>💰 العملة *</label>
                            <input type="text" name="currency" value="<?php echo htmlspecialchars($defaults['system_currency']); ?>" placeholder="مثال: جنيه مصري, ريال سعودي, دولار" required>
                            <small class="info-text">اسم العملة التي ستظهر في الفواتير</small>
                        </div>
                        <div class="form-group">
                            <label>🔔 تنبيه المخزون المنخفض</label>
                            <input type="number" name="low_stock_alert" value="<?php echo $defaults['low_stock_alert']; ?>" min="0">
                            <small class="info-text">الحد الأدنى للمخزون قبل التنبيه</small>
                        </div>
                    </div>
                    
                    <!-- ===== صف 3: اللغة + نسبة الضريبة ===== -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>🌐 اللغة</label>
                            <select name="language" id="languageSelect">
                                <?php foreach ($availableLanguages as $code => $name): ?>
                                    <option value="<?php echo $code; ?>" <?php echo ($code == $current_lang) ? 'selected' : ''; ?>>
                                        <?php echo $name; ?> (<?php echo strtoupper($code); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="info-text">اختر اللغة التي تريد استخدامها في النظام</small>
                        </div>
                        <div class="form-group">
                            <label>📊 نسبة الضريبة (%)</label>
                            <input type="number" name="tax_rate" value="<?php echo $defaults['tax_rate']; ?>" step="0.01" min="0" max="100">
                            <small class="info-text">نسبة الضريبة المضافة على الفواتير</small>
                        </div>
                    </div>
                    
                    <!-- ===== صف 4: تنسيق التاريخ + تنسيق الوقت ===== -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>📅 تنسيق التاريخ</label>
                            <select name="date_format">
                                <option value="Y-m-d" <?php echo $defaults['date_format'] == 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                                <option value="d-m-Y" <?php echo $defaults['date_format'] == 'd-m-Y' ? 'selected' : ''; ?>>DD-MM-YYYY</option>
                                <option value="m/d/Y" <?php echo $defaults['date_format'] == 'm/d/Y' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
                            </select>
                            <small class="info-text">تنسيق عرض التاريخ</small>
                        </div>
                        <div class="form-group">
                            <label>🕐 تنسيق الوقت</label>
                            <select name="time_format">
                                <option value="H:i" <?php echo $defaults['time_format'] == 'H:i' ? 'selected' : ''; ?>>24 ساعة</option>
                                <option value="h:i A" <?php echo $defaults['time_format'] == 'h:i A' ? 'selected' : ''; ?>>12 ساعة</option>
                            </select>
                            <small class="info-text">تنسيق عرض الوقت</small>
                        </div>
                    </div>
                    
                    <!-- ============================================ -->
                    <!-- ✅ إعدادات الطباعة -->
                    <!-- ============================================ -->
                    <div class="card" style="margin-top:20px;border:2px solid var(--primary-color);">
                        <div class="card-title"><span class="icon"><i class="fas fa-print"></i></span> إعدادات الطباعة</div>
                        
                        <div style="background:var(--bg-card);padding:12px;border-radius:8px;margin-bottom:15px;border:1px solid var(--border-color);">
                            <h4 style="margin-bottom:10px;color:var(--text-primary);"><i class="fas fa-receipt"></i> طابعة الفواتير (ريسيت)</h4>
                            <div class="form-group">
                                <label>📄 حجم الفاتورة</label>
                                <select name="print_invoice_size">
                                    <option value="receipt" <?php echo ($defaults['print_invoice_size'] ?? 'receipt') == 'receipt' ? 'selected' : ''; ?>>🧾 ريسيت (صغير 80mm)</option>
                                    <option value="a4" <?php echo ($defaults['print_invoice_size'] ?? 'receipt') == 'a4' ? 'selected' : ''; ?>>📄 A4</option>
                                </select>
                                <small class="info-text">اختر حجم الطباعة المناسب لطابعتك</small>
                            </div>
                        </div>
                        
                        <div style="background:var(--bg-card);padding:12px;border-radius:8px;border:1px solid var(--border-color);">
                            <h4 style="margin-bottom:10px;color:var(--text-primary);"><i class="fas fa-barcode"></i> طابعة الباركود</h4>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>📏 عرض ورق الباركود (ملم)</label>
                                    <input type="number" name="print_barcode_paper_width" step="1" min="10" max="100" value="<?php echo $defaults['print_barcode_paper_width'] ?? 25; ?>">
                                    <small class="info-text">مثال: 25 ملم</small>
                                </div>
                                <div class="form-group">
                                    <label>📏 ارتفاع ورق الباركود (ملم)</label>
                                    <input type="number" name="print_barcode_paper_height" step="1" min="10" max="100" value="<?php echo $defaults['print_barcode_paper_height'] ?? 38; ?>">
                                    <small class="info-text">مثال: 38 ملم</small>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>📏 عرض الباركود (سم)</label>
                                    <input type="number" name="print_barcode_width" step="0.1" min="0.5" max="5" value="<?php echo $defaults['print_barcode_width'] ?? 2; ?>">
                                    <small class="info-text">عرض الباركود داخل الورقة</small>
                                </div>
                                <div class="form-group">
                                    <label>📏 ارتفاع الباركود (سم)</label>
                                    <input type="number" name="print_barcode_height" step="0.1" min="0.5" max="3" value="<?php echo $defaults['print_barcode_height'] ?? 1; ?>">
                                    <small class="info-text">ارتفاع الباركود داخل الورقة</small>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>🔢 عدد الباركودات في الصف</label>
                                <select name="print_barcode_per_row">
                                    <option value="1" <?php echo ($defaults['print_barcode_per_row'] ?? 1) == 1 ? 'selected' : ''; ?>>1</option>
                                    <option value="2" <?php echo ($defaults['print_barcode_per_row'] ?? 1) == 2 ? 'selected' : ''; ?>>2</option>
                                    <option value="3" <?php echo ($defaults['print_barcode_per_row'] ?? 1) == 3 ? 'selected' : ''; ?>>3</option>
                                    <option value="4" <?php echo ($defaults['print_barcode_per_row'] ?? 1) == 4 ? 'selected' : ''; ?>>4</option>
                                </select>
                                <small class="info-text">عدد الباركودات في كل صف (يفضل 1 للورق الصغير)</small>
                            </div>
                        </div>
                    </div>
                    
                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:20px;">
                        <button type="submit" class="btn btn-success" id="saveSettingsBtn"><i class="fas fa-save"></i> حفظ الإعدادات</button>
                        <button type="button" class="btn btn-info" onclick="refreshSession()">
                            <i class="fas fa-sync-alt"></i> تحديث الجلسة
                        </button>
                    </div>
                    <div class="no-cache">
                        <span class="badge">🔄 يتم تحديث الإعدادات فوراً</span>
                        <span style="margin-right:10px;">آخر تحديث: <?php echo date('Y-m-d H:i:s'); ?></span>
                    </div>
                </form>
                
                <!-- ============================================ -->
                <!-- ✅ إدارة الشعار -->
                <!-- ============================================ -->
                <div style="margin-top:30px;border-top:2px solid var(--border-color);padding-top:20px;">
                    <h3 style="margin-bottom:15px;color:var(--text-primary);"><i class="fas fa-image"></i> إدارة الشعار</h3>
                    
                    <div class="logo-box">
                        <?php if ($logo_exists): ?>
                            <img src="<?php echo $logo_url; ?>" alt="الشعار" class="logo-preview">
                            <div>
                                <p style="color:var(--text-secondary);font-size:14px;">
                                    <i class="fas fa-check-circle" style="color:#28a745;"></i> الشعار موجود
                                </p>
                                <small class="info-text">الشعار يظهر على الفواتير وواجهة النظام</small>
                            </div>
                        <?php else: ?>
                            <div style="padding:10px;color:var(--text-muted);">
                                <i class="fas fa-image" style="font-size:32px;display:block;margin-bottom:5px;"></i>
                                <span>لا يوجد شعار</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- ===== رفع الشعار ===== -->
                    <div class="logo-upload-section">
                        <form method="POST" enctype="multipart/form-data" id="logoForm">
                            <?php echo csrf_field(); ?>
                            <div class="form-group">
                                <label>🖼️ اختيار صورة الشعار</label>
                                <input type="file" name="logo" accept="image/*" required>
                                <small class="info-text">jpg, png, gif, svg, webp (حد أقصى 2 ميجابايت)</small>
                            </div>
                            <button type="submit" name="upload_logo" class="btn btn-primary">
                                <i class="fas fa-upload"></i> رفع الشعار
                            </button>
                        </form>
                    </div>
                    
                    <!-- ===== حذف الشعار ===== -->
                    <?php if ($logo_exists): ?>
                        <form method="POST" style="margin-top:10px;">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="delete_logo" class="btn btn-danger" onclick="return confirm('⚠️ هل أنت متأكد من حذف الشعار؟')">
                                <i class="fas fa-trash"></i> حذف الشعار
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- ===== إعادة ضبط النظام ===== -->
            <div class="reset-section">
                <div class="warning"><i class="fas fa-exclamation-triangle"></i> منطقة الخطر - إعادة ضبط النظام</div>
                <p style="color:var(--text-secondary);margin-bottom:15px;">تحذير: هذه العمليات لا يمكن التراجع عنها!</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <form method="POST" style="display:inline;">
                        <?php echo csrf_field(); ?>
                        <button type="submit" name="reset_products" class="btn btn-warning" onclick="return confirm('⚠️ هل أنت متأكد من إعادة ضبط جميع المنتجات؟')">
                            <i class="fas fa-box"></i> إعادة ضبط المنتجات
                        </button>
                    </form>
                    <form method="POST" style="display:inline;">
                        <?php echo csrf_field(); ?>
                        <button type="submit" name="reset_system" class="btn btn-danger" onclick="return confirm('⚠️ هل أنت متأكد من إعادة ضبط النظام بالكامل؟')">
                            <i class="fas fa-trash"></i> إعادة ضبط النظام
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ============================================
        // ✅ تحديث الجلسة (Refresh Session)
        // ============================================
        function refreshSession() {
            fetch('ajax/refresh_session.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=refresh'
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم تحديث الجلسة بنجاح', 'success');
                    setTimeout(function() {
                        window.location.href = 'settings.php?t=' + Date.now();
                    }, 500);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        }

        // ============================================
        // ✅ Toast Notification
        // ============================================
        function showToast(message, type = 'success', duration = 4000) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;';
            toast.innerHTML = '<span>' + (type === 'success' ? '✅' : '❌') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, duration);
        }

        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:15px;left:15px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }

        // ============================================
        // ✅ منع إعادة تحميل الصفحة عند حفظ النموذج
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('settingsForm');
            if (form) {
                form.addEventListener('submit', function() {
                    const btn = form.querySelector('button[type="submit"]');
                    if (btn) {
                        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
                        btn.disabled = true;
                    }
                });
            }
        });
    </script>
</body>
</html>