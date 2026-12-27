<?php
/**
 * إضافة سند صرف - مع دعم الأطراف العامة وتحديث فواتير الشراء
 * المسار: admin/add_payment.php
 * ✅ تسجيل النشاطات (إضافة سند صرف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../includes/auth.php';
checkLogin();
checkActivation();
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

// جلب قائمة العملاء والموردين والأطراف العامة وطرق الدفع
$customers = $pdo->query("SELECT id, name FROM customers ORDER BY name ASC")->fetchAll();
$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();
$parties = $pdo->query("SELECT id, name FROM parties WHERE type = 'general' ORDER BY name ASC")->fetchAll();

// ✅ جلب طرق الدفع من قاعدة البيانات
$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();

// ============================================
// ✅ معالجة حفظ سند الصرف
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $type = $_POST['type']; // customer / supplier / party
    $amount = floatval($_POST['amount']);
    $payment_method_id = intval($_POST['payment_method_id']);
    $notes = trim($_POST['notes']);
    $date = $_POST['date'] ?? date('Y-m-d');
    $user_id = $_SESSION['user_id'];
    
    if ($amount <= 0) {
        $error = '❌ المبلغ يجب أن يكون أكبر من صفر';
    } else {
        try {
            $pdo->beginTransaction();
            
            $voucher_no = generateVoucherNo('PAY');
            
            if ($type == 'supplier') {
                // ===== مورد =====
                $supplier_id = intval($_POST['party_id']);
                if ($supplier_id <= 0) {
                    throw new Exception('❌ الرجاء اختيار المورد');
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO payment_vouchers 
                    (voucher_no, customer_id, supplier_id, party_id, amount, payment_method_id, notes, date, created_by, status) 
                    VALUES (?, NULL, ?, NULL, ?, ?, ?, ?, ?, 'completed')
                ");
                $stmt->execute([
                    $voucher_no,
                    $supplier_id,
                    $amount,
                    $payment_method_id,
                    $notes,
                    $date,
                    $user_id
                ]);
                
                $reference_type = 'payment_voucher';
                $reference_id = $pdo->lastInsertId();
                $transaction_note = 'سند صرف للمورد ' . $voucher_no . ($notes ? ' - ' . $notes : '');
                
                // ✅ تسجيل نشاط إضافة سند صرف
                logActivity($pdo, 'add', 'payment_voucher', $reference_id, $voucher_no, null, json_encode($_POST), 'تم إضافة سند صرف للمورد');
                
                // ✅ تحديث فاتورة الشراء
                $stmt = $pdo->prepare("
                    SELECT id, grand_total, paid_amount, remaining_amount 
                    FROM purchase_invoices 
                    WHERE supplier_id = ? AND payment_status IN ('unpaid', 'partial')
                    ORDER BY id ASC LIMIT 1
                ");
                $stmt->execute([$supplier_id]);
                $invoice = $stmt->fetch();
                
                if ($invoice) {
                    $new_paid = $invoice['paid_amount'] + $amount;
                    $new_remaining = $invoice['grand_total'] - $new_paid;
                    
                    if ($new_remaining <= 0.01) {
                        $payment_status = 'paid';
                        $new_remaining = 0;
                    } elseif ($new_paid > 0) {
                        $payment_status = 'partial';
                    } else {
                        $payment_status = 'unpaid';
                    }
                    
                    $stmt = $pdo->prepare("
                        UPDATE purchase_invoices 
                        SET paid_amount = ?, remaining_amount = ?, payment_status = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_paid, $new_remaining, $payment_status, $invoice['id']]);
                    
                    $stmt = $pdo->prepare("
                        UPDATE payment_vouchers 
                        SET notes = CONCAT(notes, ' - فاتورة: ', ?) 
                        WHERE id = ?
                    ");
                    $stmt->execute([$invoice['invoice_no'], $reference_id]);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO payment_transactions 
                        (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                        VALUES (?, ?, 'withdraw', 'purchase_invoice', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $payment_method_id,
                        $amount,
                        $invoice['id'],
                        'سداد فاتورة شراء ' . $invoice['invoice_no'] . ($notes ? ' - ' . $notes : ''),
                        $user_id
                    ]);
                }
                
            } elseif ($type == 'party') {
                // ===== طرف عام =====
                $party_id = intval($_POST['party_id']);
                if ($party_id <= 0) {
                    throw new Exception('❌ الرجاء اختيار الطرف');
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO payment_vouchers 
                    (voucher_no, customer_id, supplier_id, party_id, amount, payment_method_id, notes, date, created_by, status) 
                    VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, ?, 'completed')
                ");
                $stmt->execute([
                    $voucher_no,
                    $party_id,
                    $amount,
                    $payment_method_id,
                    $notes,
                    $date,
                    $user_id
                ]);
                
                $reference_type = 'payment_voucher';
                $reference_id = $pdo->lastInsertId();
                $transaction_note = 'سند صرف للطرف ' . $voucher_no . ($notes ? ' - ' . $notes : '');
                
                // ✅ تسجيل نشاط إضافة سند صرف
                logActivity($pdo, 'add', 'payment_voucher', $reference_id, $voucher_no, null, json_encode($_POST), 'تم إضافة سند صرف للطرف العام');
                
            } else {
                // ===== عميل =====
                $customer_id = intval($_POST['party_id']);
                if ($customer_id <= 0) {
                    throw new Exception('❌ الرجاء اختيار العميل');
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO payment_vouchers 
                    (voucher_no, customer_id, supplier_id, party_id, amount, payment_method_id, notes, date, created_by, status) 
                    VALUES (?, ?, NULL, NULL, ?, ?, ?, ?, ?, 'completed')
                ");
                $stmt->execute([
                    $voucher_no,
                    $customer_id,
                    $amount,
                    $payment_method_id,
                    $notes,
                    $date,
                    $user_id
                ]);
                
                $reference_type = 'payment_voucher';
                $reference_id = $pdo->lastInsertId();
                $transaction_note = 'سند صرف للعميل ' . $voucher_no . ($notes ? ' - ' . $notes : '');
                
                // ✅ تسجيل نشاط إضافة سند صرف
                logActivity($pdo, 'add', 'payment_voucher', $reference_id, $voucher_no, null, json_encode($_POST), 'تم إضافة سند صرف للعميل');
            }
            
            // 🔻 خصم من رصيد طريقة الدفع
            $stmt = $pdo->prepare("
                UPDATE payment_balances SET balance = balance - ? WHERE payment_method_id = ?
            ");
            $stmt->execute([$amount, $payment_method_id]);
            
            if ($stmt->rowCount() == 0) {
                $stmt = $pdo->prepare("INSERT INTO payment_balances (payment_method_id, balance) VALUES (?, ?)");
                $stmt->execute([$payment_method_id, -$amount]);
            }
            
            // ✅ تسجيل الحركة
            if (!isset($invoice) || !$invoice) {
                $stmt = $pdo->prepare("
                    INSERT INTO payment_transactions 
                    (payment_method_id, amount, type, reference_type, reference_id, notes, created_by) 
                    VALUES (?, ?, 'withdraw', ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $payment_method_id,
                    $amount,
                    $reference_type,
                    $reference_id,
                    $transaction_note,
                    $user_id
                ]);
            }
            
            $pdo->commit();
            header('Location: payment_vouchers.php?msg=added');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة سند صرف - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .voucher-container { padding: 20px; max-width: 600px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: var(--primary-color); outline: none; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .type-btns { display: flex; gap: 10px; flex-wrap: wrap; }
        .type-btns .btn { flex: 1; min-width: 80px; }
        .type-btns .btn.active { background: var(--primary-color); color: #fff; }
        .type-btns .btn.success { background: #28a745; color: #fff; }
        .type-btns .btn.info { background: #17a2b8; color: #fff; }
        .party-group { display: none; }
        .party-group.active { display: block; }
        .alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .info-text { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="voucher-container">
            <h2><i class="fas fa-plus"></i> إضافة سند صرف</h2>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-title">📋 بيانات السند</div>
                <form method="POST" id="paymentForm">
                    <div class="form-group">
                        <label>نوع الصرف *</label>
                        <div class="type-btns">
                            <button type="button" class="btn btn-primary active" onclick="setType('customer', this)">👤 عميل</button>
                            <button type="button" class="btn btn-success" onclick="setType('supplier', this)">🏢 مورد</button>
                            <button type="button" class="btn btn-info" onclick="setType('party', this)">👥 طرف عام</button>
                        </div>
                        <input type="hidden" id="paymentType" name="type" value="customer">
                    </div>
                    
                    <div class="party-group active" id="partyGroup">
                        <div class="form-group">
                            <label id="partyLabel">اختر العميل *</label>
                            <select id="partySelect" name="party_id">
                                <option value="">-- اختر --</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>💰 المبلغ *</label>
                            <input type="number" name="amount" step="0.01" placeholder="0.00" required>
                        </div>
                        <div class="form-group">
                            <label>📅 التاريخ</label>
                            <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>🏦 طريقة الدفع *</label>
                        <select name="payment_method_id" required>
                            <option value="">-- اختر طريقة الدفع --</option>
                            <?php foreach ($paymentMethods as $pm): ?>
                                <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>📝 البيان</label>
                        <textarea name="notes" rows="3" placeholder="أدخل بيان السند..."></textarea>
                    </div>
                    
                    <div style="display:flex;gap:10px;margin-top:20px;">
                        <button type="submit" class="btn btn-success" style="flex:1;"><i class="fas fa-save"></i> حفظ</button>
                        <a href="payment_vouchers.php" class="btn btn-secondary" style="flex:1;"><i class="fas fa-times"></i> إلغاء</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let customers = <?php echo json_encode($customers); ?> || [];
        let suppliers = <?php echo json_encode($suppliers); ?> || [];
        let parties = <?php echo json_encode($parties); ?> || [];
        
        function setType(type, btn) {
            document.querySelectorAll('.type-btns .btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            
            document.getElementById('paymentType').value = type;
            
            const partyGroup = document.getElementById('partyGroup');
            const partySelect = document.getElementById('partySelect');
            const partyLabel = document.getElementById('partyLabel');
            
            partyGroup.classList.remove('active');
            
            if (type === 'customer') {
                partyGroup.classList.add('active');
                partyLabel.textContent = 'اختر العميل *';
                partySelect.innerHTML = '<option value="">-- اختر --</option>';
                customers.forEach(c => {
                    partySelect.innerHTML += `<option value="${c.id}">${c.name}</option>`;
                });
                partySelect.required = true;
                
            } else if (type === 'supplier') {
                partyGroup.classList.add('active');
                partyLabel.textContent = 'اختر المورد *';
                partySelect.innerHTML = '<option value="">-- اختر --</option>';
                suppliers.forEach(s => {
                    partySelect.innerHTML += `<option value="${s.id}">${s.name}</option>`;
                });
                partySelect.required = true;
                
            } else if (type === 'party') {
                partyGroup.classList.add('active');
                partyLabel.textContent = 'اختر الطرف *';
                partySelect.innerHTML = '<option value="">-- اختر --</option>';
                parties.forEach(p => {
                    partySelect.innerHTML += `<option value="${p.id}">${p.name}</option>`;
                });
                partySelect.required = true;
            }
        }
    </script>
</body>
</html>