<?php
/**
 * لوحة تحكم المتجر - للإدارة (Admin Store Dashboard)
 * المسار: store/store_dashboard.php
 * ✅ إدارة منتجات السلايدر
 */

// ✅ استخدام اسم جلسة منفصل
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

// ✅ التحقق من تسجيل دخول الموظف
if (!isset($_SESSION['store_user_id'])) {
    header('Location: login.php');
    exit;
}

// ✅ التحقق من الصلاحية
if (!in_array($_SESSION['store_user_role'], ['admin', 'manager', 'cashier'])) {
    header('Location: index.php');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();
$user_role = $_SESSION['store_user_role'];
$user_name = $_SESSION['store_user_name'] ?? $_SESSION['store_user_username'];
// stie name
$system_name = $_SESSION['system_name'] ?? 'Div Point - شركة نقطة تطوير';

$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $system_name = $row['setting_value'];
}

$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}

// ============================================
// ✅ تحديث منتجات السلايدر (تم إزالة show_in_store_slider)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'update_slider' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $selected_products = isset($_POST['slider_products']) ? array_map('intval', $_POST['slider_products']) : [];
    
    try {
        // ✅ التحقق من وجود العمود show_in_store_slider
        $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'show_in_store_slider'");
        $column_exists = $stmt->fetch() !== false;
        
        if ($column_exists) {
            // ✅ إذا كان العمود موجوداً، نستخدمه
            $pdo->exec("UPDATE products SET show_in_store_slider = 0");
            
            if (!empty($selected_products)) {
                $placeholders = implode(',', array_fill(0, count($selected_products), '?'));
                $stmt = $pdo->prepare("UPDATE products SET show_in_store_slider = 1 WHERE id IN ($placeholders)");
                $stmt->execute($selected_products);
            }
        } else {
            // ✅ إذا كان العمود غير موجود، نضيفه أولاً
            $pdo->exec("ALTER TABLE products ADD COLUMN show_in_store_slider TINYINT(1) DEFAULT 0");
            
            $pdo->exec("UPDATE products SET show_in_store_slider = 0");
            
            if (!empty($selected_products)) {
                $placeholders = implode(',', array_fill(0, count($selected_products), '?'));
                $stmt = $pdo->prepare("UPDATE products SET show_in_store_slider = 1 WHERE id IN ($placeholders)");
                $stmt->execute($selected_products);
            }
        }
        
        $_SESSION['dashboard_message'] = '✅ تم تحديث منتجات السلايدر بنجاح!';
        $_SESSION['dashboard_message_type'] = 'success';
        
    } catch (Exception $e) {
        $_SESSION['dashboard_message'] = '❌ حدث خطأ: ' . $e->getMessage();
        $_SESSION['dashboard_message_type'] = 'error';
    }
    
    header('Location: store_dashboard.php#tab-slider');
    exit;
}

// ============================================
// ✅ جلب طرق الدفع من قاعدة البيانات
// ============================================
$payment_methods = $pdo->query("
    SELECT id, name, type, account_number, account_name 
    FROM payment_methods 
    WHERE is_active = 1 
    ORDER BY sort_order ASC
")->fetchAll();

// ============================================
// ✅ معالجة الإجراءات
// ============================================
$action = isset($_GET['action']) ? $_GET['action'] : 'dashboard';
$message = '';
$message_type = '';

// ============================================
// ✅ 1. تحديث حالة الطلب (مع الإلغاء + الإرجاع التلقائي)
// ============================================
if ($action == 'update_status' && isset($_GET['id']) && isset($_GET['status'])) {
    $invoice_id = intval($_GET['id']);
    $new_status = $_GET['status'];
    $valid_statuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'paid'];
    
    if (in_array($new_status, $valid_statuses)) {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ?");
            $stmt->execute([$invoice_id]);
            $invoice = $stmt->fetch();
            
            if (!$invoice) {
                throw new Exception('الفاتورة غير موجودة');
            }
            
            // ✅ إذا كانت الحالة الجديدة "ملغي"
            if ($new_status == 'cancelled') {
                if ($invoice['status'] == 'cancelled') {
                    throw new Exception('الفاتورة ملغية بالفعل');
                }
                
                $was_shipped = ($invoice['status'] == 'shipped');
                
                if ($was_shipped) {
                    $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
                    $stmt->execute([$invoice_id]);
                    $items = $stmt->fetchAll();
                    
                    foreach ($items as $item) {
                        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                        $stmt->execute([$item['quantity'], $item['product_id']]);
                    }
                }
                
                if ($invoice['paid_amount'] > 0) {
                    $payment_method_id = $invoice['payment_method_id'];
                    $refund_amount = $invoice['paid_amount'];
                    
                    if ($payment_method_id <= 0) {
                        $payment_method_id = 1;
                    }
                    
                    $return_no = generateReturnNo('SR');
                    $stmt = $pdo->prepare("
                        INSERT INTO sales_returns 
                        (return_no, invoice_id, customer_id, user_id, total, notes, status) 
                        VALUES (?, ?, ?, ?, ?, ?, 'approved')
                    ");
                    $stmt->execute([
                        $return_no,
                        $invoice_id,
                        $invoice['customer_id'],
                        $_SESSION['store_user_id'],
                        $refund_amount,
                        'مرتجع تلقائي بسبب إلغاء الفاتورة بواسطة ' . $user_name
                    ]);
                    $return_id = $pdo->lastInsertId();
                    
                    $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
                    $stmt->execute([$invoice_id]);
                    $items = $stmt->fetchAll();
                    
                    foreach ($items as $item) {
                        $stmt = $pdo->prepare("
                            INSERT INTO sales_return_items (return_id, product_id, quantity, price, subtotal) 
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $return_id,
                            $item['product_id'],
                            $item['quantity'],
                            $item['price'],
                            $item['subtotal']
                        ]);
                    }
                    
                    $voucher_no = generateVoucherNo('PAY');
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_vouchers 
                        (voucher_no, customer_id, amount, payment_method_id, notes, date, created_by, status) 
                        VALUES (?, ?, ?, ?, ?, NOW(), ?, 'completed')
                    ");
                    $stmt->execute([
                        $voucher_no,
                        $invoice['customer_id'],
                        $refund_amount,
                        $payment_method_id,
                        'استرداد مبلغ فاتورة ملغية ' . $invoice['invoice_no'],
                        $_SESSION['store_user_id']
                    ]);
                    
                    $stmt = $pdo->prepare("
                        UPDATE payment_balances 
                        SET balance = balance - ? 
                        WHERE payment_method_id = ?
                    ");
                    $stmt->execute([$refund_amount, $payment_method_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'withdraw', 'return', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $payment_method_id,
                        $refund_amount,
                        $return_id,
                        'استرداد مبلغ من فاتورة ملغية ' . $invoice['invoice_no'],
                        $_SESSION['store_user_id']
                    ]);
                    
                    if ($invoice['customer_id']) {
                        $stmt = $pdo->prepare("
                            SELECT points FROM points_log 
                            WHERE reference_id = ? AND reference_type = 'invoice' AND type = 'earned'
                        ");
                        $stmt->execute([$invoice_id]);
                        $points = $stmt->fetchAll();
                        
                        if (!empty($points)) {
                            $total_points = 0;
                            foreach ($points as $p) {
                                $total_points += $p['points'];
                            }
                            if ($total_points > 0) {
                                $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
                                $stmt->execute([$total_points, $invoice['customer_id']]);
                                
                                $stmt = $pdo->prepare("
                                    INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                                    VALUES (?, ?, 'adjusted', ?, 'refund', ?, ?)
                                ");
                                $stmt->execute([
                                    $invoice['customer_id'],
                                    -$total_points,
                                    $invoice_id,
                                    'خصم نقاط بسبب إلغاء الفاتورة #' . $invoice['invoice_no'],
                                    $_SESSION['store_user_id']
                                ]);
                            }
                        }
                    }
                    
                    $stmt = $pdo->prepare("
                        UPDATE invoices 
                        SET paid_amount = 0, 
                            remaining_amount = grand_total, 
                            status = 'cancelled' 
                        WHERE id = ?
                    ");
                    $stmt->execute([$invoice_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
                        VALUES (?, 'cancelled', ?, ?)
                    ");
                    $stmt->execute([
                        $invoice_id,
                        'تم إلغاء الفاتورة مع إرجاع تلقائي للمبلغ المدفوع (' . number_format($invoice['paid_amount'], 2) . ' ' . $currency_name . ')' . ($was_shipped ? ' واسترجاع المخزون' : ''),
                        $_SESSION['store_user_id']
                    ]);
                    
                    $message = '✅ تم إلغاء الفاتورة وإرجاع المبلغ المدفوع' . ($was_shipped ? ' واسترجاع المخزون' : '') . ' بنجاح!';
                    
                } else {
                    $stmt = $pdo->prepare("UPDATE invoices SET status = 'cancelled' WHERE id = ?");
                    $stmt->execute([$invoice_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
                        VALUES (?, 'cancelled', ?, ?)
                    ");
                    $stmt->execute([
                        $invoice_id,
                        'تم إلغاء الفاتورة (غير مدفوعة)' . ($was_shipped ? ' مع استرجاع المخزون' : ''),
                        $_SESSION['store_user_id']
                    ]);
                    
                    $message = '✅ تم إلغاء الفاتورة' . ($was_shipped ? ' واسترجاع المخزون' : '') . ' بنجاح!';
                }
                
            } else {
                $stmt = $pdo->prepare("UPDATE invoices SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $invoice_id]);
                
                if ($new_status == 'shipped') {
                    $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
                    $stmt->execute([$invoice_id]);
                    $items = $stmt->fetchAll();
                    
                    foreach ($items as $item) {
                        $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                        $stmt->execute([$item['quantity'], $item['product_id']]);
                    }
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $invoice_id,
                    $new_status,
                    'تم تغيير الحالة إلى ' . $new_status . ' بواسطة ' . $user_name,
                    $_SESSION['store_user_id']
                ]);
                
                $message = '✅ تم تحديث حالة الطلب بنجاح!';
            }
            
            $pdo->commit();
            $message_type = 'success';
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = '❌ ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ============================================
// ✅ 2. سداد فاتورة (مع طرق الدفع)
// ============================================
if ($action == 'pay_invoice' && isset($_GET['id'])) {
    $invoice_id = intval($_GET['id']);
    $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
    $payment_method_id = isset($_POST['payment_method_id']) ? intval($_POST['payment_method_id']) : 0;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ?");
        $stmt->execute([$invoice_id]);
        $invoice = $stmt->fetch();
        
        if (!$invoice) {
            throw new Exception('الفاتورة غير موجودة');
        }
        
        if ($invoice['status'] == 'cancelled') {
            throw new Exception('لا يمكن سداد فاتورة ملغية');
        }
        
        if ($payment_method_id <= 0) {
            throw new Exception('الرجاء اختيار طريقة الدفع');
        }
        
        $remaining = $invoice['grand_total'] - $invoice['paid_amount'];
        if ($amount <= 0) {
            $amount = $remaining;
        }
        if ($amount > $remaining) {
            $amount = $remaining;
        }
        
        if ($amount <= 0) {
            throw new Exception('الفاتورة مسددة بالكامل');
        }
        
        $stmt = $pdo->prepare("SELECT id, name, type FROM payment_methods WHERE id = ?");
        $stmt->execute([$payment_method_id]);
        $payment_method = $stmt->fetch();
        $payment_method_name = $payment_method ? $payment_method['name'] : 'غير محدد';
        $payment_method_type = $payment_method ? $payment_method['type'] : 'cash';
        
        $voucher_no = generateVoucherNo('RCP');
        $stmt = $pdo->prepare("
            INSERT INTO receipt_vouchers 
            (voucher_no, customer_id, amount, payment_method_id, notes, date, created_by, status) 
            VALUES (?, ?, ?, ?, ?, NOW(), ?, 'completed')
        ");
        $stmt->execute([
            $voucher_no,
            $invoice['customer_id'],
            $amount,
            $payment_method_id,
            'سداد فاتورة ' . $invoice['invoice_no'] . ' بواسطة ' . $user_name . ($notes ? ' | ' . $notes : ''),
            $_SESSION['store_user_id']
        ]);
        
        $stmt = $pdo->prepare("SELECT id FROM payment_balances WHERE payment_method_id = ?");
        $stmt->execute([$payment_method_id]);
        $balance_exists = $stmt->fetch();
        
        if ($balance_exists) {
            $stmt = $pdo->prepare("
                UPDATE payment_balances 
                SET balance = balance + ? 
                WHERE payment_method_id = ?
            ");
            $stmt->execute([$amount, $payment_method_id]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO payment_balances (payment_method_id, balance) 
                VALUES (?, ?)
            ");
            $stmt->execute([$payment_method_id, $amount]);
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO payment_transactions 
            (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
            VALUES (?, ?, 'deposit', 'invoice', ?, ?, ?)
        ");
        $stmt->execute([
            $payment_method_id,
            $amount,
            $invoice_id,
            'سداد فاتورة ' . $invoice['invoice_no'] . ' بواسطة ' . $user_name,
            $_SESSION['store_user_id']
        ]);
        
        $new_paid = $invoice['paid_amount'] + $amount;
        $new_remaining = $invoice['grand_total'] - $new_paid;
        $new_status = $new_remaining <= 0.01 ? 'paid' : 'partial';
        
        $payment_type = $payment_method_type;
        
        $stmt = $pdo->prepare("
            UPDATE invoices 
            SET paid_amount = ?, 
                remaining_amount = ?, 
                status = ?, 
                payment_method_id = ?,
                payment_type = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $new_paid, 
            $new_remaining, 
            $new_status, 
            $payment_method_id,
            $payment_type,
            $invoice_id
        ]);
        
        $stmt = $pdo->prepare("
            INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([
            $invoice_id,
            $new_status,
            'تم سداد مبلغ ' . number_format($amount, 2) . ' ' . $currency_name . ' عبر ' . $payment_method_name . ' بواسطة ' . $user_name,
            $_SESSION['store_user_id']
        ]);
        
        if ($new_status == 'paid' && $invoice['customer_id']) {
            $settings = [];
            $stmt2 = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
            while ($row = $stmt2->fetch()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            
            $points_enabled = $settings['points_enabled'] ?? 1;
            $points_per_pound = $settings['points_per_pound'] ?? 1;
            
            if ($points_enabled && $invoice['grand_total'] > 0) {
                $earned_points = floor($invoice['grand_total'] * $points_per_pound);
                if ($earned_points > 0) {
                    $stmt2 = $pdo->prepare("UPDATE customers SET points = points + ? WHERE id = ?");
                    $stmt2->execute([$earned_points, $invoice['customer_id']]);
                    
                    $stmt2 = $pdo->prepare("
                        INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                        VALUES (?, ?, 'earned', ?, 'invoice', ?, ?)
                    ");
                    $stmt2->execute([
                        $invoice['customer_id'],
                        $earned_points,
                        $invoice_id,
                        'نقاط مكتسبة من فاتورة ' . $invoice['invoice_no'],
                        $_SESSION['store_user_id']
                    ]);
                }
            }
        }
        
        $pdo->commit();
        
        $_SESSION['dashboard_message'] = '✅ تم سداد المبلغ بنجاح عبر ' . $payment_method_name . '!';
        $_SESSION['dashboard_message_type'] = 'success';
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['dashboard_message'] = '❌ ' . $e->getMessage();
        $_SESSION['dashboard_message_type'] = 'error';
    }
    
    header('Location: store_dashboard.php');
    exit;
}

// ============================================
// ✅ 3. حفظ إعدادات الدفع
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_payment_settings'])) {
    $vodafone_number = trim($_POST['vodafone_number'] ?? '');
    $instapay_number = trim($_POST['instapay_number'] ?? '');
    
    try {
        $settings = [
            'payment_vodafone_number' => $vodafone_number,
            'payment_instapay_number' => $instapay_number
        ];
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $stmt->execute([$key, $value, $value]);
        }
        
        if (isset($_FILES['vodafone_qr']) && $_FILES['vodafone_qr']['error'] == 0) {
            $upload_dir = '../uploads/payment/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $ext = pathinfo($_FILES['vodafone_qr']['name'], PATHINFO_EXTENSION);
            $filename = 'vodafone_qr_' . time() . '.' . $ext;
            $upload_path = $upload_dir . $filename;
            
            if (move_uploaded_file($_FILES['vodafone_qr']['tmp_name'], $upload_path)) {
                $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'payment_vodafone_qr'");
                $stmt->execute();
                $old = $stmt->fetch();
                if ($old && !empty($old['setting_value']) && file_exists('../' . $old['setting_value'])) {
                    unlink('../' . $old['setting_value']);
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value) 
                    VALUES ('payment_vodafone_qr', ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute(['uploads/payment/' . $filename, 'uploads/payment/' . $filename]);
            }
        }
        
        if (isset($_FILES['instapay_qr']) && $_FILES['instapay_qr']['error'] == 0) {
            $upload_dir = '../uploads/payment/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $ext = pathinfo($_FILES['instapay_qr']['name'], PATHINFO_EXTENSION);
            $filename = 'instapay_qr_' . time() . '.' . $ext;
            $upload_path = $upload_dir . $filename;
            
            if (move_uploaded_file($_FILES['instapay_qr']['tmp_name'], $upload_path)) {
                $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'payment_instapay_qr'");
                $stmt->execute();
                $old = $stmt->fetch();
                if ($old && !empty($old['setting_value']) && file_exists('../' . $old['setting_value'])) {
                    unlink('../' . $old['setting_value']);
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value) 
                    VALUES ('payment_instapay_qr', ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute(['uploads/payment/' . $filename, 'uploads/payment/' . $filename]);
            }
        }
        
        $message = '✅ تم حفظ إعدادات الدفع بنجاح!';
        $message_type = 'success';
        
    } catch (Exception $e) {
        $message = '❌ حدث خطأ: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// ============================================
// ✅ 4. حفظ إعدادات المتجر
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_settings'])) {
    $footer_text = trim($_POST['footer_text'] ?? '');
    $store_name = trim($_POST['store_name'] ?? '');
    $store_phone = trim($_POST['store_phone'] ?? '');
    $store_email = trim($_POST['store_email'] ?? '');
    $store_address = trim($_POST['store_address'] ?? '');
    $store_working_hours = trim($_POST['store_working_hours'] ?? '');
    $store_social_facebook = trim($_POST['store_social_facebook'] ?? '');
    $store_social_instagram = trim($_POST['store_social_instagram'] ?? '');
    $store_social_whatsapp = trim($_POST['store_social_whatsapp'] ?? '');
    $store_footer_copyright = trim($_POST['store_footer_copyright'] ?? '');
    
    try {
        $settings = [
            'store_footer_text' => $footer_text,
            'store_name' => $store_name,
            'store_phone' => $store_phone,
            'store_email' => $store_email,
            'store_address' => $store_address,
            'store_working_hours' => $store_working_hours,
            'store_social_facebook' => $store_social_facebook,
            'store_social_instagram' => $store_social_instagram,
            'store_social_whatsapp' => $store_social_whatsapp,
            'store_footer_copyright' => $store_footer_copyright
        ];
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $stmt->execute([$key, $value, $value]);
        }
        
        $message = '✅ تم حفظ إعدادات المتجر بنجاح!';
        $message_type = 'success';
        
    } catch (Exception $e) {
        $message = '❌ حدث خطأ: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// ============================================
// ✅ عرض رسائل الجلسة
// ============================================
if (isset($_SESSION['dashboard_message'])) {
    $message = $_SESSION['dashboard_message'];
    $message_type = $_SESSION['dashboard_message_type'] ?? 'success';
    unset($_SESSION['dashboard_message']);
    unset($_SESSION['dashboard_message_type']);
}

// ============================================
// ✅ جلب إعدادات المتجر
// ============================================
$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%' OR setting_key LIKE 'payment_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

// ============================================
// ✅ جلب إحصائيات المتجر (فقط فواتير المتجر)
// ============================================
$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%'
");
$total_store_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'pending'
");
$pending_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'confirmed'
");
$confirmed_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'processing'
");
$processing_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'shipped'
");
$shipped_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'delivered'
");
$delivered_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'paid'
");
$paid_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'cancelled'
");
$cancelled_orders = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COALESCE(SUM(grand_total), 0) FROM invoices 
    WHERE invoice_no LIKE 'STORE-%' 
    AND status = 'paid'
");
$total_sales = $stmt->fetchColumn();

// ✅ جلب جميع طلبات المتجر فقط (STORE-)
$stmt = $pdo->query("
    SELECT i.*, 
           c.name as customer_name, 
           c.phone as customer_phone,
           c.address as customer_address,
           u.full_name as user_name,
           pm.name as payment_method_name,
           COALESCE(
               (SELECT COUNT(*) FROM order_status_logs WHERE invoice_id = i.id),
               0
           ) as status_updates_count
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id
    LEFT JOIN users u ON i.user_id = u.id
    LEFT JOIN payment_methods pm ON i.payment_method_id = pm.id
    WHERE i.invoice_no LIKE 'STORE-%'
    ORDER BY i.id DESC
    LIMIT 50
");
$orders = $stmt->fetchAll();

// ============================================
// ✅ جلب المنتجات (للمتجر فقط)
// ============================================
$products = $pdo->query("
    SELECT p.*, c.name as category_name 
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    ORDER BY p.id DESC
    LIMIT 20
")->fetchAll();

// ============================================
// ✅ جلب العملاء (للمتجر فقط)
// ============================================
$customers = $pdo->query("
    SELECT * FROM customers ORDER BY id DESC LIMIT 20
")->fetchAll();

// ============================================
// ✅ جلب الأقسام
// ============================================
$categories = $pdo->query("
    SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC
")->fetchAll();

// ============================================
// ✅ جلب جميع المنتجات لإدارة السلايدر (تم إصلاح الخطأ)
// ============================================
$all_products = $pdo->query("
    SELECT p.*, c.name as category_name 
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    ORDER BY p.id DESC
")->fetchAll();

// ✅ جلب المنتجات المختارة للسلايدر - ✅ إصلاح: التحقق من وجود العمود
try {
    // ✅ التحقق من وجود العمود show_in_store_slider
    $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'show_in_store_slider'");
    $column_exists = $stmt->fetch() !== false;
    
    if ($column_exists) {
        // ✅ إذا كان العمود موجوداً، نستخدمه
        $slider_selected = $pdo->query("
            SELECT id FROM products WHERE show_in_store_slider = 1
        ")->fetchAll(PDO::FETCH_COLUMN);
    } else {
        // ✅ إذا كان العمود غير موجود، نضيفه أولاً
        $pdo->exec("ALTER TABLE products ADD COLUMN show_in_store_slider TINYINT(1) DEFAULT 0");
        $slider_selected = $pdo->query("
            SELECT id FROM products WHERE show_in_store_slider = 1
        ")->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (Exception $e) {
    // ✅ في حالة حدوث أي خطأ، نعتبر أنه لا توجد منتجات مختارة
    $slider_selected = [];
}

// ============================================
// ✅ دالة عرض حالة الطلب
// ============================================
function getOrderBadge($status) {
    $statuses = [
        'pending' => ['label' => '⏳ قيد المراجعة', 'class' => 'status-pending', 'icon' => 'fa-clock'],
        'confirmed' => ['label' => '✅ مؤكد', 'class' => 'status-confirmed', 'icon' => 'fa-check-circle'],
        'processing' => ['label' => '📦 جاري التجهيز', 'class' => 'status-processing', 'icon' => 'fa-box'],
        'shipped' => ['label' => '🚚 تم الشحن', 'class' => 'status-shipped', 'icon' => 'fa-truck'],
        'delivered' => ['label' => '🏠 تم التسليم', 'class' => 'status-delivered', 'icon' => 'fa-home'],
        'paid' => ['label' => '✅ مدفوع', 'class' => 'status-paid', 'icon' => 'fa-check-circle'],
        'partial' => ['label' => '⏳ مدفوع جزئياً', 'class' => 'status-partial', 'icon' => 'fa-clock'],
        'credit' => ['label' => '📝 آجل', 'class' => 'status-credit', 'icon' => 'fa-file-invoice'],
        'cancelled' => ['label' => '❌ ملغي', 'class' => 'status-cancelled', 'icon' => 'fa-times-circle'],
        'rejected' => ['label' => '⛔ مرفوض', 'class' => 'status-rejected', 'icon' => 'fa-ban']
    ];
    return $statuses[$status] ?? ['label' => $status, 'class' => 'status-pending', 'icon' => 'fa-circle'];
}

function getPaymentStatus($order) {
    $grand_total = floatval($order['grand_total'] ?? 0);
    $paid_amount = floatval($order['paid_amount'] ?? 0);
    $remaining = $grand_total - $paid_amount;
    
    if ($remaining <= 0.01 && $paid_amount > 0) {
        return ['label' => '✅ مدفوع', 'class' => 'success'];
    } elseif ($paid_amount > 0 && $remaining > 0.01) {
        return ['label' => '⏳ مدفوع جزئياً', 'class' => 'warning'];
    } else {
        return ['label' => '📝 غير مدفوع', 'class' => 'danger'];
    }
}

function getPaymentMethodLabel($method) {
    $methods = [
        'cod' => ['label' => '💵 الدفع عند الاستلام', 'class' => 'info'],
        'vodafone' => ['label' => '📱 فودافون كاش', 'class' => 'primary'],
        'instapay' => ['label' => '🏦 إنستا باي', 'class' => 'success'],
        'points' => ['label' => '⭐ نقاط', 'class' => 'warning'],
        'store' => ['label' => '🛒 متجر (آجل)', 'class' => 'secondary'],
        'cash' => ['label' => '💵 نقدي', 'class' => 'cash']
    ];
    return $methods[$method] ?? ['label' => $method, 'class' => 'secondary'];
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة تحكم المتجر - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        /* ✅ إخفاء السايد بار */
        .sidebar {
            display: none !important;
        }
        .main-content {
            margin-right: 0 !important;
            margin-left: 0 !important;
            padding: 20px !important;
            width: 100% !important;
        }
        
        /* ✅ رسالة النجاح */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 16px;
            text-align: center;
            animation: fadeIn 0.5s ease;
            transition: opacity 1s ease;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.6);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(5px);
        }
        .modal-overlay.active {
            display: flex;
        }
        .modal-box {
            background: #fff;
            border-radius: 16px;
            padding: 30px;
            max-width: 500px;
            width: 95%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: modalSlideIn 0.3s ease;
        }
        @keyframes modalSlideIn {
            from { transform: translateY(-30px) scale(0.95); opacity: 0; }
            to { transform: translateY(0) scale(1); opacity: 1; }
        }
        .modal-box .modal-title {
            font-size: 20px;
            font-weight: 700;
            color: #1a1a2e;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .modal-box .modal-subtitle {
            color: #6c757d;
            font-size: 14px;
            margin-bottom: 20px;
        }
        .modal-box .modal-close {
            float: left;
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #6c757d;
            transition: all 0.3s;
        }
        .modal-box .modal-close:hover {
            color: #dc3545;
            transform: rotate(90deg);
        }
        .modal-box .form-group {
            margin-bottom: 15px;
        }
        .modal-box .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #495057;
            font-size: 14px;
        }
        .modal-box .form-group input,
        .modal-box .form-group select,
        .modal-box .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }
        .modal-box .form-group input:focus,
        .modal-box .form-group select:focus,
        .modal-box .form-group textarea:focus {
            border-color: #1a1a2e;
            outline: none;
            box-shadow: 0 0 0 3px rgba(26,26,46,0.1);
        }
        .modal-box .form-group .payment-method-option {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 8px;
        }
        .modal-box .form-group .payment-method-option:hover {
            border-color: #1a1a2e;
            background: #f8f9fa;
        }
        .modal-box .form-group .payment-method-option input[type="radio"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        .modal-box .form-group .payment-method-option .method-info {
            flex: 1;
        }
        .modal-box .form-group .payment-method-option .method-info .name {
            font-weight: 600;
            color: #1a1a2e;
        }
        .modal-box .form-group .payment-method-option .method-info .detail {
            font-size: 12px;
            color: #6c757d;
        }
        .modal-box .form-group .payment-method-option .method-icon {
            font-size: 24px;
        }
        .modal-box .btn-submit {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            font-weight: 700;
            background: #28a745;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .modal-box .btn-submit:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40,167,69,0.3);
        }
        .modal-box .btn-submit:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        .modal-box .btn-cancel {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            font-weight: 700;
            background: #6c757d;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 8px;
        }
        .modal-box .btn-cancel:hover {
            background: #5a6268;
        }
        .modal-box .amount-display {
            background: #f8f9fa;
            padding: 12px 15px;
            border-radius: 8px;
            text-align: center;
            font-size: 18px;
            font-weight: bold;
            color: #1a1a2e;
            margin-bottom: 15px;
            border: 2px dashed #e9ecef;
        }
        .modal-box .amount-display span {
            color: #28a745;
        }

        .store-dashboard { padding: 20px; max-width: 1400px; margin: 0 auto; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: #fff;
            border-radius: 10px;
            padding: 15px 12px;
            text-align: center;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            transition: all 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .stat-card .number {
            font-size: 22px;
            font-weight: 800;
            color: #1a1a2e;
        }
        .stat-card .number.success { color: #28a745; }
        .stat-card .number.warning { color: #ffc107; }
        .stat-card .number.danger { color: #dc3545; }
        .stat-card .number.primary { color: #4a6cf7; }
        .stat-card .number.info { color: #17a2b8; }
        .stat-card .number.purple { color: #6f42c1; }
        .stat-card .number.orange { color: #fd7e14; }
        .stat-card .label { font-size: 11px; color: #6c757d; margin-top: 3px; }
        .stat-card .icon { font-size: 18px; display: block; margin-bottom: 4px; }
        
        .tab-container { display: flex; gap: 5px; margin-bottom: 20px; flex-wrap: wrap; border-bottom: 2px solid #e9ecef; padding-bottom: 5px; }
        .tab-btn { padding: 10px 20px; border: none; border-radius: 8px 8px 0 0; cursor: pointer; font-size: 14px; font-weight: 600; transition: all 0.3s; background: transparent; color: #6c757d; }
        .tab-btn:hover { background: #f8f9fa; color: #1a1a2e; }
        .tab-btn.active { background: #1a1a2e; color: #fff; }
        
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        .table-container { overflow-x: auto; background: #fff; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); border: 1px solid #e9ecef; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #f8f9fa; padding: 12px; text-align: right; color: #495057; border-bottom: 2px solid #e9ecef; white-space: nowrap; }
        td { padding: 12px; border-bottom: 1px solid #e9ecef; color: #1a1a2e; }
        tr:hover { background: #f8f9fa; }
        
        .status-badge {
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .status-pending { background: #d1ecf1; color: #0c5460; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-processing { background: #fff3cd; color: #856404; }
        .status-shipped { background: #cce5ff; color: #004085; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-partial { background: #fff3cd; color: #856404; }
        .status-credit { background: #f8d7da; color: #721c24; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        
        .payment-method-badge {
            padding: 3px 12px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        .payment-method-badge.cod { background: #e2f0fb; color: #0c5460; }
        .payment-method-badge.vodafone { background: #d4edda; color: #155724; }
        .payment-method-badge.instapay { background: #cce5ff; color: #004085; }
        .payment-method-badge.points { background: #fff3cd; color: #856404; }
        .payment-method-badge.store { background: #f8d7da; color: #721c24; }
        .payment-method-badge.cash { background: #e8f5e9; color: #2e7d32; }
        .payment-method-badge.bank { background: #e3f2fd; color: #0d47a1; }
        
        .btn { padding: 6px 14px; border: none; border-radius: 5px; cursor: pointer; font-size: 12px; display: inline-flex; align-items: center; gap: 5px; transition: all 0.3s; text-decoration: none; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-primary { background: #1a1a2e; color: #fff; }
        .btn-sm { padding: 4px 10px; font-size: 11px; }
        
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: #495057; font-size: 14px; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid #e9ecef; border-radius: 5px; font-size: 14px; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #1a1a2e; outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        
        .card { background: #fff; border-radius: 10px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); border: 1px solid #e9ecef; margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #e9ecef; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .settings-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        
        .product-card { background: #fff; border: 1px solid #e9ecef; border-radius: 8px; padding: 12px; text-align: center; transition: all 0.3s; }
        .product-card:hover { transform: translateY(-3px); box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .product-card img { max-width: 80px; height: 80px; object-fit: cover; border-radius: 8px; margin-bottom: 5px; }
        .product-card .name { font-weight: 600; font-size: 13px; }
        .product-card .price { color: #28a745; font-weight: 700; }
        .products-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 15px; }
        
        .order-source { font-size: 11px; padding: 2px 10px; border-radius: 12px; display: inline-block; }
        .source-store { background: #e8d5b7; color: #5d4037; }
        .source-pos { background: #cce5ff; color: #004085; }
        
        .status-actions select { padding: 4px 8px; border-radius: 5px; border: 1px solid #e9ecef; font-size: 12px; }
        
        .qr-preview {
            max-width: 100px;
            max-height: 100px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
            padding: 5px;
        }
        
        .user-info-header {
            display: flex;
            align-items: center;
            gap: 15px;
            background: #fff;
            padding: 8px 20px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }
        .user-info-header .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #1a1a2e;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }
        .user-info-header .user-details {
            display: flex;
            flex-direction: column;
        }
        .user-info-header .user-details .name {
            font-weight: 700;
            color: #1a1a2e;
            font-size: 15px;
        }
        .user-info-header .user-details .role {
            font-size: 12px;
            color: #6c757d;
        }
        .user-info-header .user-details .role .badge-role {
            background: #1a1a2e;
            color: #fff;
            padding: 1px 10px;
            border-radius: 12px;
            font-size: 10px;
        }

        /* ============================================ */
        /* ✅ تنسيق إدارة السلايدر */
        /* ============================================ */
        .slider-products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 15px;
            margin: 15px 0;
        }

        .slider-product-item {
            background: #fff;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 10px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .slider-product-item:hover {
            border-color: #4a6cf7;
            box-shadow: 0 4px 15px rgba(74,108,247,0.1);
        }

        .slider-product-item.selected {
            border-color: #28a745;
            background: #f0fff4;
        }

        .slider-product-item .product-check {
            display: flex;
            align-items: center;
        }

        .slider-product-item .product-check input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
            margin-left: 12px;
            flex-shrink: 0;
            accent-color: #28a745;
        }

        .slider-product-item .product-check label {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
            cursor: pointer;
            margin: 0;
        }

        .slider-product-item .product-check label img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e9ecef;
            background: #f8f9fa;
            flex-shrink: 0;
        }

        .slider-product-item .product-check label .product-info {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .slider-product-item .product-check label .product-info .name {
            font-weight: 600;
            color: #1a1a2e;
            font-size: 14px;
        }

        .slider-product-item .product-check label .product-info .category {
            font-size: 11px;
            color: #6c757d;
        }

        .slider-product-item .product-check label .product-info .price {
            font-weight: 700;
            color: #28a745;
            font-size: 14px;
        }

        .slider-product-item .product-check label .product-info .stock {
            font-size: 11px;
            color: #6c757d;
        }

        .slider-product-item .slider-status {
            font-size: 11px;
            font-weight: 600;
            padding: 2px 10px;
            border-radius: 20px;
            white-space: nowrap;
        }

        .slider-product-item .slider-status.active {
            background: #d4edda;
            color: #155724;
        }

        .slider-product-item .slider-status.inactive {
            background: #f8f9fa;
            color: #6c757d;
        }

        @media (max-width: 600px) {
            .slider-products-grid {
                grid-template-columns: 1fr;
            }
            .slider-product-item .product-check label {
                flex-wrap: wrap;
            }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
            .settings-grid { grid-template-columns: 1fr; }
            .form-row { grid-template-columns: 1fr; }
            .tab-container { flex-direction: column; }
            .tab-btn { width: 100%; text-align: center; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; justify-content: center; }
            .modal-box { padding: 20px; }
            .user-info-header { flex-wrap: wrap; justify-content: center; }
        }
        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .stat-card .number { font-size: 18px; }
            .stat-card { padding: 10px 8px; }
        }
    </style>
</head>
<body>
    <div class="main-content" style="margin-right:0 !important; margin-left:0 !important; width:100% !important;">
        <div class="store-dashboard">
            <div class="header-actions">
                <h2><i class="fas fa-store"></i> لوحة تحكم المتجر</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <!-- ✅ معلومات المستخدم -->
                    <div class="user-info-header">
                        <div class="user-avatar">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="user-details">
                            <span class="name"><?php echo htmlspecialchars($user_name); ?></span>
                            <span class="role">
                                <span class="badge-role">
                                    <?php 
                                    $roles = [
                                        'admin' => 'مدير',
                                        'manager' => 'مدير فرع',
                                        'cashier' => 'كاشير'
                                    ];
                                    echo $roles[$user_role] ?? $user_role; 
                                    ?>
                                </span>
                            </span>
                        </div>
                    </div>
                    <a href="index.php" target="_blank" class="btn btn-primary"><i class="fas fa-external-link-alt"></i> زيارة المتجر</a>
                    <a href="logout.php" class="btn btn-danger"><i class="fas fa-sign-out-alt"></i> خروج</a>
                </div>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>" id="alertMessage"><?php echo $message; ?></div>
                <script>
                    setTimeout(function() {
                        var alertEl = document.getElementById('alertMessage');
                        if (alertEl) {
                            alertEl.style.opacity = '0';
                            setTimeout(function() {
                                alertEl.style.display = 'none';
                            }, 1000);
                        }
                    }, 15000);
                </script>
            <?php endif; ?>
            
            <!-- ===== الإحصائيات ===== -->
            <div class="stats-grid">
                <div class="stat-card">
                    <span class="icon">📦</span>
                    <div class="number primary"><?php echo number_format($total_store_orders); ?></div>
                    <div class="label">إجمالي الطلبات</div>
                </div>
                <div class="stat-card">
                    <span class="icon">⏳</span>
                    <div class="number warning"><?php echo number_format($pending_orders); ?></div>
                    <div class="label">قيد المراجعة</div>
                </div>
                <div class="stat-card">
                    <span class="icon">✅</span>
                    <div class="number success"><?php echo number_format($confirmed_orders); ?></div>
                    <div class="label">مؤكدة</div>
                </div>
                <div class="stat-card">
                    <span class="icon">📦</span>
                    <div class="number info"><?php echo number_format($processing_orders); ?></div>
                    <div class="label">جاري التجهيز</div>
                </div>
                <div class="stat-card">
                    <span class="icon">🚚</span>
                    <div class="number purple"><?php echo number_format($shipped_orders); ?></div>
                    <div class="label">تم الشحن</div>
                </div>
                <div class="stat-card">
                    <span class="icon">🏠</span>
                    <div class="number orange"><?php echo number_format($delivered_orders); ?></div>
                    <div class="label">تم التسليم</div>
                </div>
                <div class="stat-card">
                    <span class="icon">💰</span>
                    <div class="number success"><?php echo number_format($paid_orders); ?></div>
                    <div class="label">مدفوعة</div>
                </div>
                <div class="stat-card">
                    <span class="icon">❌</span>
                    <div class="number danger"><?php echo number_format($cancelled_orders); ?></div>
                    <div class="label">ملغية</div>
                </div>
                <div class="stat-card">
                    <span class="icon">💵</span>
                    <div class="number success"><?php echo number_format($total_sales, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">إجمالي المبيعات</div>
                </div>
            </div>
            
            <!-- ===== التبويبات ===== -->
            <div class="tab-container">
                <button class="tab-btn active" data-tab="orders" onclick="switchTab('orders')"><i class="fas fa-list"></i> الطلبات</button>
                <button class="tab-btn" data-tab="products" onclick="switchTab('products')"><i class="fas fa-box"></i> المنتجات</button>
                <button class="tab-btn" data-tab="customers" onclick="switchTab('customers')"><i class="fas fa-users"></i> العملاء</button>
                <button class="tab-btn" data-tab="categories" onclick="switchTab('categories')"><i class="fas fa-folder"></i> الأقسام</button>
                <button class="tab-btn" data-tab="payment" onclick="switchTab('payment')"><i class="fas fa-credit-card"></i> إعدادات الدفع</button>
                <button class="tab-btn" data-tab="settings" onclick="switchTab('settings')"><i class="fas fa-cog"></i> إعدادات المتجر</button>
                <button class="tab-btn" data-tab="slider" onclick="switchTab('slider')"><i class="fas fa-images"></i> إدارة السلايدر</button>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 1: الطلبات -->
            <!-- ============================================ -->
            <div class="tab-content active" id="tab-orders">
                <div class="card">
                    <div class="card-title">
                        📋 قائمة الطلبات
                        <span style="font-size:13px;color:#6c757d;font-weight:normal;">(<?php echo count($orders); ?> طلب)</span>
                    </div>
                    
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>رقم الفاتورة</th>
                                    <th>العميل</th>
                                    <th>المصدر</th>
                                    <th>طريقة الدفع</th>
                                    <th>الإجمالي</th>
                                    <th>المدفوع</th>
                                    <th>المتبقي</th>
                                    <th>الدفع</th>
                                    <th>حالة الطلب</th>
                                    <th>التاريخ</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($orders) > 0): ?>
                                    <?php foreach ($orders as $index => $order): 
                                        $status_info = getOrderBadge($order['status']);
                                        $payment_info = getPaymentStatus($order);
                                        $is_store_order = true;
                                        $remaining = $order['grand_total'] - $order['paid_amount'];
                                        $can_pay = $remaining > 0.01 && !in_array($order['status'], ['cancelled', 'rejected']);
                                        $is_cancelled = $order['status'] == 'cancelled';
                                        $has_paid = $order['paid_amount'] > 0;
                                        $payment_method = $order['payment_method'] ?? 'cod';
                                        $payment_label = getPaymentMethodLabel($payment_method);
                                        $payment_method_name = $order['payment_method_name'] ?? '';
                                        
                                        $has_receipt = isset($order['receipt_image']) && !empty($order['receipt_image']) && file_exists('../' . $order['receipt_image']);
                                    ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><strong><?php echo $order['invoice_no']; ?></strong></td>
                                            <td>
                                                <?php echo htmlspecialchars($order['customer_name'] ?? 'غير محدد'); ?>
                                                <br>
                                                <small style="color:#6c757d;font-size:11px;">📱 <?php echo $order['customer_phone'] ?? '-'; ?></small>
                                            </td>
                                            <td>
                                                <span class="order-source source-store">
                                                    🛒 متجر
                                                </span>
                                            </td>
                                            <td>
                                                <span class="payment-method-badge <?php echo $payment_label['class']; ?>">
                                                    <?php echo $payment_label['label']; ?>
                                                </span>
                                                <?php if (!empty($payment_method_name)): ?>
                                                    <br>
                                                    <small style="color:#6c757d;font-size:10px;"><?php echo htmlspecialchars($payment_method_name); ?></small>
                                                <?php endif; ?>
                                                <?php if ($has_receipt): ?>
                                                    <br>
                                                    <small style="color:#28a745;font-size:10px;">
                                                        📎 <a href="../<?php echo $order['receipt_image']; ?>" target="_blank" style="color:#28a745;">إيصال</a>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo number_format($order['grand_total'], 2) . ' ' . $currency_name; ?></td>
                                            <td>
                                                <?php if ($has_paid): ?>
                                                    <span style="color:#28a745;font-weight:bold;"><?php echo number_format($order['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                                                <?php else: ?>
                                                    <span style="color:#6c757d;">0.00 <?php echo $currency_name; ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($remaining > 0.01 && !$is_cancelled): ?>
                                                    <span style="color:#dc3545;font-weight:bold;"><?php echo number_format($remaining, 2) . ' ' . $currency_name; ?></span>
                                                <?php elseif ($is_cancelled): ?>
                                                    <span style="color:#6c757d;">0.00 <?php echo $currency_name; ?></span>
                                                <?php else: ?>
                                                    <span style="color:#28a745;font-weight:bold;">0.00 <?php echo $currency_name; ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?php echo $payment_info['class']; ?>">
                                                    <?php echo $payment_info['label']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="status-badge <?php echo $status_info['class']; ?>">
                                                    <i class="fas <?php echo $status_info['icon']; ?>"></i>
                                                    <?php echo $status_info['label']; ?>
                                                </span>
                                                <?php if ($is_cancelled && $has_paid): ?>
                                                    <br>
                                                    <small style="color:#28a745;font-size:10px;">🔄 تم الإرجاع</small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group">
                                                    <?php if (!$is_cancelled): ?>
                                                        <form method="GET" style="display:inline-block;">
                                                            <input type="hidden" name="action" value="update_status">
                                                            <input type="hidden" name="id" value="<?php echo $order['id']; ?>">
                                                            <select name="status" onchange="if(confirm('⚠️ هل أنت متأكد من تغيير الحالة؟')) this.form.submit();" style="padding:4px 8px;border-radius:5px;border:1px solid #e9ecef;font-size:12px;">
                                                                <option value="pending" <?php echo $order['status'] == 'pending' ? 'selected' : ''; ?>>⏳ قيد المراجعة</option>
                                                                <option value="confirmed" <?php echo $order['status'] == 'confirmed' ? 'selected' : ''; ?>>✅ تأكيد</option>
                                                                <option value="processing" <?php echo $order['status'] == 'processing' ? 'selected' : ''; ?>>📦 تجهيز</option>
                                                                <option value="shipped" <?php echo $order['status'] == 'shipped' ? 'selected' : ''; ?>>🚚 شحن</option>
                                                                <option value="delivered" <?php echo $order['status'] == 'delivered' ? 'selected' : ''; ?>>🏠 تسليم</option>
                                                                <option value="cancelled" style="color:#dc3545;font-weight:bold;">❌ إلغاء + إرجاع</option>
                                                            </select>
                                                        </form>
                                                        
                                                        <a href="track_order.php?invoice_no=<?php echo $order['invoice_no']; ?>" target="_blank" class="btn btn-info btn-sm" title="تتبع">
                                                            <i class="fas fa-truck"></i>
                                                        </a>
                                                        
                                                        <?php if ($can_pay): ?>
                                                            <button class="btn btn-pay btn-sm" onclick="openPayModal(<?php echo $order['id']; ?>, '<?php echo $order['invoice_no']; ?>', <?php echo $remaining; ?>)" title="سداد">
                                                                <i class="fas fa-money-bill-wave"></i> سداد
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="btn btn-secondary btn-sm" style="opacity:0.6;cursor:not-allowed;" title="الفاتورة ملغية">
                                                            <i class="fas fa-times-circle"></i> ملغية
                                                        </span>
                                                        <?php if ($has_paid): ?>
                                                            <span class="btn btn-success btn-sm" style="opacity:0.8;" title="تم الإرجاع">
                                                                <i class="fas fa-undo"></i> مرتجع
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    
                                                    <button class="btn btn-secondary btn-sm" onclick="printInvoice(<?php echo $order['id']; ?>, 'sales')" title="طباعة">
                                                        <i class="fas fa-print"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="12" style="text-align:center;padding:40px;color:#6c757d;">
                                            <i class="fas fa-store" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                            لا توجد طلبات من المتجر
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 2: المنتجات -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-products">
                <div class="card">
                    <div class="card-title">
                        📦 المنتجات
                        <a href="../admin/products.php" target="_blank" class="btn btn-primary btn-sm"><i class="fas fa-external-link-alt"></i> إدارة المنتجات</a>
                    </div>
                    <div class="products-grid">
                        <?php foreach ($products as $p): ?>
                            <div class="product-card">
                                <img src="../assets/images/products/<?php echo $p['image'] ?? 'default.jpg'; ?>" 
                                     alt="<?php echo htmlspecialchars($p['name']); ?>"
                                     onerror="this.src='../assets/images/default-product.jpg'">
                                <div class="name"><?php echo htmlspecialchars($p['name']); ?></div>
                                <div class="price"><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></div>
                                <div style="font-size:11px;color:#6c757d;">📦 <?php echo $p['quantity']; ?> متوفر</div>
                                <div style="font-size:11px;color:#6c757d;">📂 <?php echo htmlspecialchars($p['category_name'] ?? 'عام'); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 3: العملاء -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-customers">
                <div class="card">
                    <div class="card-title">
                        👤 العملاء
                        <a href="../admin/customers.php" target="_blank" class="btn btn-primary btn-sm"><i class="fas fa-external-link-alt"></i> إدارة العملاء</a>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>الاسم</th>
                                    <th>الهاتف</th>
                                    <th>النقاط</th>
                                    <th>تاريخ التسجيل</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($customers as $index => $c): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($c['name']); ?></strong></td>
                                        <td><?php echo $c['phone'] ?? '-'; ?></td>
                                        <td><span style="color:#f7971e;font-weight:bold;">⭐ <?php echo number_format($c['points']); ?></span></td>
                                        <td><?php echo date('Y-m-d', strtotime($c['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 4: الأقسام -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-categories">
                <div class="card">
                    <div class="card-title">
                        📂 الأقسام
                        <a href="../admin/categories.php" target="_blank" class="btn btn-primary btn-sm"><i class="fas fa-external-link-alt"></i> إدارة الأقسام</a>
                    </div>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ($categories as $cat): ?>
                            <div style="background:#fff;border:1px solid #e9ecef;border-radius:8px;padding:12px 18px;display:flex;align-items:center;gap:8px;">
                                <i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?>" style="color:#f7971e;"></i>
                                <span><?php echo htmlspecialchars($cat['name']); ?></span>
                                <span style="font-size:11px;color:#6c757d;">
                                    (<?php 
                                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
                                        $stmt->execute([$cat['id']]);
                                        echo $stmt->fetchColumn();
                                    ?> منتج)
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 5: إعدادات الدفع -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-payment">
                <div class="card">
                    <div class="card-title">
                        💳 إعدادات الدفع الإلكتروني
                    </div>
                    
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="save_payment_settings" value="1">
                        
                        <div class="settings-grid">
                            <div style="border:1px solid #e9ecef;border-radius:10px;padding:20px;">
                                <h4 style="color:#1a1a2e;margin-bottom:15px;display:flex;align-items:center;gap:10px;">
                                    <span style="background:#28a745;color:#fff;padding:5px 12px;border-radius:5px;font-size:14px;">📱</span>
                                    فودافون كاش
                                </h4>
                                
                                <div class="form-group">
                                    <label>رقم فودافون كاش</label>
                                    <input type="text" name="vodafone_number" 
                                           value="<?php echo htmlspecialchars($store_settings['payment_vodafone_number'] ?? ''); ?>" 
                                           placeholder="مثال: 01000000000" 
                                           dir="ltr">
                                </div>
                                
                                <div class="form-group">
                                    <label>باركود فودافون كاش</label>
                                    <?php 
                                    $vodafone_qr = $store_settings['payment_vodafone_qr'] ?? '';
                                    if (!empty($vodafone_qr) && file_exists('../' . $vodafone_qr)): 
                                    ?>
                                        <div style="margin-bottom:10px;">
                                            <img src="../<?php echo $vodafone_qr; ?>" 
                                                 alt="QR Code فودافون كاش" 
                                                 class="qr-preview">
                                            <br>
                                            <small style="color:#6c757d;">الصورة الحالية</small>
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" name="vodafone_qr" accept="image/*">
                                    <small style="color:#6c757d;font-size:12px;">يُفضل استخدام صورة بحجم 500x500 بكسل</small>
                                </div>
                            </div>
                            
                            <div style="border:1px solid #e9ecef;border-radius:10px;padding:20px;">
                                <h4 style="color:#1a1a2e;margin-bottom:15px;display:flex;align-items:center;gap:10px;">
                                    <span style="background:#4a6cf7;color:#fff;padding:5px 12px;border-radius:5px;font-size:14px;">🏦</span>
                                    إنستا باي
                                </h4>
                                
                                <div class="form-group">
                                    <label>رقم إنستا باي</label>
                                    <input type="text" name="instapay_number" 
                                           value="<?php echo htmlspecialchars($store_settings['payment_instapay_number'] ?? ''); ?>" 
                                           placeholder="مثال: 01000000000" 
                                           dir="ltr">
                                </div>
                                
                                <div class="form-group">
                                    <label>باركود إنستا باي</label>
                                    <?php 
                                    $instapay_qr = $store_settings['payment_instapay_qr'] ?? '';
                                    if (!empty($instapay_qr) && file_exists('../' . $instapay_qr)): 
                                    ?>
                                        <div style="margin-bottom:10px;">
                                            <img src="../<?php echo $instapay_qr; ?>" 
                                                 alt="QR Code إنستا باي" 
                                                 class="qr-preview">
                                            <br>
                                            <small style="color:#6c757d;">الصورة الحالية</small>
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" name="instapay_qr" accept="image/*">
                                    <small style="color:#6c757d;font-size:12px;">يُفضل استخدام صورة بحجم 500x500 بكسل</small>
                                </div>
                            </div>
                        </div>
                        
                        <div style="margin-top:20px;text-align:center;">
                            <button type="submit" class="btn btn-success" style="padding:12px 40px;font-size:16px;">
                                <i class="fas fa-save"></i> حفظ إعدادات الدفع
                            </button>
                        </div>
                    </form>
                    
                    <div style="margin-top:20px;padding:15px;background:#f8f9fa;border-radius:10px;border:1px solid #e9ecef;">
                        <h5 style="color:#1a1a2e;margin-bottom:10px;">📌 ملاحظات:</h5>
                        <ul style="color:#6c757d;font-size:13px;margin:0;padding-right:20px;">
                            <li>سيظهر باركود الدفع للعملاء عند اختيار طريقة الدفع في السلة</li>
                            <li>سيتم عرض رقم التحويل للعميل مع زر نسخ</li>
                            <li>سيطلب من العميل رفع صورة إيصال التحويل</li>
                            <li>ستظهر صورة الإيصال في تفاصيل الطلب بلوحة التحكم</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 6: إعدادات المتجر -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-settings">
                <div class="card">
                    <div class="card-title">⚙️ إعدادات المتجر</div>
                    
                    <form method="POST">
                        <input type="hidden" name="save_settings" value="1">
                        
                        <div class="settings-grid">
                            <div>
                                <h4 style="margin-bottom:10px;color:#1a1a2e;">🏢 معلومات المتجر</h4>
                                <div class="form-group">
                                    <label>اسم المتجر</label>
                                    <input type="text" name="store_name" value="<?php echo htmlspecialchars($store_settings['store_name'] ?? $system_name); ?>">
                                </div>
                                <div class="form-group">
                                    <label>رقم الهاتف</label>
                                    <input type="text" name="store_phone" value="<?php echo htmlspecialchars($store_settings['store_phone'] ?? '01032559257'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>البريد الإلكتروني</label>
                                    <input type="email" name="store_email" value="<?php echo htmlspecialchars($store_settings['store_email'] ?? 'kamaleldin2030@gmail.com'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>العنوان</label>
                                    <input type="text" name="store_address" value="<?php echo htmlspecialchars($store_settings['store_address'] ?? 'كفر الشيخ - شارع النبوي المهندس بجوار كشري الزعيم'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>ساعات العمل</label>
                                    <input type="text" name="store_working_hours" value="<?php echo htmlspecialchars($store_settings['store_working_hours'] ?? 'من 11 صباحاً الي 11 مساءاً'); ?>">
                                </div>
                            </div>
                            <div>
                                <h4 style="margin-bottom:10px;color:#1a1a2e;">📱 وسائل التواصل</h4>
                                <div class="form-group">
                                    <label>فيسبوك</label>
                                    <input type="text" name="store_social_facebook" value="<?php echo htmlspecialchars($store_settings['store_social_facebook'] ?? 'fb'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>إنستغرام</label>
                                    <input type="text" name="store_social_instagram" value="<?php echo htmlspecialchars($store_settings['store_social_instagram'] ?? 'insta'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>واتساب</label>
                                    <input type="text" name="store_social_whatsapp" value="<?php echo htmlspecialchars($store_settings['store_social_whatsapp'] ?? '01032559257'); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div style="margin-top:15px;border-top:1px solid #e9ecef;padding-top:15px;">
                            <h4 style="margin-bottom:10px;color:#1a1a2e;">📝 إعدادات الفوتر</h4>
                            <div class="form-group">
                                <label>نص الفوتر الإضافي</label>
                                <textarea name="footer_text" rows="2"><?php echo htmlspecialchars($store_settings['store_footer_text'] ?? 'شركة نقطه تطوير شركة برمجيه مختصه في تصميم و برمجه الانظمه البرمجيه المختلفه بدات منذ 2008  ومازال العطاء مستمر حتي الان'); ?></textarea>
                            </div>
                            <div class="form-group">
                                <label>نص حقوق النشر</label>
                                <input type="text" name="store_footer_copyright" value="<?php echo htmlspecialchars($store_settings['store_footer_copyright'] ?? 'جميع الحقوق محفوظة'); ?>">
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-success" style="margin-top:10px;padding:12px 30px;font-size:16px;">
                            <i class="fas fa-save"></i> حفظ الإعدادات
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ التبويب 7: إدارة السلايدر -->
            <!-- ============================================ -->
            <div class="tab-content" id="tab-slider">
                <div class="card">
                    <div class="card-title">
                        🖼️ إدارة منتجات السلايدر
                        <span style="font-size:13px;color:#6c757d;font-weight:normal;">
                            اختر المنتجات التي تظهر في السلايدر الرئيسي للمتجر
                        </span>
                    </div>
                    
                    <form method="POST" action="store_dashboard.php?action=update_slider">
                        <div class="slider-products-grid">
                            <?php foreach ($all_products as $p): 
                                $is_selected = in_array($p['id'], $slider_selected);
                            ?>
                                <div class="slider-product-item <?php echo $is_selected ? 'selected' : ''; ?>">
                                    <div class="product-check">
                                        <input type="checkbox" 
                                               name="slider_products[]" 
                                               value="<?php echo $p['id']; ?>"
                                               id="prod_<?php echo $p['id']; ?>"
                                               <?php echo $is_selected ? 'checked' : ''; ?>
                                               onchange="toggleSliderProduct(this)">
                                        <label for="prod_<?php echo $p['id']; ?>">
                                            <img src="../assets/images/products/<?php echo $p['image'] ?? 'default.jpg'; ?>" 
                                                 alt="<?php echo htmlspecialchars($p['name']); ?>"
                                                 onerror="this.src='../assets/images/default-product.jpg'">
                                            <div class="product-info">
                                                <span class="name"><?php echo htmlspecialchars($p['name']); ?></span>
                                                <span class="category"><?php echo htmlspecialchars($p['category_name'] ?? 'عام'); ?></span>
                                                <span class="price"><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></span>
                                                <span class="stock">📦 <?php echo $p['quantity']; ?></span>
                                            </div>
                                            <span class="slider-status <?php echo $is_selected ? 'active' : 'inactive'; ?>">
                                                <?php echo $is_selected ? '✅ في السلايدر' : '❌ غير مختار'; ?>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div style="margin-top:20px;display:flex;gap:10px;flex-wrap:wrap;justify-content:center;">
                            <button type="submit" class="btn btn-success" style="padding:12px 40px;font-size:16px;">
                                <i class="fas fa-save"></i> حفظ التغييرات
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="selectAllSlider()">
                                <i class="fas fa-check-double"></i> تحديد الكل
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="deselectAllSlider()">
                                <i class="fas fa-times"></i> إلغاء الكل
                            </button>
                        </div>
                        
                        <div style="margin-top:15px;padding:15px;background:#f8f9fa;border-radius:10px;border:1px solid #e9ecef;text-align:center;font-size:13px;color:#6c757d;">
                            <i class="fas fa-info-circle"></i>
                            <strong>ملاحظة:</strong> المنتجات المحددة ستظهر في السلايدر الرئيسي للمتجر
                            <br>
                            <small>يمكنك اختيار عدد غير محدود من المنتجات، وسيتم عرضها في السلايدر بشكل تلقائي</small>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- ===== تذييل ===== -->
            <div style="text-align:center;font-size:12px;color:#6c757d;margin-top:20px;padding-top:15px;border-top:1px solid #e9ecef;">
                تم تحديث الصفحة في <?php echo date('Y-m-d H:i'); ?>
                <br>
                <?php echo $system_name; ?> - لوحة تحكم المتجر
            </div>
        </div>
    </div>

    <!-- ============================================ -->
    <!-- ✅ النافذة المنبثقة لسداد الفاتورة -->
    <!-- ============================================ -->
    <div class="modal-overlay" id="payModal">
        <div class="modal-box">
            <button class="modal-close" onclick="closePayModal()">✕</button>
            <div class="modal-title">
                <i class="fas fa-money-bill-wave" style="color:#28a745;"></i>
                سداد فاتورة
            </div>
            <div class="modal-subtitle" id="payModalSubtitle">فاتورة: <span id="invoiceNoDisplay"></span></div>
            
            <div class="amount-display">
                المبلغ المتبقي: <span id="remainingAmountDisplay">0.00</span> <?php echo $currency_name; ?>
            </div>
            
            <form method="POST" action="store_dashboard.php?action=pay_invoice&id=" id="payForm">
                <input type="hidden" name="action" value="pay_invoice">
                <input type="hidden" name="invoice_id" id="payInvoiceId">
                
                <div class="form-group">
                    <label>💰 المبلغ المطلوب سداده</label>
                    <input type="number" name="amount" id="payAmount" step="0.01" min="0.01" required>
                    <small style="color:#6c757d;font-size:12px;">أدخل المبلغ الذي تريد سداده (أقصى مبلغ: <span id="maxAmountDisplay">0.00</span>)</small>
                </div>
                
                <div class="form-group">
                    <label>💳 طريقة الدفع</label>
                    <?php foreach ($payment_methods as $pm): ?>
                        <div class="payment-method-option" onclick="document.getElementById('pm_<?php echo $pm['id']; ?>').checked = true;">
                            <input type="radio" name="payment_method_id" id="pm_<?php echo $pm['id']; ?>" value="<?php echo $pm['id']; ?>" <?php echo $pm['id'] == 1 ? 'checked' : ''; ?>>
                            <span class="method-icon">
                                <?php 
                                $icons = [
                                    'cash' => '💵',
                                    'vodafone' => '📱',
                                    'instapay' => '🏦',
                                    'bank' => '🏛️',
                                    'other' => '💳'
                                ];
                                echo $icons[$pm['type']] ?? '💳';
                                ?>
                            </span>
                            <div class="method-info">
                                <div class="name"><?php echo htmlspecialchars($pm['name']); ?></div>
                                <?php if (!empty($pm['account_number'])): ?>
                                    <div class="detail">رقم الحساب: <?php echo htmlspecialchars($pm['account_number']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($pm['account_name'])): ?>
                                    <div class="detail">اسم الحساب: <?php echo htmlspecialchars($pm['account_name']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="form-group">
                    <label>📝 ملاحظات (اختياري)</label>
                    <textarea name="notes" rows="2" placeholder="أي ملاحظات إضافية..."></textarea>
                </div>
                
                <button type="submit" class="btn-submit" id="paySubmitBtn">
                    <i class="fas fa-check"></i> تأكيد السداد
                </button>
                <button type="button" class="btn-cancel" onclick="closePayModal()">إلغاء</button>
            </form>
        </div>
    </div>

    <script>
        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(function(el) {
                el.classList.remove('active');
            });
            document.querySelectorAll('.tab-btn').forEach(function(el) {
                el.classList.remove('active');
            });
            
            document.getElementById('tab-' + tabId).classList.add('active');
            document.querySelector('.tab-btn[data-tab="' + tabId + '"]').classList.add('active');
            
            localStorage.setItem('store_dashboard_tab', tabId);
        }
        
        function printInvoice(id, type) {
            window.open('../admin/ajax/get_sales_invoice.php?id=' + id + '&type=' + type, '_blank', 'width=800,height=600');
        }
        
        // ============================================
        // ✅ فتح نافذة السداد
        // ============================================
        function openPayModal(invoiceId, invoiceNo, remainingAmount) {
            document.getElementById('payInvoiceId').value = invoiceId;
            document.getElementById('invoiceNoDisplay').textContent = invoiceNo;
            document.getElementById('remainingAmountDisplay').textContent = remainingAmount.toFixed(2);
            document.getElementById('maxAmountDisplay').textContent = remainingAmount.toFixed(2);
            document.getElementById('payAmount').value = remainingAmount.toFixed(2);
            document.getElementById('payAmount').max = remainingAmount;
            
            document.getElementById('payForm').action = 'store_dashboard.php?action=pay_invoice&id=' + invoiceId;
            
            document.getElementById('payModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        // ============================================
        // ✅ إغلاق نافذة السداد
        // ============================================
        function closePayModal() {
            document.getElementById('payModal').classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        // ============================================
        // ✅ إغلاق النافذة عند الضغط خارجها
        // ============================================
        document.getElementById('payModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePayModal();
            }
        });
        
        // ============================================
        // ✅ التحقق من المبلغ قبل الإرسال
        // ============================================
        document.getElementById('payForm').addEventListener('submit', function(e) {
            var amount = parseFloat(document.getElementById('payAmount').value);
            var maxAmount = parseFloat(document.getElementById('payAmount').max);
            
            if (amount <= 0) {
                e.preventDefault();
                alert('⚠️ الرجاء إدخال مبلغ صحيح');
                return false;
            }
            
            if (amount > maxAmount) {
                e.preventDefault();
                alert('⚠️ المبلغ المطلوب أكبر من المبلغ المتبقي (' + maxAmount.toFixed(2) + ')');
                return false;
            }
            
            var selectedMethod = document.querySelector('input[name="payment_method_id"]:checked');
            if (!selectedMethod) {
                e.preventDefault();
                alert('⚠️ الرجاء اختيار طريقة الدفع');
                return false;
            }
            
            return confirm('⚠️ هل أنت متأكد من سداد مبلغ ' + amount.toFixed(2) + ' ' + '<?php echo $currency_name; ?>' + ' للفاتورة؟');
        });
        
        // ============================================
        // ✅ تحديث المبلغ عند تغيير القيمة
        // ============================================
        document.getElementById('payAmount').addEventListener('input', function() {
            var maxAmount = parseFloat(this.max);
            var value = parseFloat(this.value);
            
            if (value > maxAmount) {
                this.value = maxAmount.toFixed(2);
            }
            if (value < 0) {
                this.value = 0;
            }
        });
        
        // ============================================
        // ✅ دوال إدارة السلايدر
        // ============================================
        function toggleSliderProduct(checkbox) {
            const item = checkbox.closest('.slider-product-item');
            const status = item.querySelector('.slider-status');
            
            if (checkbox.checked) {
                item.classList.add('selected');
                status.textContent = '✅ في السلايدر';
                status.className = 'slider-status active';
            } else {
                item.classList.remove('selected');
                status.textContent = '❌ غير مختار';
                status.className = 'slider-status inactive';
            }
        }

        function selectAllSlider() {
            const checkboxes = document.querySelectorAll('input[name="slider_products[]"]');
            checkboxes.forEach(cb => {
                cb.checked = true;
                toggleSliderProduct(cb);
            });
        }

        function deselectAllSlider() {
            const checkboxes = document.querySelectorAll('input[name="slider_products[]"]');
            checkboxes.forEach(cb => {
                cb.checked = false;
                toggleSliderProduct(cb);
            });
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            var activeTab = localStorage.getItem('store_dashboard_tab') || 'orders';
            
            // ✅ إذا كان هناك #tab-slider في الرابط
            if (window.location.hash === '#tab-slider') {
                activeTab = 'slider';
            }
            
            switchTab(activeTab);
        });
    </script>
</body>
</html>