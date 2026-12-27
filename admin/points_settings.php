<?php
/**
 * إعدادات نظام النقاط مع إضافة/حذف نقاط يدوية للعميل
 * المسار: admin/points_settings.php
 * ✅ تسجيل النشاطات (تغيير إعدادات النقاط - إضافة نقاط - حذف نقاط)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$message = '';
$message_type = '';
$currency_name = getCurrencySymbol();

// ============================================
// ✅ جلب الإعدادات الحالية (من قاعدة البيانات)
// ============================================
function getPointsSettingsFromDB($pdo) {
    $settings = [
        'points_enabled' => 1,
        'points_per_pound' => 1,
        'points_value' => 0.10,
        'min_points_redeem' => 10,
        'max_points_discount' => 50
    ];
    
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        while ($row = $stmt->fetch()) {
            $key = $row['setting_key'];
            if (isset($settings[$key])) {
                $settings[$key] = $row['setting_value'];
            }
        }
    } catch (Exception $e) {
        // تجاهل الخطأ
    }
    
    return $settings;
}

// ============================================
// ✅ حفظ إعدادات النقاط
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_settings'])) {
    // ✅ جلب الإعدادات القديمة لتسجيل النشاط
    $old_settings = getPointsSettingsFromDB($pdo);
    
    $points_enabled = intval($_POST['points_enabled'] ?? 0);
    $points_per_pound = floatval($_POST['points_per_pound'] ?? 1);
    $points_value = floatval($_POST['points_value'] ?? 0.10);
    $min_points_redeem = intval($_POST['min_points_redeem'] ?? 10);
    $max_points_discount = intval($_POST['max_points_discount'] ?? 50);
    
    // ✅✅✅ التغيير هنا: إزالة جميع القيود ✅✅✅
    // السماح بأي قيمة (حتى 0.001 أو 0.017)
    if ($points_per_pound < 0) $points_per_pound = 0;
    if ($points_value < 0) $points_value = 0;
    if ($min_points_redeem <= 0) $min_points_redeem = 10;
    if ($max_points_discount <= 0) $max_points_discount = 50;
    if ($max_points_discount > 100) $max_points_discount = 100;
    
    try {
        $settings = [
            'points_enabled' => $points_enabled,
            'points_per_pound' => $points_per_pound,
            'points_value' => $points_value,
            'min_points_redeem' => $min_points_redeem,
            'max_points_discount' => $max_points_discount,
        ];
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $stmt->execute([$key, $value]);
        }
        
        // ✅ تسجيل نشاط تغيير إعدادات النقاط
        $changed = [];
        foreach ($settings as $key => $value) {
            if (isset($old_settings[$key]) && $old_settings[$key] != $value) {
                $changed[$key] = ['old' => $old_settings[$key], 'new' => $value];
            }
        }
        if (!empty($changed)) {
            logActivity($pdo, 'edit', 'settings', null, 'points_settings', json_encode($old_settings), json_encode($settings), 'تم تغيير إعدادات نظام النقاط');
        }
        
        $_SESSION['points_enabled'] = $points_enabled;
        $_SESSION['points_per_pound'] = $points_per_pound;
        $_SESSION['points_value'] = $points_value;
        $_SESSION['min_points_redeem'] = $min_points_redeem;
        $_SESSION['max_points_discount'] = $max_points_discount;
        
        $message = '✅ تم حفظ الإعدادات بنجاح';
        $message_type = 'success';
        
        header('Location: points_settings.php?msg=saved&t=' . time());
        exit;
        
    } catch (Exception $e) {
        $message = '❌ حدث خطأ: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// ============================================
// ✅ جلب الإعدادات الحالية
// ============================================
$settings = getPointsSettingsFromDB($pdo);
$points_enabled = intval($settings['points_enabled'] ?? 1);
$points_per_pound = floatval($settings['points_per_pound'] ?? 1);
$points_value = floatval($settings['points_value'] ?? 0.10);
$min_points_redeem = intval($settings['min_points_redeem'] ?? 10);
$max_points_discount = intval($settings['max_points_discount'] ?? 50);

$_SESSION['points_enabled'] = $points_enabled;
$_SESSION['points_per_pound'] = $points_per_pound;
$_SESSION['points_value'] = $points_value;
$_SESSION['min_points_redeem'] = $min_points_redeem;
$_SESSION['max_points_discount'] = $max_points_discount;

// ============================================
// ✅ إضافة نقاط للعميل عن طريق المبلغ المالي
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_points_by_amount'])) {
    $customer_id = intval($_POST['customer_id'] ?? 0);
    $amount = floatval($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? 'إضافة نقاط عن طريق مبلغ مالي');
    
    if ($customer_id == 0 || $amount <= 0) {
        $message = '❌ الرجاء اختيار عميل وإدخال مبلغ صحيح';
        $message_type = 'error';
    } else {
        try {
            $pdo->beginTransaction();
            
            // ✅ جلب اسم العميل لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT name FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            $customer_name = $stmt->fetchColumn();
            
            // ✅ حساب النقاط بشكل صحيح
            $points_to_add = round($amount * $points_per_pound);
            
            // ✅ التأكد من أن النقاط على الأقل 1
            if ($points_to_add < 1) {
                $points_to_add = 1;
            }
            
            $stmt = $pdo->prepare("UPDATE customers SET points = points + ? WHERE id = ?");
            $stmt->execute([$points_to_add, $customer_id]);
            
            $stmt = $pdo->prepare("
                INSERT INTO points_log (customer_id, points, type, notes, created_by) 
                VALUES (?, ?, 'adjusted', ?, ?)
            ");
            $stmt->execute([
                $customer_id, 
                $points_to_add, 
                $notes . ' (المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ' → ' . $points_to_add . ' نقطة)',
                $_SESSION['user_id']
            ]);
            
            // ✅ تسجيل نشاط إضافة نقاط
            logActivity($pdo, 'add', 'points', $customer_id, $customer_name, null, json_encode(['points' => $points_to_add, 'amount' => $amount]), 'تم إضافة ' . $points_to_add . ' نقطة للعميل (قيمة المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ')');
            
            $pdo->commit();
            $message = '✅ تم إضافة ' . $points_to_add . ' نقطة للعميل (قيمة المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ')';
            $message_type = 'success';
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ حذف نقاط من العميل
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['deduct_points_by_amount'])) {
    $customer_id = intval($_POST['customer_id_deduct'] ?? 0);
    $amount = floatval($_POST['amount_deduct'] ?? 0);
    $notes = trim($_POST['notes_deduct'] ?? 'حذف نقاط عن طريق مبلغ مالي');
    
    if ($customer_id == 0 || $amount <= 0) {
        $message = '❌ الرجاء اختيار عميل وإدخال مبلغ صحيح';
        $message_type = 'error';
    } else {
        try {
            $pdo->beginTransaction();
            
            // ✅ جلب اسم العميل لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT name FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            $customer_name = $stmt->fetchColumn();
            
            // ✅ حساب النقاط بشكل صحيح
            $points_to_deduct = round($amount * $points_per_pound);
            
            // ✅ التأكد من أن النقاط على الأقل 1
            if ($points_to_deduct < 1) {
                $points_to_deduct = 1;
            }
            
            // ✅ التحقق من أن العميل لديه نقاط كافية
            $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            $current_points = intval($stmt->fetchColumn());
            
            if ($current_points < $points_to_deduct) {
                throw new Exception('⚠️ العميل لا يملك نقاط كافية (المتاح: ' . $current_points . ' نقطة)');
            }
            
            $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
            $stmt->execute([$points_to_deduct, $customer_id]);
            
            $stmt = $pdo->prepare("
                INSERT INTO points_log (customer_id, points, type, notes, created_by) 
                VALUES (?, ?, 'adjusted', ?, ?)
            ");
            $stmt->execute([
                $customer_id, 
                -$points_to_deduct, 
                $notes . ' (المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ' → ' . $points_to_deduct . ' نقطة محذوفة)',
                $_SESSION['user_id']
            ]);
            
            // ✅ تسجيل نشاط حذف نقاط
            logActivity($pdo, 'delete', 'points', $customer_id, $customer_name, json_encode(['points' => $current_points]), json_encode(['points' => $current_points - $points_to_deduct]), 'تم حذف ' . $points_to_deduct . ' نقطة من العميل (قيمة المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ')');
            
            $pdo->commit();
            $message = '✅ تم حذف ' . $points_to_deduct . ' نقطة من العميل (قيمة المبلغ: ' . number_format($amount, 2) . ' ' . $currency_name . ')';
            $message_type = 'success';
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = '❌ ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ جلب العملاء للبحث
// ============================================
$customers = $pdo->query("SELECT id, name, phone, points FROM customers ORDER BY name ASC LIMIT 100")->fetchAll();

// ============================================
// ✅ جلب سجل النقاط (آخر 20)
// ============================================
$points_log = $pdo->query("
    SELECT pl.*, c.name as customer_name, u.full_name as user_name
    FROM points_log pl
    LEFT JOIN customers c ON pl.customer_id = c.id
    LEFT JOIN users u ON pl.created_by = u.id
    ORDER BY pl.id DESC LIMIT 20
")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

if (isset($_GET['msg']) && $_GET['msg'] == 'saved') {
    $message = '✅ تم حفظ الإعدادات بنجاح';
    $message_type = 'success';
}

$current_values = "📊 نقاط لكل 1 {$currency_name}: {$points_per_pound} | ";
$current_values .= "💰 قيمة النقطة: {$points_value} {$currency_name} | ";
$current_values .= "🔢 الحد الأدنى: {$min_points_redeem} | ";
$current_values .= "📊 أقصى خصم: {$max_points_discount}%";
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>إعدادات النقاط - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .settings-container { padding: 20px; max-width: 900px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); font-size: 14px; }
        /* ✅ إزالة جميع القيود من حقول الإدخال */
        .form-group input, .form-group select { 
            width: 100%; 
            padding: 10px; 
            border: 2px solid var(--border-color); 
            border-radius: 5px; 
            background: var(--bg-input); 
            color: var(--text-primary); 
        }
        .form-group input:focus, .form-group select:focus { 
            border-color: var(--primary-color); 
            outline: none; 
        }
        /* ✅ إزالة أسهم الزيادة والنقصان من حقول الرقم */
        .form-group input[type="number"] {
            -moz-appearance: textfield;
        }
        .form-group input[type="number"]::-webkit-outer-spin-button,
        .form-group input[type="number"]::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .table-container { overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .points-enabled-badge { 
            font-size: 14px; 
            font-weight: bold; 
            padding: 4px 14px; 
            border-radius: 20px; 
            display: inline-block;
        }
        .points-enabled-badge.active { 
            background: #d4edda; 
            color: #155724; 
            border: 1px solid #c3e6cb; 
        }
        .points-enabled-badge.inactive { 
            background: #f8d7da; 
            color: #721c24; 
            border: 1px solid #f5c6cb; 
        }
        .customer-select-box { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .customer-select-box select { flex: 1; min-width: 150px; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .customer-select-box input { width: 120px; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .customer-select-box .btn { min-width: 80px; }
        .info-text { font-size: 12px; color: var(--text-muted); margin-top: 3px; display: block; }
        .points-calc { background: #f8f9fa; padding: 10px 15px; border-radius: 5px; font-size: 13px; color: var(--text-secondary); margin-top: 5px; border: 1px solid var(--border-color); }
        .no-cache { font-size: 11px; color: #999; text-align: center; margin-top: 5px; padding: 5px; background: #f8f9fa; border-radius: 4px; }
        .current-values { 
            background: #e8f4fd; 
            padding: 10px 15px; 
            border-radius: 5px; 
            font-size: 13px; 
            color: #0c5460; 
            margin-bottom: 15px; 
            border: 1px solid #b8daff; 
            text-align: center;
        }
        .current-values strong { color: #004085; }
        .points-actions { display: flex; gap: 15px; flex-wrap: wrap; }
        .points-actions .card { flex: 1; min-width: 280px; }
        .card-title .badge-add { background: #28a745; color: #fff; padding: 2px 12px; border-radius: 20px; font-size: 11px; }
        .card-title .badge-deduct { background: #dc3545; color: #fff; padding: 2px 12px; border-radius: 20px; font-size: 11px; }
        .points-value-hint {
            background: #e8f4fd;
            padding: 8px 12px;
            border-radius: 5px;
            border: 1px solid #b8daff;
            color: #0c5460;
            font-size: 13px;
            margin-top: 5px;
        }
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .customer-select-box { flex-direction: column; } 
            .customer-select-box select { width: 100%; } 
            .customer-select-box input { width: 100%; } 
            .points-actions { flex-direction: column; }
            .points-actions .card { min-width: unset; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="settings-container">
            <h2><i class="fas fa-star"></i> إعدادات نظام النقاط</h2>
            
            <div class="no-cache">
                🔄 آخر تحديث: <?php echo date('Y-m-d H:i:s'); ?> | 
                الحالة: <strong class="<?php echo $points_enabled == 1 ? 'text-success' : 'text-danger'; ?>">
                    <?php echo $points_enabled == 1 ? '✅ مفعل' : '❌ غير مفعل'; ?>
                </strong>
            </div>
            
            <div class="current-values">
                📊 <strong>القيم الحالية:</strong> <?php echo $current_values; ?>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <!-- ===== الإعدادات ===== -->
            <div class="card">
                <div class="card-title">
                    ⚙️ إعدادات النقاط
                    <span class="points-enabled-badge <?php echo $points_enabled == 1 ? 'active' : 'inactive'; ?>">
                        <?php echo $points_enabled == 1 ? '✅ مفعل' : '❌ غير مفعل'; ?>
                    </span>
                </div>
                
                <form method="POST">
                    <div class="form-group">
                        <label>🔘 تفعيل نظام النقاط</label>
                        <select name="points_enabled" id="pointsEnabledSelect">
                            <option value="1" <?php echo $points_enabled == 1 ? 'selected' : ''; ?>>✅ مفعل</option>
                            <option value="0" <?php echo $points_enabled == 0 ? 'selected' : ''; ?>>❌ غير مفعل</option>
                        </select>
                        <small class="info-text">عند الإلغاء، لن يتمكن العملاء من استخدام النقاط في الفواتير</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>⭐ نقاط لكل 1 <?php echo $currency_name; ?></label>
                            <!-- ✅✅✅ إزالة step و min ✅✅✅ -->
                            <input type="number" name="points_per_pound" value="<?php echo $points_per_pound; ?>" step="any">
                            <small class="info-text">📝 يمكنك إدخال أي رقم (مثل: 0.1، 0.017، 1، 2.5)</small>
                        </div>
                        <div class="form-group">
                            <label>💰 قيمة النقطة (بال<?php echo $currency_name; ?>)</label>
                            <!-- ✅✅✅ إزالة step و min ✅✅✅ -->
                            <input type="number" name="points_value" value="<?php echo $points_value; ?>" step="any">
                            <small class="info-text">📝 يمكنك إدخال أي رقم (مثل: 0.001، 0.017، 0.10، 1.00)</small>
                            <div class="points-value-hint">
                                <strong>ℹ️ ملاحظة:</strong> يمكنك إدخال <strong>أي قيمة</strong> تريدها، بدون أي قيود!
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>🔢 الحد الأدنى لاستخدام النقاط</label>
                            <input type="number" name="min_points_redeem" value="<?php echo $min_points_redeem; ?>" min="1">
                            <small class="info-text">أقل عدد نقاط يمكن استخدامه (مثال: 10)</small>
                        </div>
                        <div class="form-group">
                            <label>📊 أقصى خصم من الفاتورة (%)</label>
                            <input type="number" name="max_points_discount" value="<?php echo $max_points_discount; ?>" min="1" max="100">
                            <small class="info-text">مثال: 50 = أقصى خصم 50% من الفاتورة</small>
                        </div>
                    </div>
                    
                    <button type="submit" name="save_settings" class="btn btn-success"><i class="fas fa-save"></i> حفظ الإعدادات</button>
                </form>
            </div>
            
            <!-- ===== إضافة/حذف نقاط للعميل ===== -->
            <div class="points-actions">
                
                <!-- ✅ إضافة نقاط عن طريق مبلغ مالي -->
                <div class="card" style="border: 2px solid #28a745;">
                    <div class="card-title">
                        <span>➕ إضافة نقاط</span>
                        <span class="badge-add">إضافة</span>
                    </div>
                    <form method="POST">
                        <div class="customer-select-box">
                            <select name="customer_id" required>
                                <option value="">-- اختر عميل --</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?php echo $c['id']; ?>">
                                        <?php echo htmlspecialchars($c['name']); ?> (<?php echo $c['phone'] ?? 'لا يوجد هاتف'; ?>) - النقاط: <?php echo $c['points']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="amount" id="amountInput" placeholder="المبلغ (<?php echo $currency_name; ?>)" step="0.01" min="0.01" required>
                            <button type="submit" name="add_points_by_amount" class="btn btn-success"><i class="fas fa-plus"></i> إضافة</button>
                        </div>
                        <div class="points-calc">
                            🔄 ستحسب النقاط تلقائياً: 
                            <strong id="pointsPreview">0</strong> نقطة 
                            (بناءً على <strong><?php echo $points_per_pound; ?></strong> نقطة لكل 1 <?php echo $currency_name; ?>)
                        </div>
                        <div class="form-group" style="margin-top:10px;">
                            <label>📝 ملاحظات (اختياري)</label>
                            <input type="text" name="notes" placeholder="سبب إضافة النقاط...">
                        </div>
                    </form>
                </div>
                
                <!-- ✅ حذف نقاط عن طريق مبلغ مالي -->
                <div class="card" style="border: 2px solid #dc3545;">
                    <div class="card-title">
                        <span>➖ حذف نقاط</span>
                        <span class="badge-deduct">حذف</span>
                    </div>
                    <form method="POST">
                        <div class="customer-select-box">
                            <select name="customer_id_deduct" required>
                                <option value="">-- اختر عميل --</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?php echo $c['id']; ?>">
                                        <?php echo htmlspecialchars($c['name']); ?> (<?php echo $c['phone'] ?? 'لا يوجد هاتف'; ?>) - النقاط: <?php echo $c['points']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="amount_deduct" id="amountDeductInput" placeholder="المبلغ (<?php echo $currency_name; ?>)" step="0.01" min="0.01" required>
                            <button type="submit" name="deduct_points_by_amount" class="btn btn-danger" onclick="return confirm('⚠️ هل أنت متأكد من حذف النقاط؟')">
                                <i class="fas fa-minus"></i> حذف
                            </button>
                        </div>
                        <div class="points-calc">
                            🔄 سيتم حساب النقاط المحذوفة: 
                            <strong id="pointsDeductPreview">0</strong> نقطة 
                            (بناءً على <strong><?php echo $points_per_pound; ?></strong> نقطة لكل 1 <?php echo $currency_name; ?>)
                        </div>
                        <div class="form-group" style="margin-top:10px;">
                            <label>📝 ملاحظات (اختياري)</label>
                            <input type="text" name="notes_deduct" placeholder="سبب حذف النقاط...">
                        </div>
                    </form>
                </div>
                
            </div>
            
            <!-- ===== سجل النقاط ===== -->
            <div class="card">
                <div class="card-title">
                    📋 سجل النقاط (آخر 20)
                    <a href="points_log.php" class="btn btn-secondary btn-sm">عرض الكل</a>
                </div>
                <?php if (count($points_log) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>العميل</th>
                                    <th>النقاط</th>
                                    <th>النوع</th>
                                    <th>البيان</th>
                                    <th>بواسطة</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($points_log as $index => $log): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars($log['customer_name'] ?? 'عميل محذوف'); ?></td>
                                        <td>
                                            <span style="color:<?php echo $log['points'] > 0 ? '#28a745' : '#dc3545'; ?>;font-weight:bold;">
                                                <?php echo $log['points'] > 0 ? '+' : ''; ?><?php echo $log['points']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($log['type'] == 'earned'): ?>
                                                <span class="badge badge-success">✅ مكتسبة</span>
                                            <?php elseif ($log['type'] == 'used'): ?>
                                                <span class="badge badge-danger">❌ مستخدمة</span>
                                            <?php elseif ($log['type'] == 'expired'): ?>
                                                <span class="badge badge-warning">⏳ منتهية</span>
                                            <?php else: ?>
                                                <span class="badge badge-info">🔄 تعديل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($log['notes'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($log['user_name'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">
                        <i class="fas fa-history" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                        لا توجد سجلات نقاط
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // ===== حساب النقاط للإضافة =====
        document.addEventListener('DOMContentLoaded', function() {
            const amountInput = document.getElementById('amountInput');
            if (amountInput) {
                amountInput.addEventListener('input', function() {
                    let amount = parseFloat(this.value) || 0;
                    let pointsPerPound = <?php echo $points_per_pound; ?>;
                    let points = Math.round(amount * pointsPerPound);
                    if (points < 1 && amount > 0) points = 1;
                    document.getElementById('pointsPreview').textContent = points;
                });
            }
            
            // ===== حساب النقاط للحذف =====
            const amountDeductInput = document.getElementById('amountDeductInput');
            if (amountDeductInput) {
                amountDeductInput.addEventListener('input', function() {
                    let amount = parseFloat(this.value) || 0;
                    let pointsPerPound = <?php echo $points_per_pound; ?>;
                    let points = Math.round(amount * pointsPerPound);
                    if (points < 1 && amount > 0) points = 1;
                    document.getElementById('pointsDeductPreview').textContent = points;
                });
            }
            
            // ===== تحديث حالة التفعيل =====
            const pointsSelect = document.getElementById('pointsEnabledSelect');
            if (pointsSelect) {
                pointsSelect.addEventListener('change', function() {
                    const badge = document.querySelector('.points-enabled-badge');
                    if (this.value == 1) {
                        badge.className = 'points-enabled-badge active';
                        badge.textContent = '✅ مفعل';
                    } else {
                        badge.className = 'points-enabled-badge inactive';
                        badge.textContent = '❌ غير مفعل';
                    }
                });
            }
        });
    </script>
</body>
</html>