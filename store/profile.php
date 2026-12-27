<?php
/**
 * ملف تعريف العميل
 * المسار: store/profile.php
 * ✅ عرض اسم العميل ورقم الهاتف بشكل صحيح
 * ✅ عرض النقاط وسجل النقاط
 * ✅ إصلاح مشكلة عدم ظهور البيانات
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';
// stie name
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';

$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $system_name = $row['setting_value'];
}

$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}
// ✅ التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    header('Location: login.php');
    exit;
}

$customer_id = $_SESSION['store_customer_id'];

// ✅ جلب بيانات العميل من قاعدة البيانات مباشرة
$stmt = $pdo->prepare("
    SELECT c.*, cs.security_question, cs.created_at as secret_created_at
    FROM customers c
    LEFT JOIN customer_secrets cs ON c.id = cs.customer_id
    WHERE c.id = ?
");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// ✅ تحديث متغيرات الجلسة من قاعدة البيانات
$_SESSION['store_customer_name'] = $customer['name'];
$_SESSION['store_customer_phone'] = $customer['phone'];

// ✅ متغيرات العرض
$customer_name = $customer['name'];
$customer_phone = $customer['phone'];
$currency_name = getCurrencySymbol();

// ✅ التحقق من تاريخ التسجيل
$registration_date = $customer['created_at'] ?? date('Y-m-d H:i:s');
if (strpos($registration_date, '1970') !== false || $registration_date == '0000-00-00 00:00:00' || empty($registration_date)) {
    $registration_date = date('Y-m-d H:i:s');
}

// ✅ جلب سجل النقاط
$points_history = $pdo->prepare("
    SELECT * FROM points_log 
    WHERE customer_id = ? 
    ORDER BY id DESC LIMIT 20
");
$points_history->execute([$customer_id]);
$points_history = $points_history->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ملفي - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .profile-container {
            max-width: 800px;
            margin: 20px auto;
        }
        .profile-card {
            background: #fff;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            margin-bottom: 20px;
        }
        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            padding-bottom: 20px;
            border-bottom: 2px solid #e9ecef;
        }
        .profile-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0f0c29, #302b63);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            flex-shrink: 0;
        }
        .profile-info h2 {
            margin: 0 0 5px 0;
            color: #1a1a2e;
            font-size: 22px;
        }
        .profile-info .sub {
            color: #6c757d;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 3px 0;
        }
        .profile-info .sub i {
            color: #f7971e;
            width: 18px;
        }
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        .stat-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            border: 1px solid #e9ecef;
            transition: all 0.3s;
        }
        .stat-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        .stat-box .number {
            font-size: 24px;
            font-weight: bold;
            color: #1a1a2e;
        }
        .stat-box .label {
            font-size: 13px;
            color: #6c757d;
            margin-top: 3px;
        }
        .stat-box .number.points {
            color: #f7971e;
        }
        .stat-box .number.currency {
            color: #28a745;
        }
        .profile-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 20px;
        }
        .profile-actions .btn {
            padding: 10px 24px;
            font-size: 14px;
            text-decoration: none;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .profile-actions .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
        }
        .btn-primary {
            background: #1a1a2e;
            color: #fff;
        }
        .btn-primary:hover {
            background: #2d2d4a;
        }
        .btn-success {
            background: #28a745;
            color: #fff;
        }
        .btn-success:hover {
            background: #218838;
        }
        .btn-danger {
            background: #dc3545;
            color: #fff;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        .btn-outline {
            background: transparent;
            border: 2px solid #1a1a2e;
            color: #1a1a2e;
        }
        .btn-outline:hover {
            background: #1a1a2e;
            color: #fff;
        }
        .points-history {
            margin-top: 15px;
        }
        .points-history table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        .points-history th {
            background: #f8f9fa;
            padding: 10px;
            text-align: right;
            border-bottom: 2px solid #e9ecef;
            font-weight: 600;
            color: #495057;
        }
        .points-history td {
            padding: 10px;
            border-bottom: 1px solid #e9ecef;
        }
        .points-history .points-positive {
            color: #28a745;
            font-weight: bold;
        }
        .points-history .points-negative {
            color: #dc3545;
            font-weight: bold;
        }
        .badge {
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }
        .badge-success {
            background: #d4edda;
            color: #155724;
        }
        .badge-danger {
            background: #f8d7da;
            color: #721c24;
        }
        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }
        .badge-info {
            background: #d1ecf1;
            color: #0c5460;
        }
        .no-history {
            text-align: center;
            padding: 30px;
            color: #6c757d;
        }
        .no-history i {
            font-size: 36px;
            display: block;
            margin-bottom: 10px;
            color: #dee2e6;
        }
        @media (max-width: 600px) {
            .profile-card { padding: 20px; }
            .profile-header { flex-direction: column; text-align: center; }
            .profile-stats { grid-template-columns: 1fr 1fr; }
            .profile-actions .btn { flex: 1; text-align: center; justify-content: center; }
            .profile-actions { flex-direction: column; }
            .profile-actions .btn { width: 100%; }
        }
        @media (max-width: 400px) {
            .profile-stats { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="profile-container">
            
            <!-- ===== بطاقة الملف الشخصي ===== -->
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-avatar">
                        <i class="fas fa-user"></i>
                    </div>
                    <div class="profile-info">
                        <h2><?php echo htmlspecialchars($customer_name); ?></h2>
                        <div class="sub">
                            <i class="fas fa-phone"></i>
                            <?php echo htmlspecialchars($customer_phone); ?>
                        </div>
                        <div class="sub">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo !empty($customer['address']) ? htmlspecialchars($customer['address']) : 'لم يحدد'; ?>
                        </div>
                        <div class="sub">
                            <i class="fas fa-calendar-alt"></i>
                            عضو منذ <?php echo date('Y-m-d', strtotime($registration_date)); ?>
                        </div>
                    </div>
                </div>
                
                <!-- ===== الإحصائيات ===== -->
                <div class="profile-stats">
                    <div class="stat-box">
                        <div class="number points">⭐ <?php echo number_format($customer['points']); ?></div>
                        <div class="label">النقاط</div>
                    </div>
                    <div class="stat-box">
                        <div class="number currency"><?php echo number_format($customer['points'] * 0.10, 2); ?> <?php echo $currency_name; ?></div>
                        <div class="label">قيمة النقاط</div>
                    </div>
                    <div class="stat-box">
                        <div class="number"><?php echo date('Y-m-d', strtotime($registration_date)); ?></div>
                        <div class="label">تاريخ التسجيل</div>
                    </div>
                </div>
                
                <!-- ===== أزرار الإجراءات ===== -->
                <div class="profile-actions">
                    <a href="points.php" class="btn btn-success"><i class="fas fa-star"></i> بوابة النقاط</a>
                    <a href="dashboard.php" class="btn btn-primary"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a>
                    <a href="logout.php" class="btn btn-danger"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
                </div>
            </div>
            
            <!-- ===== سجل النقاط ===== -->
            <div class="profile-card">
                <h3 style="margin-top:0;color:#1a1a2e;border-bottom:2px solid #e9ecef;padding-bottom:10px;">
                    📋 سجل النقاط
                </h3>
                
                <?php if (count($points_history) > 0): ?>
                    <div class="points-history">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>النقاط</th>
                                    <th>النوع</th>
                                    <th>البيان</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($points_history as $index => $log): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td class="<?php echo $log['points'] > 0 ? 'points-positive' : 'points-negative'; ?>">
                                            <?php echo $log['points'] > 0 ? '+' : ''; ?><?php echo $log['points']; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?php 
                                                echo $log['type'] == 'earned' ? 'success' : 
                                                    ($log['type'] == 'used' ? 'danger' : 
                                                    ($log['type'] == 'adjusted' ? 'info' : 'warning')); 
                                            ?>">
                                                <?php 
                                                $types = [
                                                    'earned' => 'مكتسبة',
                                                    'used' => 'مستخدمة',
                                                    'expired' => 'منتهية',
                                                    'adjusted' => 'تعديل'
                                                ];
                                                echo $types[$log['type']] ?? $log['type'];
                                                ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($log['notes'] ?? '-'); ?></td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-history">
                        <i class="fas fa-history"></i>
                        <p>لا توجد سجلات نقاط</p>
                    </div>
                <?php endif; ?>
            </div>
            
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
</body>
</html>