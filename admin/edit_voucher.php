<?php
/**
 * تعديل سند (قبض/صرف) مع تحديث الرصيد
 * المسار: admin/edit_voucher.php
 * ✅ تسجيل النشاطات (تعديل سند)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();

// فقط المدير يمكنه التعديل
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : 'receipt';

if ($id == 0) {
    header('Location: ' . ($type == 'receipt' ? 'receipt_vouchers.php' : 'payment_vouchers.php'));
    exit;
}

// جلب بيانات السند
if ($type == 'receipt') {
    $stmt = $pdo->prepare("
        SELECT r.*, c.name as customer_name, s.name as supplier_name,
               pm.name as payment_method_name
        FROM receipt_vouchers r
        LEFT JOIN customers c ON r.customer_id = c.id
        LEFT JOIN suppliers s ON r.supplier_id = s.id
        LEFT JOIN payment_methods pm ON r.payment_method_id = pm.id
        WHERE r.id = ?
    ");
} else {
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as customer_name, s.name as supplier_name,
               pm.name as payment_method_name
        FROM payment_vouchers p
        LEFT JOIN customers c ON p.customer_id = c.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        LEFT JOIN payment_methods pm ON p.payment_method_id = pm.id
        WHERE p.id = ?
    ");
}
$stmt->execute([$id]);
$voucher = $stmt->fetch();

if (!$voucher) {
    header('Location: ' . ($type == 'receipt' ? 'receipt_vouchers.php' : 'payment_vouchers.php'));
    exit;
}

// جلب قائمة العملاء والموردين وطرق الدفع
$customers = $pdo->query("SELECT id, name FROM customers ORDER BY name ASC")->fetchAll();
$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$error = '';
$success = '';

// ============================================
// ✅ معالجة التعديل مع تحديث الرصيد
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $new_amount = floatval($_POST['amount']);
    $new_payment_method_id = intval($_POST['payment_method_id']);
    $notes = trim($_POST['notes']);
    $date = $_POST['date'];
    $status = $_POST['status'];
    
    $old_amount = $voucher['amount'];
    $old_payment_method_id = $voucher['payment_method_id'];
    
    // ✅ جلب البيانات القديمة لتسجيل النشاط
    $old_voucher_data = $voucher;
    
    if ($new_amount <= 0) {
        $error = '❌ المبلغ يجب أن يكون أكبر من صفر';
    } else {
        try {
            // ✅ بدء المعاملة
            $pdo->beginTransaction();
            
            // ✅ 1. تحديث بيانات السند
            if ($type == 'receipt') {
                $stmt = $pdo->prepare("
                    UPDATE receipt_vouchers SET 
                        amount = ?, 
                        payment_method_id = ?, 
                        notes = ?, 
                        date = ?, 
                        status = ?
                    WHERE id = ?
                ");
            } else {
                $stmt = $pdo->prepare("
                    UPDATE payment_vouchers SET 
                        amount = ?, 
                        payment_method_id = ?, 
                        notes = ?, 
                        date = ?, 
                        status = ?
                    WHERE id = ?
                ");
            }
            $stmt->execute([$new_amount, $new_payment_method_id, $notes, $date, $status, $id]);
            
            // ✅ 2. تحديث الرصيد إذا تغير المبلغ أو طريقة الدفع
            if ($old_amount != $new_amount || $old_payment_method_id != $new_payment_method_id) {
                $reference_type = ($type == 'receipt') ? 'receipt_voucher_edit' : 'payment_voucher_edit';
                
                // 2.1 استرداد المبلغ القديم (عكس العملية الأصلية)
                if ($old_amount > 0) {
                    if ($type == 'receipt') {
                        // سند قبض -> استرداد (نقصان)
                        updateBalanceAfterDelete(
                            $pdo, 
                            $old_payment_method_id, 
                            $old_amount, 
                            'subtract', 
                            $reference_type . '_old', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    } else {
                        // سند صرف -> استرداد (زيادة)
                        updateBalanceAfterDelete(
                            $pdo, 
                            $old_payment_method_id, 
                            $old_amount, 
                            'add', 
                            $reference_type . '_old', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    }
                }
                
                // 2.2 إضافة المبلغ الجديد (تنفيذ العملية الجديدة)
                if ($new_amount > 0) {
                    if ($type == 'receipt') {
                        // سند قبض -> إيداع (زيادة)
                        updateBalanceAfterDelete(
                            $pdo, 
                            $new_payment_method_id, 
                            $new_amount, 
                            'add', 
                            $reference_type . '_new', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    } else {
                        // سند صرف -> سحب (نقصان)
                        updateBalanceAfterDelete(
                            $pdo, 
                            $new_payment_method_id, 
                            $new_amount, 
                            'subtract', 
                            $reference_type . '_new', 
                            $id, 
                            $_SESSION['user_id']
                        );
                    }
                }
            }
            
            // ✅ تسجيل نشاط التعديل
            logActivity($pdo, 'edit', ($type == 'receipt') ? 'receipt_voucher' : 'payment_voucher', $id, $voucher['voucher_no'], json_encode($old_voucher_data), json_encode($_POST), 'تم تعديل سند');
            
            // ✅ تأكيد المعاملة
            $pdo->commit();
            $success = '✅ تم تحديث السند وتحديث الرصيد بنجاح';
            
            // ✅ إعادة التوجيه بعد 2 ثانية
            header('Location: ' . ($type == 'receipt' ? 'receipt_vouchers.php' : 'payment_vouchers.php') . '?msg=updated');
            exit;
            
        } catch (Exception $e) {
            // ✅ في حالة الخطأ، نقوم بالتراجع عن المعاملة فقط إذا كانت نشطة
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Exception $rollbackError) {
                // تجاهل خطأ التراجع
            }
            $error = '❌ حدث خطأ: ' . $e->getMessage();
        }
    }
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency = defined('SYSTEM_CURRENCY') ? SYSTEM_CURRENCY : 'ريال';
$type_label = $type == 'receipt' ? 'سند قبض' : 'سند صرف';
$type_icon = $type == 'receipt' ? '💰' : '💸';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل <?php echo $type_label; ?> - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .edit-container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-group { display: flex; gap: 10px; margin-top: 20px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 15px; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .info-text { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .balance-update-info { background: #d1ecf1; padding: 10px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="edit-container">
            <h2><i class="fas fa-edit"></i> تعديل <?php echo $type_label; ?></h2>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if (isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-title">
                    <?php echo $type_icon; ?> <?php echo $voucher['voucher_no']; ?>
                    <span style="font-size:13px;color:var(--text-muted);font-weight:normal;">
                        <?php echo date('Y-m-d', strtotime($voucher['date'])); ?>
                    </span>
                </div>
                
                <div class="balance-update-info">
                    <strong>ℹ️ ملاحظة:</strong> عند تغيير المبلغ أو طريقة الدفع، سيتم تحديث الرصيد تلقائياً.
                </div>
                
                <form method="POST" id="editForm">
                    <div class="form-group">
                        <label>👤 الطرف</label>
                        <input type="text" value="<?php echo htmlspecialchars($voucher['customer_name'] ?? $voucher['supplier_name'] ?? 'غير محدد'); ?>" disabled>
                        <small class="info-text">لا يمكن تغيير الطرف بعد الإنشاء</small>
                    </div>
                    
                    <div class="form-group">
                        <label>💰 المبلغ *</label>
                        <input type="number" name="amount" step="0.01" value="<?php echo $voucher['amount']; ?>" required>
                        <small class="info-text">المبلغ القديم: <?php echo number_format($voucher['amount'], 2) . ' ' . $currency; ?></small>
                    </div>
                    
                    <div class="form-group">
                        <label>🏦 طريقة الدفع *</label>
                        <select name="payment_method_id" required>
                            <?php foreach ($paymentMethods as $pm): ?>
                                <option value="<?php echo $pm['id']; ?>" <?php echo ($voucher['payment_method_id'] == $pm['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($pm['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>📅 التاريخ</label>
                        <input type="date" name="date" value="<?php echo $voucher['date']; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>📊 الحالة</label>
                        <select name="status">
                            <option value="completed" <?php echo ($voucher['status'] == 'completed') ? 'selected' : ''; ?>>✅ منتهي</option>
                            <option value="pending" <?php echo ($voucher['status'] == 'pending') ? 'selected' : ''; ?>>⏳ معلق</option>
                            <option value="cancelled" <?php echo ($voucher['status'] == 'cancelled') ? 'selected' : ''; ?>>❌ ملغي</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>📝 البيان</label>
                        <textarea name="notes" rows="3"><?php echo htmlspecialchars($voucher['notes']); ?></textarea>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-success" id="submitBtn"><i class="fas fa-save"></i> حفظ التعديلات</button>
                        <a href="<?php echo $type == 'receipt' ? 'receipt_vouchers.php' : 'payment_vouchers.php'; ?>" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // ✅ منع النقر المزدوج على زر الحفظ
        document.getElementById('editForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('submitBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
            btn.disabled = true;
        });
    </script>
</body>
</html>