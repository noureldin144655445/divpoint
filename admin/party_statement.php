<?php
/**
 * كشف حساب الطرف العام
 * المسار: admin/party_statement.php
 * ✅ معدل: إصلاح عكس نوع الحركة (قبض/صرف) + استخدام اسم العملة
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$party_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$currency_name = getCurrencySymbol();
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

if ($party_id == 0) {
    header('Location: parties.php');
    exit;
}

// جلب بيانات الطرف
$stmt = $pdo->prepare("SELECT * FROM parties WHERE id = ?");
$stmt->execute([$party_id]);
$party = $stmt->fetch();

if (!$party) {
    header('Location: parties.php');
    exit;
}

// ============================================
// ✅ جلب جميع الحركات (سندات قبض وصرف)
// ============================================
$stmt = $pdo->prepare("
    SELECT 
        'receipt' as type,
        voucher_no as reference_no,
        amount,
        payment_method_id,
        notes,
        date,
        created_at,
        created_by,
        status
    FROM receipt_vouchers 
    WHERE party_id = ?
    
    UNION ALL
    
    SELECT 
        'payment' as type,
        voucher_no as reference_no,
        amount,
        payment_method_id,
        notes,
        date,
        created_at,
        created_by,
        status
    FROM payment_vouchers 
    WHERE party_id = ?
    
    ORDER BY created_at ASC
");
$stmt->execute([$party_id, $party_id]);
$transactions = $stmt->fetchAll();

// ============================================
// ✅ حساب الرصيد الافتتاحي والختامي
// ============================================
$opening_balance = 0;
$closing_balance = 0;
$total_receipts = 0;
$total_payments = 0;

foreach ($transactions as $t) {
    if ($t['type'] == 'receipt') {
        $total_receipts += $t['amount'];
        $closing_balance += $t['amount'];
    } else {
        $total_payments += $t['amount'];
        $closing_balance -= $t['amount'];
    }
}

// ✅ جلب أسماء طرق الدفع
$payment_methods = [];
$stmt = $pdo->query("SELECT id, name FROM payment_methods");
while ($row = $stmt->fetch()) {
    $payment_methods[$row['id']] = $row['name'];
}

// ✅ جلب أسماء المستخدمين
$users = [];
$stmt = $pdo->query("SELECT id, full_name FROM users");
while ($row = $stmt->fetch()) {
    $users[$row['id']] = $row['full_name'];
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب الطرف - <?php echo htmlspecialchars($party['name']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .statement-container { padding: 20px; max-width: 1000px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 20px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: var(--bg-hover); padding: 10px; text-align: right; border-bottom: 2px solid var(--border-color); }
        td { padding: 10px; border-bottom: 1px solid var(--border-color); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .info-box { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .info-item { background: var(--bg-secondary); padding: 15px; border-radius: 8px; text-align: center; }
        .info-item .number { font-size: 24px; font-weight: bold; }
        .info-item .number.danger { color: #dc3545; }
        .info-item .number.success { color: #28a745; }
        .info-item .number.warning { color: #ffc107; }
        .info-item .label { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
        .type-receipt { color: #28a745; font-weight: bold; }
        .type-payment { color: #dc3545; font-weight: bold; }
        .type-deposit { color: #28a745; font-weight: bold; }
        .type-withdraw { color: #dc3545; font-weight: bold; }
        .running-balance { font-weight: bold; }
        .btn-group { display: flex; gap: 5px; flex-wrap: wrap; }
        @media print {
            .no-print { display: none !important; }
            .sidebar { display: none !important; }
            .main-content { margin: 0 !important; padding: 10px !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; page-break-inside: avoid; }
            body { background: #fff !important; }
            .info-item { background: #f8f9fa !important; border: 1px solid #ddd !important; }
            .btn { display: none !important; }
            .table-container { overflow: visible !important; }
        }
        @media (max-width: 768px) { 
            .info-box { grid-template-columns: 1fr 1fr; } 
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="statement-container">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:20px;">
                <h2><i class="fas fa-file-invoice"></i> كشف حساب: <?php echo htmlspecialchars($party['name']); ?></h2>
                <div class="btn-group no-print">
                    <button onclick="window.print()" class="btn btn-success"><i class="fas fa-print"></i> طباعة</button>
                    <a href="parties.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> رجوع</a>
                </div>
            </div>

            <!-- معلومات الطرف -->
            <div class="card">
                <div class="card-title">📋 بيانات الطرف</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div><strong>الاسم:</strong> <?php echo htmlspecialchars($party['name']); ?></div>
                    <div><strong>الهاتف:</strong> <?php echo $party['phone'] ?? '-'; ?></div>
                    <div><strong>العنوان:</strong> <?php echo $party['address'] ?? '-'; ?></div>
                    <div><strong>النوع:</strong> 
                        <?php 
                        $types = ['general' => 'عام', 'customer' => 'عميل', 'supplier' => 'مورد'];
                        echo $types[$party['type']] ?? $party['type']; 
                        ?>
                    </div>
                </div>
            </div>

            <!-- ملخص الحساب -->
            <div class="card">
                <div class="card-title">💰 ملخص الحساب</div>
                <div class="info-box">
                    <div class="info-item">
                        <div class="number success"><?php echo number_format($total_receipts, 2) . ' ' . $currency_name; ?></div>
                        <div class="label">✅ إجمالي المقبوضات</div>
                    </div>
                    <div class="info-item">
                        <div class="number danger"><?php echo number_format($total_payments, 2) . ' ' . $currency_name; ?></div>
                        <div class="label">❌ إجمالي المصروفات</div>
                    </div>
                    <div class="info-item">
                        <div class="number <?php echo $closing_balance >= 0 ? 'success' : 'danger'; ?>">
                            <?php echo number_format($closing_balance, 2) . ' ' . $currency_name; ?>
                        </div>
                        <div class="label">
                            الرصيد الختامي
                            <?php if ($closing_balance > 0): ?>
                                <span style="color:#28a745;">(دائن)</span>
                            <?php elseif ($closing_balance < 0): ?>
                                <span style="color:#dc3545;">(مدين)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- كشف الحركات -->
            <div class="card">
                <div class="card-title">
                    📋 كشف الحركات
                    <span style="font-size:12px;color:var(--text-muted);font-weight:normal;">
                        <?php echo count($transactions); ?> حركة
                    </span>
                </div>
                <?php if (count($transactions) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>التاريخ</th>
                                    <th>النوع</th>
                                    <th>رقم السند</th>
                                    <th>المبلغ</th>
                                    <th>طريقة الدفع</th>
                                    <th>البيان</th>
                                    <th>الحالة</th>
                                    <th>الرصيد</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $running_balance = 0;
                                foreach ($transactions as $index => $t): 
                                    // ✅ تحديد نوع الحركة بشكل صحيح
                                    if ($t['type'] == 'receipt') {
                                        $type_label = 'سند قبض';
                                        $type_class = 'type-receipt';
                                        $amount_sign = '+';
                                        $running_balance += $t['amount'];
                                    } else {
                                        $type_label = 'سند صرف';
                                        $type_class = 'type-payment';
                                        $amount_sign = '-';
                                        $running_balance -= $t['amount'];
                                    }
                                    
                                    $payment_method = $payment_methods[$t['payment_method_id']] ?? 'غير محدد';
                                ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo date('Y-m-d', strtotime($t['date'] ?? $t['created_at'])); ?></td>
                                        <td>
                                            <span class="<?php echo $type_class; ?>">
                                                <?php echo $type_label; ?>
                                            </span>
                                        </td>
                                        <td><strong><?php echo $t['reference_no']; ?></strong></td>
                                        <td>
                                            <span class="<?php echo $type_class; ?>">
                                                <?php echo $amount_sign . ' ' . number_format($t['amount'], 2) . ' ' . $currency_name; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($payment_method); ?></td>
                                        <td><?php echo htmlspecialchars($t['notes'] ?? '-'); ?></td>
                                        <td>
                                            <?php if ($t['status'] == 'completed'): ?>
                                                <span class="badge badge-success">✅ منتهي</span>
                                            <?php elseif ($t['status'] == 'pending'): ?>
                                                <span class="badge badge-warning">⏳ معلق</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">❌ ملغي</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="running-balance <?php echo $running_balance >= 0 ? 'type-deposit' : 'type-withdraw'; ?>">
                                            <?php echo number_format($running_balance, 2) . ' ' . $currency_name; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr style="font-weight:bold;background:var(--bg-hover);">
                                    <td colspan="4" style="text-align:left;">الإجمالي</td>
                                    <td style="color:#28a745;">+ <?php echo number_format($total_receipts, 2) . ' ' . $currency_name; ?></td>
                                    <td style="color:#dc3545;">- <?php echo number_format($total_payments, 2) . ' ' . $currency_name; ?></td>
                                    <td colspan="3" style="color:<?php echo $closing_balance >= 0 ? '#28a745' : '#dc3545'; ?>;">
                                        الرصيد الختامي: <?php echo number_format($closing_balance, 2) . ' ' . $currency_name; ?>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align:center;color:var(--text-muted);padding:20px;">
                        <i class="fas fa-history" style="font-size:36px;display:block;margin-bottom:10px;"></i>
                        لا توجد حركات لهذا الطرف
                    </p>
                <?php endif; ?>
            </div>
            
            <div style="text-align:center;font-size:12px;color:var(--text-muted);margin-top:10px;padding-top:15px;border-top:1px solid var(--border-color);">
                تم إنشاء هذا التقرير في <?php echo date('Y-m-d H:i'); ?>
                <br>
                <?php echo $system_name; ?> - كشف حساب الأطراف
            </div>
        </div>
    </div>
</body>
</html>