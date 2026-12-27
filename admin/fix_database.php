<?php
/**
 * إصلاح قاعدة البيانات - إعادة إنشاء الجداول
 * المسار: admin/fix_database.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';

$message = '';
$message_type = '';

// ============================================
// ✅ تنفيذ ملف database.sql
// ============================================
if (isset($_POST['fix_db'])) {
    $sqlFile = __DIR__ . '/../install/database.sql';
    
    if (!file_exists($sqlFile)) {
        // لو الملف مش موجود في install، جربه في المسار الرئيسي
        $sqlFile = __DIR__ . '/../database.sql';
    }
    
    if (!file_exists($sqlFile)) {
        $message = '❌ ملف database.sql غير موجود';
        $message_type = 'error';
    } else {
        try {
            $sql = file_get_contents($sqlFile);
            if ($sql === false) {
                throw new Exception('فشل قراءة الملف');
            }
            
            // ✅ تقسيم الاستعلامات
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
                    if (strpos($e->getMessage(), 'already exists') !== false) {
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
                $message = '✅ تم إنشاء جميع الجداول بنجاح (' . $executed . ' استعلام)';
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
    <title>إصلاح قاعدة البيانات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .fix-container { padding: 20px; max-width: 800px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: #fff; }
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
        <div class="fix-container">
            <h2><i class="fas fa-database"></i> إصلاح قاعدة البيانات</h2>
            <p style="color:var(--text-muted);margin-bottom:20px;">
                هذه الصفحة تقوم بإعادة إنشاء جميع الجداول في قاعدة البيانات من ملف <code>database.sql</code>
            </p>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-title">🛠️ إعادة إنشاء الجداول</div>
                
                <div class="warning-box">
                    <strong>⚠️ تحذير مهم:</strong>
                    <ul style="margin-top:5px;padding-right:20px;">
                        <li>سيتم <strong>إعادة إنشاء جميع الجداول</strong> في قاعدة البيانات</li>
                        <li>إذا كانت الجداول موجودة، <strong>سيتم حذفها وإعادة إنشائها</strong></li>
                        <li><strong>جميع البيانات الحالية</strong> ستختفي (إلا إذا كنت تستخدم النسخة الاحتياطية)</li>
                    </ul>
                </div>
                
                <form method="POST">
                    <div style="display:flex;gap:10px;margin-top:15px;flex-wrap:wrap;">
                        <button type="submit" name="fix_db" class="btn btn-danger" onclick="return confirm('⚠️ هل أنت متأكد من إعادة إنشاء جميع الجداول؟\nسيتم حذف جميع البيانات الحالية!')">
                            <i class="fas fa-database"></i> إعادة إنشاء الجداول
                        </button>
                        <a href="restore_backup.php" class="btn btn-success"><i class="fas fa-undo"></i> استعادة نسخة احتياطية</a>
                        <a href="backup.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> رجوع</a>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <div class="card-title">📋 خطوات العمل</div>
                <ol style="padding-right:20px;line-height:2;">
                    <li>اضغط على <strong>"إعادة إنشاء الجداول"</strong> لإنشاء هيكل قاعدة البيانات</li>
                    <li>بعد الانتهاء، استخدم <strong>"استعادة نسخة احتياطية"</strong> لاستعادة البيانات</li>
                    <li>إذا لم تكن هناك نسخة احتياطية، ستحتاج إلى إضافة البيانات يدوياً</li>
                </ol>
            </div>
        </div>
    </div>
</body>
</html>