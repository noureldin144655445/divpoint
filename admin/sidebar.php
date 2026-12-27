<?php
/**
 * القائمة الجانبية - نظام المبيعات المتكامل
 * المسار: admin/sidebar.php
 */

require_once '../includes/auth.php';

$current_page = basename($_SERVER['PHP_SELF']);
$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$user_fullname = $_SESSION['user_fullname'] ?? 'مستخدم';
$user_role = $_SESSION['user_role'] ?? 'user';

$is_admin = ($user_role === 'admin');
$is_manager = ($user_role === 'admin' || $user_role === 'manager');
$is_activated = isset($_SESSION['activated']) && $_SESSION['activated'] === true;
$is_trial = isset($_SESSION['trial']) && $_SESSION['trial'] === true;

$permissions = getUserPermissions();

$customer_points = 0;
if ($user_role !== 'admin' && $user_role !== 'manager' && $user_role !== 'cashier') {
    if (isset($_SESSION['user_id'])) {
        require_once '../includes/database.php';
        $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $customer = $stmt->fetch();
        if ($customer) {
            $customer_points = $customer['points'];
        }
    }
}
?>
<style>
    .sidebar {
        width: 250px;
        height: 100vh;
        background: var(--sidebar-bg, #1a1a2e);
        color: var(--sidebar-text, rgba(255,255,255,0.8));
        position: fixed;
        right: 0;
        top: 0;
        overflow-y: auto;
        z-index: 1000;
        transition: all 0.3s ease;
        box-shadow: 2px 0 10px rgba(0,0,0,0.2);
    }
    .sidebar::-webkit-scrollbar { width: 3px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 10px; }
    
    /* حالة الـ sidebar المغلق */
    .sidebar.collapsed {
        width: 0 !important;
        padding: 0 !important;
        overflow: hidden;
        opacity: 0;
    }
    .sidebar:not(.collapsed) {
        width: 250px;
        opacity: 1;
    }
    
    /* زر التبديل الدائم داخل الـ sidebar */
    .sidebar-toggle-btn {
        position: absolute;
        top: 10px;
        left: 10px;
        background: rgba(255,255,255,0.1);
        border: none;
        color: #fff;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        cursor: pointer;
        font-size: 14px;
        transition: all 0.3s ease;
        z-index: 10;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .sidebar-toggle-btn:hover {
        background: rgba(255,255,255,0.2);
        transform: scale(1.1);
    }
    
    /* ===== زر فتح الـ sidebar (يظهر عندما يكون مغلقاً) ===== */
    .sidebar-open-btn {
        display: none;
        position: fixed;
        top: 50%;
        right: 0;
        transform: translateY(-50%);
        background: var(--sidebar-bg, #1a1a2e);
        color: #fff;
        border: none;
        border-radius: 8px 0 0 8px;
        padding: 15px 8px;
        font-size: 16px;
        z-index: 999;
        cursor: pointer;
        box-shadow: -2px 0 10px rgba(0,0,0,0.2);
        transition: all 0.3s ease;
        writing-mode: vertical-rl;
        letter-spacing: 2px;
        align-items: center;
        justify-content: center;
        gap: 5px;
        min-height: 80px;
    }

    .sidebar-open-btn:hover {
        background: var(--primary-hover, #2d2d4a);
        padding-right: 12px;
        padding-left: 4px;
    }

    .sidebar-open-btn i {
        writing-mode: horizontal-tb;
        font-size: 18px;
    }

    /* إظهار زر الفتح فقط عندما يكون الـ sidebar مغلقاً */
    .sidebar.collapsed ~ .sidebar-open-btn,
    .sidebar.collapsed + .sidebar-open-btn {
        display: flex !important;
    }
    
    .sidebar-header { 
        padding: 20px 15px; 
        text-align: center; 
        border-bottom: 1px solid rgba(255,255,255,0.05); 
        position: relative;
    }
    
    .sidebar-header .logo-wrapper {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    
    .sidebar-header .logo-wrapper .logo-img {
        max-width: 70px;
        height: auto;
        display: block;
        margin: 0 auto;
    }
    
    .sidebar-header .logo-wrapper .logo-text {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        font-size: 26px;
        font-weight: 900;
        color: #fff;
        text-decoration: none;
        letter-spacing: 1px;
        line-height: 1;
    }
    
    .sidebar-header .logo-wrapper .logo-text span {
        color: #e74c3c;
    }
    
    .sidebar-header .subtitle { 
        font-size: 11px; 
        color: rgba(255,255,255,0.4); 
        margin-top: 5px; 
        letter-spacing: 1px; 
    }
    
    .sidebar-header .user-info { 
        margin-top: 15px; 
        padding-top: 15px; 
        border-top: 1px solid rgba(255,255,255,0.05); 
    }
    .sidebar-header .user-info .name { font-size: 14px; font-weight: bold; color: #fff; }
    .sidebar-header .user-info .role { font-size: 11px; color: rgba(255,255,255,0.4); }
    
    .sidebar-menu { list-style: none; padding: 10px 0; margin: 0; }
    .sidebar-menu .menu-label { padding: 10px 20px; font-size: 10px; color: rgba(255,255,255,0.3); text-transform: uppercase; letter-spacing: 2px; font-weight: bold; }
    .sidebar-menu li a {
        display: flex;
        align-items: center;
        padding: 10px 20px;
        color: rgba(255,255,255,0.6);
        text-decoration: none;
        transition: all 0.3s;
        border-right: 3px solid transparent;
        font-size: 14px;
        gap: 12px;
    }
    .sidebar-menu li a:hover { background: rgba(255,255,255,0.05); color: #fff; border-right-color: #e74c3c; }
    .sidebar-menu li a.active { background: rgba(255,255,255,0.08); color: #fff; border-right-color: #e74c3c; }
    .sidebar-menu li a i { width: 20px; text-align: center; font-size: 16px; }
    .sidebar-menu li a .badge {
        background: #e74c3c;
        color: #fff;
        padding: 1px 8px;
        border-radius: 20px;
        font-size: 10px;
        margin-right: auto;
    }
    .sidebar-menu li a .badge-success { background: #28a745; }
    .sidebar-menu li a .badge-warning { background: #ffc107; color: #000; }
    .sidebar-menu li a .badge-points { background: #f7971e; color: #0f0c29; font-weight: bold; }
    .sidebar-menu li a .badge-info { background: #17a2b8; color: #fff; }
    
    .sidebar-footer {
        position: absolute;
        bottom: 0;
        width: 100%;
        padding: 15px 20px;
        text-align: center;
        border-top: 1px solid rgba(255,255,255,0.05);
        font-size: 11px;
        color: rgba(255,255,255,0.3);
    }
    .sidebar-footer .version { font-size: 10px; color: rgba(255,255,255,0.2); }
    
    .hamburger {
        display: none;
        position: fixed;
        top: 10px;
        right: 10px;
        background: var(--sidebar-bg, #1a1a2e);
        color: #fff;
        border: none;
        padding: 10px 15px;
        border-radius: 8px;
        font-size: 24px;
        z-index: 1001;
        cursor: pointer;
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }
    .hamburger:hover { background: var(--sidebar-hover, #2d2d4a); }
    
    .main-content { 
        margin-right: 250px; 
        padding: 20px; 
        min-height: 100vh; 
        transition: margin-right 0.3s ease; 
    }
    .main-content.expanded {
        margin-right: 0 !important;
    }
    
    @media (max-width: 768px) {
        .sidebar { right: -250px; }
        .sidebar.active { right: 0; }
        .sidebar.collapsed { right: -250px !important; width: 250px !important; opacity: 1 !important; }
        .hamburger { display: block; }
        .main-content { margin-right: 0 !important; }
        .main-content.shifted { margin-right: 250px !important; }
        .main-content.expanded { margin-right: 0 !important; }
        .sidebar-toggle-btn { display: none; }
        .sidebar-open-btn { display: none !important; } /* إخفاء زر الفتح في الجوال */
    }
</style>

<button class="hamburger" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>

<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <!-- زر التبديل الدائم -->
        <button class="sidebar-toggle-btn" onclick="toggleSidebarCollapse()" title="إغلاق/فتح القائمة">
            <i class="fas fa-chevron-left" id="toggleIcon"></i>
        </button>
        
        <div class="logo-wrapper">
            <img src="../assets/images/divpointW.png" alt="Logo" class="logo-img" onerror="this.style.display='none'">
            <a href="index.php" class="logo-text">
                <span>point</span>div
            </a>
        </div>
        
        <div class="subtitle">سيستم المبيعات والمخزون</div>
        
        <div class="user-info">
            <div class="name"><i class="fas fa-user-circle" style="font-size: 18px; vertical-align: middle;"></i> <?php echo htmlspecialchars($user_fullname); ?></div>
            <div class="role"><?php if ($user_role === 'admin') echo '👑 مدير النظام'; elseif ($user_role === 'manager') echo '📋 مدير فرع'; elseif ($user_role === 'cashier') echo '💰 كاشير'; else echo '👤 مستخدم'; ?></div>
        </div>
    </div>
    
    <ul class="sidebar-menu">
        <li class="menu-label">القائمة الرئيسية</li>
        
        <?php if (isset($permissions['dashboard']) && $permissions['dashboard']): ?>
        <li><a href="index.php" class="<?php echo $current_page == 'index.php' ? 'active' : ''; ?>"><i class="fas fa-chart-pie"></i> لوحة التحكم</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['pos']) && $permissions['pos']): ?>
        <li><a href="pos.php" class="<?php echo $current_page == 'pos.php' ? 'active' : ''; ?>"><i class="fas fa-shopping-cart"></i> نقطة البيع <span class="badge">POS</span></a></li>
        <?php endif; ?>

        <?php if (isset($permissions['pos']) && $permissions['pos']): ?>
        <li><a href="../store" class="<?php echo $current_page == 'store' ? 'active' : ''; ?>"><i class="fas fa-shopping-cart"></i> المتجر <span class="badge">store</span></a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['customers_view']) && $permissions['customers_view']): ?>
        <li><a href="customers.php" class="<?php echo $current_page == 'customers.php' ? 'active' : ''; ?>"><i class="fas fa-users"></i> العملاء</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['invoices_review']) && $permissions['invoices_review']): ?>
        <li><a href="invoices_review.php" class="<?php echo $current_page == 'invoices_review.php' ? 'active' : ''; ?>"><i class="fas fa-file-invoice"></i> مراجعة الفواتير</a></li>
        <?php endif; ?>
        
        <li class="menu-label">المشتريات والمخزون</li>
        
        <?php if (isset($permissions['suppliers_view']) && $permissions['suppliers_view']): ?>
        <li><a href="suppliers.php" class="<?php echo $current_page == 'suppliers.php' ? 'active' : ''; ?>"><i class="fas fa-truck"></i> الموردين</a></li>
        <?php endif; ?>
        
        <!-- ===== الأقسام (جديد - أسفل الموردين) ===== -->
        <?php if (isset($permissions['products_view']) && $permissions['products_view']): ?>
        <li><a href="categories.php" class="<?php echo $current_page == 'categories.php' ? 'active' : ''; ?>"><i class="fas fa-folder"></i> الأقسام </a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['purchases_view']) && $permissions['purchases_view']): ?>
        <li><a href="purchases.php" class="<?php echo $current_page == 'purchases.php' ? 'active' : ''; ?>"><i class="fas fa-file-invoice"></i> فواتير المشتريات</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['products_view']) && $permissions['products_view']): ?>
        <li><a href="products.php" class="<?php echo $current_page == 'products.php' ? 'active' : ''; ?>"><i class="fas fa-box"></i> المنتجات 
            <?php if (isset($permissions['products_add']) && $permissions['products_add'] || isset($permissions['products_edit']) && $permissions['products_edit']): ?>
                <span class="badge badge-success">Prods</span>
            <?php endif; ?>
        </a></li>
        <li><a href="print_barcode.php" class="<?php echo $current_page == 'print_barcode.php' ? 'active' : ''; ?>"><i class="fas fa-barcode"></i> طباعة باركود</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['inventory_view']) && $permissions['inventory_view']): ?>
        <li><a href="inventory.php" class="<?php echo $current_page == 'inventory.php' ? 'active' : ''; ?>"><i class="fas fa-warehouse"></i> نظام الجرد</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['returns_view']) && $permissions['returns_view']): ?>
        <li><a href="returns.php" class="<?php echo $current_page == 'returns.php' ? 'active' : ''; ?>"><i class="fas fa-undo"></i> المرتجعات</a></li>
        <?php endif; ?>
        
        <li class="menu-label">المالية</li>
        
        <?php if (isset($permissions['vouchers_view']) && $permissions['vouchers_view']): ?>
        <li><a href="receipt_vouchers.php" class="<?php echo $current_page == 'receipt_vouchers.php' ? 'active' : ''; ?>"><i class="fas fa-receipt"></i> سند قبض</a></li>
        <li><a href="payment_vouchers.php" class="<?php echo $current_page == 'payment_vouchers.php' ? 'active' : ''; ?>"><i class="fas fa-money-bill-wave"></i> سند صرف</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['payment_methods_view']) && $permissions['payment_methods_view']): ?>
        <li><a href="payment_methods.php" class="<?php echo $current_page == 'payment_methods.php' ? 'active' : ''; ?>"><i class="fas fa-credit-card"></i> طرق الدفع</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['vouchers_view']) && $permissions['vouchers_view']): ?>
        <li><a href="parties.php" class="<?php echo $current_page == 'parties.php' ? 'active' : ''; ?>"><i class="fas fa-users-cog"></i> الأطراف العامة</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['payment_statement']) && $permissions['payment_statement']): ?>
        <li><a href="payment_statement.php" class="<?php echo $current_page == 'payment_statement.php' ? 'active' : ''; ?>"><i class="fas fa-file-invoice"></i> كشف حساب طرق الدفع</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['reports']) && $permissions['reports']): ?>
        <li class="menu-label">التقارير</li>
        <li><a href="reports.php" class="<?php echo $current_page == 'reports.php' ? 'active' : ''; ?>"><i class="fas fa-chart-bar"></i> التقارير</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['users_view']) && $permissions['users_view']): ?>
        <li class="menu-label">الإدارة</li>
        <li><a href="users.php" class="<?php echo $current_page == 'users.php' ? 'active' : ''; ?>"><i class="fas fa-users-cog"></i> المستخدمين</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['settings']) && $permissions['settings']): ?>
        <li><a href="settings.php" class="<?php echo $current_page == 'settings.php' ? 'active' : ''; ?>"><i class="fas fa-cog"></i> الإعدادات</a></li>
        <li><a href="update.php" class="<?php echo $current_page == 'update.php' ? 'active' : ''; ?>"><i class="fas fa-sync-alt"></i> التحديثات </a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['backup']) && $permissions['backup']): ?>
        <li><a href="backup.php" class="<?php echo $current_page == 'backup.php' ? 'active' : ''; ?>"><i class="fas fa-database"></i> النسخ الاحتياطي</a></li>
        <?php endif; ?>
        
        <?php if (isset($permissions['points']) && $permissions['points']): ?>
        <li class="menu-label">⭐ الولاء والمكافآت</li>
        <li><a href="points_settings.php" class="<?php echo $current_page == 'points_settings.php' ? 'active' : ''; ?>"><i class="fas fa-cog"></i> إعدادات النقاط </a></li>
        <?php endif; ?>
        
        <li><a href="../points_portal.php" target="_blank"><i class="fas fa-star"></i> بوابة العميل <span class="badge badge-points">⭐</span></a></li>
        
        <?php if ($user_role !== 'admin' && $user_role !== 'manager' && $user_role !== 'cashier'): ?>
        <li><a href="../points_portal.php" target="_blank"><i class="fas fa-gift"></i> نقاطي <span class="badge badge-points"><?php echo number_format($customer_points); ?></span></a></li>
        <?php endif; ?>
        
        <li class="menu-label">النظام</li>
        <?php if (isset($permissions['activate']) && $permissions['activate']): ?>
        <li><a href="activate.php?force=1" class="<?php echo $current_page == 'activate.php' ? 'active' : ''; ?>"><i class="fas fa-lock"></i> تفعيل النظام <?php if ($is_activated): ?><span class="badge badge-success">مفعل</span><?php elseif ($is_trial): ?><span class="badge badge-warning">تجريبي</span><?php else: ?><span class="badge">غير مفعل</span><?php endif; ?></a></li>
        <?php endif; ?>
        
        <li><a href="about.php" class="<?php echo $current_page == 'about.php' ? 'active' : ''; ?>"><i class="fas fa-info-circle"></i> من نحن</a></li>
        
        <li><a href="javascript:void(0)" onclick="toggleTheme()" style="cursor: pointer;"><i class="fas fa-moon" id="themeIcon"></i> <span id="themeLabel">الوضع الليلي</span></a></li>
        
        <li class="menu-label">الحساب</li>
        <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
    </ul>
</div>

<!-- ===== زر فتح الـ sidebar (يظهر عندما يكون مغلقاً) ===== -->
<button class="sidebar-open-btn" onclick="openSidebar()" title="فتح القائمة">
    <i class="fas fa-chevron-left"></i> اظهار القائمه
</button>

<script>
    // ===== دالة تبديل الـ sidebar (إغلاق/فتح دائم) =====
    function toggleSidebarCollapse() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.querySelector('.main-content');
        const icon = document.getElementById('toggleIcon');
        
        const isCollapsed = sidebar.classList.toggle('collapsed');
        if (mainContent) {
            mainContent.classList.toggle('expanded');
        }
        
        // تغيير أيقونة السهم
        if (isCollapsed) {
            icon.className = 'fas fa-chevron-right';
        } else {
            icon.className = 'fas fa-chevron-left';
        }
        
        // حفظ الحالة في localStorage
        localStorage.setItem('sidebarCollapsed', isCollapsed ? 'true' : 'false');
    }

    // ===== دالة فتح الـ sidebar =====
    function openSidebar() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.querySelector('.main-content');
        const icon = document.getElementById('toggleIcon');
        
        // إزالة حالة الإغلاق
        sidebar.classList.remove('collapsed');
        if (mainContent) {
            mainContent.classList.remove('expanded');
        }
        
        // تغيير أيقونة السهم
        if (icon) {
            icon.className = 'fas fa-chevron-left';
        }
        
        // حفظ الحالة في localStorage
        localStorage.setItem('sidebarCollapsed', 'false');
    }

    // ===== دالة تبديل الـ sidebar للجوال (هامبرغر) =====
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.querySelector('.main-content');
        sidebar.classList.toggle('active');
        if (mainContent) {
            mainContent.classList.toggle('shifted');
        }
    }

    // ===== استعادة الحالة المحفوظة عند تحميل الصفحة =====
    document.addEventListener('DOMContentLoaded', function() {
        // ----- استعادة حالة الثيم (الوضع الليلي) -----
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
        const icon = document.getElementById('themeIcon');
        const label = document.getElementById('themeLabel');
        if (savedTheme === 'dark') { 
            if (icon) icon.className = 'fas fa-sun'; 
            if (label) label.textContent = 'الوضع النهاري'; 
        } else { 
            if (icon) icon.className = 'fas fa-moon'; 
            if (label) label.textContent = 'الوضع الليلي'; 
        }
        
        // ----- استعادة حالة الـ sidebar (مغلق/مفتوح) -----
        const savedCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
        if (savedCollapsed) {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.querySelector('.main-content');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (sidebar) sidebar.classList.add('collapsed');
            if (mainContent) mainContent.classList.add('expanded');
            if (toggleIcon) toggleIcon.className = 'fas fa-chevron-right';
        }
    });

    // ===== إغلاق الـ sidebar عند النقر خارجها (للجوال فقط) =====
    document.addEventListener('click', function(event) {
        const sidebar = document.getElementById('sidebar');
        const hamburger = document.querySelector('.hamburger');
        const openBtn = document.querySelector('.sidebar-open-btn');
        if (window.innerWidth <= 768 && sidebar && hamburger && 
            !sidebar.contains(event.target) && !hamburger.contains(event.target) && 
            !openBtn?.contains(event.target)) {
            sidebar.classList.remove('active');
            const mainContent = document.querySelector('.main-content');
            if (mainContent) mainContent.classList.remove('shifted');
        }
    });

    // ===== عند تغيير حجم النافذة =====
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            const sidebar = document.getElementById('sidebar');
            if (sidebar) sidebar.classList.remove('active');
            const mainContent = document.querySelector('.main-content');
            if (mainContent) mainContent.classList.remove('shifted');
        }
    });

    // ===== دالة تبديل الوضع الليلي =====
    function toggleTheme() {
        const html = document.documentElement;
        const currentTheme = html.getAttribute('data-theme');
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        html.setAttribute('data-theme', newTheme);
        localStorage.setItem('theme', newTheme);
        
        const icon = document.getElementById('themeIcon');
        const label = document.getElementById('themeLabel');
        if (newTheme === 'dark') { 
            if (icon) icon.className = 'fas fa-sun'; 
            if (label) label.textContent = 'الوضع النهاري'; 
        } else { 
            if (icon) icon.className = 'fas fa-moon'; 
            if (label) label.textContent = 'الوضع الليلي'; 
        }
    }
</script>