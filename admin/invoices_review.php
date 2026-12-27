<?php
/**
 * قسم مراجعة الفواتير - المبيعات فقط
 * المسار: admin/invoices_review.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$type = isset($_GET['type']) ? $_GET['type'] : 'sales';
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// عرض رسالة النجاح
if (isset($_GET['msg'])) {
    $msg_type = $_GET['msg'];
    $message = '';
    $class = '';
    
    if ($msg_type == 'updated') {
        $message = '✅ تم تحديث الفاتورة بنجاح!';
        $class = 'alert-success';
    } elseif ($msg_type == 'added') {
        $message = '✅ تم إضافة الفاتورة بنجاح!';
        $class = 'alert-success';
    } elseif ($msg_type == 'deleted') {
        $message = '✅ تم حذف الفاتورة بنجاح مع تحديث الأرصدة';
        $class = 'alert-success';
    } elseif ($msg_type == 'error') {
        $message = '❌ حدث خطأ، يرجى المحاولة مرة أخرى';
        $class = 'alert-danger';
    }
    
    if ($message) {
        echo '<div class="alert ' . $class . '" style="padding:15px;border-radius:8px;margin-bottom:20px;font-size:16px;text-align:center;animation:fadeIn 0.5s ease;">';
        echo $message;
        echo '</div>';
        
        echo '<script>
            setTimeout(function() {
                const alert = document.querySelector(".alert");
                if (alert) {
                    alert.style.transition = "opacity 0.8s ease";
                    alert.style.opacity = "0";
                    setTimeout(function() {
                        alert.style.display = "none";
                    }, 800);
                }
            }, 5000);
        </script>';
    }
}

// حذف فاتورة مع تحديث الأرصدة
if ($action == 'delete' && $id > 0) {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ?");
            $stmt->execute([$id]);
            $invoice = $stmt->fetch();
            
            if ($invoice) {
                // ✅ منع حذف فواتير المتجر
                if (strpos($invoice['invoice_no'], 'STORE-') === 0) {
                    throw new Exception('لا يمكن حذف فواتير المتجر');
                }
                
                $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
                $stmt->execute([$id]);
                $items = $stmt->fetchAll();
                
                foreach ($items as $item) {
                    $stmt = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                    $stmt->execute([$item['quantity'], $item['product_id']]);
                }
                
                if ($invoice['paid_amount'] > 0 && $invoice['status'] == 'paid') {
                    $method_id = $invoice['payment_method_id'] ?? 1;
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_balances (payment_method_id, balance) 
                        VALUES (?, ?) 
                        ON DUPLICATE KEY UPDATE balance = balance - ?
                    ");
                    $stmt->execute([$method_id, $invoice['paid_amount'], $invoice['paid_amount']]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'withdraw', 'sales_invoice_delete', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $method_id,
                        $invoice['paid_amount'],
                        $id,
                        'حذف فاتورة بيع ' . $invoice['invoice_no'],
                        $_SESSION['user_id']
                    ]);
                }
                
                $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM invoices WHERE id = ?")->execute([$id]);
            }
            
            $pdo->commit();
            header('Location: invoices_review.php?type=sales&msg=deleted');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

// جلب فواتير المبيعات فقط
$invoices = $pdo->query("
    SELECT i.*, c.name as customer_name, u.full_name as user_name
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id
    LEFT JOIN users u ON i.user_id = u.id
    ORDER BY i.id DESC
")->fetchAll();

$type_label = 'المبيعات';
$type_icon = '🛒';
$party_label = 'العميل';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مراجعة فواتير المبيعات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .review-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; align-items: center; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); white-space: nowrap; }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); vertical-align: middle; }
        tr:hover { background: var(--bg-hover); }
        
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        .status-badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; display: inline-block; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-partial { background: #fff3cd; color: #856404; }
        .status-unpaid { background: #f8d7da; color: #721c24; }
        .status-credit { background: #d1ecf1; color: #0c5460; }
        .status-pending { background: #d1ecf1; color: #0c5460; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-processing { background: #fff3cd; color: #856404; }
        .status-shipped { background: #cce5ff; color: #004085; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .remaining-amount { font-weight: bold; }
        .remaining-amount.danger { color: #dc3545; }
        .remaining-amount.success { color: #28a745; }
        
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 16px; text-align: center; animation: fadeIn 0.5s ease; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .store-badge {
            background: #e8d5b7;
            color: #5d4037;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: bold;
            display: inline-block;
        }
        
        @media (max-width: 768px) { .header-actions { flex-direction: column; align-items: stretch; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="review-container">
            <div class="header-actions">
                <h2><i class="fas fa-file-invoice"></i> مراجعة فواتير المبيعات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchInvoice" placeholder="🔍 بحث عن فاتورة..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterInvoices(this.value)">
                </div>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم الفاتورة</th>
                            <th>العميل</th>
                            <th>الإجمالي</th>
                            <th>المدفوع</th>
                            <th>المتبقي</th>
                            <th>الحالة</th>
                            <th>طريقة الدفع</th>
                            <th>المصدر</th>
                            <th>التاريخ</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="invoicesTable">
                        <?php if (count($invoices) > 0): ?>
                            <?php foreach ($invoices as $index => $inv): 
                                $grand_total = floatval($inv['grand_total'] ?? 0);
                                $paid_amount = floatval($inv['paid_amount'] ?? 0);
                                $remaining = $grand_total - $paid_amount;
                                
                                // تحديد حالة الدفع
                                if ($remaining <= 0.01 && $paid_amount > 0) {
                                    $status = 'paid';
                                } elseif ($paid_amount > 0 && $remaining > 0.01) {
                                    $status = 'partial';
                                } elseif ($remaining > 0.01 && $paid_amount == 0) {
                                    $status = 'credit';
                                } else {
                                    $status = 'pending';
                                }
                                
                                // ✅ جلب حالة الطلب من قاعدة البيانات
                                $order_status = $inv['status'] ?? 'pending';
                                
                                // ✅ جلب اسم طريقة الدفع
                                $method_id = $inv['payment_method_id'] ?? 0;
                                if ($method_id > 0) {
                                    $stmt = $pdo->prepare("SELECT name FROM payment_methods WHERE id = ?");
                                    $stmt->execute([$method_id]);
                                    $row = $stmt->fetch();
                                    $method_name = $row ? $row['name'] : 'نقدي';
                                } else {
                                    $method = $inv['payment_method'] ?? 'cash';
                                    $methods = [
                                        'cash' => 'نقدي',
                                        'instapay' => 'انستا باي',
                                        'vodafone' => 'فودافون كاش',
                                        'bank' => 'تحويل بنكي'
                                    ];
                                    $method_name = $methods[$method] ?? $method;
                                }
                                
                                // ✅ التحقق من أن الفاتورة من المتجر
                                $is_store_invoice = (strpos($inv['invoice_no'], 'STORE-') === 0);
                                
                                // ✅ حالات الطلب
                                $status_labels = [
                                    'pending' => '⏳ قيد المراجعة',
                                    'confirmed' => '✅ مؤكد',
                                    'processing' => '📦 جاري التجهيز',
                                    'shipped' => '🚚 تم الشحن',
                                    'delivered' => '🏠 تم التسليم',
                                    'cancelled' => '❌ ملغي',
                                    'paid' => '✅ مدفوع',
                                    'partial' => '⏳ مدفوع جزئياً',
                                    'credit' => '📝 آجل'
                                ];
                                
                                $status_classes = [
                                    'pending' => 'status-pending',
                                    'confirmed' => 'status-confirmed',
                                    'processing' => 'status-processing',
                                    'shipped' => 'status-shipped',
                                    'delivered' => 'status-delivered',
                                    'cancelled' => 'status-cancelled',
                                    'paid' => 'status-paid',
                                    'partial' => 'status-partial',
                                    'credit' => 'status-credit'
                                ];
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <strong><?php echo $inv['invoice_no']; ?></strong>
                                        <?php if ($is_store_invoice): ?>
                                            <br><span class="store-badge">🛒 متجر</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($inv['customer_name'] ?? 'غير محدد'); ?></td>
                                    <td><?php echo number_format($grand_total, 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo number_format($paid_amount, 2) . ' ' . $currency_name; ?></td>
                                    <td>
                                        <?php if ($remaining > 0.01): ?>
                                            <span class="remaining-amount danger"><?php echo number_format($remaining, 2) . ' ' . $currency_name; ?></span>
                                        <?php else: ?>
                                            <span class="remaining-amount success"><?php echo '0.00 ' . $currency_name; ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($status == 'paid'): ?>
                                            <span class="status-badge status-paid">✅ مدفوع</span>
                                        <?php elseif ($status == 'partial'): ?>
                                            <span class="status-badge status-partial">⏳ مدفوع جزئياً</span>
                                        <?php elseif ($status == 'credit'): ?>
                                            <span class="status-badge status-credit">📝 آجل</span>
                                        <?php else: ?>
                                            <span class="status-badge status-unpaid">❌ غير مدفوع</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo $status_classes[$order_status] ?? 'status-pending'; ?>">
                                            <?php echo $status_labels[$order_status] ?? '⏳ قيد المراجعة'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($method_name); ?></td>
                                    <td>
                                        <?php if ($is_store_invoice): ?>
                                            <span style="color:#5d4037;font-weight:bold;">🛒 متجر</span>
                                        <?php else: ?>
                                            <span style="color:#004085;">💻 نظام</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($inv['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="edit_invoice.php?id=<?php echo $inv['id']; ?>" class="btn btn-warning btn-sm">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button class="btn btn-secondary btn-sm" onclick="printInvoice(<?php echo $inv['id']; ?>, 'sales')">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            
                                            <?php if (!$is_store_invoice): ?>
                                                <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $inv['id']; ?>, 'sales')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <span class="btn btn-secondary btn-sm" style="opacity:0.5;cursor:not-allowed;" title="لا يمكن حذف فواتير المتجر">
                                                    <i class="fas fa-trash"></i>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" style="text-align:center;padding:40px;color:var(--text-muted);">
                                    <i class="fas fa-file-invoice" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                    لا توجد فواتير مبيعات
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function confirmDelete(id, type) {
            if (confirm('⚠️ هل أنت متأكد من حذف هذه الفاتورة؟\nسيتم تحديث المخزون والأرصدة المالية تلقائياً.\nهذا الإجراء لا يمكن التراجع عنه!')) {
                window.location.href = 'invoices_review.php?action=delete&id=' + id + '&type=' + type + '&confirm=1';
            }
        }
        
        function printInvoice(id, type) {
            window.open('ajax/get_sales_invoice.php?id=' + id + '&type=' + type, '_blank', 'width=800,height=600');
        }
        
        function filterInvoices(query) {
            const rows = document.querySelectorAll('#invoicesTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
    </script>
</body>
</html>