<?php
/**
 * نظام التحديث التلقائي
 * المسار: includes/updater.php
 */

class Updater {
    
    private $pdo;
    private $logFile;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->logFile = __DIR__ . '/../logs/update.log';
    }
    
    // ============================================
    // ✅ تسجيل في سجل التحديثات
    // ============================================
    private function log($message) {
        $log = date('Y-m-d H:i:s') . ' - ' . $message . PHP_EOL;
        file_put_contents($this->logFile, $log, FILE_APPEND);
    }
    
    // ============================================
    // ✅ فك ضغط ملف التحديث
    // ============================================
    public function extractUpdate($zipFile, $extractTo) {
        $this->log('📦 بدء فك ضغط ملف التحديث: ' . $zipFile);
        
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            $this->log('❌ فشل فتح ملف التحديث');
            return ['success' => false, 'message' => 'فشل فتح ملف التحديث'];
        }
        
        // فك الضغط
        if (!$zip->extractTo($extractTo)) {
            $this->log('❌ فشل فك ضغط الملفات');
            $zip->close();
            return ['success' => false, 'message' => 'فشل فك ضغط الملفات'];
        }
        
        $zip->close();
        $this->log('✅ تم فك ضغط الملفات بنجاح');
        return ['success' => true];
    }
    
    // ============================================
    // ✅ نسخ الملفات إلى المسار الصحيح
    // ============================================
    public function copyFiles($sourceDir, $targetDir) {
        $this->log('📁 بدء نسخ الملفات من: ' . $sourceDir . ' إلى: ' . $targetDir);
        
        $files = $this->scanDirectory($sourceDir);
        $copied = 0;
        $errors = [];
        
        foreach ($files as $file) {
            $relativePath = str_replace($sourceDir . '/', '', $file);
            $targetPath = $targetDir . '/' . $relativePath;
            
            // إنشاء المجلدات إذا لم تكن موجودة
            $targetDirPath = dirname($targetPath);
            if (!is_dir($targetDirPath)) {
                mkdir($targetDirPath, 0777, true);
            }
            
            if (copy($file, $targetPath)) {
                $copied++;
            } else {
                $errors[] = $relativePath;
            }
        }
        
        $this->log('✅ تم نسخ ' . $copied . ' ملف');
        if (count($errors) > 0) {
            $this->log('⚠️ فشل نسخ: ' . implode(', ', $errors));
        }
        
        return [
            'success' => count($errors) === 0,
            'copied' => $copied,
            'errors' => $errors
        ];
    }
    
    // ============================================
    // ✅ مسح المجلد واسترجاع الملفات
    // ============================================
    private function scanDirectory($dir) {
        $files = [];
        $items = scandir($dir);
        
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '__MACOSX') continue;
            
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $files = array_merge($files, $this->scanDirectory($path));
            } else {
                $files[] = $path;
            }
        }
        
        return $files;
    }
    
    // ============================================
    // ✅ تنفيذ تحديثات قاعدة البيانات
    // ============================================
    public function runMigrations($migrationDir) {
        $this->log('🗄️ بدء تنفيذ تحديثات قاعدة البيانات');
        
        // جلب التحديثات المنفذة سابقاً
        $executed = [];
        try {
            $stmt = $this->pdo->query("SELECT migration_file FROM db_migrations");
            $executed = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            // جدول db_migrations غير موجود → ننشئه
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `db_migrations` (
                    `id` INT PRIMARY KEY AUTO_INCREMENT,
                    `migration_file` VARCHAR(255) NOT NULL,
                    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        }
        
        $migrationFiles = glob($migrationDir . '/*.sql');
        $runCount = 0;
        
        foreach ($migrationFiles as $file) {
            $fileName = basename($file);
            
            // لو التحديث نفذ سابقاً → تخطي
            if (in_array($fileName, $executed)) {
                $this->log('⏭️ تخطي: ' . $fileName . ' (منفذ سابقاً)');
                continue;
            }
            
            try {
                $sql = file_get_contents($file);
                $this->pdo->exec($sql);
                
                // تسجيل التحديث
                $stmt = $this->pdo->prepare("INSERT INTO db_migrations (migration_file) VALUES (?)");
                $stmt->execute([$fileName]);
                
                $runCount++;
                $this->log('✅ تم تنفيذ: ' . $fileName);
            } catch (Exception $e) {
                $this->log('❌ فشل تنفيذ: ' . $fileName . ' - ' . $e->getMessage());
                return [
                    'success' => false,
                    'message' => 'فشل تنفيذ تحديث: ' . $fileName,
                    'error' => $e->getMessage()
                ];
            }
        }
        
        $this->log('✅ تم تنفيذ ' . $runCount . ' تحديثات قاعدة البيانات');
        return ['success' => true, 'run_count' => $runCount];
    }
    
    // ============================================
    // ✅ تسجيل التحديث في سجل التحديثات
    // ============================================
    public function logUpdate($version, $description, $fileName, $status, $userId) {
        $stmt = $this->pdo->prepare("
            INSERT INTO updates (version, description, file_name, status, created_by, completed_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$version, $description, $fileName, $status, $userId]);
        return $this->pdo->lastInsertId();
    }
    
    // ============================================
    // ✅ إنشاء نسخة احتياطية قبل التحديث
    // ============================================
    public function createBackup() {
        $this->log('💾 إنشاء نسخة احتياطية قبل التحديث');
        
        require_once __DIR__ . '/backup.php';
        $result = createBackup($this->pdo, 1);
        
        if ($result['success']) {
            $this->log('✅ تم إنشاء النسخة الاحتياطية: ' . $result['filename']);
        } else {
            $this->log('❌ فشل إنشاء النسخة الاحتياطية: ' . $result['error']);
        }
        
        return $result;
    }
    
    // ============================================
    // ✅ التحقق من وجود تحديثات جديدة
    // ============================================
    public function checkForUpdates($currentVersion) {
        // هنا يتم الاتصال بسيرفر التحديثات
        // يمكنك وضع رابط لملف version.json على سيرفرك
        $updateServer = 'https://your-server.com/updates/version.json';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $updateServer);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            return ['success' => false, 'message' => 'لا يمكن الاتصال بسيرفر التحديثات'];
        }
        
        $data = json_decode($response, true);
        if (!$data) {
            return ['success' => false, 'message' => 'بيانات التحديث غير صالحة'];
        }
        
        $latestVersion = $data['version'] ?? '0';
        $updateAvailable = version_compare($latestVersion, $currentVersion, '>');
        
        return [
            'success' => true,
            'update_available' => $updateAvailable,
            'latest_version' => $latestVersion,
            'current_version' => $currentVersion,
            'description' => $data['description'] ?? '',
            'download_url' => $data['download_url'] ?? ''
        ];
    }
}