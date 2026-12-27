<?php
/**
 * إضافه فاتورة شراء جديدة مع ضريبة اختيارية وإضافة مورد جديد
 * المسار: admin/add_purchase.php
 * ✅ تسجيل النشاطات (إضافة فاتورة شراء)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();
$products = $pdo->query("SELECT id, name, cost, price FROM products ORDER BY name ASC")->fetchAll();
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

// جلب الأقسام للقائمة المنسدلة
$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();
$tax_rate = 15;

function generateUniqueBarcode($pdo) {
    $stmt = $pdo->query("SELECT barcode FROM products WHERE barcode REGEXP '^[0-9]+$' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch();
    if ($last && !empty($last['barcode']) && is_numeric($last['barcode'])) {
        $num = intval($last['barcode']) + 1;
    } else {
        $num = 1;
    }
    return str_pad($num, 6, '0', STR_PAD_LEFT);
}

if (isset($_GET['action']) && $_GET['action'] == 'add_supplier_ajax') {
    $name = trim($_GET['name'] ?? '');
    $phone = trim($_GET['phone'] ?? '');
    $email = trim($_GET['email'] ?? '');
    $address = trim($_GET['address'] ?? '');
    if (empty($name)) {
        echo json_encode(['success' => false, 'message' => 'الاسم مطلوب']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("INSERT INTO suppliers (name, phone, email, address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$name, $phone, $email, $address]);
        $id = $pdo->lastInsertId();
        
        // ✅ تسجيل نشاط إضافة المورد
        logActivity($pdo, 'add', 'supplier', $id, $name, null, json_encode(['name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address]), 'تم إضافة مورد جديد من خلال فاتورة الشراء');
        
        echo json_encode(['success' => true, 'id' => $id, 'name' => $name, 'message' => 'تم إضافة المورد بنجاح']);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

if (isset($_GET['action']) && $_GET['action'] == 'save_purchase') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || !isset($data['items']) || count($data['items']) == 0) {
        echo json_encode(['success' => false, 'message' => 'لا توجد منتجات']);
        exit;
    }
    try {
        $pdo->beginTransaction();
        $invoice_no = generateInvoiceNo('PUR');
        $user_id = $_SESSION['user_id'];
        $supplier_id = isset($data['supplier_id']) ? intval($data['supplier_id']) : null;
        if (!$supplier_id) {
            throw new Exception('الرجاء اختيار المورد');
        }
        $final_items = [];
        $product_id_map = [];
        foreach ($data['items'] as $item) {
            $product_id = $item['id'];
            $purchase_price = floatval($item['purchase_price']);
            $selling_price = floatval($item['selling_price']);
            $quantity = intval($item['quantity']);
            $isNew = isset($item['isNew']) && $item['isNew'] === true;
            if ($isNew || strpos($product_id, 'new_') === 0) {
                $name = trim($item['name'] ?? 'منتج جديد');
                $barcode = isset($item['barcode']) && !empty($item['barcode']) ? trim($item['barcode']) : generateUniqueBarcode($pdo);
                $category_id = isset($item['category_id']) ? intval($item['category_id']) : 1;
                $initial_quantity = $quantity;
                $sku = 'PRD-' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
                $stmt = $pdo->prepare("INSERT INTO products (name, sku, barcode, cost, price, category_id, quantity) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $sku, $barcode, $purchase_price, $selling_price, $category_id, $initial_quantity]);
                $real_product_id = $pdo->lastInsertId();
                $product_id_map[$product_id] = $real_product_id;
                $product_id = $real_product_id;
            } else {
                $product_id = intval($product_id);
                $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$quantity, $product_id]);
                $stmt = $pdo->prepare("UPDATE products SET cost = ?, price = ? WHERE id = ?");
                $stmt->execute([$purchase_price, $selling_price, $product_id]);
            }
            $final_items[] = [
                'product_id' => $product_id,
                'purchase_price' => $purchase_price,
                'selling_price' => $selling_price,
                'quantity' => $quantity
            ];
        }
        $subtotal = 0;
        foreach ($final_items as $item) {
            $subtotal += $item['purchase_price'] * $item['quantity'];
        }
        $subtotal = round($subtotal, 2);
        $tax_enabled = isset($data['tax_enabled']) ? intval($data['tax_enabled']) : 0;
        $tax = $tax_enabled ? round($subtotal * 0.15, 2) : 0;
        $grand_total = round($subtotal + $tax, 2);
        $paid = isset($data['paid']) ? floatval($data['paid']) : 0;
        $paid = min($paid, $grand_total);
        $remaining = round($grand_total - $paid, 2);
        $payment_status = isset($data['payment_status']) ? $data['payment_status'] : 'unpaid';
        if ($remaining <= 0.01) {
            $payment_status = 'paid';
        } elseif ($paid > 0 && $remaining > 0.01) {
            $payment_status = 'partial';
        } else {
            $payment_status = 'unpaid';
        }
        $payment_method = isset($data['payment_method']) ? $data['payment_method'] : 'cash';
        $notes = isset($data['notes']) ? $data['notes'] : '';
        
        // ✅ حفظ فاتورة الشراء
        $stmt = $pdo->prepare("INSERT INTO purchase_invoices (invoice_no, supplier_id, user_id, total, tax, tax_enabled, grand_total, paid_amount, remaining_amount, payment_status, payment_method, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')");
        $stmt->execute([$invoice_no, $supplier_id, $user_id, $subtotal, $tax, $tax_enabled, $grand_total, $paid, $remaining, $payment_status, $payment_method, $notes]);
        $invoice_id = $pdo->lastInsertId();
        
        // ✅ جلب اسم المورد للتسجيل
        $stmt = $pdo->prepare("SELECT name FROM suppliers WHERE id = ?");
        $stmt->execute([$supplier_id]);
        $supplier_name = $stmt->fetchColumn();
        
        // ✅ تسجيل نشاط إضافة فاتورة شراء
        logActivity($pdo, 'add', 'purchase_invoice', $invoice_id, $invoice_no, null, json_encode(['supplier' => $supplier_name, 'total' => $grand_total, 'items' => count($final_items)]), 'تم إضافة فاتورة شراء جديدة');
        
        // ✅ حفظ تفاصيل المنتجات
        foreach ($final_items as $item) {
            $subtotal_item = round($item['purchase_price'] * $item['quantity'], 2);
            $stmt = $pdo->prepare("INSERT INTO purchase_invoice_items (purchase_invoice_id, product_id, purchase_price, selling_price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$invoice_id, $item['product_id'], $item['purchase_price'], $item['selling_price'], $item['quantity'], $subtotal_item]);
        }
        
        // ✅ ===== تسجيل سند الصرف (المدفوعات) =====
        if ($paid > 0) {
            $voucher_no = generateVoucherNo('PAY');
            
            // ✅ معالجة طريقة الدفع بشكل صحيح
            $payment_method_id = 1; // افتراضي (كاش)
            
            if (!empty($payment_method)) {
                // التحقق إذا كان $payment_method هو ID أم اسم
                if (is_numeric($payment_method)) {
                    // إذا كان رقمياً، استخدمه مباشرة كـ ID
                    $payment_method_id = intval($payment_method);
                } else {
                    // إذا كان نصياً (اسم)، استخدم المصفوفة للتحويل
                    $method_map = ['cash' => 1, 'instapay' => 2, 'vodafone' => 3, 'bank' => 4];
                    $payment_method_id = isset($method_map[strtolower($payment_method)]) ? $method_map[strtolower($payment_method)] : 1;
                }
            }
            
            // ✅ التحقق من صحة الـ ID في قاعدة البيانات
            $stmt = $pdo->prepare("SELECT id FROM payment_methods WHERE id = ?");
            $stmt->execute([$payment_method_id]);
            if (!$stmt->fetch()) {
                $payment_method_id = 1; // كاش افتراضي
            }
            
            // ✅ إضافة سند الصرف
            $stmt = $pdo->prepare("INSERT INTO payment_vouchers (voucher_no, supplier_id, amount, payment_method_id, notes, date, created_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'completed')");
            $stmt->execute([$voucher_no, $supplier_id, $paid, $payment_method_id, 'سداد فاتورة شراء ' . $invoice_no . ' - المبلغ: ' . number_format($paid, 2), date('Y-m-d'), $user_id]);
            
            // ✅ تحديث رصيد طريقة الدفع (إذا كان الرصيد غير موجود، يتم إنشاؤه بالقيمة السالبة)
            $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance - ?");
            $stmt->execute([$payment_method_id, -$paid, $paid]);
            
            // ✅ تسجيل حركة الدفع
            $stmt = $pdo->prepare("INSERT INTO payment_transactions (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) VALUES (?, ?, 'withdraw', 'purchase_invoice', ?, ?, ?)");
            $stmt->execute([$payment_method_id, $paid, $invoice_id, 'صرف من فاتورة شراء ' . $invoice_no, $user_id]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'invoice_no' => $invoice_no, 'invoice_id' => $invoice_id, 'subtotal' => $subtotal, 'tax' => $tax, 'grand_total' => $grand_total, 'paid' => $paid, 'remaining' => $remaining, 'payment_status' => $payment_status, 'message' => 'تم حفظ فاتورة الشراء بنجاح']);
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => 'حدث خطأ: ' . $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة فاتورة شراء - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .purchase-container { padding: 20px; max-width: 950px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .purchase-item { display: flex; align-items: center; gap: 10px; padding: 10px; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; background: var(--bg-card); border-radius: 6px; margin-bottom: 4px; }
        .purchase-item.item-new { border-right: 4px solid #17a2b8; background: #f0f8ff; }
        .purchase-item span { flex: 1; min-width: 80px; }
        .total-display { font-size: 20px; font-weight: bold; color: #28a745; }
        .remaining-display { font-size: 16px; font-weight: bold; color: #dc3545; margin-top: 5px; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); max-height: 90vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-header h3 { margin: 0; color: var(--text-primary); }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .info-text { color: var(--text-muted); font-size: 13px; margin-top: 3px; }
        .tax-toggle { display: flex; align-items: center; gap: 10px; padding: 8px 0; }
        .tax-toggle input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
        .tax-toggle label { font-weight: bold; color: var(--text-secondary); cursor: pointer; }
        .barcode-auto { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .barcode-auto .badge { background: #17a2b8; color: #fff; padding: 2px 8px; border-radius: 4px; font-size: 10px; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .btn { width: 100%; justify-content: center; } .purchase-item { flex-direction: column; align-items: stretch; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="purchase-container">
            <h2><i class="fas fa-plus"></i> إضافة فاتورة شراء</h2>
            
            <div class="card">
                <div class="card-title">
                    📋 بيانات الفاتورة
                    <a href="purchases.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> رجوع</a>
                </div>
                <form method="POST" id="purchaseForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label>المورد *</label>
                            <div style="display:flex;gap:8px;align-items:center;">
                                <select name="supplier_id" id="supplierId" required style="flex:1;">
                                    <option value="">-- اختر مورد --</option>
                                    <?php foreach ($suppliers as $s): ?>
                                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-info btn-sm" onclick="openAddSupplierModal()" title="إضافة مورد جديد">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>التاريخ</label>
                            <input type="date" name="date" id="purchaseDate" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>حالة السداد</label>
                            <select name="payment_status" id="paymentStatus">
                                <option value="unpaid">❌ غير مدفوعة</option>
                                <option value="paid">✅ مدفوعة</option>
                                <option value="partial">⏳ مدفوع جزئياً</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>طريقة الدفع</label>
                            <select name="payment_method" id="paymentMethod">
                                <option value="">-- اختر --</option>
                                <?php foreach ($paymentMethods as $pm): ?>
                                    <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>💰 المبلغ المسدد</label>
                            <input type="number" name="paid_amount" id="paidAmount" step="0.01" value="0" oninput="updateTotals()">
                            <small class="info-text">المبلغ الذي تم دفعه للمورد</small>
                        </div>
                        <div class="form-group">
                            <label>📊 المبلغ المتبقي</label>
                            <div class="remaining-display" id="remainingDisplay">0.00 <?php echo $currency_name; ?></div>
                            <small class="info-text">المبلغ المتبقي على المورد</small>
                        </div>
                    </div>
                    
                    <div class="tax-toggle">
                        <input type="checkbox" id="taxToggle" onchange="updateTotals()">
                        <label for="taxToggle">📊 إضافة الضريبة (<?php echo $tax_rate; ?>%)</label>
                    </div>
                    
                    <div class="form-group">
                        <label>📝 ملاحظات</label>
                        <textarea name="notes" id="purchaseNotes" rows="2" placeholder="ملاحظات على الفاتورة..."></textarea>
                    </div>
            </div>
            
            <div class="card">
                <div class="card-title">
                    🛒 إضافة منتجات
                    <button type="button" class="btn btn-primary btn-sm" onclick="openNewProduct()">
                        <i class="fas fa-plus"></i> منتج جديد
                    </button>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>المنتج</label>
                        <select id="productSelect">
                            <option value="">-- اختر منتج --</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?php echo $p['id']; ?>" data-cost="<?php echo $p['cost']; ?>" data-price="<?php echo $p['price']; ?>">
                                    <?php echo htmlspecialchars($p['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>سعر الشراء</label>
                        <input type="number" id="purchasePrice" step="0.01" value="0">
                    </div>
                    <div class="form-group">
                        <label>سعر البيع</label>
                        <input type="number" id="sellingPrice" step="0.01" value="0">
                    </div>
                    <div class="form-group">
                        <label>الكمية</label>
                        <input type="number" id="purchaseQty" value="1" min="1">
                    </div>
                </div>
                <button type="button" class="btn btn-primary" onclick="addPurchaseItem()"><i class="fas fa-plus"></i> إضافة منتج</button>
                
                <div style="margin-top: 15px;" id="purchaseItems"></div>
            </div>
            
            <div class="card">
                <div class="card-title">💰 إجمالي الفاتورة</div>
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <div>
                        <div style="font-size:14px;color:var(--text-muted);">المجموع الفرعي</div>
                        <div class="total-display" id="subtotalDisplay">0.00 <?php echo $currency_name; ?></div>
                        <div style="font-size:13px;color:var(--text-muted);">
                            الضريبة: <span id="taxDisplay">0.00 <?php echo $currency_name; ?></span>
                        </div>
                        <div style="font-size:16px;font-weight:bold;color:#28a745;margin-top:3px;">
                            الإجمالي: <span id="totalDisplay">0.00 <?php echo $currency_name; ?></span>
                        </div>
                        <div style="font-size:13px;color:var(--text-muted);margin-top:3px;">
                            المدفوع: <span id="paidDisplay">0.00 <?php echo $currency_name; ?></span>
                            | المتبقي: <span id="remainingDisplay2">0.00 <?php echo $currency_name; ?></span>
                        </div>
                    </div>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <button type="submit" class="btn btn-success" id="saveInvoiceBtn"><i class="fas fa-save"></i> حفظ الفاتورة</button>
                        <a href="purchases.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                    </div>
                </div>
                <input type="hidden" name="subtotal" id="subtotalInput" value="0">
                <input type="hidden" name="tax" id="taxInput" value="0">
                <input type="hidden" name="total" id="totalInput" value="0">
                <input type="hidden" name="remaining" id="remainingInput" value="0">
                <input type="hidden" name="tax_enabled" id="taxEnabledInput" value="0">
            </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال إضافة مورد جديد ===== -->
    <div class="modal" id="addSupplierModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-truck"></i> إضافة مورد جديد</h3>
                <button class="modal-close" onclick="closeAddSupplierModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>اسم المورد *</label>
                    <input type="text" id="newSupplierName" placeholder="اسم المورد">
                </div>
                <div class="form-group">
                    <label>رقم الهاتف</label>
                    <input type="text" id="newSupplierPhone" placeholder="رقم الهاتف">
                </div>
                <div class="form-group">
                    <label>البريد الإلكتروني</label>
                    <input type="email" id="newSupplierEmail" placeholder="البريد الإلكتروني">
                </div>
                <div class="form-group">
                    <label>العنوان</label>
                    <textarea id="newSupplierAddress" rows="2" placeholder="العنوان"></textarea>
                </div>
                <div style="display:flex;gap:10px;margin-top:15px;">
                    <button type="button" class="btn btn-success" style="flex:1;" onclick="saveNewSupplier()"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddSupplierModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== مودال إضافة منتج جديد ===== -->
    <div class="modal" id="newProductModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-box"></i> إضافة منتج جديد</h3>
                <button class="modal-close" onclick="closeNewProduct()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>اسم المنتج *</label>
                    <input type="text" id="newProductName" placeholder="اسم المنتج">
                </div>
                
                <div class="form-group">
                    <label>🏷️ الباركود</label>
                    <input type="text" id="newProductBarcode" placeholder="اتركه فارغاً للتوليد التلقائي (أرقام فقط)">
                    <div class="barcode-auto"><span class="badge">⚡ سيتم توليده تلقائياً (أرقام فقط) إذا تركته فارغاً</span></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>سعر الشراء *</label>
                        <input type="number" id="newProductCost" step="0.01" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label>سعر البيع *</label>
                        <input type="number" id="newProductPrice" step="0.01" placeholder="0.00">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>التصنيف *</label>
                    <select id="newProductCategory" required>
                        <option value="">-- اختر القسم --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small style="color:var(--text-muted);display:block;margin-top:3px;">
                        <a href="categories.php" target="_blank">➕ إضافة قسم جديد</a>
                    </small>
                </div>
                
                <input type="hidden" id="newProductQuantity" value="0">
                
                <button type="button" class="btn btn-success" style="width:100%;" onclick="saveNewProduct()">
                    <i class="fas fa-save"></i> حفظ وإضافة للفاتورة
                </button>
            </div>
        </div>
    </div>

    <script>
        let purchaseItems = [];
        let currency = '<?php echo $currency_name; ?>';
        let taxRate = <?php echo $tax_rate; ?>;
        let newProductCounter = 0;
        let categories = <?php echo json_encode($categories); ?>;
        
        function openAddSupplierModal() {
            document.getElementById('newSupplierName').value = '';
            document.getElementById('newSupplierPhone').value = '';
            document.getElementById('newSupplierEmail').value = '';
            document.getElementById('newSupplierAddress').value = '';
            document.getElementById('addSupplierModal').classList.add('active');
            document.getElementById('addSupplierModal').style.display = 'flex';
            document.getElementById('newSupplierName').focus();
        }
        
        function closeAddSupplierModal() {
            document.getElementById('addSupplierModal').classList.remove('active');
            document.getElementById('addSupplierModal').style.display = 'none';
        }
        
        function saveNewSupplier() {
            const name = document.getElementById('newSupplierName').value.trim();
            const phone = document.getElementById('newSupplierPhone').value.trim();
            const email = document.getElementById('newSupplierEmail').value.trim();
            const address = document.getElementById('newSupplierAddress').value.trim();
            if (!name) {
                showToast('❌ الرجاء إدخال اسم المورد', 'error');
                return;
            }
            fetch('add_purchase.php?action=add_supplier_ajax&name=' + encodeURIComponent(name) + 
                  '&phone=' + encodeURIComponent(phone) + 
                  '&email=' + encodeURIComponent(email) + 
                  '&address=' + encodeURIComponent(address))
                .then(r => r.json())
                .then(result => {
                    if (result.success) {
                        showToast('✅ ' + result.message, 'success');
                        const select = document.getElementById('supplierId');
                        const option = document.createElement('option');
                        option.value = result.id;
                        option.textContent = result.name;
                        select.appendChild(option);
                        select.value = result.id;
                        closeAddSupplierModal();
                    } else {
                        showToast('❌ ' + result.message, 'error');
                    }
                })
                .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        }
        
        function openNewProduct() {
            document.getElementById('newProductName').value = '';
            document.getElementById('newProductBarcode').value = '';
            document.getElementById('newProductCost').value = '';
            document.getElementById('newProductPrice').value = '';
            document.getElementById('newProductCategory').value = '';
            document.getElementById('newProductModal').classList.add('active');
            document.getElementById('newProductModal').style.display = 'flex';
            document.getElementById('newProductName').focus();
        }
        
        function closeNewProduct() {
            document.getElementById('newProductModal').classList.remove('active');
            document.getElementById('newProductModal').style.display = 'none';
        }
        
        function saveNewProduct() {
            const name = document.getElementById('newProductName').value.trim();
            const barcode = document.getElementById('newProductBarcode').value.trim();
            const cost = parseFloat(document.getElementById('newProductCost').value) || 0;
            const price = parseFloat(document.getElementById('newProductPrice').value) || 0;
            const category_id = document.getElementById('newProductCategory').value;
            
            if (!name) { showToast('❌ الرجاء إدخال اسم المنتج', 'error'); return; }
            if (cost <= 0 || price <= 0) { showToast('❌ الرجاء إدخال أسعار صحيحة', 'error'); return; }
            if (!category_id) { showToast('❌ الرجاء اختيار التصنيف', 'error'); return; }
            
            newProductCounter++;
            const tempId = 'new_' + Date.now() + '_' + newProductCounter;
            const qtyInInvoice = parseInt(document.getElementById('purchaseQty').value) || 1;
            
            purchaseItems.push({
                id: tempId,
                name: name,
                purchase_price: cost,
                selling_price: price,
                quantity: qtyInInvoice,
                subtotal: cost * qtyInInvoice,
                isNew: true,
                barcode: barcode || '',
                category_id: category_id,
                product_quantity: qtyInInvoice
            });
            
            const select = document.getElementById('productSelect');
            const option = document.createElement('option');
            option.value = tempId;
            option.dataset.cost = cost;
            option.dataset.price = price;
            option.dataset.isNew = 'true';
            option.textContent = '🆕 ' + name;
            select.appendChild(option);
            
            select.value = tempId;
            document.getElementById('purchasePrice').value = cost;
            document.getElementById('sellingPrice').value = price;
            document.getElementById('purchaseQty').value = qtyInInvoice;
            
            updatePurchaseDisplay();
            closeNewProduct();
            showToast('✅ تم إضافة المنتج "' + name + '" بنجاح', 'success');
        }
        
        function addPurchaseItem() {
            const productSelect = document.getElementById('productSelect');
            const productId = productSelect.value;
            const productName = productSelect.options[productSelect.selectedIndex]?.text || '';
            const purchasePrice = parseFloat(document.getElementById('purchasePrice').value) || 0;
            const sellingPrice = parseFloat(document.getElementById('sellingPrice').value) || 0;
            const quantity = parseInt(document.getElementById('purchaseQty').value) || 1;
            
            if (!productId) { showToast('❌ الرجاء اختيار منتج', 'error'); return; }
            if (purchasePrice <= 0) { showToast('❌ الرجاء إدخال سعر شراء صحيح', 'error'); return; }
            if (quantity <= 0) { showToast('❌ الرجاء إدخال كمية صحيحة', 'error'); return; }
            
            const isNew = productId.toString().startsWith('new_');
            const existing = purchaseItems.find(i => i.id === productId);
            if (existing) {
                existing.quantity = quantity;
                existing.subtotal = existing.purchase_price * existing.quantity;
            } else {
                purchaseItems.push({
                    id: productId,
                    name: productName,
                    purchase_price: purchasePrice,
                    selling_price: sellingPrice,
                    quantity: quantity,
                    subtotal: purchasePrice * quantity,
                    isNew: isNew,
                    barcode: '',
                    category_id: 1,
                    product_quantity: quantity
                });
            }
            updatePurchaseDisplay();
            showToast('✅ تم إضافة ' + productName + ' (الكمية: ' + quantity + ')', 'success');
            document.getElementById('productSelect').value = '';
            document.getElementById('purchasePrice').value = '0';
            document.getElementById('sellingPrice').value = '0';
            document.getElementById('purchaseQty').value = '1';
        }
        
        function removePurchaseItem(index) {
            purchaseItems.splice(index, 1);
            updatePurchaseDisplay();
        }
        
        function updatePurchaseDisplay() {
            const container = document.getElementById('purchaseItems');
            if (purchaseItems.length === 0) {
                container.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:20px;">لا توجد منتجات مضافة</p>';
                updateTotals();
                return;
            }
            container.innerHTML = purchaseItems.map((item, index) => `
                <div class="purchase-item ${item.isNew ? 'item-new' : ''}">
                    <input type="hidden" name="product_id[]" value="${item.id}">
                    <input type="hidden" name="purchase_price[]" value="${item.purchase_price}">
                    <input type="hidden" name="selling_price[]" value="${item.selling_price}">
                    <input type="hidden" name="quantity[]" value="${item.quantity}">
                    <input type="hidden" name="is_new[]" value="${item.isNew ? '1' : '0'}">
                    <input type="hidden" name="category_id[]" value="${item.category_id || 1}">
                    <span><strong>${item.name}</strong></span>
                    <span>سعر الشراء: ${item.purchase_price.toFixed(2)} ${currency}</span>
                    <span>الكمية: ${item.quantity}</span>
                    <span style="font-weight:bold;color:#28a745;">${item.subtotal.toFixed(2)} ${currency}</span>
                    <button type="button" class="btn btn-danger btn-sm" onclick="removePurchaseItem(${index})">✕</button>
                </div>
            `).join('');
            updateTotals();
        }
        
        function updateTotals() {
            let subtotal = 0;
            purchaseItems.forEach(item => { subtotal += item.subtotal; });
            const taxEnabled = document.getElementById('taxToggle').checked;
            const tax = taxEnabled ? Math.round((subtotal * taxRate / 100) * 100) / 100 : 0;
            const total = Math.round((subtotal + tax) * 100) / 100;
            const paid = parseFloat(document.getElementById('paidAmount').value) || 0;
            const remaining = Math.max(0, total - paid);
            
            document.getElementById('subtotalDisplay').textContent = subtotal.toFixed(2) + ' ' + currency;
            document.getElementById('subtotalInput').value = subtotal.toFixed(2);
            document.getElementById('taxDisplay').textContent = tax.toFixed(2) + ' ' + currency;
            document.getElementById('taxInput').value = tax.toFixed(2);
            document.getElementById('totalDisplay').textContent = total.toFixed(2) + ' ' + currency;
            document.getElementById('totalInput').value = total.toFixed(2);
            document.getElementById('remainingDisplay').textContent = remaining.toFixed(2) + ' ' + currency;
            document.getElementById('remainingDisplay2').textContent = remaining.toFixed(2) + ' ' + currency;
            document.getElementById('paidDisplay').textContent = paid.toFixed(2) + ' ' + currency;
            document.getElementById('remainingInput').value = remaining.toFixed(2);
            document.getElementById('taxEnabledInput').value = taxEnabled ? 1 : 0;
            
            const statusSelect = document.getElementById('paymentStatus');
            if (remaining <= 0.01) { statusSelect.value = 'paid'; }
            else if (paid > 0 && remaining > 0.01) { statusSelect.value = 'partial'; }
            else { statusSelect.value = 'unpaid'; }
        }
        
        document.getElementById('productSelect').addEventListener('change', function() {
            const option = this.options[this.selectedIndex];
            if (option.dataset.cost) {
                document.getElementById('purchasePrice').value = option.dataset.cost || 0;
            }
            if (option.dataset.price) {
                document.getElementById('sellingPrice').value = option.dataset.price || 0;
            }
        });
        
        document.getElementById('purchaseForm').addEventListener('submit', function(e) {
            e.preventDefault();
            if (purchaseItems.length === 0) { showToast('❌ الرجاء إضافة منتجات', 'error'); return; }
            const supplierId = document.getElementById('supplierId').value;
            if (!supplierId) {
                showToast('❌ الرجاء اختيار المورد', 'error');
                document.getElementById('supplierId').focus();
                return;
            }
            const itemsData = purchaseItems.map(item => ({
                id: item.id,
                name: item.name,
                purchase_price: item.purchase_price,
                selling_price: item.selling_price,
                quantity: item.quantity,
                isNew: item.isNew || false,
                barcode: item.barcode || '',
                category_id: item.category_id || 1,
                product_quantity: item.product_quantity || 0
            }));
            
            // ✅ الحصول على طريقة الدفع بشكل صحيح
            const paymentMethodSelect = document.getElementById('paymentMethod');
            const paymentMethod = paymentMethodSelect.value; // ID
            const paymentMethodName = paymentMethodSelect.options[paymentMethodSelect.selectedIndex]?.text || '';
            
            const saveBtn = document.getElementById('saveInvoiceBtn');
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
            saveBtn.disabled = true;
            
            fetch('add_purchase.php?action=save_purchase', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    supplier_id: supplierId,
                    date: document.getElementById('purchaseDate').value,
                    items: itemsData,
                    subtotal: parseFloat(document.getElementById('subtotalInput').value) || 0,
                    tax: parseFloat(document.getElementById('taxInput').value) || 0,
                    total: parseFloat(document.getElementById('totalInput').value) || 0,
                    paid: parseFloat(document.getElementById('paidAmount').value) || 0,
                    remaining: parseFloat(document.getElementById('remainingInput').value) || 0,
                    tax_enabled: parseInt(document.getElementById('taxEnabledInput').value) || 0,
                    payment_status: document.getElementById('paymentStatus').value,
                    payment_method: paymentMethod, // ✅ إرسال الـ ID
                    payment_method_name: paymentMethodName,
                    notes: document.getElementById('purchaseNotes').value
                })
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ ' + result.message, 'success');
                    setTimeout(() => window.location.href = 'purchases.php?msg=added', 1500);
                } else {
                    showToast('❌ ' + result.message, 'error');
                    saveBtn.innerHTML = '<i class="fas fa-save"></i> حفظ الفاتورة';
                    saveBtn.disabled = false;
                }
            })
            .catch(error => {
                showToast('❌ خطأ في الاتصال بالخادم: ' + error.message, 'error');
                saveBtn.innerHTML = '<i class="fas fa-save"></i> حفظ الفاتورة';
                saveBtn.disabled = false;
            });
        });
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;';
            toast.innerHTML = '<span>' + (type === 'success' ? '✅' : '❌') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:15px;left:15px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
        
        window.onclick = function(event) {
            const modal1 = document.getElementById('addSupplierModal');
            const modal2 = document.getElementById('newProductModal');
            if (event.target === modal1) { closeAddSupplierModal(); }
            if (event.target === modal2) { closeNewProduct(); }
        }
    </script>
</body>
</html>