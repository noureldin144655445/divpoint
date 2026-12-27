<?php
// includes/database.php - معدل مع إضافة الفهارس

// ============================================
// ✅ تعريف العملة فقط إذا لم تكن معرفة مسبقاً
// ============================================
if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', 'ج.م');
}
if (!defined('SYSTEM_CURRENCY')) {
    define('SYSTEM_CURRENCY', 'جنيه مصري');
}

// استخدام المسار المطلق
$config_path = __DIR__ . '/../config/config.php';

if (file_exists($config_path)) {
    require_once $config_path;
} else {
    if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
    if (!defined('DB_NAME')) define('DB_NAME', '');
    if (!defined('DB_USER')) define('DB_USER', 'root');
    if (!defined('DB_PASS')) define('DB_PASS', '');
}

// ============================================
// ✅ الاتصال بقاعدة البيانات مع إنشاء الفهارس
// ============================================
try {
    $GLOBALS['pdo'] = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS
    );
    $GLOBALS['pdo']->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $GLOBALS['pdo']->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    $pdo = $GLOBALS['pdo'];
    
    // ✅ جلب رمز العملة من قاعدة البيانات
    try {
        $stmt = $GLOBALS['pdo']->query("SELECT setting_value FROM settings WHERE setting_key = 'currency_symbol' LIMIT 1");
        $row = $stmt->fetch();
        if ($row && !empty($row['setting_value']) && !defined('CURRENCY_SYMBOL')) {
            define('CURRENCY_SYMBOL', $row['setting_value']);
        }
    } catch (Exception $e) {
        // تجاهل الخطأ واستمر
    }
    
    try {
        $stmt = $GLOBALS['pdo']->query("SELECT setting_value FROM settings WHERE setting_key = 'system_currency' LIMIT 1");
        $row = $stmt->fetch();
        if ($row && !empty($row['setting_value']) && !defined('SYSTEM_CURRENCY')) {
            define('SYSTEM_CURRENCY', $row['setting_value']);
        }
    } catch (Exception $e) {
        // تجاهل الخطأ واستمر
    }
    
    // ============================================
    // ✅ إضافة الفهارس (Indexes) لتحسين الأداء
    // ============================================
    $indexes = [
        // جدول invoices
        "CREATE INDEX IF NOT EXISTS idx_invoices_customer_id ON invoices (customer_id)",
        "CREATE INDEX IF NOT EXISTS idx_invoices_created_at ON invoices (created_at)",
        "CREATE INDEX IF NOT EXISTS idx_invoices_status ON invoices (status)",
        "CREATE INDEX IF NOT EXISTS idx_invoices_payment_method_id ON invoices (payment_method_id)",
        
        // جدول invoice_items
        "CREATE INDEX IF NOT EXISTS idx_invoice_items_invoice_id ON invoice_items (invoice_id)",
        "CREATE INDEX IF NOT EXISTS idx_invoice_items_product_id ON invoice_items (product_id)",
        
        // جدول products
        "CREATE INDEX IF NOT EXISTS idx_products_name ON products (name)",
        "CREATE INDEX IF NOT EXISTS idx_products_sku ON products (sku)",
        "CREATE INDEX IF NOT EXISTS idx_products_barcode ON products (barcode)",
        "CREATE INDEX IF NOT EXISTS idx_products_category ON products (category)",
        "CREATE INDEX IF NOT EXISTS idx_products_quantity ON products (quantity)",
        
        // جدول customers
        "CREATE INDEX IF NOT EXISTS idx_customers_name ON customers (name)",
        "CREATE INDEX IF NOT EXISTS idx_customers_phone ON customers (phone)",
        "CREATE INDEX IF NOT EXISTS idx_customers_points ON customers (points)",
        
        // جدول suppliers
        "CREATE INDEX IF NOT EXISTS idx_suppliers_name ON suppliers (name)",
        
        // جدول purchase_invoices
        "CREATE INDEX IF NOT EXISTS idx_purchase_invoices_supplier_id ON purchase_invoices (supplier_id)",
        "CREATE INDEX IF NOT EXISTS idx_purchase_invoices_created_at ON purchase_invoices (created_at)",
        "CREATE INDEX IF NOT EXISTS idx_purchase_invoices_payment_status ON purchase_invoices (payment_status)",
        
        // جدول purchase_invoice_items
        "CREATE INDEX IF NOT EXISTS idx_purchase_invoice_items_purchase_invoice_id ON purchase_invoice_items (purchase_invoice_id)",
        "CREATE INDEX IF NOT EXISTS idx_purchase_invoice_items_product_id ON purchase_invoice_items (product_id)",
        
        // جدول points_log
        "CREATE INDEX IF NOT EXISTS idx_points_log_customer_id ON points_log (customer_id)",
        "CREATE INDEX IF NOT EXISTS idx_points_log_created_at ON points_log (created_at)",
        "CREATE INDEX IF NOT EXISTS idx_points_log_reference_id ON points_log (reference_id)",
        
        // جدول payment_transactions
        "CREATE INDEX IF NOT EXISTS idx_payment_transactions_payment_method_id ON payment_transactions (payment_method_id)",
        "CREATE INDEX IF NOT EXISTS idx_payment_transactions_created_at ON payment_transactions (created_at)",
        
        // جدول login_attempts (جديد)
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts (ip_address)",
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_username ON login_attempts (username)",
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_time ON login_attempts (attempt_time)",
        
        // جدول trial_log
        "CREATE INDEX IF NOT EXISTS idx_trial_log_fingerprint ON trial_log (fingerprint)",
        "CREATE INDEX IF NOT EXISTS idx_trial_log_user_id ON trial_log (user_id)",
    ];
    
    foreach ($indexes as $sql) {
        try {
            $GLOBALS['pdo']->exec($sql);
        } catch (Exception $e) {
            // تجاهل الأخطاء (الفهارس قد تكون موجودة بالفعل)
        }
    }
    
} catch (PDOException $e) {
    die("❌ خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}
?>