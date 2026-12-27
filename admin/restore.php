<?php
/**
 * صفحة استعادة النسخة الاحتياطية - مستقلة وبسيطة
 * المسار: admin/restore.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ✅ التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

require_once '../includes/database.php';

$message = '';
$message_type = '';
$backupFiles = glob('../backups/*.sql');

// ============================================
// ✅ معالجة الاستعادة
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['restore'])) {
    $filename = trim($_POST['backup_file']);
    $filepath = '../backups/' . $filename;
    
    if (empty($filename) || !file_exists($filepath)) {
        $message = '❌ الملف غير موجود';
        $message_type = 'error';
    } else {
        try {
            // ✅ قراءة الملف
            $sql = file_get_contents($filepath);
            if ($sql === false) {
                throw new Exception('فشل قراءة الملف');
            }
            
            // ✅ حذف جميع الجداول
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            foreach ($tables as $table) {
                try {
                    $pdo->exec("DROP TABLE IF EXISTS `$table`");
                } catch (Exception $e) {}
            }
            
            // ✅ تنفيذ الاستعلامات
            $queries = explode(";", $sql);
            $executed = 0;
            $errors = [];
            
            foreach ($queries as $query) {
                $query = trim($query);
                if (empty($query)) continue;
                if (strpos($query, '--') === 0) continue;
                
                try {
                    $pdo->exec($query);
                    $executed++;
                } catch (PDOException $e) {
                    // تجاهل الأخطاء الشائعة
                    if (strpos($e->getMessage(), 'already exists') !== false ||
                        strpos($e->getMessage(), 'Unknown table') !== false ||
                        strpos($e->getMessage(), 'Duplicate column') !== false ||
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
                $message = '✅ تم استعادة النسخة الاحتياطية بنجاح (' . $executed . ' استعلام)';
                $message_type = 'success';
            }
            
        } catch (Exception $e) {
            $message = '❌ حدث خطأ: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استعادة النسخة الاحتياطية - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .container { max-width: 700px; margin: 0 auto; padding: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .warning-box { background: #fff3cd; padding: 15px; border-radius: 8px; border: 1px solid #ffc107; color: #856404; margin: 15px 0; }
        .btn-group { display: flex; gap: 10px; margin-top: 15px; flex-wrap: wrap; }
        .btn-group .btn { flex: 1; min-width: 100px; }
        @media (max-width: 768px) { .btn-group { flex-direction: column; } .btn-group .btn { width: 100%; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container">
            <h2><i class="fas fa-database"></i> استعادة النسخة الاحتياطية</h2>
            <p style="color:var(--text-muted);margin-bottom:20px;">اختر ملف النسخة الاحتياطية واستعدها</p>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-title">📂 اختيار ملف النسخة</div>
                
                <form method="POST">
                    <div class="form-group">
                        <label>ملف النسخة الاحتياطية</label>
                        <select name="backup_file" required>
                            <option value="">-- اختر ملف --</option>
                            <?php foreach ($backupFiles as $file): ?>
                                <?php $filename = basename($file); ?>
                                <option value="<?php echo htmlspecialchars($filename); ?>">
                                    <?php echo htmlspecialchars($filename); ?> (<?php echo round(filesize($file) / 1024, 2); ?> KB)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="warning-box">
                        <strong>⚠️ تحذير مهم:</strong>
                        <ul style="margin-top:5px;padding-right:20px;">
                            <li>سيتم <strong>حذف جميع البيانات الحالية</strong> واستبدالها بالنسخة الاحتياطية</li>
                            <li>هذا الإجراء <strong>لا يمكن التراجع عنه</strong></li>
                        </ul>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" name="restore" class="btn btn-danger" onclick="return confirm('⚠️ هل أنت متأكد من استعادة هذه النسخة؟\nسيتم حذف جميع البيانات الحالية!')">
                            <i class="fas fa-undo"></i> استعادة النسخة
                        </button>
                        <a href="backup.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> رجوع</a>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <div class="card-title">📋 النسخ الاحتياطية المتاحة</div>
                <?php if (count($backupFiles) > 0): ?>
                    <ul style="padding-right:20px;line-height:2;">
                        <?php foreach ($backupFiles as $file): ?>
                            <li>📄 <?php echo basename($file); ?> (<?php echo round(filesize($file) / 1024, 2); ?> KB)</li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);">لا توجد نسخ احتياطية</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>