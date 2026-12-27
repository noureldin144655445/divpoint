<?php
/**
 * تثبيت سريع - إنشاء الجداول الأساسية
 * المسار: admin/quick_install.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/database.php';

echo "<h2>🔧 التثبيت السريع</h2>";

// ✅ الجداول الأساسية المطلوبة
$tables_sql = [];

// 1. جدول users
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `username` VARCHAR(50) UNIQUE NOT NULL,
    `email` VARCHAR(100) UNIQUE NULL,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` ENUM('admin', 'manager', 'cashier', 'user') DEFAULT 'user',
    `permissions` TEXT NULL,
    `security_question` VARCHAR(255) NULL,
    `security_answer` VARCHAR(255) NULL,
    `is_activated` TINYINT(1) DEFAULT 0,
    `activation_expiry` DATE NULL,
    `trial_expiry` DATE NULL,
    `fingerprint` VARCHAR(255) NULL,
    `trial_used` TINYINT(1) DEFAULT 0,
    `trial_fingerprint` VARCHAR(255) NULL,
    `trial_attempts` INT DEFAULT 0,
    `trial_start_date` DATE NULL,
    `trial_end_date` DATE NULL,
    `password_changed_at` TIMESTAMP NULL DEFAULT NULL,
    `login_attempts` INT DEFAULT 0,
    `last_login_attempt` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_username` (`username`),
    INDEX `idx_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 2. جدول settings
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `setting_key` VARCHAR(100) UNIQUE NOT NULL,
    `setting_value` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 3. جدول categories
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `icon` VARCHAR(50) NULL DEFAULT 'fa-folder',
    `sort_order` INT DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_categories_name` (`name`),
    INDEX `idx_categories_is_active` (`is_active`),
    INDEX `idx_categories_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 4. جدول products
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `products` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(200) NOT NULL,
    `sku` VARCHAR(50) UNIQUE,
    `price` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `cost` DECIMAL(10,2) DEFAULT 0,
    `quantity` INT DEFAULT 0,
    `min_quantity` INT DEFAULT 5,
    `category` VARCHAR(100) NULL,
    `category_id` INT NOT NULL DEFAULT 1,
    `image` VARCHAR(255) NULL,
    `barcode` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_products_name` (`name`),
    INDEX `idx_products_sku` (`sku`),
    INDEX `idx_products_barcode` (`barcode`),
    INDEX `idx_products_category` (`category`),
    INDEX `idx_products_category_id` (`category_id`),
    INDEX `idx_products_quantity` (`quantity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 5. جدول customers
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `email` VARCHAR(100),
    `address` TEXT,
    `points` INT DEFAULT 0,
    `discount_percent` DECIMAL(5,2) DEFAULT 0,
    `discount_amount` DECIMAL(10,2) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customers_name` (`name`),
    INDEX `idx_customers_phone` (`phone`),
    INDEX `idx_customers_points` (`points`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 6. جدول invoices
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `invoices` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_no` VARCHAR(50) UNIQUE NOT NULL,
    `customer_id` INT,
    `user_id` INT,
    `subtotal` DECIMAL(10,2) DEFAULT 0,
    `discount_percent` DECIMAL(5,2) DEFAULT 0,
    `discount_amount` DECIMAL(10,2) DEFAULT 0,
    `tax` DECIMAL(10,2) DEFAULT 0,
    `tax_enabled` TINYINT(1) DEFAULT 0,
    `grand_total` DECIMAL(10,2) DEFAULT 0,
    `payment_method` VARCHAR(50),
    `payment_method_id` INT NULL,
    `payment_type` ENUM('cash', 'points', 'both') DEFAULT 'cash',
    `points_used` INT DEFAULT 0,
    `points_discount` DECIMAL(10,2) DEFAULT 0,
    `paid_amount` DECIMAL(10,2) DEFAULT 0,
    `remaining_amount` DECIMAL(10,2) DEFAULT 0,
    `change_amount` DECIMAL(10,2) DEFAULT 0,
    `status` ENUM('pending', 'paid', 'partial', 'credit', 'cancelled') DEFAULT 'pending',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_invoices_customer_id` (`customer_id`),
    INDEX `idx_invoices_created_at` (`created_at`),
    INDEX `idx_invoices_status` (`status`),
    INDEX `idx_invoices_payment_method_id` (`payment_method_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 7. جدول invoice_items
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `invoice_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_id` INT,
    `product_id` INT,
    `quantity` INT DEFAULT 1,
    `price` DECIMAL(10,2) DEFAULT 0,
    `subtotal` DECIMAL(10,2) DEFAULT 0,
    INDEX `idx_invoice_items_invoice_id` (`invoice_id`),
    INDEX `idx_invoice_items_product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 8. جدول payment_methods
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `payment_methods` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `type` ENUM('cash', 'instapay', 'vodafone', 'bank', 'other') DEFAULT 'cash',
    `account_number` VARCHAR(100),
    `account_name` VARCHAR(100),
    `is_active` BOOLEAN DEFAULT TRUE,
    `sort_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE INDEX `unique_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 9. جدول payment_balances
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `payment_balances` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `payment_method_id` INT NOT NULL,
    `balance` DECIMAL(10,2) DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX `unique_payment_method` (`payment_method_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// 10. جدول backup_logs
$tables_sql[] = "
CREATE TABLE IF NOT EXISTS `backup_logs` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `file_name` VARCHAR(255) NOT NULL,
    `file_size` VARCHAR(50),
    `created_by` INT,
    `status` ENUM('success', 'failed') DEFAULT 'success',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

// ✅ تنفيذ جميع الاستعلامات
$executed = 0;
$errors = [];

foreach ($tables_sql as $sql) {
    try {
        $pdo->exec($sql);
        $executed++;
        echo "✅ تم إنشاء جدول<br>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'already exists') !== false) {
            $executed++;
            echo "⏩ الجدول موجود مسبقاً<br>";
            continue;
        }
        $errors[] = $e->getMessage();
        echo "❌ خطأ: " . $e->getMessage() . "<br>";
    }
}

echo "<hr>";
echo "<p>✅ تم تنفيذ <strong>$executed</strong> استعلام</p>";

if (count($errors) > 0) {
    echo "<p style='color:#dc3545;'>⚠️ عدد الأخطاء: " . count($errors) . "</p>";
}

// ✅ عرض الجداول الموجودة
echo "<h3>📋 الجداول الموجودة:</h3>";
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo "✅ $table<br>";
}

echo "<br><a href='restore_backup.php' class='btn btn-success'>📂 استعادة نسخة احتياطية</a>";
echo " | <a href='backup.php' class='btn btn-secondary'>⬅️ رجوع</a>";
?>