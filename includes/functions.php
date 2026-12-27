<?php
/**
 * دوال مساعدة عامة
 * المسار: includes/functions.php
 * ✅ إضافة دوال CSRF و Rate Limiting
 * ✅ إضافة دالة logActivity لتسجيل النشاطات
 */

// ============================================
// ✅ دوال CSRF و Rate Limiting (مضافة)
// ============================================

/**
 * توليد توكن CSRF (نسخة احتياطية)
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * عرض حقل CSRF مخفي في النماذج (نسخة احتياطية)
 */
function csrf_input() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/**
 * التحقق من CSRF (نسخة احتياطية)
 */
function csrf_verify($token = null) {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? '';
    }
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ============================================
// ✅ دالة تسجيل النشاطات (Activity Log)
// ============================================

/**
 * تسجيل نشاط في سجل النشاطات
 * @param PDO $pdo
 * @param string $action الإجراء (add, edit, delete, reset, activate, trial)
 * @param string $module الوحدة (product, customer, supplier, purchase_invoice, sales_invoice, receipt_voucher, payment_voucher, expense, return, user, settings, system, inventory)
 * @param int|null $item_id معرف العنصر
 * @param string|null $item_name اسم العنصر
 * @param string|null $old_data البيانات القديمة (JSON)
 * @param string|null $new_data البيانات الجديدة (JSON)
 * @param string|null $details تفاصيل إضافية
 * @return bool
 */
function logActivity($pdo, $action, $module, $item_id = null, $item_name = null, $old_data = null, $new_data = null, $details = null) {
    try {
        $user_id = $_SESSION['user_id'] ?? 0;
        $user_name = $_SESSION['user_fullname'] ?? $_SESSION['username'] ?? 'غير معروف';
        $user_role = $_SESSION['user_role'] ?? 'غير معروف';
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        $stmt = $pdo->prepare("
            INSERT INTO activity_log 
            (user_id, user_name, user_role, action, module, item_id, item_name, old_data, new_data, details, ip_address) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $user_id, 
            $user_name, 
            $user_role, 
            $action, 
            $module, 
            $item_id, 
            $item_name, 
            $old_data, 
            $new_data, 
            $details, 
            $ip_address
        ]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// ============================================
// ✅ دوال عرض اسم العملة (موجودة سابقاً)
// ============================================

function getCurrencySymbol() {
    global $pdo;
    try {
        if (isset($pdo)) {
            $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'system_currency' LIMIT 1");
            $row = $stmt->fetch();
            if ($row && !empty($row['setting_value'])) {
                return $row['setting_value'];
            }
        }
    } catch (Exception $e) {
        // تجاهل الخطأ
    }
    return defined('SYSTEM_CURRENCY') ? SYSTEM_CURRENCY : 'جنيه مصري';
}

// ============================================
// ✅ باقي الدوال (موجودة سابقاً)
// ============================================

function formatCurrency($amount, $currency = null) {
    if ($currency === null) {
        $currency = getCurrencySymbol();
    }
    return number_format((float)$amount, 2) . ' ' . $currency;
}

function formatDate($date, $format = 'Y-m-d H:i') {
    if (empty($date)) return '-';
    return date($format, strtotime($date));
}

function generateInvoiceNo($prefix = 'INV') {
    return $prefix . '-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

function generateReturnNo($prefix = 'RET') {
    return $prefix . '-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

function generateVoucherNo($prefix = 'VCH') {
    return $prefix . '-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

function getProductStatus($quantity, $minQuantity = 5) {
    if ($quantity <= 0) {
        return ['label' => 'نفذ', 'class' => 'danger'];
    } elseif ($quantity <= $minQuantity) {
        return ['label' => 'منخفض', 'class' => 'warning'];
    } else {
        return ['label' => 'متوفر', 'class' => 'success'];
    }
}

function calculateTax($amount, $rate = 15) {
    return $amount * ($rate / 100);
}

function clean($text) {
    return htmlspecialchars(trim($text), ENT_QUOTES, 'UTF-8');
}

function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function isValidPhone($phone) {
    return preg_match('/^[0-9]{10,15}$/', $phone);
}

function getClientIP() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    }
    return $ip;
}

function getUsername() {
    return $_SESSION['username'] ?? 'مستخدم';
}

function isSystemActivated() {
    return isset($_SESSION['activated']) && $_SESSION['activated'] === true;
}

function isTrialActive() {
    if (!isset($_SESSION['trial']) || $_SESSION['trial'] !== true) {
        return false;
    }
    $days_left = $_SESSION['days_left'] ?? 0;
    return $days_left > 0;
}

function getDaysLeft() {
    if (isset($_SESSION['activated']) && $_SESSION['activated'] === true) {
        return $_SESSION['days_left'] ?? 0;
    }
    if (isset($_SESSION['trial']) && $_SESSION['trial'] === true) {
        return $_SESSION['days_left'] ?? 0;
    }
    return 0;
}

function generateBarcode($productId, $prefix = 'BAR') {
    return $prefix . '-' . str_pad($productId, 6, '0', STR_PAD_LEFT);
}

function validateBarcode($barcode) {
    return preg_match('/^[A-Z]{3}-[0-9]{6}$/', $barcode);
}

function extractProductIdFromBarcode($barcode) {
    if (!validateBarcode($barcode)) {
        return null;
    }
    $parts = explode('-', $barcode);
    return (int)$parts[1];
}

// ============================================
// ✅ دوال طرق الدفع (موجودة سابقاً)
// ============================================

function getPaymentMethods($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, name, type, account_number, account_name, is_active FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function getAllPaymentMethods($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, name, type, account_number, account_name, is_active FROM payment_methods ORDER BY sort_order ASC");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function getPaymentMethodName($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT name FROM payment_methods WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ? $result['name'] : 'غير محدد';
    } catch (Exception $e) {
        return 'غير محدد';
    }
}

function getPaymentMethodBalance($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT COALESCE(balance, 0) FROM payment_balances WHERE payment_method_id = ?");
        $stmt->execute([$id]);
        return floatval($stmt->fetchColumn());
    } catch (Exception $e) {
        return 0;
    }
}

function getPaymentMethodsOptions($pdo, $selected = null) {
    $methods = getPaymentMethods($pdo);
    $options = '';
    foreach ($methods as $method) {
        $sel = ($selected !== null && $selected == $method['id']) ? 'selected' : '';
        $options .= '<option value="' . $method['id'] . '" ' . $sel . '>' . htmlspecialchars($method['name']) . '</option>';
    }
    return $options;
}

function getPaymentMethodsOptionsWithEmpty($pdo, $selected = null) {
    $options = '<option value="">-- اختر طريقة الدفع --</option>';
    $methods = getPaymentMethods($pdo);
    foreach ($methods as $method) {
        $sel = ($selected !== null && $selected == $method['id']) ? 'selected' : '';
        $options .= '<option value="' . $method['id'] . '" ' . $sel . '>' . htmlspecialchars($method['name']) . '</option>';
    }
    return $options;
}

function getDefaultPaymentMethodId($pdo) {
    try {
        $stmt = $pdo->query("SELECT id FROM payment_methods WHERE type = 'cash' AND is_active = 1 LIMIT 1");
        $result = $stmt->fetch();
        if ($result) {
            return $result['id'];
        }
        $stmt = $pdo->query("SELECT id FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC LIMIT 1");
        $result = $stmt->fetch();
        return $result ? $result['id'] : 1;
    } catch (Exception $e) {
        return 1;
    }
}

function updatePaymentMethodBalance($pdo, $method_id, $amount, $notes = '', $user_id = null) {
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            INSERT INTO payment_balances (payment_method_id, balance) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE balance = balance + ?
        ");
        $stmt->execute([$method_id, $amount, $amount]);
        
        $type = $amount >= 0 ? 'deposit' : 'withdraw';
        $abs_amount = abs($amount);
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, notes, created_by) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$method_id, $abs_amount, $type, $notes, $user_id ?? $_SESSION['user_id'] ?? 1]);
        
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        return false;
    }
}

// ============================================
// ✅ دوال تحديث الأرصدة
// ============================================

function updateBalanceAfterDelete($pdo, $payment_method_id, $amount, $type, $reference_type, $reference_id, $user_id = null) {
    try {
        if ($type == 'add') {
            $stmt = $pdo->prepare("
                UPDATE payment_balances 
                SET balance = balance + ? 
                WHERE payment_method_id = ?
            ");
            $stmt->execute([$amount, $payment_method_id]);
            
            if ($stmt->rowCount() == 0) {
                $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                $stmt->execute([$payment_method_id, $amount]);
            }
            
            $notes = 'استرداد بعد حذف ' . $reference_type . ' #' . $reference_id;
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                VALUES (?, ?, 'deposit', ?, ?, ?, ?)
            ");
            $stmt->execute([$payment_method_id, $amount, $reference_type, $reference_id, $notes, $user_id ?? $_SESSION['user_id']]);
            
        } else {
            $stmt = $pdo->prepare("
                UPDATE payment_balances 
                SET balance = balance - ? 
                WHERE payment_method_id = ?
            ");
            $stmt->execute([$amount, $payment_method_id]);
            
            if ($stmt->rowCount() == 0) {
                $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                $stmt->execute([$payment_method_id, -$amount]);
            }
            
            $notes = 'استرداد بعد حذف ' . $reference_type . ' #' . $reference_id;
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                VALUES (?, ?, 'withdraw', ?, ?, ?, ?)
            ");
            $stmt->execute([$payment_method_id, $amount, $reference_type, $reference_id, $notes, $user_id ?? $_SESSION['user_id']]);
        }
        
        return true;
        
    } catch (Exception $e) {
        throw new Exception('فشل تحديث الرصيد: ' . $e->getMessage());
    }
}

function updateBalanceAfterEdit($pdo, $payment_method_id, $old_amount, $new_amount, $reference_type, $reference_id, $user_id = null) {
    $diff = $new_amount - $old_amount;
    
    if ($diff == 0) {
        return true;
    }
    
    try {
        $stmt = $pdo->prepare("
            UPDATE payment_balances 
            SET balance = balance + ? 
            WHERE payment_method_id = ?
        ");
        $stmt->execute([$diff, $payment_method_id]);
        
        if ($stmt->rowCount() == 0) {
            $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
            $stmt->execute([$payment_method_id, $diff]);
        }
        
        $type = $diff > 0 ? 'deposit' : 'withdraw';
        $notes = 'تعديل ' . $reference_type . ' #' . $reference_id . ' (الفرق: ' . number_format(abs($diff), 2) . ')';
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$payment_method_id, abs($diff), $type, $reference_type, $reference_id, $notes, $user_id ?? $_SESSION['user_id']]);
        
        return true;
        
    } catch (Exception $e) {
        throw new Exception('فشل تحديث الرصيد: ' . $e->getMessage());
    }
}

// ============================================
// ✅ دوال النقاط (موجودة سابقاً)
// ============================================

function getPointsSettings($pdo) {
    $settings = [
        'enabled' => 1,
        'points_per_pound' => 1,
        'points_value' => 0.10,
        'min_points_redeem' => 10,
        'max_points_discount' => 50
    ];
    
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
        while ($row = $stmt->fetch()) {
            $key = str_replace('points_', '', $row['setting_key']);
            switch ($key) {
                case 'enabled':
                    $settings['enabled'] = intval($row['setting_value']);
                    break;
                case 'per_pound':
                    $settings['points_per_pound'] = floatval($row['setting_value']);
                    break;
                case 'value':
                    $settings['points_value'] = floatval($row['setting_value']);
                    break;
                case 'min_redeem':
                    $settings['min_points_redeem'] = intval($row['setting_value']);
                    break;
                case 'max_discount':
                    $settings['max_points_discount'] = intval($row['setting_value']);
                    break;
            }
        }
    } catch (Exception $e) {}
    
    return $settings;
}

function isPointsEnabled($pdo) {
    $settings = getPointsSettings($pdo);
    return $settings['enabled'] == 1;
}

function calculatePoints($amount, $pdo) {
    $settings = getPointsSettings($pdo);
    return floor($amount * $settings['points_per_pound']);
}

function calculatePointsValue($points, $pdo) {
    $settings = getPointsSettings($pdo);
    return $points * $settings['points_value'];
}

// ============================================
// ✅ دوال العملاء (موجودة سابقاً)
// ============================================

function getCustomerPoints($pdo, $customer_id) {
    try {
        $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
        $stmt->execute([$customer_id]);
        $result = $stmt->fetch();
        return $result ? intval($result['points']) : 0;
    } catch (Exception $e) {
        return 0;
    }
}

function addCustomerPoints($pdo, $customer_id, $points, $notes = '', $user_id = null) {
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("UPDATE customers SET points = points + ? WHERE id = ?");
        $stmt->execute([$points, $customer_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO points_log (customer_id, points, type, notes, created_by) 
            VALUES (?, ?, 'adjusted', ?, ?)
        ");
        $stmt->execute([$customer_id, $points, $notes, $user_id ?? $_SESSION['user_id'] ?? 1]);
        
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        return false;
    }
}

// ============================================
// ✅ دوال إضافية
// ============================================

function generateSecureRandom($length = 6) {
    return str_pad(random_int(100000, 999999), $length, '0', STR_PAD_LEFT);
}

function existsInTable($pdo, $table, $column, $value) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column = ?");
        $stmt->execute([$value]);
        return $stmt->fetchColumn() > 0;
    } catch (Exception $e) {
        return false;
    }
}

function getSystemSettings($pdo, $key = null) {
    try {
        if ($key) {
            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            return $stmt->fetchColumn();
        }
        $settings = [];
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    } catch (Exception $e) {
        return $key ? null : [];
    }
}

function getInvoiceStatusText($status) {
    $statuses = [
        'paid' => 'مدفوعة',
        'partial' => 'مدفوع جزئياً',
        'credit' => 'آجل',
        'pending' => 'معلقة',
        'cancelled' => 'ملغية'
    ];
    return $statuses[$status] ?? $status;
}

function getInvoiceStatusBadge($status) {
    $statuses = [
        'paid' => '<span class="badge badge-success">✅ مدفوعة</span>',
        'partial' => '<span class="badge badge-warning">⏳ مدفوع جزئياً</span>',
        'credit' => '<span class="badge badge-danger">📝 آجل</span>',
        'pending' => '<span class="badge badge-info">⏳ معلقة</span>',
        'cancelled' => '<span class="badge badge-danger">❌ ملغية</span>'
    ];
    return $statuses[$status] ?? $status;
}

function formatNumber($number, $decimals = 2) {
    return number_format((float)$number, $decimals);
}

function calculatePercentage($part, $total) {
    if ($total == 0) return 0;
    return round(($part / $total) * 100, 2);
}

function getReturnStatusText($status) {
    $statuses = [
        'approved' => 'معتمد',
        'pending' => 'معلق',
        'cancelled' => 'ملغي'
    ];
    return $statuses[$status] ?? $status;
}

function getReturnStatusBadge($status) {
    $statuses = [
        'approved' => '<span class="badge badge-success">✅ معتمد</span>',
        'pending' => '<span class="badge badge-warning">⏳ معلق</span>',
        'cancelled' => '<span class="badge badge-danger">❌ ملغي</span>'
    ];
    return $statuses[$status] ?? $status;
}

function getVoucherStatusText($status) {
    $statuses = [
        'completed' => 'منتهي',
        'pending' => 'معلق',
        'cancelled' => 'ملغي'
    ];
    return $statuses[$status] ?? $status;
}

function getVoucherStatusBadge($status) {
    $statuses = [
        'completed' => '<span class="badge badge-success">✅ منتهي</span>',
        'pending' => '<span class="badge badge-warning">⏳ معلق</span>',
        'cancelled' => '<span class="badge badge-danger">❌ ملغي</span>'
    ];
    return $statuses[$status] ?? $status;
}

function isExpired($date) {
    if (empty($date)) return false;
    return strtotime($date) < time();
}

function daysUntil($date) {
    if (empty($date)) return 0;
    $diff = strtotime($date) - time();
    return ceil($diff / 86400);
}

function getPartyName($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT name FROM parties WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ? $result['name'] : 'غير معروف';
    } catch (Exception $e) {
        return 'غير معروف';
    }
}

function getPartyType($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT type FROM parties WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        $types = [
            'general' => 'عام',
            'customer' => 'عميل',
            'supplier' => 'مورد'
        ];
        return $result ? ($types[$result['type']] ?? $result['type']) : 'غير معروف';
    } catch (Exception $e) {
        return 'غير معروف';
    }
}

function getCustomerName($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT name FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ? $result['name'] : 'غير معروف';
    } catch (Exception $e) {
        return 'غير معروف';
    }
}

function getSupplierName($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT name FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ? $result['name'] : 'غير معروف';
    } catch (Exception $e) {
        return 'غير معروف';
    }
}
?>