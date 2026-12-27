<?php
/**
 * إنشاء طلب جديد من المتجر - مع دعم الدفع الإلكتروني
 * المسار: store/api/place_order.php
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../../includes/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    echo json_encode(['success' => false, 'message' => 'الرجاء تسجيل الدخول أولاً']);
    exit;
}

$customer_id = intval($_SESSION['store_customer_id']);

// ============================================
// ✅ قراءة البيانات
// ============================================
$items = [];
$use_points = false;
$points_to_use = 0;
$address = '';
$notes = '';
$payment_method = 'cod';
$receipt_path = '';

// ✅ التحقق من نوع المحتوى
if (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') !== false) {
    if (isset($_POST['items'])) {
        $items = json_decode($_POST['items'], true);
    }
    $use_points = isset($_POST['use_points']) ? filter_var($_POST['use_points'], FILTER_VALIDATE_BOOLEAN) : false;
    $points_to_use = isset($_POST['points_to_use']) ? intval($_POST['points_to_use']) : 0;
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $payment_method = isset($_POST['payment_method']) ? trim($_POST['payment_method']) : 'cod';
    
    if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] == 0) {
        $upload_dir = '../../uploads/receipts/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $ext = pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION);
        $filename = 'receipt_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        $upload_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['receipt']['tmp_name'], $upload_path)) {
            $receipt_path = 'uploads/receipts/' . $filename;
        }
    }
    
} else {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data) {
        echo json_encode(['success' => false, 'message' => 'بيانات غير صالحة']);
        exit;
    }
    
    $items = isset($data['items']) ? $data['items'] : [];
    $use_points = isset($data['use_points']) ? $data['use_points'] : false;
    $points_to_use = isset($data['points_to_use']) ? intval($data['points_to_use']) : 0;
    $address = isset($data['address']) ? trim($data['address']) : '';
    $notes = isset($data['notes']) ? trim($data['notes']) : '';
    $payment_method = isset($data['payment_method']) ? trim($data['payment_method']) : 'cod';
}

// ✅ التحقق من وجود منتجات
if (empty($items) || count($items) == 0) {
    echo json_encode(['success' => false, 'message' => 'لا توجد منتجات في الطلب']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // ✅ التحقق من العميل
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();
    
    if (!$customer) {
        throw new Exception('العميل غير موجود');
    }
    
    // ✅ التحقق من النقاط
    if ($use_points && $points_to_use > 0) {
        if ($customer['points'] < $points_to_use) {
            throw new Exception('نقاط غير كافية (المتاح: ' . number_format($customer['points']) . ')');
        }
    }
    
    // ✅ حساب الإجماليات
    $subtotal = 0;
    $items_data = [];
    
    foreach ($items as $item) {
        $stmt = $pdo->prepare("SELECT id, name, price, quantity FROM products WHERE id = ?");
        $stmt->execute([$item['id']]);
        $product = $stmt->fetch();
        
        if (!$product) {
            throw new Exception('المنتج غير موجود: ' . ($item['name'] ?? 'غير معروف'));
        }
        
        if ($product['quantity'] < $item['quantity']) {
            throw new Exception('الكمية المتوفرة من ' . $product['name'] . ' هي ' . $product['quantity'] . ' فقط');
        }
        
        $item_total = $product['price'] * $item['quantity'];
        $subtotal += $item_total;
        
        $items_data[] = [
            'product_id' => $product['id'],
            'name' => $product['name'],
            'price' => $product['price'],
            'quantity' => $item['quantity'],
            'subtotal' => $item_total
        ];
    }
    
    // ✅ حساب الخصم (النقاط)
    $discount_amount = 0;
    $points_discount = 0;
    $points_used = 0;
    
    if ($use_points && $points_to_use > 0) {
        $points_value = 0.10;
        $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'points_value'");
        $row = $stmt->fetch();
        if ($row) {
            $points_value = floatval($row['setting_value']);
        }
        
        $points_discount = $points_to_use * $points_value;
        $points_used = $points_to_use;
        $discount_amount = $points_discount;
        
        $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
        $stmt->execute([$points_to_use, $customer_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO points_log 
            (customer_id, points, type, reference_type, notes) 
            VALUES (?, ?, 'used', 'store_order', 'استخدام نقاط من المتجر الإلكتروني')
        ");
        $stmt->execute([$customer_id, -$points_to_use]);
    }
    
    // ✅ حساب الضريبة
    $tax = 0;
    $tax_enabled = 0;
    
    $grand_total = round($subtotal - $discount_amount, 2);
    if ($grand_total < 0) {
        $grand_total = 0;
    }
    
    // ✅ إنشاء الفاتورة (آجلة)
    $invoice_no = generateInvoiceNo('STORE');
    $user_id = 1;
    $status = 'pending';
    
    // ✅ ✅ ✅ المهم: payment_type = 'store' (آجل)
    // ✅ payment_method = طريقة الدفع المختارة (cod, vodafone, instapay)
    // ✅ paid_amount = 0
    // ✅ remaining_amount = grand_total
    
    $stmt = $pdo->prepare("
        INSERT INTO invoices 
        (invoice_no, customer_id, user_id, subtotal, discount_amount, discount_percent, 
         tax, tax_enabled, grand_total, 
         points_used, points_discount, paid_amount, remaining_amount, 
         payment_type, payment_method, receipt_image, status, notes) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $invoice_no,
        $customer_id,
        $user_id,
        $subtotal,
        $discount_amount,
        0,
        $tax,
        $tax_enabled,
        $grand_total,
        $points_used,
        $points_discount,
        0, // ✅ paid_amount = 0 (غير مسددة)
        $grand_total, // ✅ remaining_amount = grand_total
        'store', // ✅ payment_type = 'store' (آجل)
        $payment_method, // payment_method = cod, vodafone, instapay
        $receipt_path,
        $status,
        'طلب من المتجر الإلكتروني' . ($address ? ' - عنوان: ' . $address : '') . ($notes ? ' | ' . $notes : '')
    ]);
    $invoice_id = $pdo->lastInsertId();
    
    // ✅ تحديث عنوان العميل
    if (!empty($address) && $address != $customer['address']) {
        $stmt = $pdo->prepare("UPDATE customers SET address = ? WHERE id = ?");
        $stmt->execute([$address, $customer_id]);
    }
    
    // ✅ إضافة تفاصيل الفاتورة
    foreach ($items_data as $item) {
        $stmt = $pdo->prepare("
            INSERT INTO invoice_items (invoice_id, product_id, quantity, price, subtotal) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $invoice_id,
            $item['product_id'],
            $item['quantity'],
            $item['price'],
            $item['subtotal']
        ]);
    }
    
    // ✅ تسجيل في سجل حالة الطلب
    try {
        $stmt = $pdo->prepare("
            INSERT INTO order_status_logs (invoice_id, status, notes, created_by) 
            VALUES (?, ?, ?, ?)
        ");
        $payment_note = 'تم إنشاء الطلب من المتجر الإلكتروني (آجل)';
        if ($payment_method == 'vodafone') {
            $payment_note .= ' - طريقة الدفع: فودافون كاش' . ($receipt_path ? ' (تم رفع الإيصال)' : '');
        } elseif ($payment_method == 'instapay') {
            $payment_note .= ' - طريقة الدفع: إنستا باي' . ($receipt_path ? ' (تم رفع الإيصال)' : '');
        } else {
            $payment_note .= ' - طريقة الدفع: الدفع عند الاستلام';
        }
        
        $stmt->execute([
            $invoice_id,
            $status,
            $payment_note,
            'العميل'
        ]);
    } catch (Exception $e) {}
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'order_id' => $invoice_id,
        'invoice_no' => $invoice_no,
        'grand_total' => $grand_total,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'tax_enabled' => $tax_enabled,
        'discount' => $discount_amount,
        'points_used' => $points_used,
        'points_discount' => $points_discount,
        'payment_method' => $payment_method,
        'receipt_image' => $receipt_path,
        'status' => $status,
        'is_paid' => false,
        'message' => 'تم إنشاء الطلب بنجاح! رقم الفاتورة: ' . $invoice_no . ' (آجل)'
    ]);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}