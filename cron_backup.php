<?php
/**
 * ملف التنفيذ التلقائي للنسخ الاحتياطي
 * المسار: cron_backup.php
 * يعمل كل دقيقة للتحقق من الوقت المحدد
 */

// منع الوصول المباشر عبر المتصفح
if (php_sapi_name() !== 'cli') {
    die('⚠️ هذا الملف مخصص للتشغيل عن طريق سطر الأوامر فقط');
}

require_once 'includes/database.php';
require_once 'includes/backup.php';

echo "============================================\n";
echo "📦 نظام النسخ الاحتياطي التلقائي (كل دقيقة)\n";
echo "📅 التاريخ: " . date('Y-m-d H:i:s') . "\n";
echo "============================================\n\n";

// ============================================
// ✅ جلب إعدادات النسخ الاحتياطي
// ============================================
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'backup_%' OR setting_key = 'keep_backups'");
$settings = [];
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$backup_auto = $settings['backup_auto'] ?? 1;
$backup_frequency = $settings['backup_frequency'] ?? 'daily';
$backup_time = $settings['backup_time'] ?? '02:00';
$backup_day = $settings['backup_day'] ?? '0';
$backup_month_day = $settings['backup_month_day'] ?? '1';
$keep_backups = intval($settings['keep_backups'] ?? 30);

if ($backup_auto != 1) {
    echo "⚠️ النسخ الاحتياطي التلقائي غير مفعل\n";
    exit;
}

// ============================================
// ✅ التحقق من الوقت الحالي
// ============================================
$current_time = date('H:i');
$current_day = date('w');
$current_month_day = date('j');
$current_date = date('Y-m-d');

echo "⏰ الوقت الحالي: " . $current_time . "\n";
echo "📅 اليوم الحالي: " . $current_day . " (0=الأحد)\n";
echo "📅 يوم الشهر: " . $current_month_day . "\n";
echo "⏰ الوقت المحدد: " . $backup_time . "\n\n";

// ============================================
// ✅ التحقق من التكرار
// ============================================
$should_backup = false;
$reason = '';

switch ($backup_frequency) {
    case 'daily':
        $should_backup = true;
        $reason = 'يومي';
        break;
    case 'weekly':
        if ($current_day == $backup_day) {
            $should_backup = true;
            $reason = 'أسبوعي (اليوم ' . $backup_day . ')';
        }
        break;
    case 'monthly':
        if ($current_month_day == $backup_month_day) {
            $should_backup = true;
            $reason = 'شهري (اليوم ' . $backup_month_day . ')';
        }
        break;
}

if (!$should_backup) {
    echo "❌ لا حاجة لإنشاء نسخة احتياطية اليوم (التكرار: $backup_frequency)\n";
    exit;
}

// ============================================
// ✅ التحقق من الوقت (مرونة 5 دقائق)
// ============================================
$time_diff = abs(strtotime($current_time) - strtotime($backup_time)) / 60;

if ($time_diff > 5) {
    echo "⏳ الوقت الحالي ($current_time) لا يتطابق مع الوقت المحدد ($backup_time)\n";
    echo "❌ سيتم تخطي التنفيذ الآن (الفارق: " . round($time_diff, 1) . " دقيقة)\n";
    exit;
}

echo "✅ الوقت متطابق مع الوقت المحدد (فارق: " . round($time_diff, 1) . " دقيقة)\n";

// ============================================
// ✅ التحقق من آخر نسخة (منع التكرار)
// ============================================
try {
    $stmt = $pdo->query("SELECT created_at FROM backup_logs ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch();
    if ($last) {
        $last_date = date('Y-m-d', strtotime($last['created_at']));
        if ($last_date == $current_date) {
            echo "✅ تم إنشاء نسخة احتياطية بالفعل اليوم ($last_date)\n";
            echo "❌ سيتم تخطي التنفيذ لمنع التكرار\n";
            exit;
        }
    }
} catch (Exception $e) {}

// ============================================
// ✅ تنفيذ النسخ الاحتياطي
// ============================================
echo "\n📦 جاري إنشاء النسخة الاحتياطية...\n";
echo "📝 التكرار: $reason\n";

$result = createBackup($pdo, 1);

if ($result['success']) {
    echo "✅ تم إنشاء النسخة الاحتياطية بنجاح\n";
    echo "📄 اسم الملف: " . $result['filename'] . "\n";
    echo "📁 المسار: " . $result['filepath'] . "\n";
    echo "📦 حجم الملف: " . round(filesize($result['filepath']) / 1024, 2) . " KB\n";
    
    // ============================================
    // ✅ حذف النسخ القديمة
    // ============================================
    if ($keep_backups > 0) {
        $backupFiles = glob('../backups/*.sql');
        if (count($backupFiles) > $keep_backups) {
            usort($backupFiles, function($a, $b) {
                return filemtime($a) - filemtime($b);
            });
            
            $toDelete = count($backupFiles) - $keep_backups;
            $deleted = 0;
            
            for ($i = 0; $i < $toDelete; $i++) {
                if (isset($backupFiles[$i]) && file_exists($backupFiles[$i])) {
                    $filename = basename($backupFiles[$i]);
                    if (unlink($backupFiles[$i])) {
                        $deleted++;
                        echo "🗑️ تم حذف: $filename\n";
                    }
                }
            }
            
            if ($deleted > 0) {
                echo "✅ تم حذف $deleted نسخة قديمة\n";
            }
        }
    }
    
} else {
    echo "❌ فشل إنشاء النسخة الاحتياطية: " . ($result['error'] ?? 'خطأ غير معروف') . "\n";
}

echo "\n============================================\n";
echo "✅ تم الانتهاء في: " . date('Y-m-d H:i:s') . "\n";
echo "============================================\n";