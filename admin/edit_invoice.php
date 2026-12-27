<?php
/**
 * تعديل فاتورة المبيعات - شركة نقطة تطوير
 * المسار: admin/edit_invoice.php
 * ✅ تسجيل النشاطات (تعديل فاتورة مبيعات)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$currency_name = getCurrencySymbol();

if ($id == 0) {
    header('Location: invoices_review.php?type=sales');
    exit;
}

// جلب بيانات الفاتورة
$stmt = $pdo->prepare("
    SELECT i.*, c.name as customer_name 
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id
    WHERE i.id = ?
");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    header('Location: invoices_review.php?type=sales');
    exit;
}

// جلب تفاصيل الفاتورة
$stmt = $pdo->prepare("
    SELECT ii.*, p.name as product_name, p.sku
    FROM invoice_items ii
    LEFT JOIN products p ON ii.product_id = p.id
    WHERE ii.invoice_id = ?
");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

// جلب العملاء والمنتجات
$customers = $pdo->query("SELECT id, name FROM customers ORDER BY name ASC")->fetchAll();
$products = $pdo->query("SELECT id, name, price FROM products ORDER BY name ASC")->fetchAll();

// ✅ جلب طرق الدفع من قاعدة البيانات
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

// جلب إعدادات الضريبة
$tax_rate = 15;
$tax_enabled_default = false;
try {
    $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'tax_rate'");
    $tax_rate = floatval($stmt->fetchColumn()) ?: 15;
    
    $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'tax_enabled_default'");
    $tax_enabled_default = intval($stmt->fetchColumn()) == 1;
} catch (Exception $e) {
    $tax_rate = 15;
    $tax_enabled_default = false;
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// معالجة التعديل - مع منع تعديل المبلغ المدفوع
$update_success = false;
$update_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $pdo->beginTransaction();
        
        // ✅ حفظ القيم القديمة (لن نغير المبلغ المدفوع)
        $old_paid = floatval($invoice['paid_amount']);
        $old_payment_method = $invoice['payment_method'] ?? 'cash';
        $old_payment_id = is_numeric($old_payment_method) ? intval($old_payment_method) : 1;
        $old_customer_id = $invoice['customer_id'];
        $old_notes = $invoice['notes'];
        
        // ✅ جلب البيانات القديمة لتسجيل النشاط
        $old_invoice_data = $invoice;
        
        $customer_id = $_POST['customer_id'] ?: null;
        $notes = $_POST['notes'];
        
        // ============================================
        // 🔒 منع تعديل المبلغ المدفوع - استخدام القيمة القديمة
        // ============================================
        $new_paid = $old_paid; // ✅ القيمة القديمة لا تتغير
        
        $discount_percent = isset($_POST['discount_percent']) ? floatval($_POST['discount_percent']) : 0;
        $discount_amount = isset($_POST['discount_amount']) ? floatval($_POST['discount_amount']) : 0;
        $points_used = isset($_POST['points_used']) ? intval($_POST['points_used']) : 0;
        $points_discount = $points_used * 0.10;
        
        // جلب حالة الضريبة من النموذج
        $tax_enabled = isset($_POST['tax_enabled']) ? 1 : 0;
        
        $product_ids = $_POST['product_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $prices = $_POST['price'] ?? [];
        
        // حساب الإجماليات
        $subtotal = 0;
        foreach ($product_ids as $index => $product_id) {
            if ($product_id > 0) {
                $subtotal += floatval($prices[$index]) * intval($quantities[$index]);
            }
        }
        $subtotal = round($subtotal, 2);
        
        // حساب الخصومات
        $discount_from_percent = ($subtotal * $discount_percent / 100);
        $total_discount = round($discount_from_percent + $discount_amount + $points_discount, 2);
        if ($total_discount > $subtotal) {
            $total_discount = $subtotal;
        }
        
        $after_discount = round($subtotal - $total_discount, 2);
        
        // حساب الضريبة فقط إذا كانت مفعلة
        $tax = $tax_enabled ? round($after_discount * ($tax_rate / 100), 2) : 0;
        $grand_total = round($after_discount + $tax, 2);
        
        // ✅ المبلغ المدفوع يبقى كما هو (old_paid)
        // ولكن نتأكد من أنه لا يتجاوز الإجمالي الجديد
        $new_paid = min($old_paid, $grand_total);
        $remaining = round($grand_total - $new_paid, 2);
        
        // تحديد الحالة
        $status = $remaining <= 0.01 ? 'paid' : ($new_paid > 0 ? 'partial' : 'pending');
        
        // ✅ تحديث الفاتورة (بدون تغيير المبلغ المدفوع)
        $stmt = $pdo->prepare("
            UPDATE invoices SET 
                customer_id = ?,
                subtotal = ?,
                discount_percent = ?,
                discount_amount = ?,
                points_used = ?,
                points_discount = ?,
                tax = ?,
                tax_enabled = ?,
                grand_total = ?,
                -- 🔒 المبلغ المدفوع لا يتغير
                payment_method = ?,
                payment_method_id = ?,
                notes = ?,
                status = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $customer_id,
            $subtotal,
            $discount_percent,
            $discount_amount,
            $points_used,
            $points_discount,
            $tax,
            $tax_enabled,
            $grand_total,
            $old_payment_method,
            $old_payment_id,
            $notes,
            $status,
            $id
        ]);
        
        // ============================================
        // ⚠️ ملاحظة: لا نقوم بتحديث الرصيد لأن المبلغ المدفوع لم يتغير
        // ============================================
        
        // ============================================
        // ✅ حذف تفاصيل الفاتورة القديمة
        // ============================================
        $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id = ?")->execute([$id]);
        
        // ✅ إعادة إضافة المنتجات
        foreach ($product_ids as $index => $product_id) {
            if ($product_id > 0) {
                $price = floatval($prices[$index]);
                $quantity = intval($quantities[$index]);
                $item_subtotal = round($price * $quantity, 2);
                
                $stmt = $pdo->prepare("
                    INSERT INTO invoice_items (invoice_id, product_id, quantity, price, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$id, $product_id, $quantity, $price, $item_subtotal]);
            }
        }
        
        // ✅ تحديث نقاط العميل
        if ($customer_id && $status == 'paid') {
            // حذف نقاط العميل القديمة
            $pdo->prepare("DELETE FROM points_log WHERE reference_id = ? AND reference_type = 'invoice'")->execute([$id]);
            
            // خصم النقاط المستخدمة
            if ($points_used > 0) {
                $stmt = $pdo->prepare("UPDATE customers SET points = points - ? WHERE id = ?");
                $stmt->execute([$points_used, $customer_id]);
                
                $stmt = $pdo->prepare("
                    INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                    VALUES (?, ?, 'used', ?, 'invoice', ?, ?)
                ");
                $stmt->execute([$customer_id, -$points_used, $id, 'خصم نقاط من فاتورة ' . $invoice['invoice_no'], $_SESSION['user_id']]);
            }
            
            // إضافة نقاط جديدة
            if ($new_paid > 0) {
                $points_per_pound = 1;
                $earned_points = floor($new_paid * $points_per_pound);
                if ($earned_points > 0) {
                    $stmt = $pdo->prepare("UPDATE customers SET points = points + ? WHERE id = ?");
                    $stmt->execute([$earned_points, $customer_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO points_log (customer_id, points, type, reference_id, reference_type, notes, created_by) 
                        VALUES (?, ?, 'earned', ?, 'invoice', ?, ?)
                    ");
                    $stmt->execute([$customer_id, $earned_points, $id, 'نقاط مكتسبة من فاتورة ' . $invoice['invoice_no'], $_SESSION['user_id']]);
                }
            }
        }
        
        // ✅ تسجيل نشاط التعديل
        logActivity($pdo, 'edit', 'sales_invoice', $id, $invoice['invoice_no'], json_encode($old_invoice_data), json_encode($_POST), 'تم تعديل فاتورة مبيعات');
        
        $pdo->commit();
        $update_success = true;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $update_error = '❌ حدث خطأ: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل فاتورة - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .edit-container { padding: 20px; max-width: 950px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .edit-item { display: flex; align-items: center; gap: 10px; padding: 10px; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; }
        .edit-item select { flex: 1; min-width: 120px; padding: 6px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-input); color: var(--text-primary); }
        .edit-item input { width: 80px; padding: 6px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-input); color: var(--text-primary); }
        .edit-item .subtotal { font-weight: bold; color: #28a745; min-width: 80px; }
        .total-display { font-size: 20px; font-weight: bold; color: #28a745; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .discounts-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 12px;
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            margin: 10px 0;
        }
        .discount-item { display: flex; flex-direction: column; gap: 4px; }
        .discount-item label { font-size: 12px; font-weight: 600; color: var(--text-secondary); display: flex; align-items: center; gap: 5px; }
        .discount-item .input-wrapper {
            display: flex;
            align-items: center;
            background: var(--bg-input);
            border: 2px solid var(--border-color);
            border-radius: 6px;
            transition: all 0.3s;
            overflow: hidden;
        }
        .discount-item .input-wrapper:focus-within {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(26,26,46,0.08);
        }
        .discount-item .input-wrapper .prefix {
            padding: 0 10px;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-muted);
            background: var(--bg-hover);
            height: 38px;
            display: flex;
            align-items: center;
            border-left: 2px solid var(--border-color);
            min-width: 32px;
            justify-content: center;
        }
        .discount-item .input-wrapper input {
            width: 100%;
            padding: 8px 10px;
            border: none;
            background: transparent;
            color: var(--text-primary);
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            outline: none;
            height: 38px;
        }
        .discount-item .input-wrapper .suffix {
            padding: 0 10px;
            font-size: 12px;
            color: var(--text-muted);
            background: var(--bg-hover);
            height: 38px;
            display: flex;
            align-items: center;
            border-right: 2px solid var(--border-color);
        }
        .discount-item .info-text { font-size: 10px; color: var(--text-muted); margin-top: 2px; }
        .discount-item .info-text .highlight { color: #f7971e; font-weight: 600; }
        .tax-toggle { 
            display: flex; 
            align-items: center; 
            gap: 12px; 
            padding: 10px 15px;
            background: var(--bg-secondary);
            border-radius: 8px;
            border: 1px solid var(--border-color);
            margin: 10px 0;
        }
        .tax-toggle input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary-color); }
        .tax-toggle label { font-size: 14px; color: var(--text-secondary); cursor: pointer; font-weight: 600; }
        .tax-toggle .tax-rate-badge { background: var(--primary-color); color: #fff; padding: 2px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        
        /* 🔒 رسالة تأكيد منع تعديل المبلغ */
        .paid-locked {
            background: #fff3cd;
            padding: 12px 15px;
            border-radius: 8px;
            border: 1px solid #ffc107;
            color: #856404;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        .paid-locked i { font-size: 20px; color: #f7971e; }
        .paid-locked .amount {
            font-weight: bold;
            color: #dc3545;
            font-size: 18px;
        }
        .paid-display-box {
            background: #e9ecef;
            padding: 10px 15px;
            border-radius: 8px;
            border: 2px solid #6c757d;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .paid-display-box .label {
            font-weight: bold;
            color: #495057;
        }
        .paid-display-box .value {
            font-size: 22px;
            font-weight: bold;
            color: #28a745;
        }
        .paid-display-box .lock-icon {
            color: #f7971e;
            font-size: 20px;
        }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-header h3 { margin: 0; color: var(--text-primary); }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .discounts-grid { grid-template-columns: 1fr; gap: 8px; }
            .edit-item { flex-direction: column; align-items: stretch; } 
            .edit-item input { width: 100%; }
            .discount-item .input-wrapper input { text-align: center; }
            .paid-display-box { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="edit-container">
            <h2><i class="fas fa-edit"></i> تعديل فاتورة: <?php echo $invoice['invoice_no']; ?></h2>
            
            <?php if ($update_error): ?>
                <div class="alert alert-danger"><?php echo $update_error; ?></div>
            <?php endif; ?>
            
            <?php if ($update_success): ?>
                <div class="alert alert-success">✅ تم تحديث الفاتورة بنجاح!</div>
            <?php endif; ?>
            
            <!-- 🔒 رسالة منع تعديل المبلغ -->
            <div class="paid-locked">
                <i class="fas fa-lock"></i>
                <div>
                    <strong>🔒 المبلغ المدفوع لهذه الفاتوره :</strong>
                    هو 
                    <span class="amount"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                    يجب إنشاء سند قبض اذا كان العميل باقي عليه مبالغ من حساب الفاتوره.
                </div>
            </div>
            
            <form method="POST" id="editForm">
                <div class="card">
                    <div class="card-title">
                        📋 بيانات الفاتورة
                        <a href="invoices_review.php?type=sales" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> رجوع</a>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>👤 العميل</label>
                            <div style="display:flex;gap:8px;align-items:center;">
                                <select name="customer_id" id="customerId" style="flex:1;">
                                    <option value="">-- بدون عميل --</option>
                                    <?php foreach ($customers as $c): ?>
                                        <option value="<?php echo $c['id']; ?>" <?php echo ($invoice['customer_id'] == $c['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($c['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-info btn-sm" onclick="openAddCustomerModal()" title="إضافة عميل جديد">
                                    <i class="fas fa-user-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>🏦 طريقة الدفع</label>
                            <select name="payment_method" id="paymentMethod">
                                <?php foreach ($paymentMethods as $pm): ?>
                                    <option value="<?php echo $pm['id']; ?>" <?php echo ($invoice['payment_method_id'] == $pm['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($pm['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="info-text" style="color:#856404;"></small>
                        </div>
                    </div>
                    
                    <!-- 🔒 عرض المبلغ المدفوع بشكل ثابت -->
                    <div class="paid-display-box">
                        <div>
                            <span class="label"><i class="fas fa-lock lock-icon"></i> 💳 المبلغ المدفوع</span>
                        </div>
                        <div>
                            <span class="value"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                        </div>
                    </div>
                    
                    <div class="discounts-grid">
                        <div class="discount-item">
                            <label>🏷️ خصم %</label>
                            <div class="input-wrapper">
                                <input type="number" name="discount_percent" id="discountPercent" step="0.5" min="0" max="100" value="<?php echo $invoice['discount_percent'] ?? 0; ?>" oninput="updateTotal()">
                                <span class="suffix">%</span>
                            </div>
                            <div class="info-text">نسبة مئوية من الإجمالي</div>
                        </div>
                        <div class="discount-item">
                            <label>💰 خصم مبلغ</label>
                            <div class="input-wrapper">
                                <span class="prefix"><?php echo $currency_name; ?></span>
                                <input type="number" name="discount_amount" id="discountAmount" step="0.5" min="0" value="<?php echo $invoice['discount_amount'] ?? 0; ?>" oninput="updateTotal()">
                            </div>
                            <div class="info-text">خصم مبلغ ثابت</div>
                        </div>
                        <div class="discount-item">
                            <label>⭐ نقاط مستخدمة</label>
                            <div class="input-wrapper">
                                <input type="number" name="points_used" id="pointsUsed" step="1" min="0" value="<?php echo $invoice['points_used'] ?? 0; ?>" oninput="updateTotal()">
                                <span class="suffix">نقطة</span>
                            </div>
                            <div class="info-text">قيمة النقطة: <span class="highlight">0.10 <?php echo $currency_name; ?></span></div>
                        </div>
                    </div>
                    
                    <div class="tax-toggle">
                        <input type="checkbox" id="taxToggle" name="tax_enabled" value="1" <?php echo ($invoice['tax_enabled'] ?? 0) == 1 ? 'checked' : ''; ?> onchange="updateTotal()">
                        <label for="taxToggle">📊 إضافة الضريبة</label>
                        <span class="tax-rate-badge"><?php echo $tax_rate; ?>%</span>
                    </div>
                    
                    <div class="form-group">
                        <label>📝 ملاحظات</label>
                        <textarea name="notes" id="notes" rows="2" placeholder="ملاحظات على الفاتورة..."><?php echo htmlspecialchars($invoice['notes']); ?></textarea>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">
                        🛒 منتجات الفاتورة
                        <button type="button" class="btn btn-primary btn-sm" onclick="addRow()">
                            <i class="fas fa-plus"></i> إضافة منتج
                        </button>
                    </div>
                    
                    <div id="itemsContainer">
                        <?php if (count($items) > 0): ?>
                            <?php foreach ($items as $index => $item): ?>
                                <div class="edit-item">
                                    <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                                        <option value="">-- اختر منتج --</option>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>" <?php echo ($item['product_id'] == $p['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" name="price[]" class="item-price" step="0.01" value="<?php echo $item['price']; ?>" oninput="updateRowTotal(this)">
                                    <input type="number" name="quantity[]" class="item-qty" value="<?php echo $item['quantity']; ?>" min="1" oninput="updateRowTotal(this)">
                                    <span class="subtotal"><?php echo number_format($item['subtotal'], 2) . ' ' . $currency_name; ?></span>
                                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">✕</button>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="edit-item">
                                <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                                    <option value="">-- اختر منتج --</option>
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>">
                                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" name="price[]" class="item-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                                <input type="number" name="quantity[]" class="item-qty" value="1" min="1" oninput="updateRowTotal(this)">
                                <span class="subtotal"><?php echo '0.00 ' . $currency_name; ?></span>
                                <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">✕</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">💰 إجمالي الفاتورة</div>
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                        <div>
                            <div style="font-size:14px;color:var(--text-muted);">المجموع الفرعي</div>
                            <div class="total-display" id="subtotalDisplay"><?php echo number_format($invoice['subtotal'], 2) . ' ' . $currency_name; ?></div>
                            <div style="font-size:13px;color:var(--text-muted);">
                                الخصم: <span id="discountDisplay" style="color:#dc3545;">- <?php echo number_format(($invoice['subtotal'] * ($invoice['discount_percent'] ?? 0) / 100) + ($invoice['discount_amount'] ?? 0) + ($invoice['points_discount'] ?? 0), 2) . ' ' . $currency_name; ?></span>
                            </div>
                            <div style="font-size:13px;color:var(--text-muted);">
                                الضريبة: <span id="taxDisplay"><?php echo number_format($invoice['tax'], 2) . ' ' . $currency_name; ?></span>
                                <?php if (($invoice['tax_enabled'] ?? 0) == 0): ?>
                                    <span style="color:#999;font-size:11px;">(غير مفعلة)</span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size:16px;font-weight:bold;color:#28a745;margin-top:3px;">
                                الإجمالي: <span id="totalDisplay"><?php echo number_format($invoice['grand_total'], 2) . ' ' . $currency_name; ?></span>
                            </div>
                            <div style="font-size:13px;color:var(--text-muted);margin-top:3px;">
                                🔒 المدفوع: <span id="paidDisplay" style="color:#f7971e;font-weight:bold;"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                                | المتبقي: <span id="remainingDisplay"><?php echo number_format($invoice['grand_total'] - $invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                            </div>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-success" onclick="return validateForm()"><i class="fas fa-save"></i> تحديث الفاتورة</button>
                            <a href="invoices_review.php?type=sales" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                        </div>
                    </div>
                    <input type="hidden" name="subtotal" id="subtotalInput" value="<?php echo $invoice['subtotal']; ?>">
                    <input type="hidden" name="grand_total" id="grandTotalInput" value="<?php echo $invoice['grand_total']; ?>">
                    <input type="hidden" name="paid_amount" id="paidAmountHidden" value="<?php echo $invoice['paid_amount']; ?>">
                </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال إضافة عميل جديد ===== -->
    <div class="modal" id="addCustomerModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> إضافة عميل جديد</h3>
                <button class="modal-close" onclick="closeAddCustomerModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>اسم العميل *</label>
                    <input type="text" id="newCustomerName" placeholder="اسم العميل">
                </div>
                <div class="form-group">
                    <label>رقم الهاتف</label>
                    <input type="text" id="newCustomerPhone" placeholder="رقم الهاتف">
                </div>
                <div class="form-group">
                    <label>البريد الإلكتروني</label>
                    <input type="email" id="newCustomerEmail" placeholder="البريد الإلكتروني">
                </div>
                <div class="form-group">
                    <label>العنوان</label>
                    <textarea id="newCustomerAddress" rows="2" placeholder="العنوان"></textarea>
                </div>
                <div style="display:flex;gap:10px;margin-top:15px;">
                    <button type="button" class="btn btn-success" style="flex:1;" onclick="saveNewCustomer()"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddCustomerModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currency = '<?php echo $currency_name; ?>';
        let taxRate = <?php echo $tax_rate; ?>;
        
        function openAddCustomerModal() {
            document.getElementById('newCustomerName').value = '';
            document.getElementById('newCustomerPhone').value = '';
            document.getElementById('newCustomerEmail').value = '';
            document.getElementById('newCustomerAddress').value = '';
            document.getElementById('addCustomerModal').classList.add('active');
            document.getElementById('addCustomerModal').style.display = 'flex';
            document.getElementById('newCustomerName').focus();
        }
        
        function closeAddCustomerModal() {
            document.getElementById('addCustomerModal').classList.remove('active');
            document.getElementById('addCustomerModal').style.display = 'none';
        }
        
        function saveNewCustomer() {
            const name = document.getElementById('newCustomerName').value.trim();
            const phone = document.getElementById('newCustomerPhone').value.trim();
            const email = document.getElementById('newCustomerEmail').value.trim();
            const address = document.getElementById('newCustomerAddress').value.trim();
            
            if (!name) {
                showToast('❌ الرجاء إدخال اسم العميل', 'error');
                return;
            }
            
            fetch('edit_invoice.php?action=add_customer_ajax&name=' + encodeURIComponent(name) + 
                  '&phone=' + encodeURIComponent(phone) + 
                  '&email=' + encodeURIComponent(email) + 
                  '&address=' + encodeURIComponent(address))
                .then(r => r.json())
                .then(result => {
                    if (result.success) {
                        showToast('✅ ' + result.message, 'success');
                        const select = document.getElementById('customerId');
                        const option = document.createElement('option');
                        option.value = result.id;
                        option.textContent = result.name;
                        select.appendChild(option);
                        select.value = result.id;
                        closeAddCustomerModal();
                    } else {
                        showToast('❌ ' + result.message, 'error');
                    }
                })
                .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        }
        
        function validateForm() {
            const rows = document.querySelectorAll('.edit-item');
            let hasProducts = false;
            
            rows.forEach(row => {
                const select = row.querySelector('.product-select');
                if (select && select.value) {
                    hasProducts = true;
                }
            });
            
            if (!hasProducts) {
                showToast('❌ الرجاء إضافة منتج واحد على الأقل', 'error');
                return false;
            }
            return true;
        }
        
        function updateRowTotal(element) {
            const row = element.closest('.edit-item');
            const price = parseFloat(row.querySelector('.item-price').value) || 0;
            const qty = parseInt(row.querySelector('.item-qty').value) || 0;
            const subtotal = price * qty;
            row.querySelector('.subtotal').textContent = subtotal.toFixed(2) + ' ' + currency;
            updateTotal();
        }
        
        function updateTotal() {
            const rows = document.querySelectorAll('.edit-item');
            let subtotal = 0;
            rows.forEach(row => {
                const text = row.querySelector('.subtotal').textContent;
                const rowSubtotal = parseFloat(text.replace(/[^\d.]/g, '')) || 0;
                subtotal += rowSubtotal;
            });
            
            let discountPercent = parseFloat(document.getElementById('discountPercent').value) || 0;
            let discountAmount = parseFloat(document.getElementById('discountAmount').value) || 0;
            let pointsUsed = parseInt(document.getElementById('pointsUsed').value) || 0;
            let pointsDiscount = pointsUsed * 0.10;
            
            let discountFromPercent = (subtotal * discountPercent / 100);
            let totalDiscount = discountFromPercent + discountAmount + pointsDiscount;
            if (totalDiscount > subtotal) totalDiscount = subtotal;
            let afterDiscount = subtotal - totalDiscount;
            
            let taxEnabled = document.getElementById('taxToggle').checked;
            let tax = taxEnabled ? (afterDiscount * taxRate / 100) : 0;
            let grandTotal = afterDiscount + tax;
            
            // 🔒 المبلغ المدفوع من hidden (القيمة القديمة)
            const paid = parseFloat(document.getElementById('paidAmountHidden').value) || 0;
            const remaining = Math.max(0, grandTotal - paid);
            
            document.getElementById('subtotalDisplay').textContent = subtotal.toFixed(2) + ' ' + currency;
            document.getElementById('discountDisplay').textContent = '- ' + totalDiscount.toFixed(2) + ' ' + currency;
            document.getElementById('taxDisplay').textContent = tax.toFixed(2) + ' ' + currency;
            document.getElementById('totalDisplay').textContent = grandTotal.toFixed(2) + ' ' + currency;
            document.getElementById('paidDisplay').textContent = paid.toFixed(2) + ' ' + currency;
            document.getElementById('remainingDisplay').textContent = remaining.toFixed(2) + ' ' + currency;
            document.getElementById('subtotalInput').value = subtotal.toFixed(2);
            document.getElementById('grandTotalInput').value = grandTotal.toFixed(2);
        }
        
        function addRow() {
            const container = document.getElementById('itemsContainer');
            const row = document.createElement('div');
            row.className = 'edit-item';
            row.innerHTML = `
                <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                    <option value="">-- اختر منتج --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>">
                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="price[]" class="item-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                <input type="number" name="quantity[]" class="item-qty" value="1" min="1" oninput="updateRowTotal(this)">
                <span class="subtotal">0.00 <?php echo $currency; ?></span>
                <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">✕</button>
            `;
            container.appendChild(row);
        }
        
        function removeRow(element) {
            const rows = document.querySelectorAll('.edit-item');
            if (rows.length > 1) {
                element.closest('.edit-item').remove();
                updateTotal();
            } else {
                showToast('❌ لا يمكن حذف الصف الأخير', 'error');
            }
        }
        
        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('product-select')) {
                const option = e.target.options[e.target.selectedIndex];
                const row = e.target.closest('.edit-item');
                row.querySelector('.item-price').value = option.dataset.price || 0;
                updateRowTotal(e.target);
            }
        });
        
        document.addEventListener('DOMContentLoaded', function() {
            updateTotal();
            
            <?php if ($update_success): ?>
                showToast('✅ تم تحديث الفاتورة بنجاح!', 'success', 4000);
                setTimeout(function() {
                    window.location.href = 'invoices_review.php?type=sales&msg=updated';
                }, 4000);
            <?php endif; ?>
        });
        
        function showToast(message, type = 'success', duration = 4000) {
            const container = document.getElementById('toast-container');
            if (!container) {
                const newContainer = document.createElement('div');
                newContainer.id = 'toast-container';
                document.body.appendChild(newContainer);
            }
            
            const toastContainer = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast-message ' + type;
            
            const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
            
            toast.innerHTML = `
                <span class="icon">${icons[type] || '✅'}</span>
                <span style="flex:1;">${message}</span>
                <button class="close-btn" onclick="this.parentElement.remove()">✕</button>
            `;
            
            toastContainer.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.4s ease';
                setTimeout(() => toast.remove(), 400);
            }, duration);
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('addCustomerModal');
            if (event.target === modal) { closeAddCustomerModal(); }
        }
    </script>
</body>
</html>