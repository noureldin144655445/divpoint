<?php
/**
 * صفحة من نحن - معلومات الشركة والنظام
 * المسار: admin/about.php
 */
// بعد session_start() و require_once
require_once '../includes/language.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'ج.م';

// معلومات الشركة
$company = [
    'name' => 'شركة نقطة تطوير',
    'owner' => 'كمال الدين محمد',
    'address' => 'كفر الشيخ - شارع النبوي المهندس - بجوار كشري الزعيم',
    'phones' => ['01032559257'],
    'facebook' => 'https://www.facebook.com/devpoint4',
    'website' => 'http://kamaleldin.me/',
    'email' => 'kamaleldin2030@gmail.com'
];

// إحصائيات النظام
$stats = [
    'products' => $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'customers' => $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn(),
    'suppliers' => $pdo->query("SELECT COUNT(*) FROM suppliers")->fetchColumn(),
    'invoices' => $pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn(),
];
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>من نحن - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .about-container { padding: 20px; max-width: 900px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 20px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); display: flex; align-items: center; gap: 10px; }
        .card-title .icon { width: 40px; height: 40px; background: var(--primary-color); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; }
        .company-info { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .info-item { background: var(--bg-secondary); padding: 12px 15px; border-radius: 8px; border-right: 3px solid var(--primary-color); }
        .info-item .label { font-size: 12px; color: var(--text-muted); }
        .info-item .value { font-size: 16px; font-weight: bold; color: var(--text-primary); }
        .info-item .value a { color: var(--primary-color); text-decoration: none; }
        .info-item .value a:hover { text-decoration: underline; }
        
        .system-features { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px; }
        .feature-item { background: var(--bg-secondary); padding: 15px; border-radius: 8px; text-align: center; transition: all 0.3s; }
        .feature-item:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); }
        .feature-item .icon { font-size: 32px; color: var(--primary-color); margin-bottom: 8px; }
        .feature-item .title { font-weight: bold; font-size: 14px; color: var(--text-primary); }
        .feature-item .desc { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 15px; }
        .stat-item { text-align: center; padding: 15px; background: var(--bg-secondary); border-radius: 8px; }
        .stat-item .number { font-size: 28px; font-weight: bold; color: #28a745; }
        .stat-item .label { font-size: 12px; color: var(--text-muted); }
        
        .about-text { line-height: 1.8; color: var(--text-secondary); font-size: 15px; }
        .about-text strong { color: var(--text-primary); }
        
        @media (max-width: 768px) {
            .company-info { grid-template-columns: 1fr; }
            .system-features { grid-template-columns: 1fr 1fr; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .system-features { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="about-container">
            
            <!-- ===== العنوان ===== -->
            <h2 style="margin-bottom:20px;"><i class="fas fa-info-circle"></i> من نحن</h2>
            
            <!-- ===== معلومات الشركة ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-building"></i></span>
                    معلومات الشركة
                </div>
                <div class="company-info">
                    <div class="info-item">
                        <div class="label">🏢 اسم الشركة</div>
                        <div class="value"><?php echo $company['name']; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">👤 المالك</div>
                        <div class="value"><?php echo $company['owner']; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">📍 العنوان</div>
                        <div class="value"><?php echo $company['address']; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">📞 رقم الهاتف</div>
                        <div class="value">
                            <?php foreach ($company['phones'] as $phone): ?>
                                <a href="tel:<?php echo $phone; ?>"><?php echo $phone; ?></a><br>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="label">📧 الموقع الإلكتروني</div>
                        <div class="value"><a href="<?php echo $company['website']; ?>"><?php echo $company['website']; ?></a></div>
                    </div>
                    <div class="info-item">
                        <div class="label">📱 فيس بوك</div>
                        <div class="value">
                            <a href="<?php echo $company['facebook']; ?>" target="_blank">
                                <i class="fab fa-facebook" style="color:#1877f2;"></i> devpoint4
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- ===== نبذة عن النظام ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-info-circle"></i></span>
                    نبذة عن النظام
                </div>
                <div class="about-text">
                    <p>
                        <strong>نظام المبيعات المتكامل (POS)</strong> هو نظام متطور لإدارة نقاط البيع والمخزون والعملاء والموردين، 
                        صمم خصيصاً لتلبية احتياجات الشركات والمؤسسات التجارية.
                    </p>
                    <br>
                    <p>
                        يهدف النظام إلى <strong>تبسيط عمليات البيع والشراء</strong> وتوفير <strong>تقارير دقيقة</strong> تساعد في 
                        اتخاذ القرارات التجارية الصحيحة، مع واجهة مستخدم <strong>سهلة وبسيطة</strong> تناسب جميع المستخدمين.
                    </p>
                </div>
            </div>
            
            <!-- ===== مميزات النظام ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-star"></i></span>
                    مميزات النظام
                </div>
                <div class="system-features">
                    <div class="feature-item">
                        <div class="icon">🛒</div>
                        <div class="title">نقطة البيع</div>
                        <div class="desc">واجهة سريعة وسهلة لإتمام عمليات البيع</div>
                    </div>
                    <div class="feature-item">
                        <div class="icon">📦</div>
                        <div class="title">إدارة المخزون</div>
                        <div class="desc">متابعة المنتجات والكميات والجرد</div>
                    </div>
                    <div class="feature-item">
                        <div class="icon">👥</div>
                        <div class="title">إدارة العملاء</div>
                        <div class="desc">تتبع العملاء ونقاط الولاء والخصومات</div>
                    </div>
                    <div class="feature-item">
                        <div class="icon">🚚</div>
                        <div class="title">إدارة الموردين</div>
                        <div class="desc">إدارة الموردين وفواتير الشراء</div>
                    </div>
                    <div class="feature-item">
                        <div class="icon">📊</div>
                        <div class="title">التقارير</div>
                        <div class="desc">تقارير شاملة للمبيعات والأرباح والمخزون</div>
                    </div>
                    <div class="feature-item">
                        <div class="icon">💳</div>
                        <div class="title">طرق الدفع</div>
                        <div class="desc">دعم طرق دفع متعددة (كاش، تحويل، محافظ)</div>
                    </div>
                </div>
            </div>
            
            <!-- ===== إحصائيات سريعة ===== -->
            <div class="card">
                <div class="card-title">
                    <span class="icon"><i class="fas fa-chart-bar"></i></span>
                    إحصائيات النظام
                </div>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($stats['products']); ?></div>
                        <div class="label">📦 منتجات</div>
                    </div>
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($stats['customers']); ?></div>
                        <div class="label">👥 عملاء</div>
                    </div>
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($stats['suppliers']); ?></div>
                        <div class="label">🚚 موردين</div>
                    </div>
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($stats['invoices']); ?></div>
                        <div class="label">📄 فواتير</div>
                    </div>
                </div>
            </div>
            
            <!-- ===== حقوق النشر ===== -->
            <div style="text-align:center;font-size:12px;color:var(--text-muted);padding:20px 0;border-top:1px solid var(--border-color);">
                <p>
                    &copy; <?php echo date('Y'); ?> <?php echo $company['name']; ?> - 
                    <span style="direction:ltr;display:inline-block;">جميع الحقوق محفوظة</span>
                </p>
                <p style="font-size:11px;margin-top:3px;">
                    نظام المبيعات المتكامل - الإصدار 2.0.0
                </p>
            </div>
            
        </div>
    </div>
</body>
</html>