<?php
/**
 * صفحة مراقبة النشاطات - Monitor
 * المسار: admin/monitor.php
 * عرض جميع النشاطات والحركات التي تمت على النظام بالوقت والتاريخ
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// التحقق من صلاحية المدير فقط
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

// ============================================
// ✅ جلب الفلتر من الرابط
// ============================================
$filter_action = isset($_GET['filter_action']) ? $_GET['filter_action'] : 'all';
$filter_module = isset($_GET['filter_module']) ? $_GET['filter_module'] : 'all';
$filter_user = isset($_GET['filter_user']) ? intval($_GET['filter_user']) : 0;
$from_date = isset($_GET['from_date']) ? $_GET['from_date'] : date('Y-m-d', strtotime('-30 days'));
$to_date = isset($_GET['to_date']) ? $_GET['to_date'] : date('Y-m-d');
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;

// ============================================
// ✅ جلب المستخدمين للفلتر
// ============================================
$users = $pdo->query("SELECT id, username, full_name FROM users ORDER BY username ASC")->fetchAll();

// ============================================
// ✅ بناء استعلام سجل النشاطات
// ============================================
$sql = "SELECT al.*, u.full_name as user_fullname 
        FROM activity_log al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE 1=1";

$params = [];

if ($filter_action != 'all') {
    $sql .= " AND al.action = ?";
    $params[] = $filter_action;
}

if ($filter_module != 'all') {
    $sql .= " AND al.module = ?";
    $params[] = $filter_module;
}

if ($filter_user > 0) {
    $sql .= " AND al.user_id = ?";
    $params[] = $filter_user;
}

if (!empty($from_date) && !empty($to_date)) {
    $sql .= " AND DATE(al.created_at) BETWEEN ? AND ?";
    $params[] = $from_date;
    $params[] = $to_date;
}

if (!empty($search)) {
    $sql .= " AND (al.user_name LIKE ? OR al.item_name LIKE ? OR al.details LIKE ? OR al.module LIKE ? OR al.action LIKE ?)";
    $search_param = '%' . $search . '%';
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$sql .= " ORDER BY al.id DESC LIMIT " . intval($limit);

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$activity_logs = $stmt->fetchAll();

// ============================================
// ✅ إحصائيات النشاطات
// ============================================
$total_actions = $pdo->query("SELECT COUNT(*) FROM activity_log")->fetchColumn();

$action_counts = $pdo->query("
    SELECT action, COUNT(*) as count 
    FROM activity_log 
    GROUP BY action 
    ORDER BY count DESC
")->fetchAll();

$module_counts = $pdo->query("
    SELECT module, COUNT(*) as count 
    FROM activity_log 
    GROUP BY module 
    ORDER BY count DESC
")->fetchAll();

// ============================================
// ✅ النشاطات اليومية (آخر 7 أيام)
// ============================================
$daily_stats = $pdo->query("
    SELECT DATE(created_at) as date, COUNT(*) as count 
    FROM activity_log 
    WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date DESC
")->fetchAll();

// ============================================
// ✅ جلب تفاصيل النشاط (AJAX)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'get_activity_details' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM activity_log WHERE id = ?");
    $stmt->execute([$id]);
    $log = $stmt->fetch();
    
    if ($log) {
        $old_data = $log['old_data'] ? json_decode($log['old_data'], true) : null;
        $new_data = $log['new_data'] ? json_decode($log['new_data'], true) : null;
        
        $html = '<div style="font-family:Tahoma, Arial, sans-serif;">';
        $html .= '<p><strong>👤 المستخدم:</strong> ' . htmlspecialchars($log['user_name']) . ' (' . htmlspecialchars($log['user_role']) . ')</p>';
        $html .= '<p><strong>📅 التاريخ:</strong> ' . date('Y-m-d H:i:s', strtotime($log['created_at'])) . '</p>';
        $html .= '<p><strong>🌐 IP:</strong> ' . htmlspecialchars($log['ip_address']) . '</p>';
        $html .= '<p><strong>📂 الوحدة:</strong> ' . htmlspecialchars($log['module']) . '</p>';
        $html .= '<p><strong>⚡ الإجراء:</strong> ' . htmlspecialchars($log['action']) . '</p>';
        if ($log['item_name']) {
            $html .= '<p><strong>📌 العنصر:</strong> ' . htmlspecialchars($log['item_name']) . ' (ID: ' . $log['item_id'] . ')</p>';
        }
        if ($log['details']) {
            $html .= '<p><strong>📝 التفاصيل:</strong> ' . htmlspecialchars($log['details']) . '</p>';
        }
        if ($old_data) {
            $html .= '<hr><p><strong>🔄 البيانات القديمة:</strong></p><pre style="background:#f8f9fa;padding:10px;border-radius:5px;font-size:12px;max-height:200px;overflow-y:auto;">' . htmlspecialchars(json_encode($old_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
        }
        if ($new_data) {
            $html .= '<p><strong>🔄 البيانات الجديدة:</strong></p><pre style="background:#f8f9fa;padding:10px;border-radius:5px;font-size:12px;max-height:200px;overflow-y:auto;">' . htmlspecialchars(json_encode($new_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
        }
        $html .= '</div>';
        
        echo json_encode(['success' => true, 'html' => $html]);
    } else {
        echo json_encode(['success' => false, 'message' => 'النشاط غير موجود']);
    }
    exit;
}

// ============================================
// ✅ تعريف أسماء الوحدات والإجراءات
// ============================================
$module_names = [
    'product' => 'منتج',
    'customer' => 'عميل',
    'supplier' => 'مورد',
    'purchase_invoice' => 'فاتورة شراء',
    'sales_invoice' => 'فاتورة مبيعات',
    'receipt_voucher' => 'سند قبض',
    'payment_voucher' => 'سند صرف',
    'expense' => 'مصروف',
    'return' => 'مرتجع',
    'user' => 'مستخدم',
    'settings' => 'إعدادات',
    'system' => 'نظام',
    'inventory' => 'مخزون',
    'category' => 'قسم',
    'payment_method' => 'طريقة دفع',
    'party' => 'طرف عام',
    'points' => 'نقاط',
    'backup' => 'نسخ احتياطي'
];

$action_names = [
    'add' => 'إضافة',
    'edit' => 'تعديل',
    'delete' => 'حذف',
    'reset' => 'إعادة ضبط',
    'activate' => 'تفعيل',
    'trial' => 'فترة تجريبية'
];

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مراقبة النشاطات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .monitor-container { padding: 20px; max-width: 1400px; margin: 0 auto; }
        
        .card { background: var(--bg-card); border-radius: 10px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .btn { padding: 8px 16px; border: none; border-radius: 5px; cursor: pointer; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; transition: all 0.3s; font-weight: bold; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-sm { padding: 4px 10px; font-size: 11px; }
        
        .form-group { margin-bottom: 12px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 4px; color: var(--text-secondary); font-size: 13px; }
        .form-group input, .form-group select { width: 100%; padding: 8px 12px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); font-size: 13px; }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        
        .filter-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; align-items: end; }
        .filter-form .form-group { margin-bottom: 0; }
        .filter-form .btn { height: 38px; }
        
        .table-container { overflow-x: auto; max-height: 600px; overflow-y: auto; }
        .table-container table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .table-container th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 10; white-space: nowrap; }
        .table-container td { padding: 10px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
        .table-container tr:hover { background: var(--bg-hover); }
        
        .badge-action { padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; display: inline-block; }
        .badge-action.add { background: #d4edda; color: #155724; }
        .badge-action.edit { background: #fff3cd; color: #856404; }
        .badge-action.delete { background: #f8d7da; color: #721c24; }
        .badge-action.reset { background: #f8d7da; color: #721c24; }
        .badge-action.activate { background: #d4edda; color: #155724; }
        .badge-action.trial { background: #fff3cd; color: #856404; }
        
        .badge-module { padding: 2px 8px; border-radius: 12px; font-size: 10px; font-weight: bold; display: inline-block; }
        .badge-module.product { background: #d1ecf1; color: #0c5460; }
        .badge-module.customer { background: #d4edda; color: #155724; }
        .badge-module.supplier { background: #fff3cd; color: #856404; }
        .badge-module.purchase_invoice { background: #f8d7da; color: #721c24; }
        .badge-module.sales_invoice { background: #d4edda; color: #155724; }
        .badge-module.receipt_voucher { background: #d1ecf1; color: #0c5460; }
        .badge-module.payment_voucher { background: #f8d7da; color: #721c24; }
        .badge-module.expense { background: #f8d7da; color: #721c24; }
        .badge-module.return { background: #fff3cd; color: #856404; }
        .badge-module.user { background: #d1ecf1; color: #0c5460; }
        .badge-module.settings { background: #e8d5b7; color: #5d4037; }
        .badge-module.system { background: #dc3545; color: #fff; }
        .badge-module.inventory { background: #d1ecf1; color: #0c5460; }
        .badge-module.category { background: #d1ecf1; color: #0c5460; }
        .badge-module.payment_method { background: #d1ecf1; color: #0c5460; }
        .badge-module.party { background: #e8d5b7; color: #5d4037; }
        .badge-module.points { background: #fef3c7; color: #92400e; }
        .badge-module.backup { background: #d1ecf1; color: #0c5460; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px; margin-bottom: 15px; }
        .stat-item { background: var(--bg-secondary); padding: 12px; border-radius: 8px; text-align: center; border: 1px solid var(--border-color); }
        .stat-item .number { font-size: 20px; font-weight: bold; color: var(--primary-color); }
        .stat-item .label { font-size: 11px; color: var(--text-muted); }
        
        .modal-details { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 2000; }
        .modal-details.active { display: flex; }
        .modal-details-content { background: var(--bg-card); border-radius: 10px; padding: 25px; max-width: 750px; width: 95%; max-height: 90vh; overflow-y: auto; border: 1px solid var(--border-color); }
        .modal-details-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-details-header h3 { margin: 0; color: var(--text-primary); }
        .modal-details-close { background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-details-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        .modal-details-body { color: var(--text-primary); }
        .modal-details-body pre { background: var(--bg-secondary); padding: 10px; border-radius: 5px; font-size: 12px; max-height: 300px; overflow-y: auto; border: 1px solid var(--border-color); }
        
        .text-muted { color: var(--text-muted); }
        .text-success { color: #28a745; }
        .text-danger { color: #dc3545; }
        .text-warning { color: #ffc107; }
        
        .no-data { text-align: center; padding: 40px; color: var(--text-muted); }
        .no-data i { font-size: 48px; display: block; margin-bottom: 10px; }
        
        .btn-view-details { background: #17a2b8; color: #fff; border: none; padding: 4px 12px; border-radius: 4px; cursor: pointer; font-size: 11px; }
        .btn-view-details:hover { background: #138496; }
        
        .daily-chart { display: flex; gap: 8px; align-items: flex-end; height: 80px; padding: 10px 0; }
        .daily-bar { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 4px; }
        .daily-bar .bar { width: 100%; min-width: 20px; max-width: 40px; background: var(--primary-color); border-radius: 4px 4px 0 0; transition: all 0.3s; min-height: 4px; }
        .daily-bar .bar:hover { background: #f7971e; }
        .daily-bar .label { font-size: 10px; color: var(--text-muted); }
        .daily-bar .count { font-size: 10px; font-weight: bold; color: var(--text-primary); }
        
        .quick-filters { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
        .quick-filters .btn { padding: 4px 14px; font-size: 11px; border-radius: 20px; }
        .quick-filters .btn.active { background: var(--primary-color); color: #fff; }
        
        @media (max-width: 768px) {
            .filter-form { grid-template-columns: 1fr 1fr; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .card-title { flex-direction: column; align-items: stretch; }
        }
        @media (max-width: 480px) {
            .filter-form { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: 1fr; }
            .table-container { font-size: 11px; }
            .table-container th, .table-container td { padding: 6px; }
            .daily-chart { height: 60px; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="monitor-container">
            <div class="header-actions" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:20px;">
                <h2><i class="fas fa-eye"></i> مراقبة النشاطات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="reports.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة للتقارير</a>
                    <button onclick="window.location.reload()" class="btn btn-info"><i class="fas fa-sync-alt"></i> تحديث</button>
                </div>
            </div>
            
            <!-- ===== الإحصائيات السريعة ===== -->
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="number"><?php echo number_format($total_actions); ?></div>
                    <div class="label">📋 إجمالي النشاطات</div>
                </div>
                <?php foreach ($action_counts as $ac): ?>
                    <div class="stat-item">
                        <div class="number"><?php echo $ac['count']; ?></div>
                        <div class="label"><?php echo $action_names[$ac['action']] ?? $ac['action']; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- ===== النشاطات اليومية (رسم بياني بسيط) ===== -->
            <?php if (count($daily_stats) > 0): ?>
                <div class="card">
                    <div class="card-title">📊 النشاطات اليومية (آخر 7 أيام)</div>
                    <div class="daily-chart">
                        <?php 
                        $max_count = max(array_column($daily_stats, 'count')) ?: 1;
                        foreach (array_reverse($daily_stats) as $day): 
                            $height = max(4, ($day['count'] / $max_count) * 70);
                        ?>
                            <div class="daily-bar">
                                <span class="count"><?php echo $day['count']; ?></span>
                                <div class="bar" style="height: <?php echo $height; ?>px;"></div>
                                <span class="label"><?php echo date('d/m', strtotime($day['date'])); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- ===== أزرار فلتر سريع ===== -->
            <div class="quick-filters">
                <a href="monitor.php" class="btn <?php echo ($filter_action == 'all' && $filter_module == 'all') ? 'active btn-primary' : 'btn-secondary'; ?>">📋 الكل</a>
                <a href="monitor.php?filter_action=add" class="btn <?php echo $filter_action == 'add' ? 'active btn-primary' : 'btn-secondary'; ?>">✅ إضافة</a>
                <a href="monitor.php?filter_action=edit" class="btn <?php echo $filter_action == 'edit' ? 'active btn-primary' : 'btn-secondary'; ?>">✏️ تعديل</a>
                <a href="monitor.php?filter_action=delete" class="btn <?php echo $filter_action == 'delete' ? 'active btn-primary' : 'btn-secondary'; ?>">🗑️ حذف</a>
                <a href="monitor.php?filter_module=product" class="btn <?php echo $filter_module == 'product' ? 'active btn-primary' : 'btn-secondary'; ?>">📦 منتجات</a>
                <a href="monitor.php?filter_module=customer" class="btn <?php echo $filter_module == 'customer' ? 'active btn-primary' : 'btn-secondary'; ?>">👤 عملاء</a>
                <a href="monitor.php?filter_module=sales_invoice" class="btn <?php echo $filter_module == 'sales_invoice' ? 'active btn-primary' : 'btn-secondary'; ?>">📄 فواتير</a>
                <a href="monitor.php?filter_module=payment_method" class="btn <?php echo $filter_module == 'payment_method' ? 'active btn-primary' : 'btn-secondary'; ?>">💳 طرق دفع</a>
            </div>
            
            <!-- ===== نموذج الفلتر ===== -->
            <div class="card">
                <div class="card-title">🔍 فلترة متقدمة</div>
                <form method="GET" action="" class="filter-form">
                    <div class="form-group">
                        <label>الإجراء</label>
                        <select name="filter_action">
                            <option value="all">-- الكل --</option>
                            <?php foreach (array_keys($action_names) as $action): ?>
                                <option value="<?php echo $action; ?>" <?php echo ($filter_action == $action) ? 'selected' : ''; ?>>
                                    <?php echo $action_names[$action]; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>الوحدة</label>
                        <select name="filter_module">
                            <option value="all">-- الكل --</option>
                            <?php foreach (array_keys($module_names) as $module): ?>
                                <option value="<?php echo $module; ?>" <?php echo ($filter_module == $module) ? 'selected' : ''; ?>>
                                    <?php echo $module_names[$module]; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>المستخدم</label>
                        <select name="filter_user">
                            <option value="0">-- الكل --</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo ($filter_user == $u['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['full_name'] ?? $u['username']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>من تاريخ</label>
                        <input type="date" name="from_date" value="<?php echo $from_date; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>إلى تاريخ</label>
                        <input type="date" name="to_date" value="<?php echo $to_date; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>عدد النتائج</label>
                        <select name="limit">
                            <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50</option>
                            <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100</option>
                            <option value="200" <?php echo $limit == 200 ? 'selected' : ''; ?>>200</option>
                            <option value="500" <?php echo $limit == 500 ? 'selected' : ''; ?>>500</option>
                            <option value="1000" <?php echo $limit == 1000 ? 'selected' : ''; ?>>1000</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="grid-column: span 1;">
                        <label>بحث</label>
                        <input type="text" name="search" placeholder="بحث عن مستخدم/عنصر..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    
                    <div class="form-group" style="grid-column: span 1; display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-primary" style="flex:1;"><i class="fas fa-search"></i> بحث</button>
                        <a href="monitor.php" class="btn btn-secondary" style="flex:1;"><i class="fas fa-undo"></i> إعادة تعيين</a>
                    </div>
                </form>
            </div>
            
            <!-- ===== جدول النشاطات ===== -->
            <div class="card">
                <div class="card-title">
                    📋 سجل النشاطات
                    <span style="font-size:13px;color:var(--text-muted);font-weight:normal;">
                        (<?php echo count($activity_logs); ?> نشاط من <?php echo number_format($total_actions); ?>)
                    </span>
                </div>
                
                <?php if (count($activity_logs) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المستخدم</th>
                                    <th>الإجراء</th>
                                    <th>الوحدة</th>
                                    <th>العنصر</th>
                                    <th>التفاصيل</th>
                                    <th>التاريخ</th>
                                    <th>IP</th>
                                    <th>عرض</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activity_logs as $index => $log): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($log['user_name']); ?></strong>
                                            <br>
                                            <small style="color:var(--text-muted);font-size:10px;"><?php echo htmlspecialchars($log['user_role']); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge-action <?php echo $log['action']; ?>">
                                                <?php echo $action_names[$log['action']] ?? $log['action']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-module <?php echo $log['module']; ?>">
                                                <?php echo $module_names[$log['module']] ?? $log['module']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($log['item_name']): ?>
                                                <strong><?php echo htmlspecialchars($log['item_name']); ?></strong>
                                                <br>
                                                <small style="color:var(--text-muted);font-size:10px;">ID: <?php echo $log['item_id']; ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="max-width:150px;word-break:break-word;font-size:12px;">
                                            <?php echo htmlspecialchars($log['details'] ?? '-'); ?>
                                        </td>
                                        <td style="font-size:12px;white-space:nowrap;">
                                            <?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?>
                                        </td>
                                        <td style="font-size:11px;direction:ltr;text-align:center;">
                                            <?php echo htmlspecialchars($log['ip_address']); ?>
                                        </td>
                                        <td>
                                            <button class="btn-view-details" onclick="viewDetails(<?php echo $log['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-history"></i>
                        <p>لا توجد نشاطات تطابق معايير البحث</p>
                        <small style="color:var(--text-muted);">حاول تغيير معايير الفلتر أو البحث</small>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- ===== تذييل ===== -->
            <div style="text-align:center;font-size:12px;color:var(--text-muted);margin-top:10px;padding-top:15px;border-top:1px solid var(--border-color);">
                تم إنشاء هذا التقرير في <?php echo date('Y-m-d H:i'); ?>
                <br>
                <?php echo $system_name; ?> - سجل مراقبة النشاطات
            </div>
        </div>
    </div>

    <!-- ===== مودال عرض التفاصيل ===== -->
    <div class="modal-details" id="detailsModal">
        <div class="modal-details-content">
            <div class="modal-details-header">
                <h3><i class="fas fa-info-circle"></i> تفاصيل النشاط</h3>
                <button class="modal-details-close" onclick="closeDetails()">&times;</button>
            </div>
            <div class="modal-details-body" id="detailsBody">
                <p style="text-align:center;color:var(--text-muted);">جاري التحميل...</p>
            </div>
        </div>
    </div>

    <script>
        function viewDetails(id) {
            const modal = document.getElementById('detailsModal');
            const body = document.getElementById('detailsBody');
            
            modal.classList.add('active');
            body.innerHTML = '<p style="text-align:center;color:var(--text-muted);">⏳ جاري تحميل التفاصيل...</p>';
            
            fetch('monitor.php?action=get_activity_details&id=' + id)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        body.innerHTML = data.html;
                    } else {
                        body.innerHTML = '<p style="color:#dc3545;">❌ ' + data.message + '</p>';
                    }
                })
                .catch(error => {
                    body.innerHTML = '<p style="color:#dc3545;">❌ حدث خطأ في جلب التفاصيل</p>';
                    console.error('Error:', error);
                });
        }
        
        function closeDetails() {
            document.getElementById('detailsModal').classList.remove('active');
        }
        
        // إغلاق المودال بالضغط خارجها
        window.onclick = function(event) {
            const modal = document.getElementById('detailsModal');
            if (event.target === modal) {
                closeDetails();
            }
        }
        
        // إغلاق المودال بضغط ESC
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeDetails();
            }
        });
    </script>
</body>
</html>