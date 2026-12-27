<?php
/**
 * التحقق من قاعدة البيانات وإنشاء الجداول المفقودة
 * المسار: admin/check_db.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/database.php';

echo "<!DOCTYPE html>
<html dir='rtl' lang='ar'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>إصلاح قاعدة البيانات</title>
    <style>
        body { font-family: 'Tahoma', Arial, sans-serif; background: #f5f5f5; padding: 20px; direction: rtl; }
        .container { max-width: 800px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #1a1a2e; }
        .success { color: #28a745; }
        .error { color: #dc3545; }
        .warning { color: #ffc107; }
        .btn { display: inline-block; padding: 10px 20px; margin: 10px 5px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; text-decoration: none; }
        .btn-primary { background: #1a1a2e; color: #fff; }
        .btn-primary:hover { background: #2d2d4a; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-danger:hover { background: #c82333; }
        ul { padding-right: 20px; }
        li { padding: 3px 0; }
        .box { background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0; border: 1px solid #ddd; }
    </style>
</head>
<body>
<div class='container'>
    <h1>🔍 إصلاح قاعدة البيانات</h1>";

// ✅ التحقق من وجود جدول users
try {
    $pdo->query("SELECT 1 FROM users LIMIT 1");
    echo "<p class='success'>✅ جدول users موجود</p>";
    $tablesExist = true;
} catch (PDOException $e) {
    echo "<p class='warning'>⚠️ جدول users غير موجود، جاري إنشاء جميع الجداول...</p>";
    $tablesExist = false;
}

// ✅ إذا كانت الجداول غير موجودة، قم بإنشائها
if (!$tablesExist) {
    // البحث عن ملف database.sql
    $sqlFile = __DIR__ . '/../install/database.sql';
    if (!file_exists($sqlFile)) {
        $sqlFile = __DIR__ . '/../database.sql';
    }
    
    if (file_exists($sqlFile)) {
        echo "<div class='box'>📂 تم العثور على ملف: <strong>" . basename($sqlFile) . "</strong></div>";
        
        $sql = file_get_contents($sqlFile);
        $queries = explode(";", $sql);
        $executed = 0;
        $errors = [];
        $successQueries = [];
        
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        
        foreach ($queries as $query) {
            $query = trim($query);
            if (empty($query)) continue;
            if (strpos($query, '--') === 0) continue;
            
            try {
                $pdo->exec($query);
                $executed++;
                $successQueries[] = substr($query, 0, 50) . '...';
            } catch (Exception $ex) {
                // تجاهل أخطاء "already exists"
                if (strpos($ex->getMessage(), 'already exists') !== false) {
                    $executed++;
                    continue;
                }
                $errors[] = $ex->getMessage();
            }
        }
        
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        
        echo "<div class='box'>";
        echo "<p class='success'>✅ تم تنفيذ <strong>$executed</strong> استعلام بنجاح</p>";
        if (count($errors) > 0) {
            echo "<p class='warning'>⚠️ عدد الأخطاء: " . count($errors) . "</p>";
            echo "<details><summary>📋 عرض الأخطاء</summary><ul>";
            foreach ($errors as $err) {
                echo "<li class='error'>" . htmlspecialchars($err) . "</li>";
            }
            echo "</ul></details>";
        }
        echo "</div>";
    } else {
        echo "<p class='error'>❌ ملف database.sql غير موجود في المسارين التاليين:</p>";
        echo "<ul>";
        echo "<li>" . __DIR__ . '/../install/database.sql' . "</li>";
        echo "<li>" . __DIR__ . '/../database.sql' . "</li>";
        echo "</ul>";
    }
}

// ✅ عرض حالة الجداول بعد الإنشاء
echo "<h2>📋 حالة الجداول:</h2>";
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    if (count($tables) > 0) {
        echo "<p class='success'>✅ عدد الجداول: <strong>" . count($tables) . "</strong></p>";
        echo "<div class='box' style='max-height:300px;overflow-y:auto;'>";
        echo "<ul style='columns:3;'>";
        foreach ($tables as $table) {
            echo "<li>✅ $table</li>";
        }
        echo "</ul>";
        echo "</div>";
    } else {
        echo "<p class='error'>⚠️ لا توجد جداول في قاعدة البيانات</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>❌ لا يمكن عرض الجداول: " . $e->getMessage() . "</p>";
}

// ✅ أزرار الإجراءات
echo "<div style='margin-top:20px;display:flex;gap:10px;flex-wrap:wrap;'>";
echo "<a href='restore_backup.php' class='btn btn-success'>📂 استعادة نسخة احتياطية</a>";
echo "<a href='backup.php' class='btn btn-primary'>⬅️ رجوع</a>";
echo "<a href='../index.php' class='btn btn-secondary'>🏠 الرئيسية</a>";
echo "</div>";

echo "<hr>";
echo "<p style='color:#999;font-size:12px;text-align:center;'>تم إنشاء هذا التقرير في " . date('Y-m-d H:i:s') . "</p>";

echo "</div></body></html>";
?>