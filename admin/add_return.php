<?php
/**
 * إضافة مرتجع جديد (مبيعات / مشتريات) مع تحديث طرق الدفع والمبلغ المدفوع
 * المسار: admin/add_return.php
 * ✅ تسجيل النشاطات (إضافة مرتجع)
 * ✅ إصلاح مشكلة إرجاع الكمية المحددة وليس الكمية كاملة
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$type = isset($_GET['type']) ? $_GET['type'] : 'sales';
$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// ✅ جلب طرق الدفع من قاعدة البيانات
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

// ============================================
// ✅ جلب الفواتير (بيع أو شراء) - شامل جميع الحالات
// ============================================
if ($type == 'sales') {
    // ✅ جلب جميع الفواتير
    $invoices = $pdo->query("
        SELECT i.id, i.invoice_no, i.grand_total, i.status, c.name as customer_name 
        FROM invoices i 
        LEFT JOIN customers c ON i.customer_id = c.id 
        ORDER BY i.id DESC
        LIMIT 50
    ")->fetchAll();
    $type_label = 'مبيعات';
    $party_label = 'العميل';
} else {
    // ✅ جلب جميع فواتير المشتريات
    $invoices = $pdo->query("
        SELECT p.id, p.invoice_no, p.grand_total, p.status, s.name as supplier_name 
        FROM purchase_invoices p 
        LEFT JOIN suppliers s ON p.supplier_id = s.id 
        ORDER BY p.id DESC
        LIMIT 50
    ")->fetchAll();
    $type_label = 'مشتريات';
    $party_label = 'المورد';
}

// ============================================
// معالجة حفظ المرتجع مع تحديث طرق الدفع والمبلغ المدفوع
// ============================================
$save_error = '';
$save_success = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $invoice_id = isset($_POST['invoice_id']) ? intval($_POST['invoice_id']) : 0;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $payment_method_id = isset($_POST['payment_method_id']) ? intval($_POST['payment_method_id']) : 1;
    $paid_amount = isset($_POST['paid_amount']) ? floatval($_POST['paid_amount']) : 0;
    $items_data = isset($_POST['items']) ? json_decode($_POST['items'], true) : [];
    
    // ✅ التحقق من صحة البيانات
    if ($invoice_id == 0) {
        $save_error = '❌ الرجاء اختيار الفاتورة';
    } elseif (empty($items_data) || !is_array($items_data) || count($items_data) == 0) {
        $save_error = '❌ الرجاء اختيار منتجات للمرتجع';
    } else {
        try {
            $pdo->beginTransaction();
            
            $user_id = $_SESSION['user_id'];
            $total = 0;
            
            // ✅ حساب الإجمالي من البيانات المرسلة (الكميات المحددة فقط)
            foreach ($items_data as $item) {
                $item_total = floatval($item['price']) * intval($item['quantity']);
                $total += $item_total;
            }
            $total = round($total, 2);
            
            if ($total <= 0) {
                throw new Exception('إجمالي المرتجع يجب أن يكون أكبر من صفر');
            }
            
            if ($type == 'sales') {
                // ===== مرتجع مبيعات =====
                $return_no = generateReturnNo('SR');
                
                $stmt = $pdo->prepare("SELECT customer_id FROM invoices WHERE id = ?");
                $stmt->execute([$invoice_id]);
                $invoice = $stmt->fetch();
                $customer_id = $invoice['customer_id'] ?? null;
                
                $stmt = $pdo->prepare("
                    INSERT INTO sales_returns 
                    (return_no, invoice_id, customer_id, user_id, total, notes, status) 
                    VALUES (?, ?, ?, ?, ?, ?, 'approved')
                ");
                $stmt->execute([$return_no, $invoice_id, $customer_id, $user_id, $total, $notes]);
                $return_id = $pdo->lastInsertId();
                
                // ✅ تسجيل نشاط إضافة مرتجع مبيعات
                logActivity($pdo, 'add', 'return', $return_id, $return_no, null, json_encode($_POST), 'تم إضافة مرتجع مبيعات');
                
                // ✅ إضافة المنتجات المرتجعة فقط (الكميات المحددة)
                foreach ($items_data as $item) {
                    $stmt = $pdo->prepare("
                        INSERT INTO sales_return_items (return_id, product_id, quantity, price, subtotal) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $return_id,
                        $item['product_id'],
                        $item['quantity'],
                        $item['price'],
                        $item['price'] * $item['quantity']
                    ]);
                    
                    // ✅ إعادة الكمية إلى المخزون (الكمية المرتجعة فقط)
                    $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                    $stmt->execute([$item['quantity'], $item['product_id']]);
                }
                
                // ✅ خصم المبلغ من رصيد طريقة الدفع (العميل يسترد المبلغ)
                if ($paid_amount > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE payment_balances SET balance = balance - ? WHERE payment_method_id = ?
                    ");
                    $stmt->execute([$paid_amount, $payment_method_id]);
                    
                    if ($stmt->rowCount() == 0) {
                        $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                        $stmt->execute([$payment_method_id, -$paid_amount]);
                    }
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'withdraw', 'sales_return', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $payment_method_id,
                        $paid_amount,
                        $return_id,
                        'مرتجع مبيعات ' . $return_no . ' - مبلغ: ' . number_format($paid_amount, 2),
                        $user_id
                    ]);
                }
                
            } else {
                // ===== مرتجع مشتريات =====
                $return_no = generateReturnNo('PR');
                
                $stmt = $pdo->prepare("SELECT supplier_id FROM purchase_invoices WHERE id = ?");
                $stmt->execute([$invoice_id]);
                $invoice = $stmt->fetch();
                $supplier_id = $invoice['supplier_id'] ?? null;
                
                $stmt = $pdo->prepare("
                    INSERT INTO purchase_returns 
                    (return_no, purchase_invoice_id, supplier_id, user_id, total, notes, status) 
                    VALUES (?, ?, ?, ?, ?, ?, 'approved')
                ");
                $stmt->execute([$return_no, $invoice_id, $supplier_id, $user_id, $total, $notes]);
                $return_id = $pdo->lastInsertId();
                
                // ✅ تسجيل نشاط إضافة مرتجع مشتريات
                logActivity($pdo, 'add', 'return', $return_id, $return_no, null, json_encode($_POST), 'تم إضافة مرتجع مشتريات');
                
                // ✅ إضافة المنتجات المرتجعة فقط (الكميات المحددة)
                foreach ($items_data as $item) {
                    $stmt = $pdo->prepare("
                        INSERT INTO purchase_return_items (return_id, product_id, quantity, price, subtotal) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $return_id,
                        $item['product_id'],
                        $item['quantity'],
                        $item['price'],
                        $item['price'] * $item['quantity']
                    ]);
                    
                    // ✅ خصم الكمية من المخزون (الكمية المرتجعة فقط)
                    $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                    $stmt->execute([$item['quantity'], $item['product_id']]);
                }
                
                // ✅ إضافة المبلغ إلى رصيد طريقة الدفع (المورد يرد المبلغ)
                if ($paid_amount > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE payment_balances SET balance = balance + ? WHERE payment_method_id = ?
                    ");
                    $stmt->execute([$paid_amount, $payment_method_id]);
                    
                    if ($stmt->rowCount() == 0) {
                        $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                        $stmt->execute([$payment_method_id, $paid_amount]);
                    }
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'deposit', 'purchase_return', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $payment_method_id,
                        $paid_amount,
                        $return_id,
                        'مرتجع مشتريات ' . $return_no . ' - مبلغ: ' . number_format($paid_amount, 2),
                        $user_id
                    ]);
                }
            }
            
            $pdo->commit();
            $save_success = true;
            
            echo '<div class="alert alert-success" style="padding:15px;border-radius:5px;margin-bottom:20px;">✅ تم حفظ المرتجع بنجاح! رقم: ' . $return_no . '</div>';
            echo '<meta http-equiv="refresh" content="2;url=returns.php?msg=added">';
            exit;
            
        } catch (Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $save_error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة مرتجع - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .return-container { padding: 20px; max-width: 900px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .return-item { display: flex; align-items: center; gap: 10px; padding: 10px; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; }
        .return-item input[type="checkbox"] { width: 20px; height: 20px; cursor: pointer; }
        .return-item input[type="number"] { width: 70px; padding: 5px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-input); color: var(--text-primary); }
        .return-item .item-name { flex: 1; font-weight: bold; }
        .return-item .item-price { color: var(--text-muted); font-size: 13px; }
        .return-item .item-qty { color: var(--text-muted); font-size: 13px; }
        .total-display { font-size: 22px; font-weight: bold; color: #28a745; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .type-tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .type-tab { padding: 10px 25px; border-radius: 8px; background: var(--bg-secondary); color: var(--text-secondary); text-decoration: none; font-weight: bold; transition: all 0.3s; border: 2px solid transparent; }
        .type-tab:hover { background: var(--bg-hover); }
        .type-tab.active { background: var(--primary-color); color: #fff; border-color: var(--primary-color); }
        .no-invoices { background: #fff3cd; padding: 15px; border-radius: 5px; color: #856404; border: 1px solid #ffeeba; text-align: center; }
        
        .payment-section {
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            margin: 10px 0;
        }
        .payment-section .payment-title {
            font-weight: bold;
            font-size: 15px;
            color: var(--text-primary);
            margin-bottom: 10px;
        }
        .payment-section .payment-hint {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 3px;
        }
        
        .selected-items-info {
            background: #e8f4fd;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid #b8daff;
            color: #0c5460;
            margin: 10px 0;
            font-size: 14px;
        }
        .selected-items-info strong {
            color: #004085;
        }
        
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .return-item { flex-direction: column; align-items: stretch; } .return-item input[type="number"] { width: 100%; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="return-container">
            <h2><i class="fas fa-undo"></i> إضافة مرتجع <?php echo $type_label; ?></h2>
            
            <div class="type-tabs">
                <a href="add_return.php?type=sales" class="type-tab <?php echo $type == 'sales' ? 'active' : ''; ?>">
                    🛒 مرتجع مبيعات
                </a>
                <a href="add_return.php?type=purchase" class="type-tab <?php echo $type == 'purchase' ? 'active' : ''; ?>">
                    🧾 مرتجع مشتريات
                </a>
            </div>
            
            <?php if ($save_error): ?>
                <div class="alert alert-danger"><?php echo $save_error; ?></div>
            <?php endif; ?>
            
            <form method="POST" id="returnForm">
                <input type="hidden" name="type" value="<?php echo $type; ?>">
                <input type="hidden" name="items" id="itemsInput">
                
                <div class="card">
                    <div class="card-title">📋 بيانات المرتجع</div>
                    
                    <div class="form-group">
                        <label>اختر الفاتورة *</label>
                        <select id="invoiceSelect" name="invoice_id" required>
                            <option value="">-- اختر فاتورة --</option>
                            <?php if (count($invoices) > 0): ?>
                                <?php foreach ($invoices as $inv): ?>
                                    <option value="<?php echo $inv['id']; ?>">
                                        <?php echo $inv['invoice_no']; ?> - 
                                        <?php echo $type == 'sales' ? $inv['customer_name'] : $inv['supplier_name']; ?> 
                                        (<?php echo number_format($inv['grand_total'], 2) . ' ' . $currency_name; ?>)
                                        <?php if (isset($inv['status'])): ?>
                                            - [<?php echo $inv['status']; ?>]
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">⚠️ لا توجد فواتير</option>
                            <?php endif; ?>
                        </select>
                        <?php if (count($invoices) == 0): ?>
                            <div class="no-invoices" style="margin-top:10px;">
                                <i class="fas fa-exclamation-triangle"></i> 
                                <strong>لا توجد فواتير مسجلة!</strong><br>
                                <small>تأكد من وجود فواتير في قاعدة البيانات.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="payment-section">
                        <div class="payment-title">💰 المبلغ المدفوع في المرتجع</div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>المبلغ المدفوع</label>
                                <input type="number" name="paid_amount" id="paidAmount" step="0.01" 
                                       placeholder="0.00" value="0">
                                <small class="payment-hint">
                                    <?php if ($type == 'sales'): ?>
                                        سيتم خصم هذا المبلغ من طريقة الدفع (العميل يسترد المبلغ)
                                    <?php else: ?>
                                        سيتم إضافة هذا المبلغ إلى طريقة الدفع (المورد يرد المبلغ)
                                    <?php endif; ?>
                                </small>
                            </div>
                            <div class="form-group">
                                <label>طريقة الدفع</label>
                                <select name="payment_method_id" id="paymentMethodId">
                                    <?php foreach ($paymentMethods as $pm): ?>
                                        <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="payment-hint" style="margin-top:5px;font-weight:bold;color:#f7971e;">
                            ⚠️ يمكنك كتابة أي مبلغ من 0 إلى أي رقم
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>سبب المرتجع</label>
                        <textarea name="notes" id="returnNotes" rows="2" placeholder="أدخل سبب المرتجع..."></textarea>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">
                        🛒 منتجات المرتجع
                        <span id="invoiceInfo" style="font-size:13px;color:var(--text-muted);font-weight:normal;"></span>
                    </div>
                    <div id="returnItems">
                        <p style="color:var(--text-muted);text-align:center;padding:30px;">
                            <i class="fas fa-file-invoice" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                            اختر فاتورة أولاً لعرض المنتجات
                        </p>
                    </div>
                    
                    <!-- ✅ عرض معلومات المنتجات المحددة -->
                    <div id="selectedItemsInfo" class="selected-items-info" style="display:none;">
                        <strong>📦 المنتجات المحددة للمرتجع:</strong>
                        <span id="selectedItemsCount">0</span> منتج
                        | إجمالي المبلغ: <strong id="selectedItemsTotal">0.00</strong> <?php echo $currency_name; ?>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">💰 إجمالي المرتجع</div>
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                        <div>
                            <div style="font-size:14px;color:var(--text-muted);">الإجمالي</div>
                            <div class="total-display" id="totalDisplay">0.00 <?php echo $currency_name; ?></div>
                            <div style="font-size:13px;color:var(--text-muted);margin-top:3px;">
                                المبلغ المدفوع: 
                                <span id="paidDisplay" style="color:#f7971e;font-weight:bold;">0.00 <?php echo $currency_name; ?></span>
                            </div>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-success" onclick="return prepareSubmit()">
                                <i class="fas fa-save"></i> حفظ المرتجع
                            </button>
                            <a href="returns.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currency = '<?php echo $currency_name; ?>';
        let type = '<?php echo $type; ?>';
        let returnItems = [];
        
        document.getElementById('invoiceSelect').addEventListener('change', function() {
            const invoiceId = this.value;
            if (!invoiceId) {
                document.getElementById('returnItems').innerHTML = `
                    <p style="color:var(--text-muted);text-align:center;padding:30px;">
                        <i class="fas fa-file-invoice" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                        اختر فاتورة أولاً لعرض المنتجات
                    </p>
                `;
                document.getElementById('invoiceInfo').textContent = '';
                document.getElementById('selectedItemsInfo').style.display = 'none';
                updateTotal();
                return;
            }
            
            document.getElementById('returnItems').innerHTML = `
                <p style="color:var(--text-muted);text-align:center;padding:30px;">
                    <i class="fas fa-spinner fa-spin" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                    جاري تحميل المنتجات...
                </p>
            `;
            
            fetch('ajax/get_invoice_items.php?id=' + invoiceId + '&type=' + type)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.items && data.items.length > 0) {
                        // ✅ تخزين المنتجات مع الكمية المتاحة
                        returnItems = data.items.map(item => ({
                            product_id: item.product_id || item.product_id,
                            name: item.product_name,
                            price: parseFloat(item.price || 0),
                            available_quantity: parseInt(item.quantity || 0), // ✅ الكمية المتاحة في الفاتورة
                            quantity: 0, // ✅ الكمية المرتجعة (تبدأ بـ 0)
                            selected: false
                        }));
                        displayReturnItems();
                        document.getElementById('invoiceInfo').textContent = 
                            '(' + returnItems.length + ' منتج)';
                    } else {
                        document.getElementById('returnItems').innerHTML = `
                            <p style="color:var(--text-muted);text-align:center;padding:30px;">
                                <i class="fas fa-box-open" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                                لا توجد منتجات في هذه الفاتورة
                            </p>
                        `;
                        document.getElementById('invoiceInfo').textContent = '(0 منتج)';
                        returnItems = [];
                        document.getElementById('selectedItemsInfo').style.display = 'none';
                    }
                    updateTotal();
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('returnItems').innerHTML = `
                        <p style="color:#dc3545;text-align:center;padding:30px;">
                            <i class="fas fa-exclamation-triangle" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                            ❌ حدث خطأ في جلب المنتجات: ${error.message || 'خطأ غير معروف'}
                        </p>
                    `;
                });
        });
        
        function displayReturnItems() {
            const container = document.getElementById('returnItems');
            if (returnItems.length === 0) {
                container.innerHTML = `
                    <p style="color:var(--text-muted);text-align:center;padding:30px;">
                        <i class="fas fa-box-open" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                        لا توجد منتجات للمرتجع
                    </p>
                `;
                document.getElementById('selectedItemsInfo').style.display = 'none';
                return;
            }
            
            container.innerHTML = returnItems.map((item, index) => `
                <div class="return-item">
                    <input type="checkbox" onchange="toggleReturnItem(${index}, this.checked)">
                    <span class="item-name">${item.name}</span>
                    <span class="item-price">💰 ${parseFloat(item.price).toFixed(2)} ${currency}</span>
                    <span class="item-qty">📦 المتاح: ${item.available_quantity}</span>
                    <input type="number" 
                           min="0" 
                           max="${item.available_quantity}"
                           value="${item.quantity || 0}"
                           ${!item.selected ? 'disabled' : ''}
                           onchange="updateReturnQty(${index}, this.value)">
                    <span style="font-size:13px;color:var(--text-muted);">
                        = ${(item.price * (item.quantity || 0)).toFixed(2)} ${currency}
                    </span>
                </div>
            `).join('');
            
            // ✅ تحديث القيم بعد إعادة الرسم
            returnItems.forEach((item, index) => {
                const items = container.querySelectorAll('.return-item');
                if (items[index]) {
                    const checkbox = items[index].querySelector('input[type="checkbox"]');
                    const qtyInput = items[index].querySelector('input[type="number"]');
                    if (checkbox && qtyInput) {
                        checkbox.checked = item.selected;
                        qtyInput.value = item.quantity || 0;
                        qtyInput.disabled = !item.selected;
                    }
                }
            });
            
            updateSelectedItemsInfo();
            updateTotal();
        }
        
        function toggleReturnItem(index, checked) {
            returnItems[index].selected = checked;
            if (!checked) {
                returnItems[index].quantity = 0;
            } else {
                // ✅ عند التحديد، نضع الكمية بـ 1 كقيمة افتراضية (أو الكمية المتاحة كاملة)
                returnItems[index].quantity = 1;
            }
            displayReturnItems();
        }
        
        function updateReturnQty(index, value) {
            const qty = parseInt(value) || 0;
            const max = returnItems[index].available_quantity;
            
            // ✅ التحقق من أن الكمية لا تتجاوز المتاح
            if (qty > max) {
                showToast('⚠️ الكمية المطلوبة تتجاوز المتاح (' + max + ')', 'warning');
                returnItems[index].quantity = max;
            } else if (qty < 0) {
                returnItems[index].quantity = 0;
            } else {
                returnItems[index].quantity = qty;
            }
            
            // ✅ تحديث العرض
            const container = document.getElementById('returnItems');
            const items = container.querySelectorAll('.return-item');
            if (items[index]) {
                const totalSpan = items[index].querySelectorAll('span')[3];
                if (totalSpan) {
                    totalSpan.textContent = '= ' + (returnItems[index].price * returnItems[index].quantity).toFixed(2) + ' ' + currency;
                }
                const qtyInput = items[index].querySelector('input[type="number"]');
                if (qtyInput) {
                    qtyInput.value = returnItems[index].quantity;
                }
            }
            
            updateSelectedItemsInfo();
            updateTotal();
        }
        
        function updateSelectedItemsInfo() {
            const selectedItems = returnItems.filter(item => item.selected && item.quantity > 0);
            const totalSelected = selectedItems.length;
            let totalAmount = 0;
            selectedItems.forEach(item => {
                totalAmount += item.price * item.quantity;
            });
            
            const infoDiv = document.getElementById('selectedItemsInfo');
            if (totalSelected > 0) {
                infoDiv.style.display = 'block';
                document.getElementById('selectedItemsCount').textContent = totalSelected;
                document.getElementById('selectedItemsTotal').textContent = totalAmount.toFixed(2);
            } else {
                infoDiv.style.display = 'none';
            }
        }
        
        function updateTotal() {
            let total = 0;
            returnItems.forEach(item => {
                if (item.selected && item.quantity > 0) {
                    total += item.price * item.quantity;
                }
            });
            
            let paidAmount = parseFloat(document.getElementById('paidAmount').value) || 0;
            
            document.getElementById('totalDisplay').textContent = total.toFixed(2) + ' ' + currency;
            document.getElementById('paidDisplay').textContent = paidAmount.toFixed(2) + ' ' + currency;
        }
        
        function prepareSubmit() {
            console.log('🔍 بدء تجهيز البيانات للحفظ...');
            
            // ✅ جلب جميع عناصر المرتجع من DOM
            const container = document.getElementById('returnItems');
            const itemElements = container.querySelectorAll('.return-item');
            
            // ✅ تحديث returnItems من قيم DOM
            itemElements.forEach((itemElement, index) => {
                const checkbox = itemElement.querySelector('input[type="checkbox"]');
                const qtyInput = itemElement.querySelector('input[type="number"]');
                
                if (checkbox) {
                    returnItems[index].selected = checkbox.checked;
                }
                if (qtyInput) {
                    const qty = parseInt(qtyInput.value) || 0;
                    returnItems[index].quantity = qty;
                }
            });
            
            // ✅ تصفية المنتجات المحددة بكمية > 0
            const selectedItems = returnItems.filter(item => {
                return item.selected === true && item.quantity > 0;
            });
            
            console.log('📦 المنتجات المحددة:', selectedItems);
            
            if (selectedItems.length === 0) {
                showToast('❌ الرجاء اختيار منتجات للمرتجع', 'error');
                return false;
            }
            
            // ✅ التحقق من الكميات
            for (let item of selectedItems) {
                if (item.quantity > item.available_quantity) {
                    showToast('❌ الكمية المطلوبة للمنتج "' + item.name + '" تتجاوز المتاح (' + item.available_quantity + ')', 'error');
                    return false;
                }
                if (item.quantity <= 0) {
                    showToast('❌ الكمية المطلوبة للمنتج "' + item.name + '" يجب أن تكون أكبر من صفر', 'error');
                    return false;
                }
            }
            
            // ✅ حساب الإجمالي
            let totalAmount = 0;
            selectedItems.forEach(item => {
                totalAmount += item.price * item.quantity;
            });
            
            console.log('💰 الإجمالي المحسوب:', totalAmount);
            
            // ✅ إرسال البيانات
            document.getElementById('itemsInput').value = JSON.stringify(selectedItems);
            console.log('📤 البيانات المرسلة:', document.getElementById('itemsInput').value);
            
            return true;
        }
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;z-index:9999;';
            toast.innerHTML = '<span>' + (icons[type] || 'ℹ️') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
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
        
        // تحديث المبلغ المدفوع عند تغيير الحقل
        document.getElementById('paidAmount').addEventListener('input', function() {
            updateTotal();
        });
    </script>
</body>
</html>