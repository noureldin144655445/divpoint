<?php
/**
 * المسار: includes/auth.php
 * 🔐 نظام المصادقة - معدل بالكامل
 * ✅ CSRF Protection
 * ✅ Rate Limiting
 * ✅ password_hash
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// تضمين قاعدة البيانات
require_once __DIR__ . '/database.php';

// ============================================
// 🔐 CSRF Protection
// ============================================

/**
 * توليد توكن CSRF
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * عرض حقل CSRF مخفي في النماذج
 */
function csrf_field() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * التحقق من توكن CSRF
 */
function verifyCSRFToken($token = null) {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? '';
    }
    
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * التحقق من CSRF وإيقاف الطلب إذا فشل
 */
function checkCSRF() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCSRFToken()) {
            die('❌ خطأ أمني: توكن CSRF غير صالح. يرجى تحديث الصفحة والمحاولة مرة أخرى.');
        }
        
        // تجديد التوكن بعد الاستخدام (للمزيد من الأمان)
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

// ============================================
// 🔐 Rate Limiting - منع هجمات Brute Force
// ============================================

/**
 * التحقق من Rate Limiting
 */
function checkRateLimit($pdo, $ip = null) {
    if ($ip === null) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    // ✅ التحقق من عدد المحاولات في آخر 15 دقيقة
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM login_attempts 
        WHERE ip_address = ? 
        AND attempt_time > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
    ");
    $stmt->execute([$ip]);
    $attempts = intval($stmt->fetchColumn());
    
    // ✅ الحد الأقصى 5 محاولات كل 15 دقيقة
    if ($attempts >= 5) {
        $remaining = 15 - ceil((time() - strtotime('-15 minutes')) / 60);
        die('
        <!DOCTYPE html>
        <html dir="rtl" lang="ar">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>محاولات كثيرة</title>
            <style>
                body { font-family: "Tahoma", Arial, sans-serif; background: #fff3cd; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; padding: 20px; }
                .container { background: #fff; padding: 40px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); max-width: 500px; text-align: center; }
                h1 { color: #856404; font-size: 28px; margin-bottom: 10px; }
                .icon { font-size: 64px; display: block; margin-bottom: 15px; }
                p { color: #666; line-height: 1.8; }
                .btn { display: inline-block; padding: 10px 25px; background: #ffc107; color: #000; text-decoration: none; border-radius: 5px; margin-top: 15px; font-weight: bold; }
                .btn:hover { background: #e0a800; }
            </style>
        </head>
        <body>
            <div class="container">
                <span class="icon">⏳</span>
                <h1>محاولات تسجيل دخول كثيرة</h1>
                <p>لقد تجاوزت الحد المسموح من محاولات تسجيل الدخول.</p>
                <p>يرجى الانتظار <strong>' . max(1, $remaining) . '</strong> دقيقة قبل المحاولة مرة أخرى.</p>
                <a href="index.php" class="btn">🔄 العودة لتسجيل الدخول</a>
            </div>
        </body>
        </html>
        ');
        exit;
    }
    
    return true;
}

/**
 * تسجيل محاولة تسجيل دخول
 */
function logLoginAttempt($pdo, $username, $success) {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $pdo->prepare("
            INSERT INTO login_attempts (username, ip_address, success) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$username, $ip, $success ? 1 : 0]);
        
        // ✅ تحديث محاولات المستخدم
        if ($success) {
            $stmt = $pdo->prepare("
                UPDATE users SET login_attempts = 0, last_login_attempt = NOW() 
                WHERE username = ?
            ");
            $stmt->execute([$username]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE users SET login_attempts = login_attempts + 1, last_login_attempt = NOW() 
                WHERE username = ?
            ");
            $stmt->execute([$username]);
        }
    } catch (Exception $e) {
        // تجاهل أخطاء التسجيل
    }
}

// ============================================
// 🔐 دوال المصادقة الأساسية
// ============================================

/**
 * التحقق من تسجيل الدخول
 */
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }
}

/**
 * التحقق من صحة كلمة المرور (باستخدام password_verify)
 */
function verifyPassword($password, $hashedPassword) {
    return password_verify($password, $hashedPassword);
}

/**
 * تشفير كلمة المرور (باستخدام password_hash)
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * التحقق من التفعيل
 */
function checkActivation() {
    global $pdo;
    
    $user_id = $_SESSION['user_id'] ?? null;
    if (!$user_id) {
        header('Location: ../index.php');
        exit;
    }
    
    $role = $_SESSION['user_role'] ?? 'user';
    
    if (in_array($role, ['manager', 'cashier'])) {
        try {
            $stmt = $pdo->prepare("SELECT is_activated, activation_expiry, trial_expiry, trial_used, trial_fingerprint FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
        } catch (Exception $e) {
            header('Location: ../logout.php');
            exit;
        }
        
        if (!$user) {
            header('Location: ../index.php');
            exit;
        }
        
        if ($user['is_activated'] == 1 && $user['activation_expiry']) {
            if (strtotime($user['activation_expiry']) > time()) {
                $_SESSION['activated'] = true;
                $_SESSION['expiry'] = $user['activation_expiry'];
                $_SESSION['days_left'] = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
                return true;
            }
        }
        
        if ($user['trial_expiry']) {
            if (strtotime($user['trial_expiry']) > time()) {
                $_SESSION['trial'] = true;
                $_SESSION['expiry'] = $user['trial_expiry'];
                $_SESSION['days_left'] = ceil((strtotime($user['trial_expiry']) - time()) / 86400);
                $_SESSION['trial_used'] = $user['trial_used'] == 1;
                return true;
            }
        }
        
        session_destroy();
        header('Location: ../index.php?error=inactive');
        exit;
    }
    
    if ($role === 'admin') {
        try {
            $stmt = $pdo->prepare("SELECT is_activated, activation_expiry, trial_expiry, trial_used, trial_fingerprint FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
        } catch (Exception $e) {
            header('Location: ../admin/activate.php?error=db');
            exit;
        }
        
        if (!$user) {
            header('Location: ../index.php');
            exit;
        }
        
        if ($user['is_activated'] == 1 && $user['activation_expiry']) {
            if (strtotime($user['activation_expiry']) > time()) {
                $_SESSION['activated'] = true;
                $_SESSION['expiry'] = $user['activation_expiry'];
                $_SESSION['days_left'] = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
                $_SESSION['trial_used'] = $user['trial_used'] == 1;
                return true;
            } else {
                $stmt = $pdo->prepare("UPDATE users SET is_activated = 0, activation_expiry = NULL WHERE id = ?");
                $stmt->execute([$user_id]);
                unset($_SESSION['activated']);
            }
        }
        
        if ($user['trial_expiry']) {
            if (strtotime($user['trial_expiry']) > time()) {
                $_SESSION['trial'] = true;
                $_SESSION['expiry'] = $user['trial_expiry'];
                $_SESSION['days_left'] = ceil((strtotime($user['trial_expiry']) - time()) / 86400);
                $_SESSION['trial_used'] = $user['trial_used'] == 1;
                return true;
            } else {
                $stmt = $pdo->prepare("UPDATE users SET trial_expiry = NULL WHERE id = ?");
                $stmt->execute([$user_id]);
                unset($_SESSION['trial']);
            }
        }
        
        if ($user['trial_used'] == 1 && !$user['is_activated']) {
            $_SESSION['trial_used'] = true;
            $_SESSION['trial'] = false;
            unset($_SESSION['trial']);
        }
        
        unset($_SESSION['activated']);
        unset($_SESSION['trial']);
        header('Location: ../admin/activate.php');
        exit;
    }
    
    header('Location: ../points_portal.php');
    exit;
}

/**
 * التحقق من التفعيل للمدير فقط
 */
function checkAdminActivation() {
    global $pdo;
    
    $user_id = $_SESSION['user_id'] ?? null;
    if (!$user_id) {
        header('Location: ../index.php');
        exit;
    }
    
    $role = $_SESSION['user_role'] ?? 'user';
    
    if ($role !== 'admin') {
        header('Location: ../index.php');
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("SELECT is_activated, activation_expiry, trial_expiry, trial_used, trial_fingerprint FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
    } catch (Exception $e) {
        header('Location: ../admin/activate.php?error=db');
        exit;
    }
    
    if (!$user) {
        header('Location: ../index.php');
        exit;
    }
    
    if ($user['is_activated'] == 1 && $user['activation_expiry']) {
        if (strtotime($user['activation_expiry']) > time()) {
            $_SESSION['activated'] = true;
            $_SESSION['expiry'] = $user['activation_expiry'];
            $_SESSION['days_left'] = ceil((strtotime($user['activation_expiry']) - time()) / 86400);
            $_SESSION['trial_used'] = $user['trial_used'] == 1;
            return true;
        }
    }
    
    if ($user['trial_expiry']) {
        if (strtotime($user['trial_expiry']) > time()) {
            $_SESSION['trial'] = true;
            $_SESSION['expiry'] = $user['trial_expiry'];
            $_SESSION['days_left'] = ceil((strtotime($user['trial_expiry']) - time()) / 86400);
            $_SESSION['trial_used'] = $user['trial_used'] == 1;
            return true;
        }
    }
    
    if ($user['trial_used'] == 1 && !$user['is_activated']) {
        $_SESSION['trial_used'] = true;
    }
    
    header('Location: ../admin/activate.php');
    exit;
}

// ============================================
// ✅ دالة التحقق من صلاحية التجربة
// ============================================
function canUseTrial($fingerprint) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM trial_log WHERE fingerprint = ?");
        $stmt->execute([$fingerprint]);
        $count = $stmt->fetchColumn();
        return $count == 0;
    } catch (Exception $e) {
        return false;
    }
}

// ============================================
// ✅ دالة تسجيل فترة تجريبية جديدة
// ============================================
function registerTrial($user_id, $fingerprint, $duration = 30) {
    global $pdo;
    
    try {
        $expiry = date('Y-m-d', strtotime("+$duration days"));
        $start = date('Y-m-d');
        $domain = $_SERVER['HTTP_HOST'];
        $ip = $_SERVER['SERVER_ADDR'];
        
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            UPDATE users SET 
                trial_expiry = ?,
                trial_used = 1,
                trial_fingerprint = ?,
                trial_attempts = trial_attempts + 1,
                trial_start_date = ?,
                trial_end_date = ?
            WHERE id = ?
        ");
        $stmt->execute([$expiry, $fingerprint, $start, $expiry, $user_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO trial_log 
            (user_id, fingerprint, domain, ip_address, trial_start, trial_end, status) 
            VALUES (?, ?, ?, ?, ?, ?, 'active')
        ");
        $stmt->execute([$user_id, $fingerprint, $domain, $ip, $start, $expiry]);
        
        $stmt = $pdo->prepare("
            UPDATE users SET 
                trial_expiry = ?,
                trial_used = 1,
                trial_fingerprint = ?,
                trial_start_date = ?,
                trial_end_date = ?
            WHERE role IN ('manager', 'cashier')
        ");
        $stmt->execute([$expiry, $fingerprint, $start, $expiry]);
        
        $pdo->commit();
        return ['success' => true, 'expiry' => $expiry];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ============================================
// ✅ دالة التحقق من حالة التجربة
// ============================================
function getTrialStatus($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT trial_used, trial_expiry, trial_fingerprint 
            FROM users 
            WHERE id = ?
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['used' => false, 'active' => false, 'expiry' => null];
        }
        
        $used = $user['trial_used'] == 1;
        $active = false;
        $expiry = null;
        $days_left = 0;
        
        if ($user['trial_expiry'] && strtotime($user['trial_expiry']) > time()) {
            $active = true;
            $expiry = $user['trial_expiry'];
            $days_left = ceil((strtotime($expiry) - time()) / 86400);
        }
        
        return [
            'used' => $used,
            'active' => $active,
            'expiry' => $expiry,
            'days_left' => $days_left,
            'fingerprint' => $user['trial_fingerprint']
        ];
        
    } catch (Exception $e) {
        return ['used' => false, 'active' => false, 'expiry' => null];
    }
}

// ============================================
// نظام الصلاحيات
// ============================================

function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function isAdminOrManager() {
    return isset($_SESSION['user_role']) && in_array($_SESSION['user_role'], ['admin', 'manager']);
}

function isCashier() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'cashier';
}

function getCurrentRole() {
    return $_SESSION['user_role'] ?? 'user';
}

function hasPermission($permission) {
    $role = $_SESSION['user_role'] ?? 'user';
    
    $permissions = [
        'admin' => [
            'all',
            'view_dashboard', 'view_pos',
            'view_products', 'add_products', 'edit_products', 'delete_products',
            'view_customers', 'add_customers', 'edit_customers', 'delete_customers',
            'view_suppliers', 'add_suppliers', 'edit_suppliers', 'delete_suppliers',
            'view_purchases', 'add_purchases', 'edit_purchases', 'delete_purchases',
            'view_inventory', 'edit_inventory',
            'view_returns', 'add_returns', 'edit_returns', 'delete_returns',
            'view_receipt_vouchers', 'add_receipt_vouchers', 'delete_receipt_vouchers',
            'view_payment_vouchers', 'add_payment_vouchers', 'delete_payment_vouchers',
            'view_payment_methods', 'add_payment_methods', 'edit_payment_methods', 'delete_payment_methods',
            'view_payment_statement',
            'view_reports',
            'view_users', 'add_users', 'edit_users', 'delete_users',
            'view_settings', 'edit_settings',
            'view_backup', 'add_backup', 'restore_backup',
            'view_points', 'edit_points',
            'view_activate',
            'view_invoices_review', 'edit_invoices_review', 'delete_invoices_review',
            'view_expenses', 'add_expenses', 'edit_expenses', 'delete_expenses',
            'view_parties', 'add_parties', 'edit_parties', 'delete_parties'
        ],
        'manager' => [
            'view_dashboard', 'view_pos',
            'view_products', 'add_products', 'edit_products',
            'view_customers', 'add_customers', 'edit_customers',
            'view_suppliers', 'add_suppliers', 'edit_suppliers',
            'view_purchases', 'add_purchases',
            'view_inventory',
            'view_returns', 'add_returns',
            'view_reports',
            'view_expenses', 'add_expenses'
        ],
        'cashier' => [
            'view_pos',
            'view_products',
            'view_customers', 'add_customers'
        ]
    ];
    
    if ($permission === 'all') {
        return $role === 'admin';
    }
    
    return isset($permissions[$role]) && in_array($permission, $permissions[$role]);
}

function canAccessPage($page) {
    $role = $_SESSION['user_role'] ?? 'user';
    
    $allowedPages = [
        'admin' => [
            'index', 'pos', 'products', 'customers', 'suppliers',
            'purchases', 'add_purchase', 'edit_purchase',
            'inventory', 'returns', 'add_return',
            'receipt_vouchers', 'add_receipt',
            'payment_vouchers', 'add_payment',
            'payment_methods', 'payment_statement',
            'reports',
            'users', 'settings', 'backup',
            'points_settings',
            'activate',
            'invoices_review', 'edit_invoice',
            'expenses', 'add_expense', 'parties', 'party_statement',
            'print_barcode', 'update', 'about'
        ],
        'manager' => [
            'index', 'pos', 'products', 'customers', 'suppliers',
            'purchases', 'add_purchase',
            'inventory', 'returns', 'add_return',
            'reports',
            'expenses', 'add_expense'
        ],
        'cashier' => [
            'pos', 'products', 'customers'
        ]
    ];
    
    return isset($allowedPages[$role]) && in_array($page, $allowedPages[$role]);
}

function checkPageAccess($page) {
    if (!canAccessPage($page)) {
        @file_put_contents('../logs/access.log', date('Y-m-d H:i:s') . ' - ' . ($_SESSION['username'] ?? 'unknown') . ' - حاول الوصول إلى ' . $page . ' - غير مصرح' . PHP_EOL, FILE_APPEND);
        
        header('HTTP/1.0 403 Forbidden');
        die('
        <!DOCTYPE html>
        <html dir="rtl" lang="ar">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>ممنوع الوصول</title>
            <style>
                body { font-family: "Tahoma", Arial, sans-serif; background: #f8f9fa; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; padding: 20px; }
                .container { background: #fff; padding: 40px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); max-width: 500px; text-align: center; }
                h1 { color: #dc3545; font-size: 28px; margin-bottom: 10px; }
                .icon { font-size: 64px; display: block; margin-bottom: 15px; }
                p { color: #666; line-height: 1.8; }
                .btn { display: inline-block; padding: 10px 25px; background: #1a1a2e; color: #fff; text-decoration: none; border-radius: 5px; margin-top: 15px; }
                .btn:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
            </style>
        </head>
        <body>
            <div class="container">
                <span class="icon">🚫</span>
                <h1>ممنوع الوصول</h1>
                <p>عذراً، ليس لديك صلاحية للوصول إلى هذه الصفحة.</p>
                <p style="font-size: 13px; color: #999;">إذا كنت تعتقد أن هذا خطأ، يرجى الاتصال بالمدير.</p>
                <a href="pos.php" class="btn">⬅ العودة إلى نقطة البيع</a>
            </div>
        </body>
        </html>
        ');
        exit;
    }
}

function getUserPermissions() {
    $role = $_SESSION['user_role'] ?? 'user';
    
    $allPermissions = [
        'dashboard' => false,
        'pos' => false,
        'products_view' => false,
        'products_add' => false,
        'products_edit' => false,
        'products_delete' => false,
        'customers_view' => false,
        'customers_add' => false,
        'customers_edit' => false,
        'customers_delete' => false,
        'suppliers_view' => false,
        'suppliers_add' => false,
        'suppliers_edit' => false,
        'suppliers_delete' => false,
        'purchases_view' => false,
        'purchases_add' => false,
        'purchases_edit' => false,
        'purchases_delete' => false,
        'inventory_view' => false,
        'inventory_edit' => false,
        'returns_view' => false,
        'returns_add' => false,
        'returns_edit' => false,
        'returns_delete' => false,
        'vouchers_view' => false,
        'vouchers_add' => false,
        'vouchers_delete' => false,
        'payment_methods_view' => false,
        'payment_methods_add' => false,
        'payment_methods_edit' => false,
        'payment_methods_delete' => false,
        'payment_statement' => false,
        'reports' => false,
        'users_view' => false,
        'users_add' => false,
        'users_edit' => false,
        'users_delete' => false,
        'settings' => false,
        'backup' => false,
        'points' => false,
        'activate' => false,
        'invoices_review' => false,
        'expenses_view' => false,
        'expenses_add' => false,
        'expenses_edit' => false,
        'expenses_delete' => false,
        'parties_view' => false,
        'parties_add' => false,
        'parties_edit' => false,
        'parties_delete' => false
    ];
    
    $rolePermissions = [
        'admin' => [
            'dashboard' => true, 'pos' => true,
            'products_view' => true, 'products_add' => true, 'products_edit' => true, 'products_delete' => true,
            'customers_view' => true, 'customers_add' => true, 'customers_edit' => true, 'customers_delete' => true,
            'suppliers_view' => true, 'suppliers_add' => true, 'suppliers_edit' => true, 'suppliers_delete' => true,
            'purchases_view' => true, 'purchases_add' => true, 'purchases_edit' => true, 'purchases_delete' => true,
            'inventory_view' => true, 'inventory_edit' => true,
            'returns_view' => true, 'returns_add' => true, 'returns_edit' => true, 'returns_delete' => true,
            'vouchers_view' => true, 'vouchers_add' => true, 'vouchers_delete' => true,
            'payment_methods_view' => true, 'payment_methods_add' => true, 'payment_methods_edit' => true, 'payment_methods_delete' => true,
            'payment_statement' => true,
            'reports' => true,
            'users_view' => true, 'users_add' => true, 'users_edit' => true, 'users_delete' => true,
            'settings' => true, 'backup' => true,
            'points' => true,
            'activate' => true,
            'invoices_review' => true,
            'expenses_view' => true, 'expenses_add' => true, 'expenses_edit' => true, 'expenses_delete' => true,
            'parties_view' => true, 'parties_add' => true, 'parties_edit' => true, 'parties_delete' => true
        ],
        'manager' => [
            'dashboard' => true, 'pos' => true,
            'products_view' => true, 'products_add' => true, 'products_edit' => true,
            'customers_view' => true, 'customers_add' => true, 'customers_edit' => true,
            'suppliers_view' => true, 'suppliers_add' => true, 'suppliers_edit' => true,
            'purchases_view' => true, 'purchases_add' => true,
            'inventory_view' => true,
            'returns_view' => true, 'returns_add' => true,
            'reports' => true,
            'products_delete' => false, 'customers_delete' => false, 'suppliers_delete' => false,
            'purchases_edit' => false, 'purchases_delete' => false,
            'inventory_edit' => false,
            'returns_edit' => false, 'returns_delete' => false,
            'vouchers' => false, 'payment_methods' => false,
            'payment_statement' => false,
            'users' => false, 'settings' => false, 'backup' => false,
            'points' => false, 'activate' => false, 'invoices_review' => false,
            'expenses_view' => true, 'expenses_add' => true,
            'parties_view' => false
        ],
        'cashier' => [
            'dashboard' => false, 'pos' => true,
            'products_view' => true,
            'customers_view' => true, 'customers_add' => true,
            'products_add' => false, 'products_edit' => false, 'products_delete' => false,
            'customers_edit' => false, 'customers_delete' => false,
            'suppliers_view' => false,
            'suppliers_add' => false,
            'suppliers_edit' => false,
            'suppliers_delete' => false,
            'purchases_view' => false,
            'purchases_add' => false,
            'purchases_edit' => false,
            'purchases_delete' => false,
            'inventory_view' => false,
            'inventory_edit' => false,
            'returns_view' => false,
            'returns_add' => false,
            'returns_edit' => false,
            'returns_delete' => false,
            'vouchers_view' => false,
            'vouchers_add' => false,
            'vouchers_delete' => false,
            'payment_methods_view' => false,
            'payment_methods_add' => false,
            'payment_methods_edit' => false,
            'payment_methods_delete' => false,
            'payment_statement' => false,
            'reports' => false,
            'users_view' => false,
            'users_add' => false,
            'users_edit' => false,
            'users_delete' => false,
            'settings' => false,
            'backup' => false,
            'points' => false,
            'activate' => false,
            'invoices_review' => false,
            'expenses_view' => false,
            'expenses_add' => false,
            'parties_view' => false
        ]
    ];
    
    $userPermissions = $allPermissions;
    if (isset($rolePermissions[$role])) {
        foreach ($rolePermissions[$role] as $key => $value) {
            $userPermissions[$key] = $value;
        }
    }
    
    return $userPermissions;
}

function logout() {
    $_SESSION = array();
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    header('Location: ../index.php');
    exit;
}
?>