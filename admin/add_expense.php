<?php
/**
 * إضافة مصروف جديد - مع إمكانية إضافة فئة جديدة
 * المسار: admin/add_expense.php
 * ✅ دعم تعدد اللغات
 * ✅ تسجيل النشاطات (إضافة مصروف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
require_once '../includes/language.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$current_lang = getCurrentLanguage();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ج.م';

// جلب طرق الدفع
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

// جلب الفئات الموجودة مسبقاً
$existing_categories = $pdo->query("SELECT DISTINCT category FROM expenses ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

// معالجة إضافة المصروف
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $category = trim($_POST['category']);
    $new_category = trim($_POST['new_category'] ?? '');
    $amount = floatval($_POST['amount']);
    $payment_method_id = intval($_POST['payment_method_id']);
    $notes = trim($_POST['notes']);
    $date = $_POST['date'] ?? date('Y-m-d');
    $status = $_POST['status'] ?? 'completed';
    
    if (!empty($new_category)) {
        $category = $new_category;
    }
    
    if (empty($category)) {
        $error = '❌ ' . __('required_field', 'الرجاء إدخال فئة المصروف');
    } elseif ($amount <= 0) {
        $error = '❌ ' . __('invalid_data', 'الرجاء إدخال مبلغ صحيح');
    } else {
        try {
            $pdo->beginTransaction();
            
            $expense_no = generateVoucherNo('EXP');
            $user_id = $_SESSION['user_id'];
            
            $stmt = $pdo->prepare("
                INSERT INTO expenses 
                (expense_no, category, amount, payment_method_id, notes, date, status, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $expense_no,
                $category,
                $amount,
                $payment_method_id,
                $notes,
                $date,
                $status,
                $user_id
            ]);
            $expense_id = $pdo->lastInsertId();
            
            // ✅ تسجيل نشاط إضافة مصروف
            logActivity($pdo, 'add', 'expense', $expense_id, $expense_no, null, json_encode($_POST), 'تم إضافة مصروف جديد: ' . $category . ' - ' . number_format($amount, 2));
            
            $voucher_no = generateVoucherNo('PAY');
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_vouchers 
                (voucher_no, customer_id, supplier_id, amount, payment_method_id, notes, date, created_by, status) 
                VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, 'completed')
            ");
            $stmt->execute([
                $voucher_no,
                $amount,
                $payment_method_id,
                'مصروف: ' . $category . ' - ' . ($notes ?: 'بدون بيان'),
                $date,
                $user_id
            ]);
            
            $stmt = $pdo->prepare("
                UPDATE payment_balances SET balance = balance - ? WHERE payment_method_id = ?
            ");
            $stmt->execute([$amount, $payment_method_id]);
            
            if ($stmt->rowCount() == 0) {
                $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                $stmt->execute([$payment_method_id, -$amount]);
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions 
                (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                VALUES (?, ?, 'withdraw', 'expense', ?, ?, ?)
            ");
            $stmt->execute([
                $payment_method_id,
                $amount,
                $expense_id,
                'مصروف ' . $expense_no . ' - ' . $category,
                $user_id
            ]);
            
            $pdo->commit();
            header('Location: expenses.php?msg=added');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ ' . __('error_occurred', 'حدث خطأ: ') . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="<?php echo $current_lang; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('add_expense'); ?> - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .expense-container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .info-text { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .category-group { display: flex; gap: 10px; align-items: center; }
        .category-group select { flex: 2; }
        .category-group input { flex: 2; }
        .category-group .btn { flex: 1; min-width: 80px; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .category-group { flex-wrap: wrap; } .category-group select, .category-group input, .category-group .btn { flex: 1 1 100%; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="expense-container">
            <h2><i class="fas fa-plus"></i> <?php echo __('add_expense'); ?></h2>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-title">📋 <?php echo __('expense_data', 'بيانات المصروف'); ?></div>
                
                <form method="POST">
                    <div class="form-group">
                        <label><?php echo __('expense_category'); ?></label>
                        <div class="category-group">
                            <select id="categorySelect" name="category" onchange="toggleCategoryInput()">
                                <option value="">-- <?php echo __('select_category', 'اختر فئة موجودة'); ?> --</option>
                                <?php foreach ($existing_categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                                <?php endforeach; ?>
                                <option value="__new__">➕ <?php echo __('add_category', 'إضافة فئة جديدة'); ?></option>
                            </select>
                            <input type="text" id="newCategoryInput" name="new_category" placeholder="<?php echo __('add_category', 'أدخل فئة جديدة...'); ?>" style="display:none;">
                        </div>
                        <small class="info-text"><?php echo __('category_hint', 'يمكنك اختيار فئة موجودة أو إضافة فئة جديدة'); ?></small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><?php echo __('amount'); ?></label>
                            <input type="number" name="amount" step="0.01" placeholder="0.00" required>
                        </div>
                        <div class="form-group">
                            <label><?php echo __('date'); ?></label>
                            <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><?php echo __('payment_method'); ?></label>
                        <select name="payment_method_id" required>
                            <option value="">-- <?php echo __('select_payment_method', 'اختر طريقة الدفع'); ?> --</option>
                            <?php foreach ($paymentMethods as $pm): ?>
                                <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label><?php echo __('status'); ?></label>
                        <select name="status">
                            <option value="completed">✅ <?php echo __('completed', 'منتهي'); ?></option>
                            <option value="pending">⏳ <?php echo __('pending', 'معلق'); ?></option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label><?php echo __('notes'); ?></label>
                        <textarea name="notes" rows="3" placeholder="<?php echo __('expense_notes', 'أدخل بيان المصروف...'); ?>"></textarea>
                    </div>
                    
                    <div style="display:flex;gap:10px;margin-top:20px;">
                        <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> <?php echo __('save'); ?></button>
                        <a href="expenses.php" class="btn btn-secondary" style="flex:1;"><i class="fas fa-times"></i> <?php echo __('cancel'); ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function toggleCategoryInput() {
            const select = document.getElementById('categorySelect');
            const input = document.getElementById('newCategoryInput');
            
            if (select.value === '__new__') {
                input.style.display = 'block';
                input.required = true;
                input.focus();
            } else {
                input.style.display = 'none';
                input.required = false;
                input.value = '';
            }
        }
    </script>
</body>
</html>