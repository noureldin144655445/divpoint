<?php
/**
 * نظام النسخ الاحتياطي مع إعدادات تلقائية
 * المسار: admin/backup.php
 * ✅ يعمل بدون مشاكل مع التفعيل أو الفترة التجريبية
 * ✅ نسخ احتياطي كامل لجميع الجداول
 * ✅ استعادة صحيحة للنسخ الاحتياطية
 * ✅ زر إصلاح قاعدة البيانات
 * ✅ تسجيل النشاطات (إنشاء نسخة احتياطية - استعادة - حذف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ============================================
// ✅ التحقق من تسجيل الدخول (بدون auth.php)
// ============================================
require_once '../includes/database.php';

// التحقق من وجود جدول users
try {
    $pdo->query("SELECT 1 FROM users LIMIT 1");
} catch (PDOException $e) {
    // الجدول غير موجود - ننشئه
    $sqlFile = __DIR__ . '/../database.sql';
    if (!file_exists($sqlFile)) {
        $sqlFile = __DIR__ . '/../install/database.sql';
    }
    if (file_exists($sqlFile)) {
        $sql = file_get_contents($sqlFile);
        $queries = explode(";", $sql);
        foreach ($queries as $query) {
            $query = trim($query);
            if (empty($query)) continue;
            if (strpos($query, '--') === 0) continue;
            try { $pdo->exec($query); } catch (Exception $ex) {}
        }
    }
}

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

// التحقق من صلاحية المدير
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/functions.php';
require_once '../includes/backup.php';

$currency_name = getCurrencySymbol();
$message = '';
$message_type = '';
$auto_backup_triggered = false;

// ============================================
// ✅ حفظ إعدادات النسخ الاحتياطي التلقائي
// ============================================
if (isset($_POST['save_backup_settings'])) {
    $backup_auto = isset($_POST['backup_auto']) ? 1 : 0;
    $backup_frequency = $_POST['backup_frequency'] ?? 'daily';
    $backup_time = $_POST['backup_time'] ?? '02:00';
    $backup_day = $_POST['backup_day'] ?? '0';
    $backup_month_day = $_POST['backup_month_day'] ?? '1';
    $keep_backups = intval($_POST['keep_backups'] ?? 30);
    
    try {
        $settings = [
            'backup_auto' => $backup_auto,
            'backup_frequency' => $backup_frequency,
            'backup_time' => $backup_time,
            'backup_day' => $backup_day,
            'backup_month_day' => $backup_month_day,
            'keep_backups' => $keep_backups
        ];
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }
        
        // ✅ تسجيل نشاط تغيير إعدادات النسخ الاحتياطي
        if (function_exists('logActivity')) {
            logActivity($pdo, 'edit', 'settings', null, null, null, json_encode($settings), 'تم تغيير إعدادات النسخ الاحتياطي التلقائي');
        }
        
        $message = '✅ تم حفظ إعدادات النسخ الاحتياطي التلقائي بنجاح';
        $message_type = 'success';
        $_SESSION['backup_settings'] = $settings;
        
    } catch (Exception $e) {
        $message = '❌ حدث خطأ: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// ============================================
// ✅ إنشاء نسخة احتياطية يدوية
// ============================================
if (isset($_POST['create_backup'])) {
    $result = createBackup($pdo, $_SESSION['user_id']);
    if ($result['success']) {
        // ✅ تسجيل نشاط إنشاء نسخة احتياطية
        if (function_exists('logActivity')) {
            logActivity($pdo, 'add', 'backup', null, $result['filename'], null, null, 'تم إنشاء نسخة احتياطية جديدة');
        }
        
        $message = '✅ تم إنشاء النسخة الاحتياطية بنجاح';
        $message_type = 'success';
    } else {
        $message = '❌ فشل إنشاء النسخة الاحتياطية: ' . ($result['error'] ?? 'خطأ غير معروف');
        $message_type = 'error';
    }
}

// ============================================
// ✅ استعادة نسخة احتياطية
// ============================================
if (isset($_POST['restore_backup']) && isset($_POST['backup_file'])) {
    $backup_file = trim($_POST['backup_file']);
    
    if (empty($backup_file)) {
        $message = '❌ الرجاء اختيار ملف النسخة الاحتياطية';
        $message_type = 'error';
    } elseif (isset($_POST['confirm']) && $_POST['confirm'] == 1) {
        // ✅ التأكد من المسار الصحيح
        $backupDir = __DIR__ . '/../backups/';
        $filepath = $backupDir . $backup_file;
        
        // ✅ التحقق من وجود الملف
        if (!file_exists($filepath)) {
            $message = '❌ الملف غير موجود: ' . htmlspecialchars($backup_file);
            $message .= '<br>المسار الذي تم البحث فيه: ' . htmlspecialchars($filepath);
            $message_type = 'error';
        } else {
            try {
                // ✅ التحقق من حجم الملف
                $filesize = filesize($filepath);
                if ($filesize < 100) {
                    throw new Exception('حجم الملف صغير جداً (أقل من 100 بايت)');
                }
                
                // ✅ تسجيل نشاط استعادة النسخة الاحتياطية
                if (function_exists('logActivity')) {
                    logActivity($pdo, 'edit', 'backup', null, $backup_file, null, null, 'تم استعادة نسخة احتياطية');
                }
                
                // ✅ قراءة الملف مباشرة للتأكد من محتواه
                $sql_content = file_get_contents($filepath);
                if ($sql_content === false || empty($sql_content)) {
                    throw new Exception('الملف فارغ أو لا يمكن قراءته');
                }
                
                // ✅ التحقق من وجود بيانات صالحة
                if (strpos($sql_content, 'CREATE TABLE') === false && strpos($sql_content, 'INSERT INTO') === false) {
                    throw new Exception('الملف لا يحتوي على بيانات صالحة (CREATE TABLE أو INSERT INTO غير موجودة)');
                }
                
                // ✅ تنفيذ الاستعادة
                $result = restoreBackup($pdo, $backup_file);
                
                if ($result['success']) {
                    // ✅ عرض عدد الاستعلامات المنفذة
                    $executed = $result['executed'] ?? 0;
                    
                    if (isset($result['warning'])) {
                        $message = '⚠️ ' . $result['warning'] . ' (تم تنفيذ ' . $executed . ' استعلام)';
                        $message_type = 'warning';
                        
                        // ✅ عرض الأخطاء التفصيلية
                        if (!empty($result['errors'])) {
                            $message .= '<br><details style="margin-top:8px;"><summary style="cursor:pointer;color:#856404;font-weight:bold;">📋 عرض الأخطاء (' . count($result['errors']) . ')</summary>';
                            $message .= '<ul style="margin-top:5px;padding-right:20px;font-size:13px;color:#dc3545;">';
                            foreach ($result['errors'] as $err) {
                                $message .= '<li style="padding:3px 0;">' . htmlspecialchars($err) . '</li>';
                            }
                            $message .= '</ul></details>';
                        }
                    } else {
                        $message = '✅ تم استعادة النسخة الاحتياطية بنجاح (' . $executed . ' استعلام)';
                        $message_type = 'success';
                    }
                    
                    // ✅ تحديث القائمة بعد الاستعادة
                    $backupDir = __DIR__ . '/../backups/';
                    $backupFiles = [];
                    if (is_dir($backupDir)) {
                        $files = scandir($backupDir);
                        foreach ($files as $file) {
                            if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
                                $filepath2 = $backupDir . $file;
                                $backupFiles[] = [
                                    'name' => $file,
                                    'size' => filesize($filepath2),
                                    'size_kb' => round(filesize($filepath2) / 1024, 2),
                                    'date' => date('Y-m-d H:i:s', filemtime($filepath2)),
                                    'exists' => file_exists($filepath2)
                                ];
                            }
                        }
                        usort($backupFiles, function($a, $b) {
                            return strtotime($b['date']) - strtotime($a['date']);
                        });
                    }
                    
                    try {
                        $backupLogs = $pdo->query("SELECT * FROM backup_logs ORDER BY id DESC LIMIT 50")->fetchAll();
                    } catch (Exception $e) {}
                    
                } else {
                    $message = '❌ فشل استعادة النسخة: ' . ($result['error'] ?? 'خطأ غير معروف');
                    if (!empty($result['errors'])) {
                        $message .= '<br><details style="margin-top:8px;"><summary style="cursor:pointer;color:#dc3545;font-weight:bold;">📋 تفاصيل الأخطاء (' . count($result['errors']) . ')</summary>';
                        $message .= '<ul style="margin-top:5px;padding-right:20px;font-size:13px;color:#dc3545;">';
                        foreach ($result['errors'] as $err) {
                            $message .= '<li style="padding:3px 0;">' . htmlspecialchars($err) . '</li>';
                        }
                        $message .= '</ul></details>';
                    }
                    $message_type = 'error';
                }
                
            } catch (Exception $e) {
                $message = '❌ حدث خطأ أثناء الاستعادة: ' . $e->getMessage();
                $message_type = 'error';
            }
        }
    } else {
        $message = '⚠️ يرجى تأكيد عملية الاستعادة';
        $message_type = 'warning';
    }
}

// ============================================
// ✅ حذف نسخة احتياطية
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['file'])) {
    $file = $_GET['file'];
    $backupDir = __DIR__ . '/../backups/';
    $filepath = $backupDir . $file;
    if (file_exists($filepath)) {
        // ✅ تسجيل نشاط حذف نسخة احتياطية
        if (function_exists('logActivity')) {
            logActivity($pdo, 'delete', 'backup', null, $file, null, null, 'تم حذف نسخة احتياطية');
        }
        
        if (unlink($filepath)) {
            $message = '✅ تم حذف النسخة الاحتياطية بنجاح';
            $message_type = 'success';
            
            // ✅ تحديث القائمة بعد الحذف
            $backupDir = __DIR__ . '/../backups/';
            $backupFiles = [];
            if (is_dir($backupDir)) {
                $files = scandir($backupDir);
                foreach ($files as $f) {
                    if ($f !== '.' && $f !== '..' && pathinfo($f, PATHINFO_EXTENSION) === 'sql') {
                        $filepath2 = $backupDir . $f;
                        $backupFiles[] = [
                            'name' => $f,
                            'size' => filesize($filepath2),
                            'size_kb' => round(filesize($filepath2) / 1024, 2),
                            'date' => date('Y-m-d H:i:s', filemtime($filepath2)),
                            'exists' => file_exists($filepath2)
                        ];
                    }
                }
                usort($backupFiles, function($a, $b) {
                    return strtotime($b['date']) - strtotime($a['date']);
                });
            }
        } else {
            $message = '❌ فشل حذف الملف';
            $message_type = 'error';
        }
    } else {
        $message = '❌ الملف غير موجود';
        $message_type = 'error';
    }
}

// ============================================
// ✅ إصلاح قاعدة البيانات (إنشاء الجداول المفقودة)
// ============================================
if (isset($_POST['fix_database'])) {
    $sqlFile = __DIR__ . '/../database.sql';
    if (!file_exists($sqlFile)) {
        $sqlFile = __DIR__ . '/../install/database.sql';
    }
    
    if (!file_exists($sqlFile)) {
        $message = '❌ ملف database.sql غير موجود';
        $message_type = 'error';
    } else {
        try {
            // ✅ تسجيل نشاط إصلاح قاعدة البيانات
            if (function_exists('logActivity')) {
                logActivity($pdo, 'edit', 'system', null, null, null, null, 'تم إصلاح قاعدة البيانات (إنشاء الجداول المفقودة)');
            }
            
            $sql = file_get_contents($sqlFile);
            $queries = explode(";", $sql);
            $executed = 0;
            $errors = [];
            
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            foreach ($queries as $query) {
                $query = trim($query);
                if (empty($query)) continue;
                if (strpos($query, '--') === 0) continue;
                
                try {
                    $pdo->exec($query);
                    $executed++;
                } catch (PDOException $e) {
                    if (strpos($e->getMessage(), 'already exists') !== false ||
                        strpos($e->getMessage(), 'Duplicate key') !== false) {
                        $executed++;
                        continue;
                    }
                    $errors[] = $e->getMessage();
                }
            }
            
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            
            if (count($errors) > 0) {
                $message = '⚠️ تم تنفيذ ' . $executed . ' استعلام مع ' . count($errors) . ' خطأ';
                $message_type = 'warning';
            } else {
                $message = '✅ تم إصلاح قاعدة البيانات بنجاح (' . $executed . ' استعلام)';
                $message_type = 'success';
            }
            
        } catch (Exception $e) {
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ جلب إعدادات النسخ الاحتياطي التلقائي
// ============================================
$backup_settings = [
    'backup_auto' => 0,
    'backup_frequency' => 'daily',
    'backup_time' => '02:00',
    'backup_day' => '0',
    'backup_month_day' => '1',
    'keep_backups' => 30
];

try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'backup_%' OR setting_key = 'keep_backups'");
    while ($row = $stmt->fetch()) {
        $backup_settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (Exception $e) {}

// ============================================
// ✅ التحقق من النسخ الاحتياطي التلقائي
// ============================================
$next_backup_info = '';

if ($backup_settings['backup_auto'] == 1) {
    $current_time = date('H:i');
    $current_day = date('w');
    $current_month_day = date('j');
    $current_date = date('Y-m-d');
    
    $should_backup = false;
    $backup_reason = '';
    
    switch ($backup_settings['backup_frequency']) {
        case 'daily':
            $should_backup = true;
            $backup_reason = 'يومي';
            break;
        case 'weekly':
            if ($current_day == $backup_settings['backup_day']) {
                $should_backup = true;
                $backup_reason = 'أسبوعي';
            }
            break;
        case 'monthly':
            if ($current_month_day == $backup_settings['backup_month_day']) {
                $should_backup = true;
                $backup_reason = 'شهري';
            }
            break;
        default:
            $should_backup = true;
            $backup_reason = 'يومي (افتراضي)';
    }
    
    $backup_time = $backup_settings['backup_time'];
    $time_diff = abs(strtotime($current_time) - strtotime($backup_time)) / 60;
    
    $last_backup_check = true;
    try {
        $stmt = $pdo->query("SELECT created_at FROM backup_logs ORDER BY id DESC LIMIT 1");
        $last = $stmt->fetch();
        if ($last) {
            $last_date = date('Y-m-d', strtotime($last['created_at']));
            if ($last_date == $current_date) {
                $last_backup_check = false;
            }
        }
    } catch (Exception $e) {}
    
    if ($should_backup && $last_backup_check && $time_diff <= 5) {
        $result = createBackup($pdo, $_SESSION['user_id']);
        if ($result['success']) {
            $auto_backup_triggered = true;
            $message = '✅ تم إنشاء نسخة احتياطية تلقائية بنجاح (' . $backup_reason . ')';
            $message_type = 'success';
            if (isset($backup_settings['keep_backups']) && $backup_settings['keep_backups'] > 0) {
                deleteOldBackups($backup_settings['keep_backups']);
            }
        }
    }
    
    $next_backup_info = $backup_settings['backup_time'] . ' (' . $backup_settings['backup_frequency'] . ')';
}

// ============================================
// ✅ جلب قائمة النسخ الاحتياطية
// ============================================
$backupDir = __DIR__ . '/../backups/';
$backupFiles = [];

// ✅ التأكد من وجود المجلد
if (is_dir($backupDir)) {
    $files = scandir($backupDir);
    foreach ($files as $file) {
        if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $filepath = $backupDir . $file;
            $backupFiles[] = [
                'name' => $file,
                'size' => filesize($filepath),
                'size_kb' => round(filesize($filepath) / 1024, 2),
                'date' => date('Y-m-d H:i:s', filemtime($filepath)),
                'exists' => file_exists($filepath)
            ];
        }
    }
    // ترتيب الملفات من الأحدث إلى الأقدم
    usort($backupFiles, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
}

// ✅ جلب سجل النسخ الاحتياطية من قاعدة البيانات
$backupLogs = [];
try {
    $backupLogs = $pdo->query("SELECT * FROM backup_logs ORDER BY id DESC LIMIT 50")->fetchAll();
} catch (Exception $e) {}

$total_backup_size = 0;
foreach ($backupFiles as $file) {
    $total_backup_size += $file['size'];
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>النسخ الاحتياطي - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .backup-container { padding: 20px; }
        .backup-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-header h3 { margin: 0; color: var(--text-primary); }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        .info-box { background: #d1ecf1; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
        .settings-section { background: var(--bg-secondary); border-radius: 8px; padding: 15px; margin-bottom: 15px; border: 1px solid var(--border-color); }
        .settings-section h4 { color: var(--text-primary); margin-bottom: 10px; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .stat-item { background: var(--bg-secondary); padding: 12px; border-radius: 8px; text-align: center; }
        .stat-item .number { font-size: 20px; font-weight: bold; color: var(--primary-color); }
        .stat-item .label { font-size: 12px; color: var(--text-muted); }
        .toggle-switch { position: relative; display: inline-block; width: 50px; height: 28px; }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 28px; }
        .toggle-slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 4px; bottom: 4px; background-color: white; transition: .4s; border-radius: 50%; }
        input:checked + .toggle-slider { background-color: #28a745; }
        input:checked + .toggle-slider:before { transform: translateX(22px); }
        .next-backup-info { background: #e8f5e9; padding: 10px 15px; border-radius: 8px; border: 1px solid #c8e6c9; color: #2e7d32; font-size: 13px; text-align: center; margin-top: 10px; }
        .fix-db-btn { background: #ff6b35; color: #fff; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-size: 14px; transition: all 0.3s; }
        .fix-db-btn:hover { background: #e55a2b; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        @media (max-width: 768px) { 
            .backup-grid { grid-template-columns: 1fr; } 
            .btn { width: 100%; justify-content: center; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="backup-container">
            <h2><i class="fas fa-database"></i> النسخ الاحتياطي</h2>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <?php if ($auto_backup_triggered): ?>
                <div class="alert alert-success">
                    🔄 تم تنفيذ النسخ الاحتياطي التلقائي بنجاح!
                </div>
            <?php endif; ?>
            
            <!-- ===== إحصائيات ===== -->
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="number"><?php echo count($backupFiles); ?></div>
                    <div class="label">📄 عدد النسخ</div>
                </div>
                <div class="stat-item">
                    <div class="number"><?php echo $total_backup_size > 0 ? round($total_backup_size / 1024 / 1024, 2) : 0; ?> MB</div>
                    <div class="label">💾 الحجم الإجمالي</div>
                </div>
                <div class="stat-item">
                    <div class="number"><?php echo $backup_settings['backup_auto'] ? '✅' : '❌'; ?></div>
                    <div class="label">🔄 النسخ التلقائي</div>
                </div>
                <div class="stat-item">
                    <div class="number"><?php echo $backup_settings['keep_backups']; ?></div>
                    <div class="label">📦 الاحتفاظ بـ</div>
                </div>
            </div>
            
            <div class="backup-grid">
                <!-- ===== إعدادات النسخ الاحتياطي التلقائي ===== -->
                <div class="card" style="border: 2px solid var(--primary-color);">
                    <div class="card-title"><i class="fas fa-clock"></i> إعدادات النسخ التلقائي</div>
                    
                    <form method="POST">
                        <div class="settings-section">
                            <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 10px;">
                                <label class="toggle-switch">
                                    <input type="checkbox" name="backup_auto" value="1" <?php echo $backup_settings['backup_auto'] ? 'checked' : ''; ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                                <span style="font-weight: bold; color: var(--text-primary);">
                                    <?php echo $backup_settings['backup_auto'] ? '✅ تفعيل النسخ التلقائي' : '❌ إيقاف النسخ التلقائي'; ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>📅 تكرار النسخ</label>
                                <select name="backup_frequency" id="backupFrequency">
                                    <option value="daily" <?php echo $backup_settings['backup_frequency'] == 'daily' ? 'selected' : ''; ?>>📅 يومي</option>
                                    <option value="weekly" <?php echo $backup_settings['backup_frequency'] == 'weekly' ? 'selected' : ''; ?>>📅 أسبوعي</option>
                                    <option value="monthly" <?php echo $backup_settings['backup_frequency'] == 'monthly' ? 'selected' : ''; ?>>📅 شهري</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>⏰ وقت التنفيذ</label>
                                <input type="time" name="backup_time" value="<?php echo $backup_settings['backup_time']; ?>">
                                <small style="color: var(--text-muted);">يجب أن يكون بنفس توقيت الخادم</small>
                            </div>
                        </div>
                        
                        <div class="form-row" id="weeklySettings" style="display: <?php echo $backup_settings['backup_frequency'] == 'weekly' ? 'grid' : 'none'; ?>;">
                            <div class="form-group">
                                <label>📆 يوم الأسبوع</label>
                                <select name="backup_day">
                                    <option value="0" <?php echo $backup_settings['backup_day'] == '0' ? 'selected' : ''; ?>>الأحد</option>
                                    <option value="1" <?php echo $backup_settings['backup_day'] == '1' ? 'selected' : ''; ?>>الإثنين</option>
                                    <option value="2" <?php echo $backup_settings['backup_day'] == '2' ? 'selected' : ''; ?>>الثلاثاء</option>
                                    <option value="3" <?php echo $backup_settings['backup_day'] == '3' ? 'selected' : ''; ?>>الأربعاء</option>
                                    <option value="4" <?php echo $backup_settings['backup_day'] == '4' ? 'selected' : ''; ?>>الخميس</option>
                                    <option value="5" <?php echo $backup_settings['backup_day'] == '5' ? 'selected' : ''; ?>>الجمعة</option>
                                    <option value="6" <?php echo $backup_settings['backup_day'] == '6' ? 'selected' : ''; ?>>السبت</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row" id="monthlySettings" style="display: <?php echo $backup_settings['backup_frequency'] == 'monthly' ? 'grid' : 'none'; ?>;">
                            <div class="form-group">
                                <label>📆 يوم الشهر</label>
                                <select name="backup_month_day">
                                    <?php for ($i = 1; $i <= 28; $i++): ?>
                                        <option value="<?php echo $i; ?>" <?php echo $backup_settings['backup_month_day'] == $i ? 'selected' : ''; ?>><?php echo $i; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>📦 عدد النسخ للاحتفاظ بها</label>
                            <input type="number" name="keep_backups" value="<?php echo $backup_settings['keep_backups']; ?>" min="1" max="365">
                            <small style="color: var(--text-muted);">سيتم حذف النسخ الأقدم تلقائياً</small>
                        </div>
                        
                        <?php if ($backup_settings['backup_auto'] == 1): ?>
                        <div class="next-backup-info">
                            🔄 موعد النسخ التالي: <strong><?php echo $next_backup_info; ?></strong>
                            <br>
                            <small>التوقيت الحالي للخادم: <?php echo date('H:i'); ?></small>
                        </div>
                        <?php endif; ?>
                        
                        <div class="info-box">
                            <strong>ℹ️ ملاحظة:</strong> يحتاج النسخ التلقائي إلى تفعيل <strong>Cron Job</strong> لتشغيل الملف 
                            <code>cron_backup.php</code> في الوقت المحدد.
                            <br>
                            <small>يمكنك إضافة هذا الأمر في لوحة تحكم الاستضافة:</small>
                            <br>
                            <code style="background: #fff; padding: 4px 8px; border-radius: 4px; display: inline-block; margin-top: 4px;">
                                * * * * * php /home/your_path/divpointpos/cron_backup.php
                            </code>
                            <br>
                            <small style="color:#dc3545;">⚠️ استخدم <code>* * * * *</code> لتشغيله كل دقيقة، أو حدد وقتاً محدداً</small>
                        </div>
                        
                        <button type="submit" name="save_backup_settings" class="btn btn-primary" style="width:100%; margin-top: 10px;">
                            <i class="fas fa-save"></i> حفظ الإعدادات
                        </button>
                    </form>
                </div>
                
                <!-- ===== إنشاء واستعادة ===== -->
                <div>
                    <!-- ===== إنشاء نسخة احتياطية ===== -->
                    <div class="card">
                        <div class="card-title"><i class="fas fa-plus-circle"></i> إنشاء نسخة</div>
                        <form method="POST">
                            <p style="color:var(--text-secondary);margin-bottom:15px;">قم بإنشاء نسخة احتياطية كاملة لقاعدة البيانات</p>
                            <button type="submit" name="create_backup" class="btn btn-success" style="width:100%;"><i class="fas fa-download"></i> إنشاء نسخة احتياطية الآن</button>
                        </form>
                    </div>
                    
                    <!-- ===== استعادة نسخة احتياطية ===== -->
                    <div class="card">
                        <div class="card-title"><i class="fas fa-upload"></i> استعادة نسخة</div>
                        <form method="POST" id="restoreForm" action="backup.php">
                            <p style="color:var(--text-secondary);margin-bottom:15px;">اختر ملف النسخة الاحتياطية لاستعادتها</p>
                            <div class="form-group">
                                <select name="backup_file" id="backupFileSelect" required style="width:100%;padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);">
                                    <option value="">-- اختر ملف النسخة --</option>
                                    <?php if (count($backupFiles) > 0): ?>
                                        <?php foreach ($backupFiles as $file): ?>
                                            <?php if ($file['exists']): ?>
                                                <option value="<?php echo htmlspecialchars($file['name']); ?>">
                                                    <?php echo htmlspecialchars($file['name']); ?> (<?php echo $file['size_kb']; ?> KB - <?php echo $file['date']; ?>)
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="">⚠️ لا توجد نسخ احتياطية</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <input type="hidden" name="confirm" id="confirmRestore" value="0">
                            <button type="button" class="btn btn-warning" style="width:100%;" onclick="openRestoreModal()">
                                <i class="fas fa-undo"></i> استعادة النسخة
                            </button>
                        </form>
                    </div>
                    
                    <!-- ===== إصلاح قاعدة البيانات ===== -->
                    <div class="card" style="border: 2px solid #ff6b35;">
                        <div class="card-title"><i class="fas fa-tools"></i> إصلاح قاعدة البيانات</div>
                        <form method="POST">
                            <p style="color:var(--text-secondary);margin-bottom:15px;">
                                إنشاء الجداول المفقودة في قاعدة البيانات دون التأثير على البيانات الموجودة
                            </p>
                            <button type="submit" name="fix_database" class="fix-db-btn" style="width:100%;">
                                <i class="fas fa-wrench"></i> إصلاح قاعدة البيانات
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- ===== سجل النسخ الاحتياطية ===== -->
            <div class="card">
                <div class="card-title">
                    <i class="fas fa-history"></i> سجل النسخ الاحتياطية
                    <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                        (<?php echo count($backupLogs); ?> نسخة)
                    </span>
                </div>
                <?php if (count($backupLogs) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>اسم الملف</th>
                                    <th>الحجم</th>
                                    <th>الحالة</th>
                                    <th>التاريخ</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($backupLogs as $index => $log): ?>
                                    <?php 
                                    $file_exists = file_exists('../backups/' . $log['file_name']);
                                    ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($log['file_name']); ?>
                                            <?php if (!$file_exists): ?>
                                                <span class="badge badge-danger">⚠️ غير موجود</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $log['file_size'] ? round($log['file_size'] / 1024, 2) . ' KB' : '-'; ?></td>
                                        <td>
                                            <?php if ($log['status'] == 'success'): ?>
                                                <span class="badge badge-success">✅ نجاح</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">❌ فشل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></td>
                                        <td>
                                            <div class="btn-group">
                                                <?php if ($file_exists): ?>
                                                    <a href="../backups/<?php echo $log['file_name']; ?>" download class="btn btn-primary btn-sm" title="تحميل">
                                                        <i class="fas fa-download"></i>
                                                    </a>
                                                    <button class="btn btn-danger btn-sm" onclick="confirmDeleteFile('<?php echo $log['file_name']; ?>')" title="حذف">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:30px;">
                        <i class="fas fa-database" style="font-size:36px;display:block;margin-bottom:10px;"></i>
                        لا توجد نسخ احتياطية
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ===== مودال تأكيد الاستعادة ===== -->
    <div class="modal" id="restoreModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle" style="color:#dc3545;"></i> تأكيد الاستعادة</h3>
                <button class="modal-close" onclick="closeRestoreModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color:var(--text-primary);margin-bottom:15px;font-size:16px;">
                    ⚠️ <strong>تحذير:</strong> استعادة النسخة الاحتياطية ستستبدل جميع البيانات الحالية!
                </p>
                <p style="color:var(--text-muted);font-size:14px;margin-bottom:15px;">
                    هذا الإجراء لا يمكن التراجع عنه. يرجى التأكد من أنك تريد المتابعة.
                </p>
                <div style="display:flex;gap:10px;">
                    <form method="POST" id="restoreFormDirect" action="backup.php" style="flex:1;">
                        <input type="hidden" name="restore_backup" value="1">
                        <input type="hidden" name="backup_file" id="backupFileHidden" value="">
                        <input type="hidden" name="confirm" value="1">
                        <button type="submit" class="btn btn-danger" style="width:100%;padding:10px 20px;border:none;border-radius:5px;cursor:pointer;font-size:14px;background:#dc3545;color:#fff;display:inline-flex;align-items:center;gap:8px;justify-content:center;">
                            <i class="fas fa-check"></i> نعم، استعد
                        </button>
                    </form>
                    <button type="button" class="btn btn-secondary" style="flex:1;padding:10px 20px;border:none;border-radius:5px;cursor:pointer;font-size:14px;background:#6c757d;color:#fff;display:inline-flex;align-items:center;gap:8px;justify-content:center;" onclick="closeRestoreModal()">
                        <i class="fas fa-times"></i> إلغاء
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ============================================
        // ✅ إظهار/إخفاء إعدادات التكرار
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            const frequencySelect = document.getElementById('backupFrequency');
            if (frequencySelect) {
                frequencySelect.addEventListener('change', function() {
                    const weekly = document.getElementById('weeklySettings');
                    const monthly = document.getElementById('monthlySettings');
                    
                    weekly.style.display = 'none';
                    monthly.style.display = 'none';
                    
                    if (this.value === 'weekly') {
                        weekly.style.display = 'grid';
                    } else if (this.value === 'monthly') {
                        monthly.style.display = 'grid';
                    }
                });
            }
        });
        
        // ============================================
        // ✅ فتح مودال تأكيد الاستعادة
        // ============================================
        function openRestoreModal() {
            const select = document.getElementById('backupFileSelect');
            
            if (!select) {
                alert('❌ خطأ: عنصر اختيار الملف غير موجود');
                return false;
            }
            
            if (!select.value) {
                alert('❌ الرجاء اختيار ملف النسخة الاحتياطية');
                select.focus();
                return false;
            }
            
            // ✅ تعيين قيمة الملف في الحقل المخفي
            document.getElementById('backupFileHidden').value = select.value;
            
            // ✅ إظهار المودال
            const modal = document.getElementById('restoreModal');
            if (modal) {
                modal.style.display = 'flex';
                modal.classList.add('active');
            }
            
            return false;
        }
        
        // ============================================
        // ✅ إغلاق مودال التأكيد
        // ============================================
        function closeRestoreModal() {
            const modal = document.getElementById('restoreModal');
            if (modal) {
                modal.style.display = 'none';
                modal.classList.remove('active');
            }
        }
        
        // ============================================
        // ✅ تأكيد حذف ملف النسخة الاحتياطية
        // ============================================
        function confirmDeleteFile(filename) {
            if (confirm('⚠️ هل أنت متأكد من حذف ملف النسخة الاحتياطية: ' + filename + '؟')) {
                window.location.href = 'backup.php?action=delete&file=' + encodeURIComponent(filename);
            }
        }
        
        // ============================================
        // ✅ Toast Notifications
        // ============================================
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;';
            toast.innerHTML = '<span>' + (type === 'success' ? '✅' : '❌') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3000);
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
        // ✅ إغلاق المودال عند النقر خارجها
        // ============================================
        window.onclick = function(event) {
            const modal = document.getElementById('restoreModal');
            if (event.target === modal) {
                closeRestoreModal();
            }
        }
    </script>
</body>
</html>