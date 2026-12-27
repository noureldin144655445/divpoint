<?php
/**
 * تعديل فاتورة شراء - شركة نقطة تطوير
 * المسار: admin/edit_purchase.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

// جلب اسم العملة
$currency_name = getCurrencySymbol();

// ✅ جلب طرق الدفع من قاعدة البيانات
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id == 0) {
    header('Location: purchases.php');
    exit;
}

// جلب بيانات الفاتورة
$stmt = $pdo->prepare("
    SELECT p.*, s.name as supplier_name 
    FROM purchase_invoices p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    header('Location: purchases.php');
    exit;
}

// جلب تفاصيل الفاتورة
$stmt = $pdo->prepare("
    SELECT pi.*, pr.name as product_name, pr.sku
    FROM purchase_invoice_items pi
    LEFT JOIN products pr ON pi.product_id = pr.id
    WHERE pi.purchase_invoice_id = ?
");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

// جلب قائمة الموردين والمنتجات
$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();
$products = $pdo->query("SELECT id, name, cost, price FROM products ORDER BY name ASC")->fetchAll();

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
        
        $supplier_id = $_POST['supplier_id'];
        $total = floatval($_POST['total']);
        $payment_status = $_POST['payment_status'];
        $notes = $_POST['notes'];
        
        // ============================================
        // 🔒 منع تعديل المبلغ المدفوع - استخدام القيمة القديمة
        // ============================================
        $new_paid = $old_paid; // ✅ القيمة القديمة لا تتغير
        
        // حساب الضريبة
        $tax = round($total * 0.15, 2);
        $grand_total = round($total + $tax, 2);
        
        // التأكد من أن المبلغ المدفوع لا يتجاوز الإجمالي
        $new_paid = min($new_paid, $grand_total);
        $remaining = max(0, $grand_total - $new_paid);
        
        // تحديث حالة السداد بناءً على القيم الجديدة
        if ($remaining <= 0.01 && $new_paid > 0) {
            $payment_status = 'paid';
        } elseif ($new_paid > 0 && $remaining > 0.01) {
            $payment_status = 'partial';
        } else {
            $payment_status = 'unpaid';
        }
        
        // ✅ تحديث الفاتورة (بدون تغيير المبلغ المدفوع)
        $stmt = $pdo->prepare("
            UPDATE purchase_invoices SET 
                supplier_id = ?,
                total = ?,
                tax = ?,
                grand_total = ?,
                -- 🔒 المبلغ المدفوع لا يتغير
                remaining_amount = ?,
                payment_status = ?,
                notes = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $supplier_id,
            $total,
            $tax,
            $grand_total,
            $remaining,
            $payment_status,
            $notes,
            $id
        ]);
        
        // ============================================
        // ⚠️ ملاحظة: لا نقوم بتحديث الرصيد لأن المبلغ المدفوع لم يتغير
        // ============================================
        
        // حذف المنتجات القديمة
        $stmt = $pdo->prepare("DELETE FROM purchase_invoice_items WHERE purchase_invoice_id = ?");
        $stmt->execute([$id]);
        
        // إضافة المنتجات الجديدة
        $product_ids = $_POST['product_id'] ?? [];
        $purchase_prices = $_POST['purchase_price'] ?? [];
        $selling_prices = $_POST['selling_price'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        
        foreach ($product_ids as $index => $product_id) {
            if ($product_id > 0) {
                $purchase_price = floatval($purchase_prices[$index]);
                $selling_price = floatval($selling_prices[$index]);
                $quantity = intval($quantities[$index]);
                $subtotal = round($purchase_price * $quantity, 2);
                
                $stmt = $pdo->prepare("
                    INSERT INTO purchase_invoice_items (purchase_invoice_id, product_id, purchase_price, selling_price, quantity, subtotal)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$id, $product_id, $purchase_price, $selling_price, $quantity, $subtotal]);
                
                // تحديث تكلفة المنتج وسعر البيع
                $stmt = $pdo->prepare("UPDATE products SET cost = ?, price = ? WHERE id = ?");
                $stmt->execute([$purchase_price, $selling_price, $product_id]);
            }
        }
        
        $pdo->commit();
        $update_success = true;
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $update_error = '❌ حدث خطأ: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل فاتورة شراء - <?php echo $system_name; ?></title>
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
        .btn-warning { background: #ffc107; color: #000; }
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
        .remaining-display { font-size: 16px; font-weight: bold; color: #dc3545; margin-top: 5px; }
        .info-text { color: var(--text-muted); font-size: 13px; margin-top: 3px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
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
        
        .balance-update-info { background: #d1ecf1; padding: 10px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .edit-item { flex-direction: column; align-items: stretch; } 
            .edit-item input { width: 100%; }
            .paid-display-box { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="edit-container">
            <h2><i class="fas fa-edit"></i> تعديل فاتورة شراء: <?php echo $invoice['invoice_no']; ?></h2>
            
            <?php if ($update_error): ?>
                <div class="alert alert-danger"><?php echo $update_error; ?></div>
            <?php endif; ?>
            
            <?php if ($update_success): ?>
                <div class="alert alert-success">✅ تم تحديث فاتورة الشراء بنجاح!</div>
            <?php endif; ?>
            
            <!-- 🔒 رسالة منع تعديل المبلغ -->
            <div class="paid-locked">
                <i class="fas fa-lock"></i>
                <div>
                    <strong>🔒 المبلغ المدفوع لهذه الفاتوره :</strong>
                     هو 
                    <span class="amount"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                    يمكنك إنشاء سند صرف.اذا كان للمورد حساب متبقي
                </div>
            </div>
            
            <form method="POST" id="editForm">
                <div class="card">
                    <div class="card-title">
                        📋 بيانات الفاتورة: <?php echo $invoice['invoice_no']; ?>
                        <a href="purchases.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> رجوع</a>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>المورد *</label>
                            <select name="supplier_id" id="supplierId" required>
                                <option value="">-- اختر مورد --</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" <?php echo ($invoice['supplier_id'] == $s['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>التاريخ</label>
                            <input type="text" value="<?php echo date('Y-m-d H:i', strtotime($invoice['created_at'])); ?>" disabled>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>حالة السداد</label>
                            <select name="payment_status" id="paymentStatus">
                                <option value="unpaid" <?php echo $invoice['payment_status'] == 'unpaid' ? 'selected' : ''; ?>>❌ غير مدفوعة</option>
                                <option value="paid" <?php echo $invoice['payment_status'] == 'paid' ? 'selected' : ''; ?>>✅ مدفوعة</option>
                                <option value="partial" <?php echo $invoice['payment_status'] == 'partial' ? 'selected' : ''; ?>>⏳ مدفوع جزئياً</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>طريقة الدفع</label>
                            <select name="payment_method" id="paymentMethod" disabled>
                                <?php foreach ($paymentMethods as $pm): ?>
                                    <option value="<?php echo $pm['id']; ?>" <?php echo ($invoice['payment_method'] == $pm['id']) ? 'selected' : ''; ?>>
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
                            <span class="label"><i class="fas fa-lock lock-icon"></i> 💳 المبلغ المدفوع </span>
                        </div>
                        <div>
                            <span class="value"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                        </div>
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
                                            <option value="<?php echo $p['id']; ?>" data-cost="<?php echo $p['cost']; ?>" data-price="<?php echo $p['price']; ?>" <?php echo ($item['product_id'] == $p['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" name="purchase_price[]" class="purchase-price" step="0.01" value="<?php echo $item['purchase_price']; ?>" oninput="updateRowTotal(this)">
                                    <input type="number" name="selling_price[]" class="selling-price" step="0.01" value="<?php echo $item['selling_price']; ?>" oninput="updateRowTotal(this)">
                                    <input type="number" name="quantity[]" class="quantity" value="<?php echo $item['quantity']; ?>" min="1" oninput="updateRowTotal(this)">
                                    <span class="subtotal" id="subtotal_<?php echo $index; ?>"><?php echo number_format($item['subtotal'], 2) . ' ' . $currency_name; ?></span>
                                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">✕</button>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="edit-item">
                                <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                                    <option value="">-- اختر منتج --</option>
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?php echo $p['id']; ?>" data-cost="<?php echo $p['cost']; ?>" data-price="<?php echo $p['price']; ?>">
                                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" name="purchase_price[]" class="purchase-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                                <input type="number" name="selling_price[]" class="selling-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                                <input type="number" name="quantity[]" class="quantity" value="1" min="1" oninput="updateRowTotal(this)">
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
                            <div style="font-size:14px;color:var(--text-muted);">الإجمالي</div>
                            <div class="total-display" id="totalDisplay"><?php echo number_format($invoice['total'], 2) . ' ' . $currency_name; ?></div>
                            <div style="font-size:13px;color:var(--text-muted);margin-top:3px;">
                                🔒 المدفوع: <span id="paidDisplay" style="color:#f7971e;font-weight:bold;"><?php echo number_format($invoice['paid_amount'], 2) . ' ' . $currency_name; ?></span>
                                | المتبقي: <span id="remainingDisplay2"><?php echo number_format($invoice['remaining_amount'], 2) . ' ' . $currency_name; ?></span>
                            </div>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> تحديث الفاتورة</button>
                            <a href="purchases.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                        </div>
                    </div>
                    <input type="hidden" name="total" id="totalInput" value="<?php echo $invoice['total']; ?>">
                    <input type="hidden" name="paid_amount" id="paidAmountHidden" value="<?php echo $invoice['paid_amount']; ?>">
                </div>
            </form>
        </div>
    </div>

    <script>
        let currency_name = '<?php echo $currency_name; ?>';
        let rowCount = <?php echo count($items); ?>;
        
        // ===== تحديث إجمالي الصف =====
        function updateRowTotal(element) {
            const row = element.closest('.edit-item');
            const price = parseFloat(row.querySelector('.purchase-price').value) || 0;
            const quantity = parseInt(row.querySelector('.quantity').value) || 0;
            const subtotal = price * quantity;
            row.querySelector('.subtotal').textContent = subtotal.toFixed(2) + ' ' + currency_name;
            updateTotal();
        }
        
        // ===== تحديث الإجماليات =====
        function updateTotal() {
            const rows = document.querySelectorAll('.edit-item');
            let total = 0;
            rows.forEach(row => {
                const subtotalText = row.querySelector('.subtotal').textContent;
                const subtotal = parseFloat(subtotalText.replace(/[^\d.]/g, '')) || 0;
                total += subtotal;
            });
            
            // حساب الضريبة
            const tax = total * 0.15;
            const grandTotal = total + tax;
            
            document.getElementById('totalDisplay').textContent = total.toFixed(2) + ' ' + currency_name;
            document.getElementById('totalInput').value = total.toFixed(2);
            
            // 🔒 المبلغ المدفوع من hidden (القيمة القديمة)
            const paid = parseFloat(document.getElementById('paidAmountHidden').value) || 0;
            const remaining = Math.max(0, grandTotal - paid);
            
            document.getElementById('paidDisplay').textContent = paid.toFixed(2) + ' ' + currency_name;
            document.getElementById('remainingDisplay2').textContent = remaining.toFixed(2) + ' ' + currency_name;
            
            // تحديث حالة السداد
            const statusSelect = document.getElementById('paymentStatus');
            if (remaining <= 0.01 && paid > 0) { 
                statusSelect.value = 'paid'; 
            } else if (paid > 0 && remaining > 0.01) { 
                statusSelect.value = 'partial'; 
            } else { 
                statusSelect.value = 'unpaid'; 
            }
        }
        
        // ===== إضافة صف جديد =====
        function addRow() {
            const container = document.getElementById('itemsContainer');
            const row = document.createElement('div');
            row.className = 'edit-item';
            row.innerHTML = `
                <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                    <option value="">-- اختر منتج --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo $p['id']; ?>" data-cost="<?php echo $p['cost']; ?>" data-price="<?php echo $p['price']; ?>">
                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="purchase_price[]" class="purchase-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                <input type="number" name="selling_price[]" class="selling-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                <input type="number" name="quantity[]" class="quantity" value="1" min="1" oninput="updateRowTotal(this)">
                <span class="subtotal">0.00 <?php echo $currency_name; ?></span>
                <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">✕</button>
            `;
            container.appendChild(row);
            rowCount++;
        }
        
        // ===== حذف صف =====
        function removeRow(element) {
            const rows = document.querySelectorAll('.edit-item');
            if (rows.length > 1) {
                element.closest('.edit-item').remove();
                updateTotal();
            } else {
                showToast('❌ لا يمكن حذف الصف الأخير', 'error');
            }
        }
        
        // ===== تغيير المنتج =====
        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('product-select')) {
                const option = e.target.options[e.target.selectedIndex];
                const row = e.target.closest('.edit-item');
                row.querySelector('.purchase-price').value = option.dataset.cost || 0;
                row.querySelector('.selling-price').value = option.dataset.price || 0;
                updateRowTotal(e.target);
            }
        });
        
        // ===== Toast Notifications =====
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
        
        // ===== التحميل =====
        document.addEventListener('DOMContentLoaded', function() {
            updateTotal();
            
            <?php if ($update_success): ?>
                showToast('✅ تم تحديث فاتورة الشراء بنجاح!', 'success');
                setTimeout(function() {
                    window.location.href = 'purchases.php?msg=updated';
                }, 2000);
            <?php endif; ?>
        });
    </script>
</body>
</html>