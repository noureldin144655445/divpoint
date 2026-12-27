<?php
/**
 * جلب بيانات المصروف للطباعة
 * المسار: admin/ajax/get_expense_data.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

$no = isset($_GET['no']) ? $_GET['no'] : '';

if (empty($no)) {
    die('❌ رقم المصروف غير صحيح');
}

try {
    $stmt = $pdo->prepare("
        SELECT e.*, 
               pm.name as payment_method_name,
               u.full_name as created_by_name
        FROM expenses e
        LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id
        LEFT JOIN users u ON e.created_by = u.id
        WHERE e.expense_no = ?
    ");
    $stmt->execute([$no]);
    $expense = $stmt->fetch();

    if (!$expense) {
        die('❌ المصروف غير موجود');
    }

    $system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
    $currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ج.م';

    ?>
    <!DOCTYPE html>
    <html dir="rtl" lang="ar">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>مصروف <?php echo $expense['expense_no']; ?> - <?php echo $system_name; ?></title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: 'Tahoma', 'Arial', sans-serif; padding: 40px; direction: rtl; background: #fff; color: #333; }
            .container { max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
            .header h1 { font-size: 24px; color: #1a1a2e; margin: 0; }
            .header .subtitle { font-size: 14px; color: #999; margin-top: 5px; }
            .header .info { display: flex; justify-content: space-between; margin-top: 10px; font-size: 13px; color: #666; flex-wrap: wrap; }
            .details { margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px; font-size: 14px; }
            .details .row { display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #ddd; }
            .details .row:last-child { border-bottom: none; }
            .details .label { color: #666; }
            .details .value { font-weight: bold; color: #333; }
            .details .value.amount { font-size: 22px; color: #dc3545; }
            .footer { text-align: center; margin-top: 25px; padding-top: 15px; border-top: 1px solid #ddd; font-size: 12px; color: #999; }
            .btn-print { display: block; margin: 20px auto 0; padding: 10px 30px; background: #1a1a2e; color: #fff; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; transition: all 0.3s; }
            .btn-print:hover { background: #2d2d4a; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
            .status-badge { display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; }
            .status-completed { background: #d4edda; color: #155724; }
            .status-pending { background: #fff3cd; color: #856404; }
            .status-cancelled { background: #f8d7da; color: #721c24; }
            @media print { body { padding: 0; } .container { border: none; box-shadow: none; padding: 20px; } .btn-print { display: none; } }
            @media (max-width: 600px) { .container { padding: 15px; } }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1><?php echo $system_name; ?></h1>
                <div class="subtitle">💸 سند مصروف</div>
                <div class="info">
                    <span><strong>رقم المصروف:</strong> <?php echo $expense['expense_no']; ?></span>
                    <span><strong>التاريخ:</strong> <?php echo date('Y-m-d', strtotime($expense['date'])); ?></span>
                    <span><strong>بواسطة:</strong> <?php echo htmlspecialchars($expense['created_by_name'] ?? 'غير محدد'); ?></span>
                </div>
            </div>
            
            <div class="details">
                <div class="row">
                    <span class="label">📂 الفئة</span>
                    <span class="value"><?php echo htmlspecialchars($expense['category']); ?></span>
                </div>
                <div class="row">
                    <span class="label">💰 المبلغ</span>
                    <span class="value amount"><?php echo $currency_symbol . ' ' . number_format($expense['amount'], 2); ?></span>
                </div>
                <div class="row">
                    <span class="label">🏦 طريقة الدفع</span>
                    <span class="value"><?php echo htmlspecialchars($expense['payment_method_name'] ?? 'غير محدد'); ?></span>
                </div>
                <?php if (!empty($expense['notes'])): ?>
                <div class="row">
                    <span class="label">📝 البيان</span>
                    <span class="value"><?php echo htmlspecialchars($expense['notes']); ?></span>
                </div>
                <?php endif; ?>
                <div class="row">
                    <span class="label">📊 الحالة</span>
                    <span class="value">
                        <span class="status-badge status-<?php echo $expense['status']; ?>">
                            <?php if ($expense['status'] == 'completed'): ?>✅ منتهي
                            <?php elseif ($expense['status'] == 'pending'): ?>⏳ معلق
                            <?php else: ?>❌ ملغي<?php endif; ?>
                        </span>
                    </span>
                </div>
            </div>
            
            <div class="footer">
                <p><?php echo $system_name; ?> - شكراً لك</p>
                <p style="font-size:11px;color:#bbb;margin-top:3px;">تم إنشاء هذا المصروف بواسطة نظام المبيعات المتكامل</p>
            </div>
        </div>
        
        <button class="btn-print" onclick="window.print()">🖨️ طباعة المصروف</button>
    </body>
    </html>
    <?php

} catch (Exception $e) {
    die('❌ خطأ: ' . $e->getMessage());
}
?>