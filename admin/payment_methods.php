<?php
/**
 * إدارة طرق الدفع مع الأرصدة والحركات - مع نظام قفل الحذف
 * المسار: admin/payment_methods.php
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف - تفعيل/إلغاء - إيداع)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

// ============================================
// ✅ دالة التحقق من وجود عمود في الجدول
// ============================================
function columnExists($pdo, $table, $column) {
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return $stmt->fetch() !== false;
    } catch (Exception $e) {
        return false;
    }
}

// ============================================
// ✅ دالة جلب عدد السجلات المرتبطة بطريقة الدفع
// ============================================
function getPaymentMethodUsage($pdo, $method_id) {
    $usage = [
        'invoices' => 0,
        'purchase_invoices' => 0,
        'receipt_vouchers' => 0,
        'payment_vouchers' => 0,
        'transactions' => 0,
        'total' => 0
    ];
    
    if (columnExists($pdo, 'invoices', 'payment_method_id')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE payment_method_id = ? AND paid_amount > 0");
        $stmt->execute([$method_id]);
        $usage['invoices'] = intval($stmt->fetchColumn());
    }
    
    if (columnExists($pdo, 'purchase_invoices', 'payment_method_id')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM purchase_invoices WHERE payment_method_id = ? AND paid_amount > 0");
        $stmt->execute([$method_id]);
        $usage['purchase_invoices'] = intval($stmt->fetchColumn());
    }
    
    if (columnExists($pdo, 'receipt_vouchers', 'payment_method_id')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM receipt_vouchers WHERE payment_method_id = ?");
        $stmt->execute([$method_id]);
        $usage['receipt_vouchers'] = intval($stmt->fetchColumn());
    }
    
    if (columnExists($pdo, 'payment_vouchers', 'payment_method_id')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_vouchers WHERE payment_method_id = ?");
        $stmt->execute([$method_id]);
        $usage['payment_vouchers'] = intval($stmt->fetchColumn());
    }
    
    if (columnExists($pdo, 'payment_transactions', 'payment_method_id')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_transactions WHERE payment_method_id = ?");
        $stmt->execute([$method_id]);
        $usage['transactions'] = intval($stmt->fetchColumn());
    }
    
    $usage['total'] = $usage['invoices'] + $usage['purchase_invoices'] + 
                      $usage['receipt_vouchers'] + $usage['payment_vouchers'] + 
                      $usage['transactions'];
    
    return $usage;
}

// ============================================
// ✅ معالجة إضافة طريقة دفع
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_payment_method'])) {
    $name = trim($_POST['name']);
    $type = $_POST['type'] ?? 'other';
    $account_number = trim($_POST['account_number'] ?? '');
    $account_name = trim($_POST['account_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($name)) {
        $error = '❌ الرجاء إدخال اسم طريقة الدفع';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_methods WHERE name = ?");
            $stmt->execute([$name]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception('⚠️ اسم طريقة الدفع موجود مسبقاً');
            }
            
            $pdo->beginTransaction();
            
            $stmt = $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM payment_methods");
            $next_sort_order = $stmt->fetchColumn();
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_methods (name, type, account_number, account_name, is_active, sort_order) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $type, $account_number, $account_name, $is_active, $next_sort_order]);
            
            $method_id = $pdo->lastInsertId();
            
            // ✅ تسجيل نشاط إضافة طريقة دفع
            logActivity($pdo, 'add', 'payment_method', $method_id, $name, null, json_encode($_POST), 'تم إضافة طريقة دفع جديدة');
            
            $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, 0)");
            $stmt->execute([$method_id]);
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, notes, created_by) 
                VALUES (?, 0, 'adjust', ?, ?)
            ");
            $stmt->execute([$method_id, 'فتح حساب طريقة دفع جديدة: ' . $name, $_SESSION['user_id']]);
            
            $pdo->commit();
            
            if (function_exists('refreshPaymentMethodsSession')) {
                refreshPaymentMethodsSession($pdo);
            }
            
            header('Location: payment_methods.php?msg=added');
            exit;
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = '❌ ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ معالجة تعديل طريقة دفع
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_payment_method'])) {
    $id = intval($_POST['id']);
    $name = trim($_POST['name']);
    $type = $_POST['type'] ?? 'other';
    $account_number = trim($_POST['account_number'] ?? '');
    $account_name = trim($_POST['account_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : 0;
    
    if (empty($name) || $id == 0) {
        $error = '❌ بيانات غير صالحة';
    } else {
        try {
            // ✅ جلب البيانات القديمة لتسجيل النشاط
            $stmt = $pdo->prepare("SELECT * FROM payment_methods WHERE id = ?");
            $stmt->execute([$id]);
            $old_data = $stmt->fetch();
            
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_methods WHERE name = ? AND id != ?");
            $stmt->execute([$name, $id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception('⚠️ اسم طريقة الدفع موجود مسبقاً');
            }
            
            $stmt = $pdo->prepare("
                UPDATE payment_methods 
                SET name = ?, type = ?, account_number = ?, account_name = ?, is_active = ? 
                WHERE id = ?
            ");
            $stmt->execute([$name, $type, $account_number, $account_name, $is_active, $id]);
            
            // ✅ تسجيل نشاط تعديل طريقة دفع
            logActivity($pdo, 'edit', 'payment_method', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات طريقة الدفع');
            
            if (function_exists('refreshPaymentMethodsSession')) {
                refreshPaymentMethodsSession($pdo);
            }
            
            header('Location: payment_methods.php?msg=updated');
            exit;
        } catch (Exception $e) {
            $error = '❌ ' . $e->getMessage();
        }
    }
}

// ============================================
// ✅ تغيير حالة طريقة الدفع
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'toggle' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $status = isset($_GET['status']) ? intval($_GET['status']) : 0;
    
    try {
        // ✅ جلب البيانات لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT name FROM payment_methods WHERE id = ?");
        $stmt->execute([$id]);
        $name = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("UPDATE payment_methods SET is_active = ? WHERE id = ?");
        $stmt->execute([$status, $id]);
        
        // ✅ تسجيل نشاط تغيير حالة طريقة الدفع
        logActivity($pdo, 'edit', 'payment_method', $id, $name, null, null, 'تم ' . ($status ? 'تفعيل' : 'إلغاء تفعيل') . ' طريقة الدفع');
        
        if (function_exists('refreshPaymentMethodsSession')) {
            refreshPaymentMethodsSession($pdo);
        }
        
        header('Location: payment_methods.php?msg=updated');
        exit;
    } catch (Exception $e) {
        $_SESSION['delete_error'] = '❌ حدث خطأ: ' . $e->getMessage();
        header('Location: payment_methods.php?error=1');
        exit;
    }
}

// ============================================
// ✅ حذف طريقة دفع (مع نظام القفل)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // ✅ جلب الرصيد
    $stmt = $pdo->prepare("SELECT COALESCE(balance, 0) FROM payment_balances WHERE payment_method_id = ?");
    $stmt->execute([$id]);
    $balance = floatval($stmt->fetchColumn());
    
    // ✅ جلب اسم طريقة الدفع لتسجيل النشاط
    $stmt = $pdo->prepare("SELECT name FROM payment_methods WHERE id = ?");
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    
    $usage = getPaymentMethodUsage($pdo, $id);
    $total_usage = $usage['total'];
    
    // ✅ التحقق من وجود مبالغ مرتبطة
    if ($balance != 0) {
        // ✅ الرصيد ليس صفراً → قفل الحذف
        $_SESSION['delete_error'] = '🔒 لا يمكن حذف طريقة الدفع لأن رصيدها (' . number_format($balance, 2) . ' ' . $currency_name . ') ليس صفراً.';
        header('Location: payment_methods.php?error=1');
        exit;
    }
    
    // ✅ إذا كان هناك استخدام (معاملات مرتبطة) ولكن الرصيد صفر
    if ($total_usage > 0 && !isset($_GET['force'])) {
        $_SESSION['delete_warning'] = '⚠️ تحذير: طريقة الدفع هذه مستخدمة في ' . $total_usage . ' عملية مالية، ولكن رصيدها صفر. يمكن حذفها لأن الرصيد صفر.';
        header('Location: payment_methods.php?error=1&id=' . $id);
        exit;
    }
    
    // ✅ الحذف الفعلي (الرصيد = 0)
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            // ✅ تسجيل نشاط حذف طريقة دفع
            logActivity($pdo, 'delete', 'payment_method', $id, $name, null, null, 'تم حذف طريقة الدفع');
            
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("DELETE FROM payment_balances WHERE payment_method_id = ?");
            $stmt->execute([$id]);
            
            $stmt = $pdo->prepare("DELETE FROM payment_methods WHERE id = ?");
            $stmt->execute([$id]);
            
            $pdo->commit();
            
            if (function_exists('refreshPaymentMethodsSession')) {
                refreshPaymentMethodsSession($pdo);
            }
            
            header('Location: payment_methods.php?msg=deleted');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = '❌ حدث خطأ: ' . $e->getMessage();
            $_SESSION['delete_error'] = $error;
            header('Location: payment_methods.php?error=1');
            exit;
        }
    }
}

// ============================================
// ✅ فك القفل وحذف طريقة الدفع بالقوة (للمدير فقط)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'force_delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // ✅ فقط المدير يمكنه فك القفل
    if ($_SESSION['user_role'] !== 'admin') {
        header('Location: payment_methods.php?error=unauthorized');
        exit;
    }
    
    // ✅ جلب الرصيد
    $stmt = $pdo->prepare("SELECT COALESCE(balance, 0) FROM payment_balances WHERE payment_method_id = ?");
    $stmt->execute([$id]);
    $balance = floatval($stmt->fetchColumn());
    
    // ✅ جلب اسم طريقة الدفع لتسجيل النشاط
    $stmt = $pdo->prepare("SELECT name FROM payment_methods WHERE id = ?");
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        try {
            // ✅ تسجيل نشاط حذف طريقة دفع بالقوة
            logActivity($pdo, 'delete', 'payment_method', $id, $name, null, null, 'تم حذف طريقة الدفع بالقوة (تسوية الرصيد)');
            
            $pdo->beginTransaction();
            
            // ✅ إذا كان الرصيد غير صفر، نقوم بتسوية الرصيد إلى صفر أولاً
            if ($balance != 0) {
                // تسجيل حركة تسوية
                $stmt = $pdo->prepare("
                    INSERT INTO payment_transactions 
                    (payment_method_id, amount, type, notes, created_by) 
                    VALUES (?, ?, 'adjust', ?, ?)
                ");
                $stmt->execute([
                    $id, 
                    abs($balance), 
                    'تسوية رصيد قبل حذف طريقة الدفع (القيمة: ' . number_format($balance, 2) . ' ' . $currency_name . ')',
                    $_SESSION['user_id']
                ]);
                
                // تحديث الرصيد إلى صفر
                $stmt = $pdo->prepare("UPDATE payment_balances SET balance = 0 WHERE payment_method_id = ?");
                $stmt->execute([$id]);
            }
            
            // حذف طريقة الدفع
            $stmt = $pdo->prepare("DELETE FROM payment_methods WHERE id = ?");
            $stmt->execute([$id]);
            
            $pdo->commit();
            
            if (function_exists('refreshPaymentMethodsSession')) {
                refreshPaymentMethodsSession($pdo);
            }
            
            header('Location: payment_methods.php?msg=force_deleted');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = '❌ حدث خطأ: ' . $e->getMessage();
            $_SESSION['delete_error'] = $error;
            header('Location: payment_methods.php?error=1');
            exit;
        }
    }
}

// ============================================
// ✅ جلب طريقة دفع للتعديل (AJAX)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'get_method' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM payment_methods WHERE id = ?");
    $stmt->execute([$id]);
    $method = $stmt->fetch();
    header('Content-Type: application/json');
    echo json_encode($method);
    exit;
}

// ============================================
// ✅ جلب قائمة طرق الدفع مع الأرصدة
// ============================================
$methods = $pdo->query("
    SELECT pm.*, COALESCE(pb.balance, 0) as balance
    FROM payment_methods pm
    LEFT JOIN payment_balances pb ON pm.id = pb.payment_method_id
    ORDER BY pm.sort_order ASC
")->fetchAll();

$_SESSION['payment_methods'] = $methods;

// ============================================
// ✅ جلب سجل الحركات
// ============================================
$transactions = [];
if (isset($_GET['show_transactions']) && $_GET['show_transactions'] > 0) {
    $method_id = intval($_GET['show_transactions']);
    if (columnExists($pdo, 'payment_transactions', 'payment_method_id')) {
        $stmt = $pdo->prepare("
            SELECT pt.*, u.full_name as user_name, pm.name as method_name
            FROM payment_transactions pt
            LEFT JOIN users u ON pt.created_by = u.id
            LEFT JOIN payment_methods pm ON pt.payment_method_id = pm.id
            WHERE pt.payment_method_id = ?
            ORDER BY pt.id DESC LIMIT 50
        ");
        $stmt->execute([$method_id]);
        $transactions = $stmt->fetchAll();
    }
}

// ✅ عرض رسائل التحذير والأخطاء
$delete_error = '';
$delete_warning = '';
$delete_id = 0;

if (isset($_GET['error'])) {
    if (isset($_SESSION['delete_error'])) {
        $delete_error = $_SESSION['delete_error'];
        unset($_SESSION['delete_error']);
    }
    if (isset($_SESSION['delete_warning'])) {
        $delete_warning = $_SESSION['delete_warning'];
        unset($_SESSION['delete_warning']);
        $delete_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طرق الدفع - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .payment-container { padding: 20px; }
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
        .btn-xs { padding: 2px 6px; font-size: 10px; border-radius: 3px; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .balance-positive { color: #28a745; font-weight: bold; }
        .balance-negative { color: #dc3545; font-weight: bold; }
        .balance-zero { color: #999; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 500px; border: 1px solid var(--border-color); }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .modal-header h3 { margin: 0; color: var(--text-primary); }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: var(--text-muted); transition: all 0.3s; }
        .modal-close:hover { color: var(--text-primary); transform: rotate(90deg); }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .text-muted { color: var(--text-muted); }
        .usage-info { font-size: 12px; color: var(--text-muted); display: block; margin-top: 2px; }
        .btn-toggle { padding: 2px 8px; font-size: 11px; border-radius: 4px; }
        .btn-toggle.active { background: #28a745; color: #fff; }
        .btn-toggle.inactive { background: #dc3545; color: #fff; }
        .balance-status { font-size: 11px; }
        .locked-icon { color: #dc3545; margin-left: 3px; }
        .unlocked-icon { color: #28a745; margin-left: 3px; }
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; } 
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="payment-container">
            <div class="header-actions">
                <h2><i class="fas fa-credit-card"></i> طرق الدفع والأرصدة</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button class="btn btn-primary" onclick="openAddModal()"><i class="fas fa-plus"></i> إضافة طريقة دفع</button>
                </div>
            </div>
            
            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success">
                    <?php 
                        if ($_GET['msg'] == 'added') echo '✅ تم إضافة طريقة الدفع بنجاح';
                        elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث طريقة الدفع بنجاح';
                        elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف طريقة الدفع بنجاح';
                        elseif ($_GET['msg'] == 'force_deleted') echo '✅ تم حذف طريقة الدفع بالقوة مع تسوية الرصيد';
                    ?>
                </div>
            <?php endif; ?>
            
            <?php if ($delete_error): ?>
                <div class="alert alert-danger"><?php echo $delete_error; ?></div>
            <?php endif; ?>
            
            <?php if ($delete_warning): ?>
                <div class="alert alert-warning">
                    <?php echo $delete_warning; ?>
                    <br><br>
                    <a href="payment_methods.php?action=delete&id=<?php echo $delete_id; ?>&confirm=1&force=1" 
                       class="btn btn-danger btn-sm" 
                       onclick="return confirm('⚠️ هل أنت متأكد من حذف طريقة الدفع هذه؟\nالرصيد صفر، لكن هناك معاملات سابقة مرتبطة بها.')">
                        <i class="fas fa-trash"></i> نعم، احذف
                    </a>
                    <a href="payment_methods.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- ===== جدول طرق الدفع ===== -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم</th>
                            <th>النوع</th>
                            <th>رقم الحساب</th>
                            <th>اسم الحساب</th>
                            <th>الرصيد</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($methods) > 0): ?>
                            <?php foreach ($methods as $index => $m): 
                                $usage = getPaymentMethodUsage($pdo, $m['id']);
                                $total_usage = $usage['total'];
                                $balance = floatval($m['balance']);
                                
                                // ✅ تحديد حالة القفل
                                $is_locked = ($balance != 0);
                                $balance_class = $balance > 0 ? 'balance-positive' : ($balance < 0 ? 'balance-negative' : 'balance-zero');
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($m['name']); ?></strong>
                                        <?php if ($is_locked): ?>
                                            <span class="locked-icon" title="🔒 مقفلة (الرصيد غير صفر)">🔒</span>
                                        <?php else: ?>
                                            <span class="unlocked-icon" title="🔓 غير مقفلة (الرصيد صفر)">🔓</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($m['type'] == 'cash'): ?>💰 نقدي
                                        <?php elseif ($m['type'] == 'instapay'): ?>📱 انستا باي
                                        <?php elseif ($m['type'] == 'vodafone'): ?>📱 فودافون كاش
                                        <?php elseif ($m['type'] == 'bank'): ?>🏦 تحويل بنكي
                                        <?php else: ?>🔹 أخرى<?php endif; ?>
                                    </td>
                                    <td><?php echo $m['account_number'] ?? '-'; ?></td>
                                    <td><?php echo $m['account_name'] ?? '-'; ?></td>
                                    <td>
                                        <span class="<?php echo $balance_class; ?>">
                                            <?php echo number_format($balance, 2) . ' ' . $currency_name; ?>
                                            <?php if ($is_locked): ?>
                                                <br><span class="balance-status" style="color:#dc3545;font-size:10px;">🔒 مقفلة</span>
                                            <?php else: ?>
                                                <br><span class="balance-status" style="color:#28a745;font-size:10px;">🔓 غير مقفلة</span>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($m['is_active']): ?>
                                            <span class="badge badge-success">✅ نشط</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">❌ غير نشط</span>
                                        <?php endif; ?>
                                        <?php if ($total_usage > 0): ?>
                                            <br><span class="usage-info">📋 مستخدمة (<?php echo $total_usage; ?> عملية)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <!-- ===== تعديل ===== -->
                                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            
                                            <!-- ===== تفعيل/إلغاء ===== -->
                                            <?php if ($m['is_active']): ?>
                                                <a href="payment_methods.php?action=toggle&id=<?php echo $m['id']; ?>&status=0" 
                                                   class="btn btn-danger btn-sm btn-toggle inactive"
                                                   onclick="return confirm('⚠️ هل أنت متأكد من إلغاء تفعيل طريقة الدفع هذه؟')">
                                                    <i class="fas fa-pause"></i>
                                                </a>
                                            <?php else: ?>
                                                <a href="payment_methods.php?action=toggle&id=<?php echo $m['id']; ?>&status=1" 
                                                   class="btn btn-success btn-sm btn-toggle active"
                                                   onclick="return confirm('⚠️ هل أنت متأكد من تفعيل طريقة الدفع هذه؟')">
                                                    <i class="fas fa-play"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <!-- ===== حذف ===== -->
                                            <?php if ($is_locked): ?>
                                                <!-- 🔒 مقفلة - زر الحذف معطل -->
                                                <button class="btn btn-secondary btn-sm" disabled title="🔒 لا يمكن الحذف لأن الرصيد غير صفر">
                                                    <i class="fas fa-lock"></i>
                                                </button>
                                                <!-- ✅ فك القفل وحذف (للمدير فقط) -->
                                                <?php if ($_SESSION['user_role'] === 'admin'): ?>
                                                    <a href="payment_methods.php?action=force_delete&id=<?php echo $m['id']; ?>&confirm=1" 
                                                       class="btn btn-danger btn-sm"
                                                       onclick="return confirm('⚠️ تحذير: الرصيد غير صفر (<?php echo number_format($balance, 2) . ' ' . $currency_name; ?>).\nسيتم تسوية الرصيد إلى صفر ثم حذف طريقة الدفع.\nهل أنت متأكد؟')"
                                                       title="🔓 فك القفل وحذف (مدير فقط)">
                                                        <i class="fas fa-unlock"></i>
                                                    </a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- 🔓 غير مقفلة - يمكن الحذف -->
                                                <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $m['id']; ?>, <?php echo $total_usage; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <!-- ===== سجل الحركات ===== -->
                                            <button class="btn btn-info btn-sm" onclick="showTransactions(<?php echo $m['id']; ?>)">
                                                <i class="fas fa-history"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-credit-card" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد طرق دفع</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- ===== سجل الحركات ===== -->
            <?php if (count($transactions) > 0): ?>
                <div class="card">
                    <div class="card-title">
                        📋 سجل حركات طريقة الدفع
                        <a href="payment_methods.php" class="btn btn-secondary btn-sm">إخفاء</a>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المبلغ</th>
                                    <th>النوع</th>
                                    <th>البيان</th>
                                    <th>بواسطة</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $index => $t): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <span class="<?php echo $t['type'] == 'deposit' ? 'balance-positive' : 'balance-negative'; ?>">
                                                <?php echo ($t['type'] == 'deposit' ? '+' : '-') . number_format($t['amount'], 2) . ' ' . $currency_name; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($t['type'] == 'deposit'): ?>
                                                <span class="badge badge-success">✅ إيداع</span>
                                            <?php elseif ($t['type'] == 'withdraw'): ?>
                                                <span class="badge badge-danger">❌ صرف</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">🔄 تعديل</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($t['notes'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($t['user_name'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($t['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== مودال إضافة ===== -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus"></i> إضافة طريقة دفع</h3>
                <button class="modal-close" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="add_payment_method" value="1">
                <div class="form-group">
                    <label>الاسم *</label>
                    <input type="text" name="name" placeholder="مثال: انستا باي" required>
                </div>
                <div class="form-group">
                    <label>النوع *</label>
                    <select name="type" required>
                        <option value="cash">💰 نقدي</option>
                        <option value="instapay">📱 انستا باي</option>
                        <option value="vodafone">📱 فودافون كاش</option>
                        <option value="bank">🏦 تحويل بنكي</option>
                        <option value="other">🔹 أخرى</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>رقم الحساب</label>
                    <input type="text" name="account_number" placeholder="رقم الحساب أو المحفظة">
                </div>
                <div class="form-group">
                    <label>اسم الحساب</label>
                    <input type="text" name="account_name" placeholder="اسم صاحب الحساب">
                </div>
                <div class="form-group">
                    <label>حالة التفعيل</label>
                    <select name="is_active">
                        <option value="1">✅ نشط</option>
                        <option value="0">❌ غير نشط</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== مودال تعديل ===== -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> تعديل طريقة دفع</h3>
                <button class="modal-close" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="edit_payment_method" value="1">
                <input type="hidden" name="id" id="editId">
                <div class="form-group">
                    <label>الاسم *</label>
                    <input type="text" name="name" id="editName" required>
                </div>
                <div class="form-group">
                    <label>النوع *</label>
                    <select name="type" id="editType" required>
                        <option value="cash">💰 نقدي</option>
                        <option value="instapay">📱 انستا باي</option>
                        <option value="vodafone">📱 فودافون كاش</option>
                        <option value="bank">🏦 تحويل بنكي</option>
                        <option value="other">🔹 أخرى</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>رقم الحساب</label>
                    <input type="text" name="account_number" id="editAccountNumber" placeholder="رقم الحساب أو المحفظة">
                </div>
                <div class="form-group">
                    <label>اسم الحساب</label>
                    <input type="text" name="account_name" id="editAccountName" placeholder="اسم صاحب الحساب">
                </div>
                <div class="form-group">
                    <label>حالة التفعيل</label>
                    <select name="is_active" id="editIsActive">
                        <option value="1">✅ نشط</option>
                        <option value="0">❌ غير نشط</option>
                    </select>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                    <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeEditModal()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() {
            document.getElementById('addModal').classList.add('active');
            document.getElementById('addModal').style.display = 'flex';
            document.querySelector('#addModal input[name="name"]').value = '';
            document.querySelector('#addModal input[name="account_number"]').value = '';
            document.querySelector('#addModal input[name="account_name"]').value = '';
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
            document.getElementById('addModal').style.display = 'none';
        }
        
        function openEditModal(id) {
            fetch('payment_methods.php?action=get_method&id=' + id)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('editId').value = data.id;
                    document.getElementById('editName').value = data.name;
                    document.getElementById('editType').value = data.type;
                    document.getElementById('editAccountNumber').value = data.account_number || '';
                    document.getElementById('editAccountName').value = data.account_name || '';
                    document.getElementById('editIsActive').value = data.is_active ? 1 : 0;
                    
                    document.getElementById('editModal').classList.add('active');
                    document.getElementById('editModal').style.display = 'flex';
                })
                .catch(() => {
                    alert('❌ حدث خطأ في جلب البيانات');
                });
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
            document.getElementById('editModal').style.display = 'none';
        }
        
        function confirmDelete(id, usageCount) {
            let message = '⚠️ هل أنت متأكد من حذف طريقة الدفع هذه؟';
            if (usageCount > 0) {
                message = '⚠️ تحذير: هذه الطريقة مستخدمة في ' + usageCount + ' عملية مالية.\n\nالرصيد صفر، يمكن الحذف.\n\nهل أنت متأكد؟';
            }
            if (confirm(message)) {
                window.location.href = 'payment_methods.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        function showTransactions(id) {
            window.location.href = 'payment_methods.php?show_transactions=' + id;
        }
        
        window.onclick = function(event) {
            const addModal = document.getElementById('addModal');
            const editModal = document.getElementById('editModal');
            if (event.target === addModal) { closeAddModal(); }
            if (event.target === editModal) { closeEditModal(); }
        }
    </script>
</body>
</html>