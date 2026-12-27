-- ============================================
-- نظام المبيعات المتكامل - شركة نقطة تطوير
-- ============================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ============================================
-- 🔐 جدول المستخدمين
-- ============================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول سجل محاولات تسجيل الدخول
-- ============================================
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `ip_address` VARCHAR(50) NOT NULL,
    `success` TINYINT(1) DEFAULT 0,
    `attempt_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ip` (`ip_address`),
    INDEX `idx_username` (`username`),
    INDEX `idx_time` (`attempt_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول سجل التجارب
-- ============================================
CREATE TABLE IF NOT EXISTS `trial_log` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `fingerprint` VARCHAR(255) NOT NULL,
    `domain` VARCHAR(255) NOT NULL,
    `ip_address` VARCHAR(50) NOT NULL,
    `trial_start` DATE NOT NULL,
    `trial_end` DATE NOT NULL,
    `status` ENUM('active', 'expired', 'used') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_fingerprint` (`fingerprint`),
    INDEX `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📂 جدول الأقسام (Categories)
-- ============================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📦 جدول المنتجات (معدل مع category_id)
-- ============================================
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
    INDEX `idx_products_quantity` (`quantity`),
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 👤 جدول العملاء
-- ============================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔐 جدول الأرقام السرية للعملاء
-- ============================================
CREATE TABLE IF NOT EXISTS `customer_secrets` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `customer_id` INT NOT NULL UNIQUE,
    `secret_code` VARCHAR(255) NOT NULL,
    `security_question` VARCHAR(255) NULL,
    `security_answer` VARCHAR(255) NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `reset_attempts` INT DEFAULT 0,
    `last_reset_attempt` TIMESTAMP NULL,
    `created_ip` VARCHAR(50) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_customer_id` (`customer_id`),
    INDEX `idx_reset_attempts` (`reset_attempts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🚚 جدول الموردين
-- ============================================
CREATE TABLE IF NOT EXISTS `suppliers` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `email` VARCHAR(100),
    `address` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_suppliers_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 💳 جدول طرق الدفع
-- ============================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 💰 جدول أرصدة طرق الدفع
-- ============================================
CREATE TABLE IF NOT EXISTS `payment_balances` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `payment_method_id` INT NOT NULL,
    `balance` DECIMAL(10,2) DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX `unique_payment_method` (`payment_method_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📊 جدول حركات طرق الدفع
-- ============================================
CREATE TABLE IF NOT EXISTS `payment_transactions` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `payment_method_id` INT NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `type` ENUM('deposit', 'withdraw', 'adjust') DEFAULT 'deposit',
    `reference_type` VARCHAR(50),
    `reference_id` INT,
    `notes` TEXT,
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_payment_method_id` (`payment_method_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 💸 جدول المصروفات
-- ============================================
CREATE TABLE IF NOT EXISTS `expenses` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `expense_no` VARCHAR(50) UNIQUE NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `payment_method_id` INT,
    `notes` TEXT,
    `date` DATE,
    `status` ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_category` (`category`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 👥 جدول الأطراف العامة
-- ============================================
CREATE TABLE IF NOT EXISTS `parties` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(200) NOT NULL,
    `phone` VARCHAR(20) NULL,
    `address` TEXT NULL,
    `type` ENUM('general', 'customer', 'supplier') DEFAULT 'general',
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📄 جدول فواتير المبيعات (مع حالات الطلب الجديدة)
-- ============================================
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
    `payment_method` VARCHAR(50) NULL DEFAULT 'cod',
    `payment_method_id` INT NULL,
    `payment_type` ENUM('cash', 'points', 'both', 'store', 'online') DEFAULT 'cash',
    `points_used` INT DEFAULT 0,
    `points_discount` DECIMAL(10,2) DEFAULT 0,
    `paid_amount` DECIMAL(10,2) DEFAULT 0,
    `remaining_amount` DECIMAL(10,2) DEFAULT 0,
    `change_amount` DECIMAL(10,2) DEFAULT 0,
    `receipt_image` VARCHAR(255) NULL,
    `status` ENUM('pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'rejected', 'paid', 'partial', 'credit') DEFAULT 'pending',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_invoices_customer_id` (`customer_id`),
    INDEX `idx_invoices_created_at` (`created_at`),
    INDEX `idx_invoices_status` (`status`),
    INDEX `idx_invoices_payment_method_id` (`payment_method_id`),
    INDEX `idx_invoices_payment_method` (`payment_method`),
    INDEX `idx_invoices_receipt_image` (`receipt_image`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول تفاصيل فواتير المبيعات
-- ============================================
CREATE TABLE IF NOT EXISTS `invoice_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_id` INT,
    `product_id` INT,
    `quantity` INT DEFAULT 1,
    `price` DECIMAL(10,2) DEFAULT 0,
    `subtotal` DECIMAL(10,2) DEFAULT 0,
    INDEX `idx_invoice_items_invoice_id` (`invoice_id`),
    INDEX `idx_invoice_items_product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📄 جدول فواتير المشتريات
-- ============================================
CREATE TABLE IF NOT EXISTS `purchase_invoices` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_no` VARCHAR(50) UNIQUE NOT NULL,
    `supplier_id` INT,
    `user_id` INT,
    `total` DECIMAL(10,2) DEFAULT 0,
    `discount` DECIMAL(10,2) DEFAULT 0,
    `tax` DECIMAL(10,2) DEFAULT 0,
    `tax_enabled` TINYINT(1) DEFAULT 0,
    `grand_total` DECIMAL(10,2) DEFAULT 0,
    `paid_amount` DECIMAL(10,2) DEFAULT 0,
    `remaining_amount` DECIMAL(10,2) DEFAULT 0,
    `payment_status` ENUM('paid', 'unpaid', 'partial') DEFAULT 'unpaid',
    `payment_method` VARCHAR(50) DEFAULT 'cash',
    `payment_method_id` INT NULL,
    `notes` TEXT,
    `status` ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_purchase_invoices_supplier_id` (`supplier_id`),
    INDEX `idx_purchase_invoices_created_at` (`created_at`),
    INDEX `idx_purchase_invoices_payment_status` (`payment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول تفاصيل فواتير المشتريات
-- ============================================
CREATE TABLE IF NOT EXISTS `purchase_invoice_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `purchase_invoice_id` INT,
    `product_id` INT,
    `purchase_price` DECIMAL(10,2) DEFAULT 0,
    `selling_price` DECIMAL(10,2) DEFAULT 0,
    `quantity` INT DEFAULT 1,
    `subtotal` DECIMAL(10,2) DEFAULT 0,
    INDEX `idx_purchase_invoice_items_purchase_invoice_id` (`purchase_invoice_id`),
    INDEX `idx_purchase_invoice_items_product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔄 جدول مرتجعات المبيعات
-- ============================================
CREATE TABLE IF NOT EXISTS `sales_returns` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_no` VARCHAR(50) UNIQUE NOT NULL,
    `invoice_id` INT,
    `customer_id` INT,
    `user_id` INT,
    `total` DECIMAL(10,2) DEFAULT 0,
    `notes` TEXT,
    `status` ENUM('pending', 'approved', 'cancelled') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول تفاصيل مرتجعات المبيعات
-- ============================================
CREATE TABLE IF NOT EXISTS `sales_return_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_id` INT,
    `product_id` INT,
    `quantity` INT DEFAULT 1,
    `price` DECIMAL(10,2) DEFAULT 0,
    `subtotal` DECIMAL(10,2) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔄 جدول مرتجعات المشتريات
-- ============================================
CREATE TABLE IF NOT EXISTS `purchase_returns` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_no` VARCHAR(50) UNIQUE NOT NULL,
    `purchase_invoice_id` INT,
    `supplier_id` INT,
    `user_id` INT,
    `total` DECIMAL(10,2) DEFAULT 0,
    `notes` TEXT,
    `status` ENUM('pending', 'approved', 'cancelled') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول تفاصيل مرتجعات المشتريات
-- ============================================
CREATE TABLE IF NOT EXISTS `purchase_return_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_id` INT,
    `product_id` INT,
    `quantity` INT DEFAULT 1,
    `price` DECIMAL(10,2) DEFAULT 0,
    `subtotal` DECIMAL(10,2) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📥 جدول سندات القبض
-- ============================================
CREATE TABLE IF NOT EXISTS `receipt_vouchers` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `voucher_no` VARCHAR(50) UNIQUE NOT NULL,
    `customer_id` INT NULL,
    `supplier_id` INT NULL,
    `party_id` INT NULL,
    `party_name` VARCHAR(200) NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `payment_method_id` INT,
    `notes` TEXT,
    `date` DATE,
    `status` ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📤 جدول سندات الصرف
-- ============================================
CREATE TABLE IF NOT EXISTS `payment_vouchers` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `voucher_no` VARCHAR(50) UNIQUE NOT NULL,
    `customer_id` INT NULL,
    `supplier_id` INT NULL,
    `party_id` INT NULL,
    `party_name` VARCHAR(200) NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `payment_method_id` INT,
    `notes` TEXT,
    `date` DATE,
    `status` ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔐 جدول سجل التفعيل
-- ============================================
CREATE TABLE IF NOT EXISTS `activation_log` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `fingerprint` VARCHAR(64) NOT NULL,
    `activation_code` VARCHAR(255) NOT NULL,
    `duration_months` INT NOT NULL,
    `expiry_date` DATE NOT NULL,
    `domain` VARCHAR(255) NULL,
    `ip_address` VARCHAR(50) NULL,
    `status` ENUM('active', 'used', 'expired') DEFAULT 'active',
    `used_by` VARCHAR(100),
    `used_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- ⚙️ جدول الإعدادات
-- ============================================
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `setting_key` VARCHAR(100) UNIQUE NOT NULL,
    `setting_value` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 💾 جدول سجل النسخ الاحتياطي
-- ============================================
CREATE TABLE IF NOT EXISTS `backup_logs` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `file_name` VARCHAR(255) NOT NULL,
    `file_size` VARCHAR(50),
    `created_by` INT,
    `status` ENUM('success', 'failed') DEFAULT 'success',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📊 جدول سجل المخزون
-- ============================================
CREATE TABLE IF NOT EXISTS `inventory_logs` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `product_id` INT,
    `old_quantity` INT DEFAULT 0,
    `new_quantity` INT DEFAULT 0,
    `change_type` ENUM('add', 'subtract', 'adjust') DEFAULT 'adjust',
    `notes` TEXT,
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- ⏸️ جدول الفواتير المعلقة
-- ============================================
CREATE TABLE IF NOT EXISTS `suspended_invoices` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `suspend_no` VARCHAR(50) UNIQUE NOT NULL,
    `customer_id` INT,
    `items` TEXT NOT NULL,
    `subtotal` DECIMAL(10,2) DEFAULT 0,
    `discount_percent` DECIMAL(5,2) DEFAULT 0,
    `discount_amount` DECIMAL(10,2) DEFAULT 0,
    `tax` DECIMAL(10,2) DEFAULT 0,
    `tax_enabled` TINYINT(1) DEFAULT 0,
    `grand_total` DECIMAL(10,2) DEFAULT 0,
    `notes` TEXT,
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- ⭐ جدول سجل النقاط
-- ============================================
CREATE TABLE IF NOT EXISTS `points_log` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `customer_id` INT NOT NULL,
    `points` INT NOT NULL,
    `type` ENUM('earned', 'used', 'expired', 'adjusted') DEFAULT 'earned',
    `reference_id` INT,
    `reference_type` VARCHAR(50),
    `notes` TEXT,
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_points_log_customer_id` (`customer_id`),
    INDEX `idx_points_log_created_at` (`created_at`),
    INDEX `idx_points_log_reference_id` (`reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔑 جدول كود تأكيد النقاط
-- ============================================
CREATE TABLE IF NOT EXISTS `points_verification` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `customer_id` INT NOT NULL,
    `invoice_id` INT NULL,
    `verification_code` VARCHAR(10) NOT NULL,
    `points_used` INT NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `status` ENUM('pending', 'verified', 'expired', 'cancelled') DEFAULT 'pending',
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `verified_at` DATETIME NULL,
    INDEX `idx_verification_code` (`verification_code`),
    INDEX `idx_customer_id` (`customer_id`),
    INDEX `idx_status_expires` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔄 جدول سجل التحديثات
-- ============================================
CREATE TABLE IF NOT EXISTS `updates` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `version` VARCHAR(20) NOT NULL,
    `description` TEXT,
    `file_name` VARCHAR(255),
    `status` ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `completed_at` TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📦 جدول تحديثات قاعدة البيانات
-- ============================================
CREATE TABLE IF NOT EXISTS `db_migrations` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `migration_file` VARCHAR(255) NOT NULL,
    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول سجل النشاطات (Activity Log)
-- ============================================
CREATE TABLE IF NOT EXISTS `activity_log` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `user_name` VARCHAR(100) NOT NULL,
    `user_role` VARCHAR(50) NULL,
    `action` VARCHAR(50) NOT NULL,
    `module` VARCHAR(50) NOT NULL,
    `item_id` INT NULL,
    `item_name` VARCHAR(255) NULL,
    `old_data` TEXT NULL,
    `new_data` TEXT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(50) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_module` (`module`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول سجل حالة الطلب (نظام تتبع الطلبات)
-- ============================================
CREATE TABLE IF NOT EXISTS `order_status_logs` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_id` INT NOT NULL,
    `status` VARCHAR(50) NOT NULL,
    `notes` TEXT NULL,
    `created_by` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_invoice_id` (`invoice_id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- ============================================
-- 🏢 نظام شؤون الموظفين (HR)
-- ============================================
-- ============================================

-- ============================================
-- 👤 جدول الموظفين (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_employees` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NULL COMMENT 'ربط بمستخدم النظام',
    `employee_code` VARCHAR(50) UNIQUE NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `email` VARCHAR(100),
    `position` VARCHAR(100) NOT NULL,
    `department` VARCHAR(100),
    `base_salary` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `hire_date` DATE NOT NULL,
    `birth_date` DATE,
    `address` TEXT,
    `profile_image` VARCHAR(255),
    `fingerprint_id` VARCHAR(255) NULL COMMENT 'للتسجيل بالبصمة',
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee_code` (`employee_code`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_is_active` (`is_active`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📍 جدول إعدادات الموقع (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_location_settings` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `company_name` VARCHAR(200) NOT NULL,
    `address` TEXT NOT NULL,
    `latitude` DECIMAL(10,8) NOT NULL,
    `longitude` DECIMAL(11,8) NOT NULL,
    `radius` INT DEFAULT 100 COMMENT 'نصف القطر المسموح (متر)',
    `check_in_time` TIME DEFAULT '09:00:00',
    `check_out_time` TIME DEFAULT '17:00:00',
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- ✅ جدول سجل الحضور والانصراف (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_attendance` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `attendance_date` DATE NOT NULL,
    `check_in_time` TIME NULL,
    `check_in_latitude` DECIMAL(10,8) NULL,
    `check_in_longitude` DECIMAL(11,8) NULL,
    `check_in_location` TEXT NULL,
    `check_in_ip` VARCHAR(50) NULL,
    `check_in_device` VARCHAR(255) NULL,
    `check_out_time` TIME NULL,
    `check_out_latitude` DECIMAL(10,8) NULL,
    `check_out_longitude` DECIMAL(11,8) NULL,
    `check_out_location` TEXT NULL,
    `check_out_ip` VARCHAR(50) NULL,
    `check_out_device` VARCHAR(255) NULL,
    `status` ENUM('present', 'absent', 'late', 'early_departure', 'on_leave') DEFAULT 'present',
    `working_hours` DECIMAL(5,2) DEFAULT 0 COMMENT 'ساعات العمل الفعلية',
    `overtime_hours` DECIMAL(5,2) DEFAULT 0,
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_employee_id` (`employee_id`),
    INDEX `idx_attendance_date` (`attendance_date`),
    INDEX `idx_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `hr_employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 💰 جدول الرواتب (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_salaries` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `salary_month` DATE NOT NULL COMMENT 'شهر الراتب (YYYY-MM-01)',
    `base_salary` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `overtime_amount` DECIMAL(10,2) DEFAULT 0,
    `bonus_amount` DECIMAL(10,2) DEFAULT 0,
    `deduction_amount` DECIMAL(10,2) DEFAULT 0,
    `total_salary` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `attendance_days` INT DEFAULT 0,
    `absent_days` INT DEFAULT 0,
    `overtime_hours` DECIMAL(5,2) DEFAULT 0,
    `status` ENUM('pending', 'approved', 'paid', 'cancelled') DEFAULT 'pending',
    `payment_voucher_id` INT NULL COMMENT 'ربط بسند الصرف من النظام الرئيسي',
    `notes` TEXT,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee_id` (`employee_id`),
    INDEX `idx_salary_month` (`salary_month`),
    INDEX `idx_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `hr_employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📋 جدول طلبات الإجازات (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_leave_requests` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `leave_type` ENUM('annual', 'sick', 'emergency', 'unpaid') NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `total_days` INT NOT NULL,
    `reason` TEXT NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
    `approved_by` INT NULL,
    `approved_at` TIMESTAMP NULL,
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_employee_id` (`employee_id`),
    INDEX `idx_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `hr_employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📊 جدول سجل الرواتب (للموظف) (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_salary_transactions` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `salary_id` INT NULL,
    `type` ENUM('salary', 'bonus', 'deduction', 'payment', 'receipt') NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `source_type` VARCHAR(50) NULL COMMENT 'payment_voucher, receipt_voucher, salary',
    `source_id` INT NULL,
    `description` TEXT,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_employee_id` (`employee_id`),
    INDEX `idx_type` (`type`),
    FOREIGN KEY (`employee_id`) REFERENCES `hr_employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 🔗 ربط الموظف بطريقة الدفع (HR)
-- ============================================
CREATE TABLE IF NOT EXISTS `hr_employee_payment_methods` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `employee_id` INT NOT NULL,
    `payment_method_id` INT NOT NULL,
    `account_number` VARCHAR(100),
    `account_name` VARCHAR(100),
    `is_default` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employee_id` (`employee_id`),
    INDEX `idx_payment_method_id` (`payment_method_id`),
    FOREIGN KEY (`employee_id`) REFERENCES `hr_employees`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 📌 البيانات الافتراضية
-- ============================================

-- ===== الأقسام الافتراضية =====
INSERT IGNORE INTO `categories` (`id`, `name`, `description`, `icon`, `sort_order`, `is_active`) VALUES
(1, '🔥 الأكثر مبيعاً', 'أكثر المنتجات مبيعاً', 'fa-fire', 0, 1),
(2, 'ملابس', 'الملابس والموضة', 'fa-tshirt', 1, 1),
(3, 'أحذية', 'الأحذية والحذاء', 'fa-shoe-prints', 2, 1),
(4, 'إلكترونيات', 'الأجهزة الإلكترونية', 'fa-laptop', 3, 1),
(5, 'إكسسوارات', 'الإكسسوارات والهدايا', 'fa-gem', 4, 1);

-- ===== الإعدادات =====
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('system_lang', 'ar'),
('system_name', 'شركة نقظه تطوير - Div Point'),
('system_currency', 'جنيه مصري'),
('currency_position', 'before'),
('date_format', 'Y-m-d'),
('time_format', 'H:i'),
('theme_mode', 'light'),
('backup_auto', '1'),
('backup_frequency', 'daily'),
('backup_time', '02:00'),
('backup_day', '0'),
('backup_month_day', '1'),
('keep_backups', '30'),
('low_stock_alert', '5'),
('tax_rate', '15'),
('tax_enabled_default', '0'),
('points_enabled', '1'),
('points_per_pound', '1'),
('points_value', '0.10'),
('min_points_redeem', '10'),
('max_points_discount', '50'),
('print_invoice_size', 'receipt'),
('print_barcode_paper_width', '25'),
('print_barcode_paper_height', '38'),
('print_barcode_width', '2'),
('print_barcode_height', '1'),
('print_barcode_per_row', '1');

-- ===== طرق الدفع =====
INSERT IGNORE INTO `payment_methods` (`id`, `name`, `type`, `account_number`, `account_name`, `is_active`, `sort_order`) VALUES
(1, 'الدرج', 'cash', NULL, NULL, 1, 1),
(2, 'الخزينه', 'cash', NULL, 'الخزينه', 1, 2),
(3, 'فودافون كاش', 'vodafone', '01000000000', 'كمال الدين', 1, 3),
(4, 'انستا باي', 'instapay', '01000000001', 'كمال', 1, 4);

-- ===== أرصدة طرق الدفع =====
INSERT IGNORE INTO `payment_balances` (`payment_method_id`, `balance`) VALUES
(1, 0),
(2, 0),
(3, 0),
(4, 0);

-- ===== المستخدم الافتراضي =====
INSERT IGNORE INTO `users` (
    `username`, 
    `email`,
    `password`, 
    `full_name`, 
    `role`, 
    `security_question`,
    `security_answer`,
    `is_activated`, 
    `activation_expiry`, 
    `trial_expiry`, 
    `fingerprint`, 
    `trial_used`, 
    `trial_fingerprint`, 
    `trial_attempts`,
    `password_changed_at`
) VALUES (
    'admin', 
    'admin@example.com',
    '$2y$12$8xYjQmJZAzC9ZzRz7c7wH.5HqHqHqHqHqHqHqHqHqHqHqHqHq',
    'مدير النظام', 
    'admin', 
    'ما هو اسم والدتك؟',
    '$2y$12$8xYjQmJZAzC9ZzRz7c7wH.5HqHqHqHqHqHqHqHqHqHqHqHqHq',
    0, 
    NULL, 
    NULL, 
    NULL, 
    0, 
    NULL, 
    0,
    NOW()
);

-- ===== منتجات افتراضية =====
INSERT IGNORE INTO `products` (`name`, `sku`, `price`, `cost`, `quantity`, `min_quantity`, `category`, `category_id`, `barcode`, `image`) VALUES
('منتج ', 'PR-001', 150.00, 100.00, 10, 5, 'عام', 2, '100001', NULL);

-- ===== عملاء افتراضيين =====
INSERT IGNORE INTO `customers` (`name`, `phone`, `email`, `address`, `points`, `discount_percent`, `discount_amount`) VALUES
('عميل نقدي', '010', '', '', 0, 0, 0.00);

-- ===== مورد افتراضي =====
INSERT IGNORE INTO `suppliers` (`name`, `phone`, `email`, `address`) VALUES
('مورد نقدي', '010', '', '');

-- ============================================
-- ✅ نهاية ملف SQL
-- ============================================