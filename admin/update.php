<?php
/**
 * لوحة التحكم في التحديثات - استبدال جميع الملفات بدون استثناء
 * المسار: admin/update.php
 * ✅ تسجيل النشاطات (تثبيت تحديث جديد)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// فقط المدير
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$message = '';
$message_type = '';
$current_version = '2.0.0';

// ============================================
// ✅ دالة مساعدة لحذف مجلد
// ============================================
function deleteDirectory($dir) {
    if (!is_dir($dir)) return true;
    $files = array_diff(scandir($dir), ['.', '..']);
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? deleteDirectory($path) : unlink($path);
    }
    return rmdir($dir);
}

// ============================================
// ✅ دالة فك ضغط ZIP
// ============================================
function extractZip($zipFile, $extractTo) {
    if (!class_exists('ZipArchive')) {
        return ['success' => false, 'message' => '❌ ملحق ZipArchive غير مثبت في PHP'];
    }
    
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        return ['success' => false, 'message' => '❌ فشل فتح ملف ZIP'];
    }
    
    if (!$zip->extractTo($extractTo)) {
        $zip->close();
        return ['success' => false, 'message' => '❌ فشل فك ضغط الملف'];
    }
    
    $zip->close();
    return ['success' => true];
}

// ============================================
// ✅ دالة نسخ الملفات مع إنشاء المجلدات
// ============================================
function copyFilesRecursive($source, $target) {
    if (!is_dir($source)) {
        $targetDir = dirname($target);
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        if (copy($source, $target)) {
            return ['copied' => 1, 'errors' => []];
        }
        return ['copied' => 0, 'errors' => [basename($source)]];
    }
    
    if (!is_dir($target)) {
        mkdir($target, 0777, true);
    }
    
    $files = scandir($source);
    $errors = [];
    $copied = 0;
    
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        
        $srcPath = $source . '/' . $file;
        $tgtPath = $target . '/' . $file;
        
        if (is_dir($srcPath)) {
            $result = copyFilesRecursive($srcPath, $tgtPath);
            $copied += $result['copied'] ?? 0;
            if (!empty($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
        } else {
            $targetDir = dirname($tgtPath);
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }
            if (copy($srcPath, $tgtPath)) {
                $copied++;
            } else {
                $errors[] = $file;
            }
        }
    }
    
    return ['copied' => $copied, 'errors' => $errors];
}

// ============================================
// ✅ رفع وتثبيت تحديث جديد
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['update_file'])) {
    $file = $_FILES['update_file'];
    $description = trim($_POST['description'] ?? '');
    $version = trim($_POST['version'] ?? '');
    
    // ============================================
    // ✅ التحقق من صحة الملف
    // ============================================
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'حجم الملف أكبر من الحد المسموح في php.ini',
            UPLOAD_ERR_FORM_SIZE => 'حجم الملف أكبر من الحد المسموح في النموذج',
            UPLOAD_ERR_PARTIAL => 'تم رفع الملف جزئياً',
            UPLOAD_ERR_NO_FILE => 'لم يتم رفع أي ملف',
            UPLOAD_ERR_NO_TMP_DIR => 'مجلد مؤقت غير موجود',
            UPLOAD_ERR_CANT_WRITE => 'فشل كتابة الملف',
            UPLOAD_ERR_EXTENSION => 'تم إيقاف رفع الملف بواسطة إضافة PHP'
        ];
        $error_msg = $upload_errors[$file['error']] ?? 'خطأ غير معروف';
        $message = '❌ فشل رفع الملف: ' . $error_msg;
        $message_type = 'error';
    } elseif (empty($version)) {
        $message = '❌ الرجاء إدخال رقم الإصدار';
        $message_type = 'error';
    } elseif ($file['type'] !== 'application/zip' && pathinfo($file['name'], PATHINFO_EXTENSION) !== 'zip') {
        $message = '❌ الملف يجب أن يكون بصيغة ZIP';
        $message_type = 'error';
    } elseif ($file['size'] > 50 * 1024 * 1024) {
        $message = '❌ حجم الملف كبير جداً (الحد الأقصى 50 ميجابايت)';
        $message_type = 'error';
    } else {
        // ============================================
        // ✅ إنشاء مجلد مؤقت
        // ============================================
        $tempDir = __DIR__ . '/../temp/update_' . time();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0777, true);
        }
        
        $zipPath = $tempDir . '/update.zip';
        
        if (!move_uploaded_file($file['tmp_name'], $zipPath)) {
            $message = '❌ فشل نقل الملف إلى المجلد المؤقت';
            $message_type = 'error';
            deleteDirectory($tempDir);
        } else {
            // ============================================
            // ✅ إنشاء نسخة احتياطية
            // ============================================
            require_once '../includes/backup.php';
            $backup = createBackup($pdo, $_SESSION['user_id']);
            
            if (!$backup['success']) {
                $message = '❌ فشل إنشاء النسخة الاحتياطية: ' . ($backup['error'] ?? 'خطأ غير معروف');
                $message_type = 'error';
                deleteDirectory($tempDir);
            } else {
                // ============================================
                // ✅ فك ضغط التحديث
                // ============================================
                $extractResult = extractZip($zipPath, $tempDir);
                
                if (!$extractResult['success']) {
                    $message = '❌ ' . $extractResult['message'];
                    $message_type = 'error';
                    deleteDirectory($tempDir);
                } else {
                    // ============================================
                    // ✅ نسخ جميع الملفات واستبدالها فوراً (بدون استثناءات)
                    // ============================================
                    $sourceDir = $tempDir . '/files';
                    $targetDir = __DIR__ . '/..';
                    
                    if (is_dir($sourceDir)) {
                        // ✅ نسخ كل الملفات بدون أي استثناءات
                        $copyResult = copyFilesRecursive($sourceDir, $targetDir);
                        
                        if (!empty($copyResult['errors'])) {
                            $message = '⚠️ تم استبدال ' . $copyResult['copied'] . ' ملف مع بعض الأخطاء: ' . implode(', ', $copyResult['errors']);
                            $message_type = 'warning';
                        } else {
                            $message = '✅ تم استبدال ' . $copyResult['copied'] . ' ملف بنجاح';
                            $message_type = 'success';
                        }
                    } else {
                        $message = '⚠️ لم يتم العثور على مجلد "files" في ملف التحديث';
                        $message_type = 'warning';
                    }
                    
                    // ============================================
                    // ✅ تنفيذ تحديثات قاعدة البيانات (إن وجدت)
                    // ============================================
                    $migrationDir = $tempDir . '/migrations';
                    if (is_dir($migrationDir)) {
                        $migrationFiles = glob($migrationDir . '/*.sql');
                        $migrationCount = 0;
                        $migrationErrors = [];
                        
                        foreach ($migrationFiles as $sqlFile) {
                            try {
                                $sql = file_get_contents($sqlFile);
                                if ($sql) {
                                    $pdo->exec($sql);
                                    $migrationCount++;
                                }
                            } catch (Exception $e) {
                                $migrationErrors[] = basename($sqlFile) . ': ' . $e->getMessage();
                            }
                        }
                        
                        if ($migrationCount > 0) {
                            $message .= '<br>✅ تم تنفيذ ' . $migrationCount . ' تحديثات قاعدة البيانات';
                        }
                        if (!empty($migrationErrors)) {
                            $message .= '<br>⚠️ أخطاء في تحديثات قاعدة البيانات: ' . implode(', ', $migrationErrors);
                        }
                    }
                    
                    // ============================================
                    // ✅ تسجيل التحديث في السجل
                    // ============================================
                    try {
                        // ✅ تسجيل نشاط تثبيت التحديث
                        logActivity($pdo, 'edit', 'system', null, null, null, null, 'تم تثبيت تحديث جديد: ' . $version);
                        
                        $stmt = $pdo->prepare("
                            INSERT INTO updates (version, description, file_name, status, created_by, completed_at) 
                            VALUES (?, ?, ?, 'completed', ?, NOW())
                        ");
                        $stmt->execute([
                            $version,
                            $description,
                            basename($file['name']),
                            $_SESSION['user_id']
                        ]);
                    } catch (Exception $e) {
                        // تجاهل خطأ التسجيل
                    }
                    
                    // ============================================
                    // ✅ حذف المجلد المؤقت
                    // ============================================
                    deleteDirectory($tempDir);
                    
                    if ($message_type !== 'error') {
                        $message = '✅ تم تثبيت التحديث بنجاح (لقائم بالتحديث: ' . $version . ')<br>' . $message;
                        $message_type = 'success';
                    }
                }
            }
        }
    }
}

// ============================================
// ✅ جلب سجل التحديثات
// ============================================
$updates = [];
try {
    $updates = $pdo->query("
        SELECT u.*, us.full_name as user_name
        FROM updates u
        LEFT JOIN users us ON u.created_by = us.id
        ORDER BY u.id DESC
        LIMIT 50
    ")->fetchAll();
} catch (Exception $e) {
    $updates = [];
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// ============================================
// ✅ التحقق من إعدادات PHP
// ============================================
$max_upload_size = ini_get('upload_max_filesize');
$max_post_size = ini_get('post_max_size');
$memory_limit = ini_get('memory_limit');
$max_execution_time = ini_get('max_execution_time');

$php_issues = [];
if (intval($max_upload_size) < 50) {
    $php_issues[] = '⚠️ حد رفع الملفات (' . $max_upload_size . ') صغير جداً (يُفضل 50M)';
}
if (intval($max_post_size) < 50) {
    $php_issues[] = '⚠️ حد POST (' . $max_post_size . ') صغير جداً (يُفضل 50M)';
}
if (intval($memory_limit) < 128) {
    $php_issues[] = '⚠️ حد الذاكرة (' . $memory_limit . ') صغير جداً (يُفضل 256M)';
}
if (intval($max_execution_time) < 300) {
    $php_issues[] = '⚠️ وقت التنفيذ (' . $max_execution_time . ' ثانية) صغير جداً (يُفضل 300)';
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التحديثات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .update-container { padding: 20px; max-width: 900px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .card-title .icon { width: 35px; height: 35px; background: var(--primary-color); color: #fff; border-radius: 5px; display: flex; align-items: center; justify-content: center; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-group input[type="file"] { padding: 8px; border: 2px dashed var(--border-color); cursor: pointer; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .info-text { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .drop-zone { border: 2px dashed var(--border-color); border-radius: 8px; padding: 30px; text-align: center; cursor: pointer; transition: all 0.3s; }
        .drop-zone:hover { border-color: var(--primary-color); background: var(--bg-hover); }
        .drop-zone .icon { font-size: 48px; color: var(--text-muted); display: block; margin-bottom: 10px; }
        .drop-zone.dragover { border-color: #28a745; background: #d4edda; }
        .drop-zone .file-name { color: var(--primary-color); font-weight: bold; }
        .php-info { background: #f8f9fa; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid var(--border-color); display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
        .php-info .item { text-align: center; }
        .php-info .item .label { font-size: 11px; color: var(--text-muted); }
        .php-info .item .value { font-size: 14px; font-weight: bold; color: var(--text-primary); }
        .php-info .item .value.warning { color: #dc3545; }
        .php-info .item .value.success { color: #28a745; }
        @media (max-width: 768px) { .btn { width: 100%; justify-content: center; } .php-info { grid-template-columns: 1fr 1fr; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="update-container">
            <h2><i class="fas fa-sync-alt"></i> نظام التحديثات</h2>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <!-- ===== معلومات PHP ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-server"></i></span>
                    معلومات الخادم
                    <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                        PHP <?php echo phpversion(); ?>
                    </span>
                </div>
                <div class="php-info">
                    <div class="item">
                        <div class="label">📤 رفع الملفات</div>
                        <div class="value <?php echo intval($max_upload_size) >= 50 ? 'success' : 'warning'; ?>">
                            <?php echo $max_upload_size; ?>
                        </div>
                    </div>
                    <div class="item">
                        <div class="label">📥 POST</div>
                        <div class="value <?php echo intval($max_post_size) >= 50 ? 'success' : 'warning'; ?>">
                            <?php echo $max_post_size; ?>
                        </div>
                    </div>
                    <div class="item">
                        <div class="label">🧠 الذاكرة</div>
                        <div class="value <?php echo intval($memory_limit) >= 128 ? 'success' : 'warning'; ?>">
                            <?php echo $memory_limit; ?>
                        </div>
                    </div>
                    <div class="item">
                        <div class="label">⏱️ وقت التنفيذ</div>
                        <div class="value <?php echo intval($max_execution_time) >= 300 ? 'success' : 'warning'; ?>">
                            <?php echo $max_execution_time; ?> ثانية
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($php_issues)): ?>
                    <div class="alert alert-warning">
                        <strong>⚠️ تحذيرات:</strong>
                        <ul style="margin-top:5px;padding-right:20px;">
                            <?php foreach ($php_issues as $issue): ?>
                                <li><?php echo $issue; ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <small>يمكنك تعديل هذه الإعدادات في ملف <code>php.ini</code></small>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- ===== رفع تحديث جديد ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-upload"></i></span>
                    رفع تحديث جديد
                    <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                        الإصدار الحالي: <strong><?php echo $current_version; ?></strong>
                    </span>
                </div>
                
                <div style="background:#d4edda;padding:10px 15px;border-radius:8px;margin-bottom:15px;border:1px solid #c3e6cb;color:#155724;font-size:13px;">
                    <strong>✅ سيتم استبدال جميع الملفات الموجودة في ملف التحديث</strong>
                    <br>
                    <small>سيتم نسخ جميع الملفات من مجلد <code>files/</code> واستبدالها بالملفات الموجودة في النظام فوراً</small>
                </div>
                
                <form method="POST" enctype="multipart/form-data" id="updateForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label>📌 القائم بالتحديث *</label>
                            <input type="text" name="version" placeholder="مثال: احمد" required>
                            <small class="info-text">يجب ادخال اسم القائم بعمليه التحديث </small>
                        </div>
                        <div class="form-group">
                            <label>📂 ملف التحديث (ZIP) *</label>
                            <div class="drop-zone" id="dropZone">
                                <span class="icon"><i class="fas fa-cloud-upload-alt"></i></span>
                                <p>اسحب الملف هنا أو انقر للاختيار</p>
                                <small class="info-text">يدعم ملفات ZIP فقط (حد أقصى 50 ميجابايت)</small>
                                <div id="fileName" style="margin-top:5px;display:none;">
                                    <span class="file-name" id="fileDisplayName"></span>
                                    <button type="button" onclick="clearFile()" style="background:none;border:none;color:#dc3545;cursor:pointer;">✕</button>
                                </div>
                            </div>
                            <input type="file" name="update_file" id="updateFile" accept=".zip" style="display:none;" required onchange="handleFileSelect(this)">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>📝 وصف التحديث</label>
                        <textarea name="description" rows="3" placeholder="شرح التحديث الجديد..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-success" id="submitBtn"><i class="fas fa-upload"></i> رفع وتثبيت التحديث</button>
                </form>
            </div>
            
            <!-- ===== سجل التحديثات ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-history"></i></span>
                    سجل التحديثات
                </div>
                <?php if (count($updates) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>القائم بالتحديث</th>
                                    <th>الوصف</th>
                                    <th>اسم الملف</th>
                                    <th>الحالة</th>
                                    <th>بواسطة</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($updates as $index => $u): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($u['version']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($u['description'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($u['file_name'] ?? '-'); ?></td>
                                        <td>
                                            <?php if ($u['status'] == 'completed'): ?>
                                                <span class="badge badge-success">✅ منتهي</span>
                                            <?php elseif ($u['status'] == 'pending'): ?>
                                                <span class="badge badge-warning">⏳ معلق</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">❌ فشل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($u['user_name'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($u['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">
                        <i class="fas fa-history" style="font-size:36px;display:block;margin-bottom:10px;"></i>
                        لا توجد تحديثات مسجلة
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- ===== تعليمات ===== -->
            <div class="card" style="background:var(--bg-secondary);border-color:var(--primary-color);">
                <div class="card-title" style="border-bottom-color:var(--primary-color);">
                    <span style="font-size:24px;">📖</span>
                    تعليمات التحديث
                </div>
                <ul style="color:var(--text-secondary);line-height:1.8;padding-right:20px;">
                    <li>📦 قم بضغط الملفات في ملف <strong>ZIP</strong> بالهيكل التالي:</li>
                    <li style="background:var(--bg-card);padding:10px;border-radius:5px;font-family:monospace;font-size:12px;margin:5px 0;">
                        update.zip<br>
                        ├── 📁 files/ ← جميع الملفات الجديدة<br>
                        │   ├── 📁 admin/<br>
                        │   │   ├── 📄 update.php ← يستبدل admin/update.php ✅<br>
                        │   │   └── 📄 xx.php ← يستبدل admin/xx.php ✅<br>
                        │   ├── 📁 includes/<br>
                        │   │   └── 📄 functions.php ← يستبدل includes/functions.php ✅<br>
                        │   ├── 📁 assets/<br>
                        │   │   └── 📁 css/<br>
                        │   │       └── 📄 style.css ← يستبدل assets/css/style.css ✅<br>
                        │   ├── 📄 index.php ← يستبدل index.php ✅<br>
                        │   └── 📄 أي_ملف.php ← يستبدل أي_ملف.php ✅<br>
                        └── 📁 migrations/ ← تحديثات قاعدة البيانات<br>
                            ├── 📄 001_add_column.sql<br>
                            └── 📄 002_create_table.sql
                    </li>
                    <li>✅ يتم <strong>استبدال جميع الملفات</strong> الموجودة في مجلد <code>files/</code> فوراً</li>
                    <li>💾 يتم إنشاء <strong>نسخة احتياطية</strong> قبل التحديث تلقائياً</li>
                    <li>⚠️ تأكد من أن جميع الملفات صحيحة قبل رفع التحديث</li>
                    <li>📝 يتم تسجيل كل تحديث في سجل التحديثات</li>
                    <li>📏 حجم الملف لا يتجاوز <strong>50 ميجابايت</strong></li>
                </ul>
            </div>
        </div>
    </div>

    <script>
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('updateFile');
        const fileDisplayName = document.getElementById('fileDisplayName');
        const fileNameDiv = document.getElementById('fileName');
        
        dropZone.addEventListener('click', function() {
            fileInput.click();
        });
        
        dropZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.classList.add('dragover');
        });
        
        dropZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.classList.remove('dragover');
        });
        
        dropZone.addEventListener('drop', function(e) {
            e.preventDefault();
            this.classList.remove('dragover');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                const file = files[0];
                if (file.type === 'application/zip' || file.name.endsWith('.zip')) {
                    fileInput.files = files;
                    handleFileSelect(fileInput);
                } else {
                    showToast('❌ الملف يجب أن يكون بصيغة ZIP', 'error');
                }
            }
        });
        
        function handleFileSelect(input) {
            const file = input.files[0];
            if (file) {
                if (file.type === 'application/zip' || file.name.endsWith('.zip')) {
                    const sizeMB = (file.size / 1024 / 1024).toFixed(2);
                    fileDisplayName.textContent = '📄 ' + file.name + ' (' + sizeMB + ' MB)';
                    fileNameDiv.style.display = 'block';
                    dropZone.querySelector('p').textContent = 'تم اختيار الملف';
                    document.querySelector('#dropZone .info-text').textContent = 'انقر لتغيير الملف';
                } else {
                    showToast('❌ الملف يجب أن يكون بصيغة ZIP', 'error');
                    input.value = '';
                    clearFile();
                }
            }
        }
        
        function clearFile() {
            fileInput.value = '';
            fileNameDiv.style.display = 'none';
            dropZone.querySelector('p').textContent = 'اسحب الملف هنا أو انقر للاختيار';
            document.querySelector('#dropZone .info-text').textContent = 'يدعم ملفات ZIP فقط (حد أقصى 50 ميجابايت)';
        }
        
        document.getElementById('updateForm').addEventListener('submit', function(e) {
            const file = fileInput.files[0];
            if (file) {
                const sizeMB = file.size / 1024 / 1024;
                if (sizeMB > 50) {
                    e.preventDefault();
                    showToast('❌ حجم الملف (' + sizeMB.toFixed(2) + ' MB) أكبر من الحد المسموح (50 MB)', 'error');
                    return;
                }
            }
            
            const btn = document.getElementById('submitBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري التثبيت...';
            btn.disabled = true;
        });
        
        function showToast(message, type = 'success') {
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
    </script>
</body>
</html>