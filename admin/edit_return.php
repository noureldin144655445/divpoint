<?php
/**
 * تعديل المرتجع (مبيعات / مشتريات) مع تحديث طرق الدفع
 * المسار: admin/edit_return.php
 * ✅ تسجيل النشاطات (تعديل مرتجع)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : 'sales';

if ($id == 0) {
    header('Location: returns.php');
    exit;
}

$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// جلب بيانات المرتجع
if ($type == 'sales') {
    $stmt = $pdo->prepare("
        SELECT sr.*, c.name as customer_name, c.id as customer_id, i.invoice_no
        FROM sales_returns sr
        LEFT JOIN customers c ON sr.customer_id = c.id
        LEFT JOIN invoices i ON sr.invoice_id = i.id
        WHERE sr.id = ?
    ");
    $stmt->execute([$id]);
    $return = $stmt->fetch();
    
    if (!$return) {
        header('Location: returns.php?msg=error');
        exit;
    }
    
    // جلب تفاصيل المرتجع
    $stmt = $pdo->prepare("
        SELECT sri.*, p.name as product_name, p.id as product_id
        FROM sales_return_items sri
        LEFT JOIN products p ON sri.product_id = p.id
        WHERE sri.return_id = ?
    ");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
    
    $type_label = 'مرتجع مبيعات';
    $party_label = 'العميل';
    $party_name = $return['customer_name'] ?? 'غير محدد';
    
} else {
    $stmt = $pdo->prepare("
        SELECT pr.*, s.name as supplier_name, s.id as supplier_id, pi.invoice_no
        FROM purchase_returns pr
        LEFT JOIN suppliers s ON pr.supplier_id = s.id
        LEFT JOIN purchase_invoices pi ON pr.purchase_invoice_id = pi.id
        WHERE pr.id = ?
    ");
    $stmt->execute([$id]);
    $return = $stmt->fetch();
    
    if (!$return) {
        header('Location: returns.php?msg=error');
        exit;
    }
    
    // جلب تفاصيل المرتجع
    $stmt = $pdo->prepare("
        SELECT pri.*, p.name as product_name, p.id as product_id
        FROM purchase_return_items pri
        LEFT JOIN products p ON pri.product_id = p.id
        WHERE pri.return_id = ?
    ");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
    
    $type_label = 'مرتجع مشتريات';
    $party_label = 'المورد';
    $party_name = $return['supplier_name'] ?? 'غير محدد';
}

// جلب المنتجات
$products = $pdo->query("SELECT id, name, price FROM products ORDER BY name ASC")->fetchAll();

// ============================================
// ✅ معالجة التعديل
// ============================================
$update_error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // ✅ حفظ الإجمالي القديم لتحديث الرصيد
        $old_total = $return['total'];
        
        // ✅ جلب البيانات القديمة لتسجيل النشاط
        $old_return_data = $return;
        $old_items_data = $items;
        
        // ✅ التحقق من وجود items في POST
        $items_data = isset($_POST['items']) ? json_decode($_POST['items'], true) : null;
        
        // ✅ إذا لم توجد items، جرب قراءة data من المصفوفات المباشرة
        if (empty($items_data) || !is_array($items_data)) {
            $product_ids = isset($_POST['product_id']) ? $_POST['product_id'] : [];
            $prices = isset($_POST['price']) ? $_POST['price'] : [];
            $quantities = isset($_POST['quantity']) ? $_POST['quantity'] : [];
            
            $items_data = [];
            foreach ($product_ids as $index => $product_id) {
                if (!empty($product_id) && isset($prices[$index]) && isset($quantities[$index])) {
                    $price = floatval($prices[$index]);
                    $quantity = intval($quantities[$index]);
                    if ($price > 0 && $quantity > 0) {
                        $items_data[] = [
                            'product_id' => intval($product_id),
                            'price' => $price,
                            'quantity' => $quantity
                        ];
                    }
                }
            }
        }
        
        if (empty($items_data) || !is_array($items_data) || count($items_data) == 0) {
            throw new Exception('الرجاء إضافة منتج واحد على الأقل');
        }
        
        $pdo->beginTransaction();
        
        $notes = trim($_POST['notes']);
        $status = $_POST['status'];
        
        // حساب الإجمالي الجديد
        $total = 0;
        foreach ($items_data as $item) {
            $total += floatval($item['price']) * intval($item['quantity']);
        }
        $total = round($total, 2);
        
        // ============================================
        // ✅ استعادة المخزون القديم (عكس المرتجع القديم)
        // ============================================
        if (is_array($items) && count($items) > 0) {
            foreach ($items as $old_item) {
                if ($type == 'sales') {
                    $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                    $stmt->execute([$old_item['quantity'], $old_item['product_id']]);
                } else {
                    $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                    $stmt->execute([$old_item['quantity'], $old_item['product_id']]);
                }
            }
        }
        
        // ============================================
        // ✅ تحديث المرتجع
        // ============================================
        if ($type == 'sales') {
            $stmt = $pdo->prepare("
                UPDATE sales_returns SET 
                    total = ?,
                    notes = ?,
                    status = ?
                WHERE id = ?
            ");
            $stmt->execute([$total, $notes, $status, $id]);
            
            $pdo->prepare("DELETE FROM sales_return_items WHERE return_id = ?")->execute([$id]);
            
            foreach ($items_data as $item) {
                $stmt = $pdo->prepare("
                    INSERT INTO sales_return_items (return_id, product_id, quantity, price, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $id,
                    $item['product_id'],
                    $item['quantity'],
                    $item['price'],
                    $item['price'] * $item['quantity']
                ]);
                
                $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
            
        } else {
            $stmt = $pdo->prepare("
                UPDATE purchase_returns SET 
                    total = ?,
                    notes = ?,
                    status = ?
                WHERE id = ?
            ");
            $stmt->execute([$total, $notes, $status, $id]);
            
            $pdo->prepare("DELETE FROM purchase_return_items WHERE return_id = ?")->execute([$id]);
            
            foreach ($items_data as $item) {
                $stmt = $pdo->prepare("
                    INSERT INTO purchase_return_items (return_id, product_id, quantity, price, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $id,
                    $item['product_id'],
                    $item['quantity'],
                    $item['price'],
                    $item['price'] * $item['quantity']
                ]);
                
                $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['product_id']]);
            }
        }
        
        // ============================================
        // ✅ تحديث رصيد طريقة الدفع بناءً على الفرق
        // ============================================
        if ($old_total != $total) {
            $diff = round($total - $old_total, 2);
            $payment_method_id = 1; // كاش افتراضي
            
            if ($type == 'sales') {
                // مرتجع مبيعات
                if ($diff > 0) {
                    // زيادة في المرتجع = خصم إضافي من الرصيد
                    updateBalanceAfterDelete(
                        $pdo, 
                        $payment_method_id, 
                        $diff, 
                        'subtract',
                        'sales_return_edit', 
                        $id, 
                        $_SESSION['user_id']
                    );
                } elseif ($diff < 0) {
                    // نقصان في المرتجع = إضافة للرصيد
                    updateBalanceAfterDelete(
                        $pdo, 
                        $payment_method_id, 
                        abs($diff), 
                        'add',
                        'sales_return_edit', 
                        $id, 
                        $_SESSION['user_id']
                    );
                }
            } else {
                // مرتجع مشتريات (عكس المبيعات)
                if ($diff > 0) {
                    // زيادة في المرتجع = إضافة للرصيد
                    updateBalanceAfterDelete(
                        $pdo, 
                        $payment_method_id, 
                        $diff, 
                        'add',
                        'purchase_return_edit', 
                        $id, 
                        $_SESSION['user_id']
                    );
                } elseif ($diff < 0) {
                    // نقصان في المرتجع = خصم من الرصيد
                    updateBalanceAfterDelete(
                        $pdo, 
                        $payment_method_id, 
                        abs($diff), 
                        'subtract',
                        'purchase_return_edit', 
                        $id, 
                        $_SESSION['user_id']
                    );
                }
            }
        }
        
        // ✅ تسجيل نشاط التعديل
        logActivity($pdo, 'edit', 'return', $id, $return['return_no'], json_encode(['return' => $old_return_data, 'items' => $old_items_data]), json_encode(['return' => ['total' => $total, 'notes' => $notes, 'status' => $status], 'items' => $items_data]), 'تم تعديل مرتجع');
        
        $pdo->commit();
        
        echo '<div class="alert alert-success">✅ تم تحديث المرتجع وتحديث الرصيد بنجاح</div>';
        echo '<meta http-equiv="refresh" content="2;url=returns.php?msg=updated">';
        exit;
        
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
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
    <title>تعديل المرتجع - <?php echo $system_name; ?></title>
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
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        
        /* ===== تنسيق صف المنتج ===== */
        .edit-item {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1.2fr 0.5fr;
            gap: 10px;
            align-items: end;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-secondary);
            border-radius: 8px;
            margin-bottom: 6px;
        }
        .edit-item .field-label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 3px;
        }
        .edit-item select, .edit-item input {
            width: 100%;
            padding: 6px 8px;
            border: 2px solid var(--border-color);
            border-radius: 5px;
            background: var(--bg-input);
            color: var(--text-primary);
            font-size: 13px;
        }
        .edit-item select:focus, .edit-item input:focus {
            border-color: var(--primary-color);
            outline: none;
        }
        .edit-item .subtotal {
            display: block;
            padding: 6px 8px;
            font-weight: bold;
            color: #28a745;
            font-size: 15px;
            text-align: center;
            background: var(--bg-card);
            border-radius: 5px;
            border: 2px solid #d4edda;
        }
        .edit-item .btn-remove {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 38px;
            width: 38px;
            padding: 0;
            background: #dc3545;
            color: #fff;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }
        .edit-item .btn-remove:hover { background: #c82333; }
        
        .total-display { font-size: 20px; font-weight: bold; color: #28a745; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .btn-add-row {
            background: var(--primary-color);
            color: #fff;
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-add-row:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        @media (max-width: 768px) {
            .edit-item { grid-template-columns: 1fr; gap: 6px; }
            .edit-item .btn-remove { width: 100%; height: 36px; }
            .form-row { grid-template-columns: 1fr; }
            .btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="edit-container">
            <h2><i class="fas fa-edit"></i> تعديل <?php echo $type_label; ?></h2>
            <p style="color:var(--text-muted);margin-bottom:20px;">
                <strong>رقم المرتجع:</strong> <?php echo $return['return_no']; ?> |
                <strong><?php echo $party_label; ?>:</strong> <?php echo htmlspecialchars($party_name); ?> |
                <strong>الفاتورة الأصلية:</strong> <?php echo $return['invoice_no'] ?? '-'; ?>
            </p>
            
            <?php if ($update_error): ?>
                <div class="alert alert-danger"><?php echo $update_error; ?></div>
            <?php endif; ?>
            
            <form method="POST" id="editForm" onsubmit="return prepareSubmit()">
                <input type="hidden" name="items" id="itemsInput">
                
                <div class="card">
                    <div class="card-title">
                        📋 بيانات المرتجع
                        <a href="returns.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> رجوع</a>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>📊 الحالة</label>
                            <select name="status" required>
                                <option value="approved" <?php echo $return['status'] == 'approved' ? 'selected' : ''; ?>>✅ معتمد</option>
                                <option value="pending" <?php echo $return['status'] == 'pending' ? 'selected' : ''; ?>>⏳ معلق</option>
                                <option value="cancelled" <?php echo $return['status'] == 'cancelled' ? 'selected' : ''; ?>>❌ ملغي</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>📝 ملاحظات</label>
                            <textarea name="notes" rows="2" placeholder="ملاحظات على المرتجع..."><?php echo htmlspecialchars($return['notes']); ?></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">
                        🛒 منتجات المرتجع
                        <button type="button" class="btn-add-row" onclick="addRow()">
                            <i class="fas fa-plus"></i> إضافة منتج
                        </button>
                    </div>
                    
                    <div id="itemsContainer">
                        <?php if (is_array($items) && count($items) > 0): ?>
                            <?php foreach ($items as $index => $item): ?>
                                <div class="edit-item">
                                    <div>
                                        <span class="field-label">📦 المنتج</span>
                                        <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                                            <option value="">-- اختر منتج --</option>
                                            <?php foreach ($products as $p): ?>
                                                <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>" <?php echo ($item['product_id'] == $p['id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($p['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <span class="field-label">💰 السعر</span>
                                        <input type="number" name="price[]" class="item-price" step="0.01" value="<?php echo $item['price']; ?>" oninput="updateRowTotal(this)">
                                    </div>
                                    
                                    <div>
                                        <span class="field-label">📦 الكمية</span>
                                        <input type="number" name="quantity[]" class="item-qty" value="<?php echo $item['quantity']; ?>" min="1" oninput="updateRowTotal(this)">
                                    </div>
                                    
                                    <div>
                                        <span class="field-label">💰 الإجمالي</span>
                                        <span class="subtotal"><?php echo number_format($item['subtotal'], 2) . ' ' . $currency_name; ?></span>
                                    </div>
                                    
                                    <button type="button" class="btn-remove" onclick="removeRow(this)" title="حذف">✕</button>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="edit-item">
                                <div>
                                    <span class="field-label">📦 المنتج</span>
                                    <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                                        <option value="">-- اختر منتج --</option>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>">
                                                <?php echo htmlspecialchars($p['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <span class="field-label">💰 السعر</span>
                                    <input type="number" name="price[]" class="item-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                                </div>
                                
                                <div>
                                    <span class="field-label">📦 الكمية</span>
                                    <input type="number" name="quantity[]" class="item-qty" value="1" min="1" oninput="updateRowTotal(this)">
                                </div>
                                
                                <div>
                                    <span class="field-label">💰 الإجمالي</span>
                                    <span class="subtotal">0.00 <?php echo $currency_name; ?></span>
                                </div>
                                
                                <button type="button" class="btn-remove" onclick="removeRow(this)" title="حذف">✕</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-title">💰 إجمالي المرتجع</div>
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                        <div>
                            <div style="font-size:14px;color:var(--text-muted);">الإجمالي</div>
                            <div class="total-display" id="totalDisplay"><?php echo number_format($return['total'], 2) . ' ' . $currency_name; ?></div>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> تحديث المرتجع</button>
                            <a href="returns.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                        </div>
                    </div>
                    <input type="hidden" name="total" id="totalInput" value="<?php echo $return['total']; ?>">
                </div>
            </form>
        </div>
    </div>

    <script>
        let currency = '<?php echo $currency_name; ?>';
        
        document.addEventListener('DOMContentLoaded', function() {
            updateTotal();
            document.querySelectorAll('.item-price, .item-qty').forEach(input => {
                input.addEventListener('input', function() {
                    updateRowTotal(this);
                });
            });
        });
        
        function addRow() {
            const container = document.getElementById('itemsContainer');
            const row = document.createElement('div');
            row.className = 'edit-item';
            row.innerHTML = `
                <div>
                    <span class="field-label">📦 المنتج</span>
                    <select name="product_id[]" class="product-select" onchange="updateRowTotal(this)">
                        <option value="">-- اختر منتج --</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>">
                                <?php echo htmlspecialchars($p['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <span class="field-label">💰 السعر</span>
                    <input type="number" name="price[]" class="item-price" step="0.01" value="0" oninput="updateRowTotal(this)">
                </div>
                <div>
                    <span class="field-label">📦 الكمية</span>
                    <input type="number" name="quantity[]" class="item-qty" value="1" min="1" oninput="updateRowTotal(this)">
                </div>
                <div>
                    <span class="field-label">💰 الإجمالي</span>
                    <span class="subtotal">0.00 <?php echo $currency; ?></span>
                </div>
                <button type="button" class="btn-remove" onclick="removeRow(this)" title="حذف">✕</button>
            `;
            container.appendChild(row);
            
            row.querySelector('.item-price').addEventListener('input', function() { updateRowTotal(this); });
            row.querySelector('.item-qty').addEventListener('input', function() { updateRowTotal(this); });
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
        
        function updateRowTotal(element) {
            const row = element.closest('.edit-item');
            const price = parseFloat(row.querySelector('.item-price').value) || 0;
            const qty = parseInt(row.querySelector('.item-qty').value) || 0;
            const subtotal = Math.round((price * qty) * 100) / 100;
            row.querySelector('.subtotal').textContent = subtotal.toFixed(2) + ' ' + currency;
            updateTotal();
        }
        
        function updateTotal() {
            const rows = document.querySelectorAll('.edit-item');
            let total = 0;
            rows.forEach(row => {
                const text = row.querySelector('.subtotal').textContent;
                total += parseFloat(text.replace(/[^\d.]/g, '')) || 0;
            });
            total = Math.round(total * 100) / 100;
            document.getElementById('totalDisplay').textContent = total.toFixed(2) + ' ' + currency;
            document.getElementById('totalInput').value = total.toFixed(2);
        }
        
        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('product-select')) {
                const option = e.target.options[e.target.selectedIndex];
                const row = e.target.closest('.edit-item');
                if (option && option.dataset.price) {
                    row.querySelector('.item-price').value = option.dataset.price;
                    updateRowTotal(e.target);
                }
            }
        });
        
        function prepareSubmit() {
            console.log('🔍 بدء تجهيز البيانات...');
            
            const rows = document.querySelectorAll('.edit-item');
            const items = [];
            let hasProducts = false;
            
            rows.forEach((row) => {
                const select = row.querySelector('.product-select');
                const priceInput = row.querySelector('.item-price');
                const qtyInput = row.querySelector('.item-qty');
                
                if (select && select.value) {
                    const price = parseFloat(priceInput ? priceInput.value : 0);
                    const quantity = parseInt(qtyInput ? qtyInput.value : 0);
                    
                    console.log(`📦 المنتج: ${select.value}, السعر: ${price}, الكمية: ${quantity}`);
                    
                    if (price > 0 && quantity > 0) {
                        hasProducts = true;
                        items.push({
                            product_id: parseInt(select.value),
                            price: Math.round(price * 100) / 100,
                            quantity: parseInt(quantity)
                        });
                    }
                }
            });
            
            if (!hasProducts) {
                showToast('❌ الرجاء إضافة منتج واحد على الأقل', 'error');
                console.log('❌ لا توجد منتجات صالحة');
                return false;
            }
            
            const jsonData = JSON.stringify(items);
            console.log('📦 البيانات النهائية:', jsonData);
            
            document.getElementById('itemsInput').value = jsonData;
            
            return true;
        }
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;';
            const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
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
    </script>
</body>
</html>