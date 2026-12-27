<?php
/**
 * الهيدر الموحد للمتجر
 * المسار: store/header.php
 * ✅ عند الضغط على القسم يوجه للقسم نفسه
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

// ✅ جلب المتغيرات العامة
global $pdo;

$is_logged_in = isset($_SESSION['store_customer_id']) || isset($_SESSION['store_user_id']);
$customer_name = $_SESSION['store_customer_name'] ?? $_SESSION['store_user_name'] ?? 'زائر';
$customer_points = 0;

if (isset($_SESSION['store_customer_id'])) {
    $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
    $stmt->execute([$_SESSION['store_customer_id']]);
    $customer = $stmt->fetch();
    $customer_points = $customer ? $customer['points'] : 0;
}

$current_page = basename($_SERVER['PHP_SELF']);

// ============================================
// ✅ جلب إعدادات الموقع من النظام الرئيسي
// ============================================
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

// ✅ جلب اللوجو
$logo_path = '../assets/images/logo.png';
$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site_logo'");
$row = $stmt->fetch();
if ($row && !empty($row['setting_value'])) {
    $logo_path = $row['setting_value'];
}

// ✅ جلب الأقسام التي تحتوي على منتجات فقط
$categories = $pdo->query("
    SELECT DISTINCT c.id, c.name, c.icon, c.description 
    FROM categories c
    INNER JOIN products p ON c.id = p.category_id
    WHERE c.is_active = 1 AND p.quantity > 0
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll();

$is_staff = isset($_SESSION['store_user_id']);

// ✅ التحقق من وجود اللوجو
$logo_exists = file_exists('../' . $logo_path) || file_exists($logo_path);
if (!$logo_exists) {
    $alt_paths = [
        '../assets/images/logo.png',
        '../assets/images/logo.jpg',
        '../assets/images/logo.svg',
        '../images/logo.png',
        '../images/logo.jpg',
        '../uploads/logo.png',
        '../uploads/logo.jpg'
    ];
    foreach ($alt_paths as $alt) {
        if (file_exists($alt)) {
            $logo_path = $alt;
            $logo_exists = true;
            break;
        }
    }
}

$show_logo_as_text = !$logo_exists;

// ✅ حساب عدد العناصر في السلة من localStorage
$cart_count = 0;
if (isset($_COOKIE['cart_count'])) {
    $cart_count = intval($_COOKIE['cart_count']);
}

// ✅ الحصول على معرف القسم المحدد من الرابط
$selected_category = isset($_GET['category']) ? intval($_GET['category']) : 0;
?>
<header class="store-header">
    <div class="store-header-inner">
        <div class="logo">
            <a href="index.php">
                <?php if ($show_logo_as_text): ?>
                    <h1>🛒 <span><?php echo htmlspecialchars($system_name); ?></span></h1>
                <?php else: ?>
                    <div style="display:flex;align-items:center;gap:12px;">
                        <img src="<?php echo htmlspecialchars($logo_path); ?>" 
                             alt="<?php echo htmlspecialchars($system_name); ?>" 
                             style="max-height:50px; width:auto; object-fit:contain;"
                             onerror="this.style.display='none'; this.parentElement.innerHTML='<h1>🛒 <span><?php echo addslashes(htmlspecialchars($system_name)); ?></span></h1>';">
                        <h1 style="font-size:24px;margin:0;color:#fff;display:inline-block;">
                            <span style="color:#f7971e;"><?php echo htmlspecialchars($system_name); ?></span>
                        </h1>
                    </div>
                <?php endif; ?>
            </a>
        </div>
        
        <div class="header-actions">
            <a href="cart.php" class="cart-btn">
                <i class="fas fa-shopping-cart"></i>
                <span class="cart-count" id="cartCount"><?php echo $cart_count; ?></span>
            </a>
            
            <?php if ($is_logged_in): ?>
                <div class="user-menu">
                    <span class="user-name">👤 <?php echo htmlspecialchars($customer_name); ?></span>
                    <?php if (isset($_SESSION['store_customer_id'])): ?>
                        <span class="user-points">⭐ <?php echo number_format($customer_points); ?></span>
                    <?php endif; ?>
                    <?php if ($is_staff): ?>
                        <a href="store_dashboard.php" class="btn btn-sm btn-warning"><i class="fas fa-tachometer-alt"></i></a>
                    <?php endif; ?>
                    <a href="dashboard.php" class="btn btn-sm btn-primary"><i class="fas fa-user"></i></a>
                    <a href="logout.php" class="btn btn-sm btn-danger"><i class="fas fa-sign-out-alt"></i></a>
                </div>
            <?php else: ?>
                <a href="login.php" class="btn btn-primary btn-sm"><i class="fas fa-sign-in-alt"></i> دخول</a>
                <a href="register.php" class="btn btn-success btn-sm"><i class="fas fa-user-plus"></i> حساب</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<nav class="store-nav">
    <div class="store-nav-inner">
        <a href="index.php" class="<?php echo $current_page == 'index.php' && $selected_category == 0 ? 'active' : ''; ?>">🏠 الرئيسية</a>
        <?php foreach ($categories as $cat): ?>
            <a href="index.php?category=<?php echo $cat['id']; ?>" 
               class="<?php echo ($selected_category == $cat['id']) ? 'active' : ''; ?>">
                <i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?>"></i>
                <?php echo htmlspecialchars($cat['name']); ?>
            </a>
        <?php endforeach; ?>
        <?php if (isset($_SESSION['store_customer_id'])): ?>
            <a href="points.php" class="points-link <?php echo $current_page == 'points.php' ? 'active' : ''; ?>">⭐ نقاطي</a>
        <?php endif; ?>
        <a href="track_order.php" class="track-link <?php echo $current_page == 'track_order.php' ? 'active' : ''; ?>">
            📦 تتبع طلب
        </a>
        <?php if ($is_staff): ?>
            <a href="store_dashboard.php" class="admin-link <?php echo $current_page == 'store_dashboard.php' ? 'active' : ''; ?>">
                ⚙️ لوحة التحكم
            </a>
        <?php endif; ?>
    </div>
</nav>

<script>
// ✅ تحديث عداد السلة فور تحميل الصفحة
(function() {
    function updateCartCount() {
        try {
            const saved = localStorage.getItem('store_cart');
            let count = 0;
            if (saved) {
                const cart = JSON.parse(saved);
                count = cart.reduce((sum, item) => sum + (item.quantity || 0), 0);
            }
            const countEl = document.getElementById('cartCount');
            if (countEl) {
                countEl.textContent = count;
            }
            document.cookie = 'cart_count=' + count + '; path=/';
        } catch(e) {
            console.log('Error updating cart count:', e);
        }
    }
    
    document.addEventListener('DOMContentLoaded', updateCartCount);
    
    window.addEventListener('storage', function(e) {
        if (e.key === 'store_cart') {
            updateCartCount();
        }
    });
})();
</script>

<style>
.store-header .logo a {
    display: flex;
    align-items: center;
    text-decoration: none;
    color: #fff;
}

.store-header .logo a div {
    display: flex;
    align-items: center;
    gap: 12px;
}

.store-header .logo img {
    max-height: 50px;
    width: auto;
    object-fit: contain;
    transition: all 0.3s ease;
}

.store-header .logo img:hover {
    transform: scale(1.02);
}

.store-header .logo h1 {
    font-size: 24px;
    margin: 0;
    color: #fff;
    display: inline-block;
}

.store-header .logo h1 span {
    color: #f7971e;
}

@media (max-width: 768px) {
    .store-header .logo img {
        max-height: 40px;
    }
    .store-header .logo h1 {
        font-size: 20px;
    }
    .store-header .logo a div {
        gap: 8px;
    }
}

@media (max-width: 480px) {
    .store-header .logo img {
        max-height: 32px;
    }
    .store-header .logo h1 {
        font-size: 16px;
    }
    .store-header .logo a div {
        gap: 6px;
    }
}
</style>