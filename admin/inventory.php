<?php
/**
 * نظام الجرد - مع سعر التكلفة والإجمالي والطباعة
 * المسار: admin/inventory.php
 * ✅ تسجيل النشاطات (تعديل المخزون)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

// جلب اسم العملة
$currency_name = getCurrencySymbol();

// ============================================
// ✅ جلب نوع التصفية من الرابط
// ============================================
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// ============================================
// ✅ جلب المنتجات حسب التصفية
// ============================================
$sql = "SELECT id, name, sku, quantity, min_quantity, price, cost, category FROM products";
$where = [];

if ($filter == 'positive') {
    $where[] = "quantity > 0";
} elseif ($filter == 'zero') {
    $where[] = "quantity = 0";
} elseif ($filter == 'negative') {
    $where[] = "quantity < 0";
}

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY name ASC";
$products = $pdo->query($sql)->fetchAll();

// ============================================
// ✅ حساب الإجماليات
// ============================================
$total_cost = 0;
$total_quantity = 0;
foreach ($products as $p) {
    $total_cost += floatval($p['cost']) * intval($p['quantity']);
    $total_quantity += intval($p['quantity']);
}

// ============================================
// ✅ جلب سجل الجرد السابق (آخر 20 عملية)
// ============================================
$inventoryLogs = $pdo->query("
    SELECT il.*, p.name as product_name, u.full_name as user_name
    FROM inventory_logs il
    LEFT JOIN products p ON il.product_id = p.id
    LEFT JOIN users u ON il.created_by = u.id
    ORDER BY il.id DESC LIMIT 20
")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام الجرد - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .inventory-container { padding: 20px; max-width: 1100px; margin: 0 auto; }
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
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 12px; text-align: center; border-bottom: 2px solid var(--border-color); white-space: nowrap; }
        td { padding: 12px; text-align: center; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .product-name { font-weight: bold; text-align: right; }
        .product-sku { font-size: 11px; color: var(--text-muted); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .total-cost-box { 
            background: linear-gradient(145deg, #d4edda, #c3e6cb); 
            padding: 15px 20px; 
            border-radius: 10px; 
            border: 2px solid #28a745;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }
        .total-cost-box .label { font-size: 16px; font-weight: 600; color: #155724; }
        .total-cost-box .value { font-size: 28px; font-weight: 800; color: #155724; }
        
        .filter-buttons { display: flex; gap: 8px; flex-wrap: wrap; }
        .filter-buttons .btn { padding: 6px 16px; font-size: 12px; border-radius: 20px; }
        .filter-buttons .btn.active { background: var(--primary-color); color: #fff; border-color: var(--primary-color); }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        
        .inventory-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .summary-item { background: var(--bg-secondary); padding: 15px; border-radius: 8px; text-align: center; border: 1px solid var(--border-color); }
        .summary-item .number { font-size: 22px; font-weight: bold; color: var(--primary-color); }
        .summary-item .label { font-size: 12px; color: var(--text-muted); }
        
        @media print {
            .no-print { display: none !important; }
            .sidebar { display: none !important; }
            .main-content { margin: 0 !important; padding: 10px !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; page-break-inside: avoid; }
            .btn { display: none !important; }
            body { background: #fff !important; }
            .total-cost-box { border: 2px solid #333 !important; background: #f0f0f0 !important; }
            .total-cost-box .value { color: #333 !important; }
            .inventory-summary { display: none !important; }
            .filter-buttons { display: none !important; }
        }
        
        @media (max-width: 768px) { 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; }
            .filter-buttons { justify-content: center; }
            .filter-buttons .btn { flex: 1; text-align: center; }
            .inventory-summary { grid-template-columns: 1fr 1fr; }
            .total-cost-box { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="inventory-container">
            <div class="header-actions">
                <h2><i class="fas fa-warehouse"></i> نظام الجرد</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchInventory" placeholder="🔍 بحث عن منتج..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterInventory(this.value)">
                    <button class="btn btn-success no-print" onclick="window.print()"><i class="fas fa-print"></i> طباعة</button>
                    <button class="btn btn-info no-print" onclick="exportInventory()"><i class="fas fa-file-excel"></i> تصدير</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'updated') echo '✅ تم تحديث المخزون بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <!-- ===== أزرار التصفية ===== -->
            <div class="filter-buttons no-print" style="margin-bottom:15px;">
                <a href="inventory.php?filter=all" class="btn <?php echo $filter == 'all' ? 'active' : 'btn-secondary'; ?>">📦 جميع المنتجات</a>
                <a href="inventory.php?filter=positive" class="btn <?php echo $filter == 'positive' ? 'active' : 'btn-secondary'; ?>">✅ الكمية > 0</a>
                <a href="inventory.php?filter=zero" class="btn <?php echo $filter == 'zero' ? 'active' : 'btn-secondary'; ?>">⭕ الكمية = 0</a>
                <a href="inventory.php?filter=negative" class="btn <?php echo $filter == 'negative' ? 'active' : 'btn-secondary'; ?>">❌ الكمية &lt; 0</a>
            </div>
            
            <!-- ===== ملخص الجرد ===== -->
            <div class="inventory-summary no-print">
                <div class="summary-item">
                    <div class="number"><?php echo count($products); ?></div>
                    <div class="label">📦 عدد المنتجات</div>
                </div>
                <div class="summary-item">
                    <div class="number"><?php echo number_format($total_cost, 2) . ' ' . $currency_name; ?></div>
                    <div class="label">💰 إجمالي قيمة المخزون</div>
                </div>
                <div class="summary-item">
                    <div class="number"><?php echo number_format($total_quantity); ?></div>
                    <div class="label">📊 إجمالي الوحدات</div>
                </div>
            </div>
            
            <!-- ===== قائمة المنتجات للجرد ===== -->
            <div class="card">
                <div class="card-title">
                    📦 قائمة المنتجات
                    <span style="font-size:13px;font-weight:normal;color:var(--text-muted);">
                        (<?php echo count($products); ?> منتج)
                    </span>
                </div>
                <div class="table-container" style="margin-bottom:0;">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>المنتج</th>
                                <th>SKU</th>
                                <th>الكمية</th>
                                <th>سعر التكلفة</th>
                                <th>الإجمالي</th>
                                <th>الحالة</th>
                                <th class="no-print">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody id="inventoryTable">
                            <?php if (count($products) > 0): ?>
                                <?php foreach ($products as $index => $p): 
                                    $total = floatval($p['cost']) * intval($p['quantity']);
                                ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td class="product-name">
                                            <?php echo htmlspecialchars($p['name']); ?>
                                            <br>
                                            <span class="product-sku"><?php echo $p['category'] ?? 'بدون تصنيف'; ?></span>
                                        </td>
                                        <td><?php echo $p['sku']; ?></td>
                                        <td><strong><?php echo number_format($p['quantity']); ?></strong></td>
                                        <td><?php echo number_format($p['cost'], 2) . ' ' . $currency_name; ?></td>
                                        <td><strong><?php echo number_format($total, 2) . ' ' . $currency_name; ?></strong></td>
                                        <td>
                                            <?php if ($p['quantity'] > $p['min_quantity']): ?>
                                                <span class="badge badge-success">✅ جيد</span>
                                            <?php elseif ($p['quantity'] > 0): ?>
                                                <span class="badge badge-warning">⚠️ منخفض</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">❌ نفذ</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="no-print">
                                            <button class="btn btn-primary btn-sm" onclick="openInventoryModal(<?php echo $p['id']; ?>, '<?php echo addslashes($p['name']); ?>', <?php echo $p['quantity']; ?>)">
                                                <i class="fas fa-edit"></i> تعديل
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);">
                                        <i class="fas fa-box" style="font-size:48px;display:block;margin-bottom:10px;"></i>
                                        لا توجد منتجات
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- ===== إجمالي التكلفة ===== -->
                <?php if (count($products) > 0): ?>
                    <div class="total-cost-box">
                        <div>
                            <span class="label"><i class="fas fa-coins"></i> إجمالي تكلفة المخزون</span>
                            <div style="font-size:13px;color:#155724;font-weight:500;">
                                <?php echo count($products); ?> منتج | 
                                <?php echo number_format($total_quantity); ?> وحدة
                            </div>
                        </div>
                        <div class="value">
                            <?php echo number_format($total_cost, 2) . ' ' . $currency_name; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- ===== سجل الجرد ===== -->
            <div class="card">
                <div class="card-title">📋 سجل الجرد</div>
                <?php if (count($inventoryLogs) > 0): ?>
                    <div class="table-container" style="margin-bottom:0;">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المنتج</th>
                                    <th>الكمية القديمة</th>
                                    <th>الكمية الجديدة</th>
                                    <th>التغيير</th>
                                    <th>بواسطة</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($inventoryLogs as $index => $log): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars($log['product_name'] ?? 'منتج محذوف'); ?></td>
                                        <td><?php echo $log['old_quantity']; ?></td>
                                        <td><strong><?php echo $log['new_quantity']; ?></strong></td>
                                        <td>
                                            <?php 
                                            $diff = $log['new_quantity'] - $log['old_quantity'];
                                            if ($diff > 0): ?>
                                                <span style="color:#28a745;">+<?php echo $diff; ?></span>
                                            <?php elseif ($diff < 0): ?>
                                                <span style="color:#dc3545;"><?php echo $diff; ?></span>
                                            <?php else: ?>
                                                <span style="color:#999;">0</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($log['user_name'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">
                        <i class="fas fa-history" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                        لا توجد سجلات جرد
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- مودال تعديل المخزون -->
    <div class="modal" id="inventoryModal">
        <div class="modal-content">
            <h3><i class="fas fa-edit"></i> تعديل المخزون</h3>
            <form id="inventoryForm">
                <input type="hidden" id="inventoryProductId">
                <div class="form-group">
                    <label>المنتج</label>
                    <p id="inventoryProductName" style="font-weight:bold;color:var(--text-primary);"></p>
                </div>
                <div class="form-group">
                    <label>الكمية الحالية</label>
                    <p id="inventoryOldQuantity" style="font-weight:bold;color:var(--text-primary);"></p>
                </div>
                <div class="form-group">
                    <label>الكمية الجديدة *</label>
                    <input type="number" id="inventoryNewQuantity" min="0" required>
                </div>
                <div class="form-group">
                    <label>ملاحظات</label>
                    <input type="text" id="inventoryNotes" placeholder="سبب التعديل...">
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="button" class="btn btn-success" style="flex:1;" onclick="updateInventory()"><i class="fas fa-save"></i> تحديث</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openInventoryModal(id, name, quantity) {
            document.getElementById('inventoryProductId').value = id;
            document.getElementById('inventoryProductName').textContent = name;
            document.getElementById('inventoryOldQuantity').textContent = quantity;
            document.getElementById('inventoryNewQuantity').value = quantity;
            document.getElementById('inventoryNotes').value = '';
            document.getElementById('inventoryModal').classList.add('active');
            document.getElementById('inventoryModal').style.display = 'flex';
        }
        
        function closeModal() {
            document.getElementById('inventoryModal').classList.remove('active');
            document.getElementById('inventoryModal').style.display = 'none';
        }
        
        function updateInventory() {
            const productId = document.getElementById('inventoryProductId').value;
            const newQuantity = parseInt(document.getElementById('inventoryNewQuantity').value) || 0;
            const notes = document.getElementById('inventoryNotes').value;
            
            if (newQuantity < 0) {
                showToast('❌ الكمية لا يمكن أن تكون سالبة', 'error');
                return;
            }
            
            fetch('ajax/update_inventory.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'product_id=' + productId + '&quantity=' + newQuantity + '&notes=' + encodeURIComponent(notes)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم تحديث الكمية بنجاح', 'success');
                    setTimeout(() => window.location.href = 'inventory.php?msg=updated', 1000);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        }
        
        function filterInventory(query) {
            const rows = document.querySelectorAll('#inventoryTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(t) ? '' : 'none';
            });
        }
        
        function exportInventory() {
            window.location.href = 'inventory.php?action=export';
        }
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            toast.style.cssText = `background:var(--bg-card);padding:15px 20px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:10px;border-right:4px solid ${colors[type]};animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);`;
            toast.innerHTML = `<span style="font-size:20px;">${type === 'success' ? '✅' : '❌'}</span><span style="flex:1;color:var(--text-primary);">${message}</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);">✕</button>`;
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:20px;left:20px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('inventoryModal');
            if (event.target === modal) { closeModal(); }
        }
    </script>
</body>
</html>