<?php
/**
 * الصفحة الرئيسية للمتجر الإلكتروني
 * المسار: store/index.php
 * ✅ عرض الأقسام مع منتجاتها
 * ✅ عند الضغط على "عرض الكل" يوجه للقسم
 * ✅ عند الضغط على القسم من الهيدر يوجه للقسم
 * ✅ إصلاح: عرض المنتجات المختارة فقط في السلايدر
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

// ✅ التحقق من تسجيل دخول العميل
$is_logged_in = isset($_SESSION['store_customer_id']);
$is_staff = isset($_SESSION['store_user_id']);
$customer_name = $_SESSION['store_customer_name'] ?? $_SESSION['store_user_name'] ?? 'زائر';
$customer_points = 0;

if ($is_logged_in) {
    $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
    $stmt->execute([$_SESSION['store_customer_id']]);
    $customer = $stmt->fetch();
    $customer_points = $customer ? $customer['points'] : 0;
}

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

$currency_name = getCurrencySymbol();

// ✅ الحصول على القسم المحدد من الرابط
$selected_category = isset($_GET['category']) ? intval($_GET['category']) : 0;

// ✅ جلب الأقسام التي تحتوي على منتجات
$categories = $pdo->query("
    SELECT DISTINCT c.id, c.name, c.icon, c.description 
    FROM categories c
    INNER JOIN products p ON c.id = p.category_id
    WHERE c.is_active = 1 AND p.quantity > 0
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll();

// ============================================
// ✅ جلب منتجات كل قسم للعرض تحت كل قسم
// ============================================
$categories_with_products = [];

foreach ($categories as $cat) {
    // ✅ إذا كان هناك قسم محدد، نعرض منتجاته فقط
    if ($selected_category > 0 && $selected_category != $cat['id']) {
        continue;
    }
    
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name 
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.category_id = ? AND p.quantity > 0
        ORDER BY p.id DESC
        LIMIT 8
    ");
    $stmt->execute([$cat['id']]);
    $products = $stmt->fetchAll();
    
    if (count($products) > 0) {
        // ✅ حساب عدد المنتجات الكلي لكل قسم
        $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ? AND quantity > 0");
        $count_stmt->execute([$cat['id']]);
        $total_products = $count_stmt->fetchColumn();
        
        $categories_with_products[] = [
            'category' => $cat,
            'products' => $products,
            'total_products' => $total_products
        ];
    }
}

// ============================================
// ✅ جلب منتجات السلايدر (المختارة فقط)
// ============================================
// ✅ التحقق من وجود العمود show_in_store_slider
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'show_in_store_slider'");
    $column_exists = $stmt->fetch() !== false;
    
    if ($column_exists) {
        // ✅ جلب المنتجات المختارة للسلايدر
        $slider_products = $pdo->query("
            SELECT p.*, c.name as category_name,
                   COALESCE(SUM(ii.quantity), 0) as total_sold
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN invoice_items ii ON p.id = ii.product_id
            WHERE p.show_in_store_slider = 1 AND p.quantity > 0
            GROUP BY p.id
            ORDER BY p.id DESC
        ")->fetchAll();
    } else {
        // ✅ إذا كان العمود غير موجود، نضيفه
        $pdo->exec("ALTER TABLE products ADD COLUMN show_in_store_slider TINYINT(1) DEFAULT 0");
        $slider_products = [];
    }
} catch (Exception $e) {
    $slider_products = [];
}

// ✅ التأكد من أن المتغير مصفوفة
if ($slider_products === false || $slider_products === null) {
    $slider_products = [];
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المتجر الإلكتروني - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    
    <!-- ✅ Swiper CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        /* ============================================ */
        /* ✅ تنسيق السلايدر باستخدام Swiper */
        /* ============================================ */
        .hero-slider-wrapper {
            position: relative;
            margin: 15px 0 30px;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
            background: #f8f9fa;
        }

        .hero-slider-container {
            position: relative;
            border-radius: 16px;
            background: #fff;
            width: 100%;
        }

        .swiper {
            width: 100%;
            height: 400px;
            border-radius: 16px;
        }

        .swiper-slide {
            display: grid !important;
            grid-template-columns: 45% 55% !important;
            gap: 0 !important;
            height: 400px !important;
            background: #fff !important;
        }

        .swiper-slide .slide-image {
            position: relative;
            height: 100%;
            overflow: hidden;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .swiper-slide .slide-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 20px;
            background: #f8f9fa;
        }

        .swiper-slide .slide-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 5px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            z-index: 5;
        }

        .swiper-slide .slide-badge.hot {
            background: linear-gradient(135deg, #f7971e, #ff6b35);
            color: #fff;
        }

        .swiper-slide .slide-badge.new {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: #fff;
        }

        .swiper-slide .slide-badge.best {
            background: linear-gradient(135deg, #dc3545, #e74c3c);
            color: #fff;
        }

        .swiper-slide .slide-info {
            padding: 40px 35px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #fff;
        }

        .swiper-slide .slide-info .category-tag {
            display: inline-block;
            padding: 3px 14px;
            background: rgba(247, 151, 30, 0.1);
            color: #f7971e;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 8px;
            align-self: flex-start;
            border: 1px solid rgba(247, 151, 30, 0.12);
        }

        .swiper-slide .slide-info .product-name {
            font-size: 26px;
            font-weight: 800;
            color: #1a1a2e;
            margin: 0 0 5px;
            line-height: 1.2;
        }

        .swiper-slide .slide-info .product-desc {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 10px;
        }

        .swiper-slide .slide-info .price-section {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
        }

        .swiper-slide .slide-info .price-section .current {
            font-size: 28px;
            font-weight: 900;
            color: #28a745;
        }

        .swiper-slide .slide-info .stock-status {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .swiper-slide .slide-info .stock-status .in-stock {
            color: #28a745;
        }

        .swiper-slide .slide-info .slide-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 5px;
        }

        .swiper-slide .slide-actions .btn {
            padding: 10px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .swiper-slide .slide-actions .btn-primary {
            background: linear-gradient(135deg, #1a1a2e, #2d2d4a);
            color: #fff;
        }

        .swiper-slide .slide-actions .btn-primary:hover {
            background: linear-gradient(135deg, #f7971e, #ff6b35);
            transform: translateY(-2px);
        }

        .swiper-slide .slide-actions .btn-outline {
            background: transparent;
            color: #1a1a2e;
            border: 2px solid #1a1a2e;
        }

        .swiper-slide .slide-actions .btn-outline:hover {
            background: #1a1a2e;
            color: #fff;
        }

        .swiper-slide .slide-actions .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .swiper-button-next,
        .swiper-button-prev {
            color: #fff !important;
            background: rgba(0, 0, 0, 0.4) !important;
            width: 40px !important;
            height: 40px !important;
            border-radius: 50% !important;
            backdrop-filter: blur(8px) !important;
        }

        .swiper-button-next:hover,
        .swiper-button-prev:hover {
            background: rgba(0, 0, 0, 0.6) !important;
        }

        .swiper-button-next:after,
        .swiper-button-prev:after {
            font-size: 18px !important;
        }

        .swiper-pagination-bullet {
            background: #d1d5db !important;
            width: 10px !important;
            height: 10px !important;
        }

        .swiper-pagination-bullet-active {
            background: linear-gradient(135deg, #f7971e, #ff6b35) !important;
            width: 28px !important;
            border-radius: 10px !important;
        }

        /* ============================================ */
        /* ✅ أقسام المنتجات */
        /* ============================================ */
        .category-section {
            margin-bottom: 40px;
        }

        .category-section .category-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e9ecef;
        }

        .category-section .category-header h3 {
            font-size: 22px;
            color: #1a1a2e;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .category-section .category-header h3 .cat-icon {
            color: #f7971e;
        }

        .category-section .category-header .view-all {
            color: #17a2b8;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s;
        }

        .category-section .category-header .view-all:hover {
            color: #0f6674;
            text-decoration: underline;
        }

        .category-products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
        }

        .product-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
            overflow: hidden;
            transition: all 0.3s;
        }

        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }

        .product-card .product-image {
            position: relative;
            height: 180px;
            overflow: hidden;
            background: #f8f9fa;
        }

        .product-card .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-card .product-image .stock-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #ffc107;
            color: #000;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .product-card .product-image .stock-badge.low {
            background: #dc3545;
            color: #fff;
        }

        .product-card .product-info {
            padding: 15px;
        }

        .product-card .product-info h4 {
            font-size: 15px;
            margin: 0 0 5px;
            color: #1a1a2e;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .product-card .product-info .product-category {
            font-size: 12px;
            color: #6c757d;
            display: block;
            margin-bottom: 8px;
        }

        .product-card .product-info .product-price {
            font-size: 18px;
            font-weight: bold;
            color: #28a745;
            margin: 8px 0;
        }

        .product-card .product-info .product-stock {
            font-size: 13px;
            margin-bottom: 10px;
        }

        .product-card .product-info .product-stock .in-stock {
            color: #28a745;
        }

        .product-card .product-info .product-stock .out-of-stock {
            color: #dc3545;
        }

        .product-card .product-info .btn {
            width: 100%;
            padding: 8px;
            font-size: 13px;
        }

        .btn-primary {
            background: #1a1a2e;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            background: #2d2d4a;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #6c757d;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: not-allowed;
            opacity: 0.6;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 13px;
        }

        /* ============================================ */
        /* ✅ Toast */
        /* ============================================ */
        .store-toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #1a1a2e;
            color: #fff;
            padding: 14px 28px;
            border-radius: 12px;
            box-shadow: 0 8px 40px rgba(0,0,0,0.4);
            z-index: 9999;
            animation: slideUp 0.4s ease;
            display: none;
            align-items: center;
            gap: 12px;
            max-width: 400px;
            border: 1px solid rgba(255,255,255,0.06);
        }

        .store-toast.show { display: flex; }
        .store-toast.success { border-right: 4px solid #28a745; }
        .store-toast.error { border-right: 4px solid #dc3545; }
        .store-toast.warning { border-right: 4px solid #ffc107; }

        @keyframes slideUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* ============================================ */
        /* ✅ Responsive */
        /* ============================================ */
        @media (max-width: 992px) {
            .swiper {
                height: 350px;
            }
            .swiper-slide {
                height: 350px !important;
            }
            .swiper-slide .slide-info .product-name {
                font-size: 22px;
            }
            .swiper-slide .slide-info .price-section .current {
                font-size: 24px;
            }
            .category-products-grid {
                grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .swiper {
                height: auto;
            }
            .swiper-slide {
                grid-template-columns: 1fr !important;
                height: auto !important;
            }
            .swiper-slide .slide-image {
                height: 220px;
                order: 1;
            }
            .swiper-slide .slide-image img {
                padding: 10px;
            }
            .swiper-slide .slide-info {
                padding: 20px 25px;
                order: 2;
                text-align: center;
            }
            .swiper-slide .slide-info .category-tag {
                align-self: center;
            }
            .swiper-slide .slide-info .product-name {
                font-size: 20px;
            }
            .swiper-slide .slide-info .price-section {
                justify-content: center;
            }
            .swiper-slide .slide-info .slide-actions {
                justify-content: center;
            }
            .swiper-slide .slide-actions .btn {
                flex: 1;
                justify-content: center;
            }
            .category-products-grid {
                grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            }
            .category-section .category-header h3 {
                font-size: 18px;
            }
            .swiper-button-next,
            .swiper-button-prev {
                display: none !important;
            }
        }

        @media (max-width: 480px) {
            .swiper-slide .slide-image {
                height: 180px;
            }
            .swiper-slide .slide-info {
                padding: 15px 18px;
            }
            .swiper-slide .slide-info .product-name {
                font-size: 17px;
            }
            .swiper-slide .slide-info .price-section .current {
                font-size: 20px;
            }
            .category-products-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .product-card .product-image {
                height: 140px;
            }
            .product-card .product-info h4 {
                font-size: 13px;
            }
            .product-card .product-info .product-price {
                font-size: 15px;
            }
            .swiper-slide .slide-badge {
                font-size: 10px;
                padding: 3px 12px;
                top: 10px;
                right: 10px;
            }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <main class="store-main">
        <div class="store-container">
            
            <!-- ============================================ -->
            <!-- ✅ سلايدر المنتجات (يعرض المنتجات المختارة فقط) -->
            <!-- ============================================ -->
            <div class="hero-slider-wrapper">
                <div class="hero-slider-container">
                    <div class="swiper mySwiper">
                        <div class="swiper-wrapper">
                            <?php if (count($slider_products) > 0): ?>
                                <?php foreach ($slider_products as $index => $p): 
                                    $badgeClass = 'new';
                                    $badgeText = '✨ جديد';
                                    if ($p['total_sold'] > 10) {
                                        $badgeClass = 'best';
                                        $badgeText = '🏆 الأكثر مبيعاً';
                                    } elseif ($p['quantity'] <= 5 && $p['quantity'] > 0) {
                                        $badgeClass = 'hot';
                                        $badgeText = '🔥 كمية محدودة';
                                    }
                                    $image = $p['image'] ?? 'default.jpg';
                                    if (empty($image) || !file_exists('../assets/images/products/' . $image)) {
                                        $image = 'default.jpg';
                                    }
                                ?>
                                    <div class="swiper-slide">
                                        <div class="slide-image">
                                            <img src="../assets/images/products/<?php echo $image; ?>" 
                                                 alt="<?php echo htmlspecialchars($p['name']); ?>"
                                                 loading="<?php echo $index === 0 ? 'eager' : 'lazy'; ?>"
                                                 onerror="this.src='../assets/images/default-product.jpg'">
                                            <span class="slide-badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                                        </div>
                                        <div class="slide-info">
                                            <span class="category-tag">
                                                <i class="fas fa-folder"></i> <?php echo htmlspecialchars($p['category_name'] ?? 'عام'); ?>
                                            </span>
                                            <h2 class="product-name"><?php echo htmlspecialchars($p['name']); ?></h2>
                                            <p class="product-desc">
                                                <?php echo $p['total_sold'] > 0 ? '🛒 تم بيع ' . $p['total_sold'] . ' قطعة' : '✨ منتج مميز'; ?>
                                            </p>
                                            <div class="price-section">
                                                <span class="current"><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></span>
                                            </div>
                                            <div class="stock-status">
                                                <?php if ($p['quantity'] > 0): ?>
                                                    <span class="in-stock">✅ متوفر (<?php echo $p['quantity']; ?>)</span>
                                                <?php else: ?>
                                                    <span class="out-of-stock">❌ غير متوفر</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="slide-actions">
                                                <?php if ($p['quantity'] > 0): ?>
                                                    <button class="btn btn-primary add-to-cart-slider" 
                                                            onclick="addToCart(<?php echo $p['id']; ?>, '<?php echo addslashes($p['name']); ?>', <?php echo $p['price']; ?>)">
                                                        <i class="fas fa-shopping-cart"></i> إضافة للسلة
                                                    </button>
                                                <?php else: ?>
                                                    <button class="btn btn-secondary" disabled>غير متوفر</button>
                                                <?php endif; ?>
                                                <a href="index.php?category=<?php echo $p['category_id']; ?>" class="btn btn-outline">
                                                    <i class="fas fa-eye"></i> عرض
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="swiper-slide" style="display:flex;align-items:center;justify-content:center;">
                                    <div style="text-align:center;color:#6c757d;padding:40px;">
                                        <i class="fas fa-images" style="font-size:48px;display:block;margin-bottom:15px;color:#dee2e6;"></i>
                                        <p style="font-size:18px;font-weight:600;color:#1a1a2e;">لا توجد منتجات في السلايدر</p>
                                        <p style="font-size:14px;">يمكنك اختيار المنتجات من <a href="store_dashboard.php#tab-slider" style="color:#4a6cf7;font-weight:600;">لوحة تحكم المتجر</a></p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <!-- أزرار التنقل -->
                        <div class="swiper-button-next"></div>
                        <div class="swiper-button-prev"></div>
                        <!-- نقاط التنقل -->
                        <div class="swiper-pagination"></div>
                    </div>
                </div>
            </div>
            
            <!-- ============================================ -->
            <!-- ✅ عرض الأقسام مع منتجاتها -->
            <!-- ============================================ -->
            <?php if (count($categories_with_products) > 0): ?>
                <?php foreach ($categories_with_products as $section): 
                    $cat = $section['category'];
                    $products = $section['products'];
                    $total_products = $section['total_products'] ?? count($products);
                ?>
                    <div class="category-section">
                        <div class="category-header">
                            <h3>
                                <i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?> cat-icon"></i>
                                <?php echo htmlspecialchars($cat['name']); ?>
                                <span style="font-size:14px;color:#6c757d;font-weight:normal;">
                                    (<?php echo count($products); ?> منتج)
                                </span>
                            </h3>
                            <?php if ($selected_category > 0): ?>
                                <a href="index.php" class="view-all">
                                    العودة للرئيسية <i class="fas fa-arrow-left"></i>
                                </a>
                            <?php else: ?>
                                <a href="index.php?category=<?php echo $cat['id']; ?>" class="view-all">
                                    عرض الكل <i class="fas fa-arrow-left"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                        
                        <div class="category-products-grid">
                            <?php foreach ($products as $p): ?>
                                <div class="product-card" data-id="<?php echo $p['id']; ?>">
                                    <div class="product-image">
                                        <img src="../assets/images/products/<?php echo $p['image'] ?? 'default.jpg'; ?>" 
                                             alt="<?php echo htmlspecialchars($p['name']); ?>"
                                             onerror="this.src='../assets/images/default-product.jpg'">
                                        <?php if ($p['quantity'] <= 5): ?>
                                            <span class="stock-badge low">⚠️ متبقي <?php echo $p['quantity']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="product-info">
                                        <h4><?php echo htmlspecialchars($p['name']); ?></h4>
                                        <span class="product-category"><?php echo htmlspecialchars($p['category_name'] ?? $cat['name']); ?></span>
                                        <div class="product-price">
                                            <?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?>
                                        </div>
                                        <div class="product-stock">
                                            <span class="<?php echo $p['quantity'] > 0 ? 'in-stock' : 'out-of-stock'; ?>">
                                                <?php echo $p['quantity'] > 0 ? '✅ متوفر (' . $p['quantity'] . ')' : '❌ غير متوفر'; ?>
                                            </span>
                                        </div>
                                        <?php if ($p['quantity'] > 0): ?>
                                            <button class="btn btn-primary btn-sm add-to-cart" 
                                                    onclick="addToCart(<?php echo $p['id']; ?>, '<?php echo addslashes($p['name']); ?>', <?php echo $p['price']; ?>)">
                                                <i class="fas fa-plus"></i> إضافة للسلة
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-secondary btn-sm" disabled>غير متوفر</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-products" style="text-align:center;padding:60px;color:#6c757d;">
                    <i class="fas fa-box-open" style="font-size:48px;display:block;margin-bottom:15px;color:#dee2e6;"></i>
                    <p style="font-size:18px;">لا توجد منتجات في هذا القسم</p>
                    <a href="index.php" class="btn btn-primary" style="display:inline-block;width:auto;margin-top:10px;">العودة للرئيسية</a>
                </div>
            <?php endif; ?>
            
        </div>
    </main>

    <div id="toast-container"></div>

    <!-- ✅ Swiper JS -->
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
    
    <script>
        // ============================================
        // ✅ تهيئة Swiper
        // ============================================
        const swiper = new Swiper('.mySwiper', {
            loop: <?php echo count($slider_products) > 1 ? 'true' : 'false'; ?>,
            autoplay: {
                delay: 5000,
                disableOnInteraction: true,
            },
            pagination: {
                el: '.swiper-pagination',
                clickable: true,
            },
            navigation: {
                nextEl: '.swiper-button-next',
                prevEl: '.swiper-button-prev',
            },
            speed: 600,
            slidesPerView: 1,
            spaceBetween: 0,
            grabCursor: true,
        });

        // ✅ إيقاف التشغيل التلقائي عند التفاعل
        document.querySelector('.mySwiper')?.addEventListener('mouseenter', function() {
            swiper.autoplay.stop();
        });
        
        document.querySelector('.mySwiper')?.addEventListener('mouseleave', function() {
            swiper.autoplay.start();
        });

        // ✅ متغيرات JavaScript
        let isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
        let isStaff = <?php echo $is_staff ? 'true' : 'false'; ?>;
        let customerId = <?php echo $_SESSION['store_customer_id'] ?? 0; ?>;
        let customerName = '<?php echo addslashes($customer_name); ?>';
        let customerPoints = <?php echo $customer_points; ?>;
        let cart = [];
        let currency = '<?php echo $currency_name; ?>';

        // ============================================
        // ✅ دوال السلة
        // ============================================
        function loadCart() {
            const saved = localStorage.getItem('store_cart');
            if (saved) {
                try {
                    cart = JSON.parse(saved);
                } catch (e) {
                    cart = [];
                }
            }
            updateCartUI();
        }

        function saveCart() {
            localStorage.setItem('store_cart', JSON.stringify(cart));
            updateCartUI();
        }

        function updateCartUI() {
            const count = document.getElementById('cartCount');
            if (count) {
                const total = cart.reduce((sum, item) => sum + (item.quantity || 0), 0);
                count.textContent = total;
            }
            document.cookie = 'cart_count=' + (cart.reduce((sum, item) => sum + (item.quantity || 0), 0)) + '; path=/';
        }

        function addToCart(productId, productName, price) {
            if (!productId || productId == 0) {
                showToast('⚠️ منتج غير صحيح', 'warning');
                return;
            }
            
            // ✅ التحقق من تسجيل الدخول
            if (!isLoggedIn) {
                if (confirm('⚠️ يجب تسجيل الدخول أولاً للشراء. هل تريد التوجه إلى صفحة تسجيل الدخول؟')) {
                    window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.pathname);
                }
                return;
            }
            
            const existing = cart.find(item => item.id === productId);
            
            if (existing) {
                fetch('api/get_product_stock.php?id=' + productId)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success && data.quantity > existing.quantity) {
                            existing.quantity++;
                            saveCart();
                            showToast('✅ تم إضافة ' + productName + ' للسلة', 'success');
                            updateAddButton(productId, true);
                        } else {
                            showToast('⚠️ الكمية المتوفرة ' + data.quantity + ' فقط', 'warning');
                        }
                    })
                    .catch(() => {
                        existing.quantity++;
                        saveCart();
                        showToast('✅ تم إضافة ' + productName + ' للسلة', 'success');
                    });
            } else {
                fetch('api/get_product_stock.php?id=' + productId)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success && data.quantity > 0) {
                            cart.push({
                                id: productId,
                                name: productName,
                                price: parseFloat(price),
                                quantity: 1,
                                subtotal: parseFloat(price)
                            });
                            saveCart();
                            showToast('✅ تم إضافة ' + productName + ' للسلة', 'success');
                            updateAddButton(productId, true);
                        } else {
                            showToast('⚠️ هذا المنتج غير متوفر حالياً', 'warning');
                        }
                    })
                    .catch(() => {
                        cart.push({
                            id: productId,
                            name: productName,
                            price: parseFloat(price),
                            quantity: 1,
                            subtotal: parseFloat(price)
                        });
                        saveCart();
                        showToast('✅ تم إضافة ' + productName + ' للسلة', 'success');
                    });
            }
        }

        function updateAddButton(productId, added) {
            const cards = document.querySelectorAll('.product-card');
            const sliderBtns = document.querySelectorAll('.add-to-cart-slider');
            
            cards.forEach(card => {
                const id = parseInt(card.dataset.id);
                if (id === productId) {
                    const btn = card.querySelector('.add-to-cart');
                    if (btn && added) {
                        const originalText = btn.innerHTML;
                        btn.innerHTML = '<i class="fas fa-check"></i> تم الإضافة';
                        btn.style.background = '#28a745';
                        btn.style.borderColor = '#28a745';
                        setTimeout(() => {
                            btn.innerHTML = originalText;
                            btn.style.background = '';
                            btn.style.borderColor = '';
                        }, 2000);
                    }
                }
            });
            
            sliderBtns.forEach(btn => {
                if (btn.closest('.swiper-slide')?.querySelector('.slide-image img')?.alt === 
                    document.querySelector('.product-card[data-id="' + productId + '"] h4')?.textContent) {
                    btn.innerHTML = '<i class="fas fa-check"></i> تم الإضافة';
                    btn.style.background = '#28a745';
                    btn.disabled = true;
                    setTimeout(() => {
                        btn.innerHTML = '<i class="fas fa-shopping-cart"></i> إضافة للسلة';
                        btn.style.background = '';
                        btn.disabled = false;
                    }, 2000);
                }
            });
        }

        // ============================================
        // ✅ Toast Notifications
        // ============================================
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            if (!container) return;
            
            const toast = document.createElement('div');
            const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
            toast.className = 'store-toast show ' + type;
            toast.innerHTML = `
                <span style="font-size:20px;">${icons[type] || 'ℹ️'}</span>
                <span style="flex:1;">${message}</span>
                <button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:rgba(255,255,255,0.6);">✕</button>
            `;
            container.appendChild(toast);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }

        // ============================================
        // ✅ تهيئة الصفحة
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            loadCart();
            
            const searchInput = document.getElementById('quickSearch');
            if (searchInput) {
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        const query = this.value.trim();
                        if (query.length >= 2) {
                            window.location.href = 'index.php?search=' + encodeURIComponent(query);
                        } else {
                            showToast('⚠️ أدخل حرفين على الأقل للبحث', 'warning');
                        }
                    }
                });
            }
            
            console.log('✅ المتجر جاهز');
        });
    </script>
    
    <?php include 'footer.php'; ?>
</body>
</html>