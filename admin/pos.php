<?php
/**
 * نظام المبيعات المتكامل - نقطة البيع (POS)
 * المسار: admin/pos.php
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
checkPageAccess('pos');
require_once '../includes/database.php';
require_once '../includes/functions.php';

$csrf_token = generateCSRFToken();
$system_name = $_SESSION['system_name'] ?? 'نقطة تطوير';
$currency_name = getCurrencySymbol();

$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'points_%'");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$points_enabled = $settings['points_enabled'] ?? 1;
$points_value = $settings['points_value'] ?? 0.10;
$min_points_redeem = $settings['min_points_redeem'] ?? 10;
$max_points_discount = $settings['max_points_discount'] ?? 50;

$paymentMethods = $pdo->query("SELECT id, name FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$suspended = $pdo->query("
    SELECT s.*, c.name as customer_name, u.full_name as user_name
    FROM suspended_invoices s
    LEFT JOIN customers c ON s.customer_id = c.id
    LEFT JOIN users u ON s.created_by = u.id
    ORDER BY s.id DESC
")->fetchAll();

// ✅ جلب الأقسام التي تحتوي على منتجات (الكمية > 0)
$categories = $pdo->query("
    SELECT DISTINCT c.id, c.name, c.description, c.icon, c.sort_order 
    FROM categories c
    INNER JOIN products p ON c.id = p.category_id
    WHERE c.is_active = 1 AND c.id != 1 AND p.quantity > 0
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll();

// ✅ جلب المنتجات لكل قسم (الكمية > 0 فقط)
$category_products = [];
foreach ($categories as $cat) {
    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.price, p.quantity, p.image, p.sku,
               COALESCE(SUM(ii.quantity), 0) as total_sold
        FROM products p
        LEFT JOIN invoice_items ii ON p.id = ii.product_id
        WHERE p.category_id = ? AND p.quantity > 0
        GROUP BY p.id
        ORDER BY p.name ASC
    ");
    $stmt->execute([$cat['id']]);
    $category_products[$cat['id']] = $stmt->fetchAll();
}

// ✅ جلب أفضل المنتجات مبيعاً (الكمية > 0 فقط)
$best_selling = $pdo->query("
    SELECT p.id, p.name, p.price, p.quantity, p.image, p.sku,
           COALESCE(SUM(ii.quantity), 0) as total_sold
    FROM products p
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    WHERE p.quantity > 0
    GROUP BY p.id
    ORDER BY total_sold DESC, p.name ASC
    LIMIT 6
")->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نقطة البيع - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .pos-wrapper { 
            display: flex; 
            min-height: 100vh; 
            background: var(--bg-secondary, #f0f2f5); 
        }
        
        .pos-main { 
            flex: 1; 
            padding: 25px; 
            transition: all 0.3s; 
            margin-right: 250px;
        }
        
        .pos-main.expanded {
            margin-right: 0 !important;
        }
        
        @media (max-width: 768px) {
            .pos-main {
                margin-right: 0 !important;
                padding: 15px;
            }
            .pos-main.shifted {
                margin-right: 250px !important;
            }
        }
        
        .pos-container { 
            display: grid; 
            grid-template-columns: 55% 45%; 
            gap: 25px; 
            align-items: start; 
        }
        
        @media (max-width: 992px) { 
            .pos-container { 
                grid-template-columns: 1fr; 
            } 
        }
        
        .products-section { 
            background: var(--bg-card, #ffffff); 
            border-radius: var(--radius, 16px); 
            padding: 24px; 
            box-shadow: var(--shadow, 0 2px 16px rgba(0,0,0,0.06)); 
            border: 1px solid var(--border-color, #e9ecef); 
        }
        
        .products-section .header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 18px; 
            flex-wrap: wrap; 
            gap: 10px; 
        }
        
        .products-section .header h2 { 
            font-size: 20px; 
            color: var(--text-primary, #1a1a2e); 
            margin: 0; 
            font-weight: 700; 
        }
        
        .products-section .header .badge-count { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            color: #fff; 
            padding: 4px 16px; 
            border-radius: 30px; 
            font-size: 13px; 
            font-weight: 600; 
        }
        
        .search-box { 
            display: flex; 
            gap: 12px; 
            margin-bottom: 18px; 
            flex-wrap: wrap; 
        }
        
        .search-box input { 
            flex: 1; 
            padding: 12px 18px; 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: var(--radius-sm, 12px); 
            font-size: 14px; 
            background: var(--bg-input, #f8f9fa); 
            color: var(--text-primary, #1a1a2e); 
            transition: all 0.3s; 
            min-width: 120px; 
        }
        
        .search-box input:focus { 
            border-color: #4a6cf7; 
            outline: none; 
            box-shadow: 0 0 0 4px rgba(74,108,247,0.1); 
            background: var(--bg-primary, #ffffff); 
        }
        
        .search-box .barcode-input { 
            flex: 0 0 200px; 
        }
        
        .categories-wrapper { 
            margin-bottom: 16px; 
        }
        
        .categories-tabs { 
            display: flex; 
            gap: 8px; 
            flex-wrap: wrap; 
            border-bottom: 2px solid var(--border-color, #e9ecef); 
            padding-bottom: 10px; 
        }
        
        .category-tab { 
            padding: 8px 18px; 
            border-radius: 30px; 
            border: 2px solid transparent; 
            cursor: pointer; 
            font-size: 13px; 
            font-weight: 600; 
            transition: all 0.3s ease; 
            background: var(--bg-hover, #f8f9fa); 
            color: var(--text-secondary, #6c757d); 
            display: flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        
        .category-tab:hover { 
            background: var(--border-color, #e9ecef); 
            color: var(--text-primary, #1a1a2e); 
        }
        
        .category-tab.active { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            color: #fff; 
            border-color: #4a6cf7; 
            box-shadow: 0 4px 15px rgba(74,108,247,0.25); 
        }
        
        .category-tab .icon { 
            font-size: 14px; 
        }
        
        .category-tab .count { 
            background: rgba(255,255,255,0.3); 
            padding: 0 8px; 
            border-radius: 12px; 
            font-size: 10px; 
            font-weight: 700; 
        }
        
        .category-tab.active .count { 
            background: rgba(255,255,255,0.25); 
        }
        
        .category-tab.best-selling { 
            background: linear-gradient(145deg, #ff6b35, #f7931e); 
            color: #fff; 
            border-color: #ff6b35; 
        }
        
        .category-tab.best-selling:hover { 
            background: linear-gradient(145deg, #e55a2b, #e07c15); 
        }
        
        .category-tab.best-selling .count { 
            background: rgba(255,255,255,0.3); 
        }
        
        .category-products { 
            display: none; 
            margin-top: 16px; 
        }
        
        .category-products.active { 
            display: block; 
        }
        
        .category-products .products-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fill, minmax(135px, 1fr)); 
            gap: 14px; 
            max-height: 400px; 
            overflow-y: auto; 
            padding: 4px; 
        }
        
        .category-products .products-grid::-webkit-scrollbar { 
            width: 6px; 
        }
        
        .category-products .products-grid::-webkit-scrollbar-track { 
            background: var(--bg-hover, #f1f3f5); 
            border-radius: 10px; 
        }
        
        .category-products .products-grid::-webkit-scrollbar-thumb { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            border-radius: 10px; 
        }
        
        .category-products .category-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-primary, #1a1a2e);
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 2px solid var(--border-color, #e9ecef);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .category-products .category-title .count-info {
            font-size: 12px;
            color: var(--text-muted, #6c757d);
            font-weight: 400;
        }
        
        .product-card { 
            background: var(--bg-card, #ffffff); 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: var(--radius-sm, 14px); 
            padding: 14px 10px; 
            text-align: center; 
            cursor: pointer; 
            transition: all 0.3s ease; 
        }
        
        .product-card:hover { 
            transform: translateY(-4px); 
            border-color: #4a6cf7; 
            box-shadow: 0 8px 30px rgba(74,108,247,0.12); 
        }
        
        .product-card:active { 
            transform: scale(0.95); 
        }
        
        .product-card .best-seller { 
            background: #ffc107; 
            color: #1a1a2e; 
            font-size: 8px; 
            font-weight: 700; 
            padding: 1px 8px; 
            border-radius: 10px; 
            display: inline-block;
            margin-bottom: 4px;
        }
        
        .product-card .top-seller {
            background: #dc3545;
            color: #fff;
            font-size: 8px;
            font-weight: 700;
            padding: 1px 8px;
            border-radius: 10px;
            display: inline-block;
            margin-bottom: 4px;
        }
        
        .product-card img { 
            max-width: 60px; 
            height: 60px; 
            object-fit: cover; 
            border-radius: 10px; 
            margin-bottom: 8px; 
        }
        
        .product-card h4 { 
            font-size: 13px; 
            color: var(--text-primary, #1a1a2e); 
            margin-bottom: 4px; 
            white-space: nowrap; 
            overflow: hidden; 
            text-overflow: ellipsis; 
            font-weight: 600; 
        }
        
        .product-card .price { 
            font-size: 15px; 
            font-weight: 700; 
            color: var(--success-color, #28a745); 
        }
        
        .product-card .stock { 
            font-size: 11px; 
            display: block; 
            margin-top: 4px; 
            font-weight: 500; 
        }
        
        .product-card .stock.in-stock { 
            color: var(--success-color, #28a745); 
        }
        
        .product-card .stock.low-stock { 
            color: var(--warning-color, #ffc107); 
        }
        
        .product-card .stock.out-of-stock { 
            color: var(--danger-color, #dc3545); 
        }
        
        .product-card .sold-count { 
            font-size: 9px; 
            color: var(--text-muted, #6c757d); 
            margin-top: 2px; 
        }
        
        .no-products { 
            text-align: center; 
            padding: 40px; 
            color: var(--text-muted, #6c757d); 
            grid-column: 1 / -1; 
        }
        
        .no-products i { 
            font-size: 44px; 
            display: block; 
            margin-bottom: 10px; 
            color: var(--border-color, #dee2e6); 
        }
        
        .cart-section { 
            background: var(--bg-card, #ffffff); 
            border-radius: var(--radius, 16px); 
            padding: 24px; 
            box-shadow: var(--shadow, 0 2px 16px rgba(0,0,0,0.06)); 
            border: 1px solid var(--border-color, #e9ecef); 
            display: flex; 
            flex-direction: column; 
            min-height: 600px; 
            height: auto; 
            position: relative; 
        }
        
        .cart-section .header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 14px; 
            padding-bottom: 12px; 
            border-bottom: 2px solid var(--border-color, #e9ecef); 
            flex-wrap: wrap; 
            gap: 5px; 
            flex-shrink: 0; 
        }
        
        .cart-section .header h3 { 
            font-size: 19px; 
            color: var(--text-primary, #1a1a2e); 
            margin: 0; 
            font-weight: 700; 
        }
        
        .cart-section .header .badge { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            color: #fff; 
            padding: 3px 14px; 
            border-radius: 30px; 
            font-size: 13px; 
            font-weight: 600; 
        }
        
        .customer-search-box { 
            display: flex; 
            gap: 10px; 
            margin-bottom: 12px; 
            flex-wrap: wrap; 
            align-items: center; 
            position: relative; 
            z-index: 100; 
            flex-shrink: 0; 
        }
        
        .customer-search-box input { 
            flex: 1; 
            padding: 10px 16px; 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: var(--radius-sm, 12px); 
            font-size: 14px; 
            background: var(--bg-input, #f8f9fa); 
            color: var(--text-primary, #1a1a2e); 
            min-width: 100px; 
            transition: all 0.3s; 
        }
        
        .customer-search-box input:focus { 
            border-color: #4a6cf7; 
            outline: none; 
            background: var(--bg-primary, #ffffff); 
            box-shadow: 0 0 0 4px rgba(74,108,247,0.08); 
        }
        
        .customer-search-box .btn-sm { 
            padding: 8px 16px; 
            font-size: 13px; 
            border-radius: 10px; 
        }
        
        .customer-search-results { 
            position: absolute; 
            top: 100%; 
            left: 0; 
            right: 0; 
            max-height: 280px; 
            overflow-y: auto; 
            background: var(--bg-card, #ffffff); 
            border-radius: var(--radius-sm, 12px); 
            border: 2px solid #4a6cf7; 
            display: none; 
            box-shadow: 0 12px 40px rgba(0,0,0,0.15); 
            z-index: 9999; 
            margin-top: 4px; 
        }
        
        .customer-search-results.active { 
            display: block; 
        }
        
        .customer-search-results .result-item { 
            padding: 14px 18px; 
            cursor: pointer; 
            border-bottom: 1px solid var(--border-color, #e9ecef); 
            font-size: 14px; 
            transition: all 0.2s; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            background: var(--bg-card, #ffffff); 
            gap: 10px; 
            flex-wrap: wrap; 
        }
        
        .customer-search-results .result-item:hover { 
            background: #f0f7ff; 
            border-right: 4px solid #4a6cf7; 
        }
        
        .customer-search-results .result-item:last-child { 
            border-bottom: none; 
        }
        
        .customer-search-results .result-item .customer-name { 
            font-weight: 700; 
            font-size: 16px; 
            color: var(--text-primary, #1a1a2e); 
            min-width: 120px; 
        }
        
        .customer-search-results .result-item .customer-phone { 
            font-size: 13px; 
            color: var(--text-muted, #6c757d); 
            background: var(--bg-hover, #f1f3f5); 
            padding: 2px 14px; 
            border-radius: 20px; 
            direction: ltr; 
            font-weight: 500; 
        }
        
        .customer-search-results .result-item .customer-points { 
            font-size: 13px; 
            color: #f7971e; 
            font-weight: 700; 
            background: #fff8e1; 
            padding: 2px 12px; 
            border-radius: 20px; 
        }
        
        .selected-customer { 
            display: none; 
            background: linear-gradient(145deg, #f0fff4, #e6ffed); 
            padding: 14px 18px; 
            border-radius: var(--radius-sm, 12px); 
            margin-bottom: 14px; 
            border-right: 6px solid var(--success-color, #28a745); 
            align-items: center; 
            justify-content: space-between; 
            flex-wrap: wrap; 
            gap: 8px; 
            flex-shrink: 0; 
        }
        
        .selected-customer.active { 
            display: flex; 
        }
        
        .selected-customer .name { 
            font-weight: 700; 
            color: var(--text-primary, #1a1a2e); 
            font-size: 17px; 
        }
        
        .selected-customer .points { 
            color: #f7971e; 
            font-weight: 700; 
            font-size: 16px; 
        }
        
        .selected-customer .remove-btn { 
            background: none; 
            border: none; 
            color: var(--danger-color, #dc3545); 
            cursor: pointer; 
            font-size: 22px; 
            padding: 0 12px; 
            transition: all 0.2s; 
        }
        
        .selected-customer .remove-btn:hover { 
            transform: scale(1.3) rotate(90deg); 
        }
        
        .cart-items { 
            flex: 1 1 auto; 
            overflow-y: auto; 
            max-height: 380px; 
            min-height: 200px; 
            margin-bottom: 14px; 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: var(--radius-sm, 12px); 
            padding: 12px; 
            background: var(--bg-hover, #f8f9fa); 
        }
        
        .cart-items::-webkit-scrollbar { 
            width: 6px; 
        }
        
        .cart-items::-webkit-scrollbar-track { 
            background: var(--bg-hover, #f1f3f5); 
            border-radius: 10px; 
        }
        
        .cart-items::-webkit-scrollbar-thumb { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            border-radius: 10px; 
        }
        
        .cart-item { 
            display: flex; 
            align-items: center; 
            gap: 10px; 
            padding: 10px 14px; 
            border-bottom: 1px solid var(--border-color, #e9ecef); 
            transition: all 0.2s; 
            font-size: 13px; 
            flex-wrap: wrap; 
            background: var(--bg-card, #ffffff); 
            border-radius: 10px; 
            margin-bottom: 6px; 
            border: 1px solid transparent; 
        }
        
        .cart-item:hover { 
            background: #f0f7ff; 
            border-color: #dbeafe; 
        }
        
        .cart-item .item-info { 
            flex: 2; 
            min-width: 80px; 
        }
        
        .cart-item .item-name { 
            font-weight: 700; 
            font-size: 14px; 
            color: var(--text-primary, #1a1a2e); 
        }
        
        .cart-item .item-price { 
            font-size: 12px; 
            color: var(--text-muted, #6c757d); 
        }
        
        .cart-item .item-qty { 
            display: flex; 
            align-items: center; 
            gap: 6px; 
            margin: 0 10px; 
        }
        
        .cart-item .item-qty button { 
            width: 26px; 
            height: 26px; 
            border: 1px solid var(--border-color, #e9ecef); 
            border-radius: 50%; 
            background: var(--bg-card, #ffffff); 
            cursor: pointer; 
            font-weight: 700; 
            transition: all 0.2s; 
            color: var(--text-primary, #1a1a2e); 
            font-size: 14px; 
        }
        
        .cart-item .item-qty button:hover { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            color: #fff; 
            border-color: #4a6cf7; 
        }
        
        .cart-item .item-qty span { 
            min-width: 26px; 
            text-align: center; 
            font-weight: 700; 
            color: var(--text-primary, #1a1a2e); 
            font-size: 15px; 
        }
        
        .cart-item .item-total { 
            font-weight: 700; 
            color: var(--success-color, #28a745); 
            min-width: 80px; 
            text-align: left; 
            font-size: 15px; 
        }
        
        .cart-item .item-price-input { 
            width: 80px; 
            padding: 4px 8px; 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: 8px; 
            background: var(--bg-input, #f8f9fa); 
            color: var(--text-primary, #1a1a2e); 
            font-size: 13px; 
            text-align: center; 
            font-weight: 600; 
        }
        
        .cart-item .item-price-input:focus { 
            border-color: #4a6cf7; 
            outline: none; 
            background: var(--bg-primary, #ffffff); 
            box-shadow: 0 0 0 3px rgba(74,108,247,0.08); 
        }
        
        .cart-item .remove-btn { 
            background: none; 
            border: none; 
            color: var(--danger-color, #dc3545); 
            cursor: pointer; 
            font-size: 20px; 
            padding: 0 8px; 
            transition: all 0.2s; 
        }
        
        .cart-item .remove-btn:hover { 
            transform: scale(1.3); 
        }
        
        .cart-empty { 
            text-align: center; 
            padding: 50px 15px; 
            color: var(--text-muted, #6c757d); 
            font-size: 15px; 
        }
        
        .cart-empty i { 
            font-size: 56px; 
            display: block; 
            margin-bottom: 12px; 
            color: var(--border-color, #dee2e6); 
        }
        
        .points-section { 
            background: linear-gradient(145deg, #fffbeb, #fefcbf); 
            border-radius: var(--radius-sm, 12px); 
            padding: 16px 18px; 
            margin: 10px 0; 
            border: 2px solid #f6e05e; 
            flex-shrink: 0; 
        }
        
        .points-section .points-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            flex-wrap: wrap; 
            gap: 8px; 
            margin-bottom: 8px; 
        }
        
        .points-section .points-header .title { 
            font-size: 14px; 
            font-weight: 700; 
            color: #744210; 
        }
        
        .points-section .points-header .customer-points { 
            font-size: 14px; 
            font-weight: 700; 
            color: #d69e2e; 
        }
        
        .points-section .points-header .customer-points span { 
            font-size: 20px; 
        }
        
        .code-status-message {
            text-align: center;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 8px;
            display: none;
            transition: all 0.3s ease;
        }
        
        .code-status-message.show { 
            display: block; 
        }
        
        .code-status-message.success { 
            background: #d4edda; 
            color: #155724; 
            border: 1px solid #c3e6cb; 
            display: block; 
        }
        
        .code-status-message.error { 
            background: #f8d7da; 
            color: #721c24; 
            border: 1px solid #f5c6cb; 
            display: block; 
        }
        
        .code-status-message.loading { 
            background: #d1ecf1; 
            color: #0c5460; 
            border: 1px solid #bee5eb; 
            display: block; 
        }
        
        .code-status-message.warning { 
            background: #fff3cd; 
            color: #856404; 
            border: 1px solid #ffeeba; 
            display: block; 
        }
        
        .code-status-message .icon { 
            font-size: 18px; 
            margin-left: 8px; 
        }
        
        .points-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            background: var(--bg-card, #ffffff);
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid #e5e7eb;
        }
        
        .points-row .points-input-group {
            display: flex;
            align-items: center;
            gap: 6px;
            flex: 1;
            min-width: 120px;
        }
        
        .points-row .points-input-group .points-input {
            width: 90px;
            padding: 8px 10px;
            border: 2px solid #ecc94b;
            border-radius: 8px;
            background: #fffff0;
            color: #2d3748;
            font-weight: 600;
            font-size: 14px;
            text-align: center;
        }
        
        .points-row .points-input-group .points-input:disabled {
            background: #f3f4f6;
            cursor: not-allowed;
            opacity: 0.7;
        }
        
        .points-row .points-input-group .points-label {
            font-size: 13px;
            color: var(--text-muted, #6c757d);
            font-weight: 500;
        }
        
        .points-row .points-lock-status {
            font-size: 12px;
            color: var(--success-color, #28a745);
            font-weight: 600;
            display: none;
            white-space: nowrap;
        }
        
        .points-row .points-lock-status.active { 
            display: inline; 
        }
        
        .points-row .points-lock-status.locked { 
            color: var(--danger-color, #dc3545); 
        }
        
        .points-row .code-group {
            display: flex;
            align-items: center;
            gap: 6px;
            flex: 1.5;
            min-width: 180px;
        }
        
        .points-row .code-group .code-input {
            flex: 1;
            min-width: 100px;
            padding: 8px 12px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 15px;
            text-align: center;
            font-family: monospace;
            letter-spacing: 3px;
            background: var(--bg-card, #ffffff);
            transition: all 0.3s;
        }
        
        .points-row .code-group .code-input:focus {
            border-color: #4a6cf7;
            outline: none;
            box-shadow: 0 0 0 3px rgba(74,108,247,0.08);
        }
        
        .points-row .code-group .code-input:disabled {
            background: var(--bg-hover, #f8f9fa);
            cursor: not-allowed;
        }
        
        .points-row .code-group .code-input.success { 
            border-color: var(--success-color, #28a745); 
            background: #f0fff4; 
        }
        
        .points-row .code-group .code-input.error { 
            border-color: var(--danger-color, #dc3545); 
            background: #fff5f5; 
        }
        
        .points-row .code-group .btn-verify {
            padding: 8px 16px;
            font-size: 13px;
            white-space: nowrap;
            border-radius: 8px;
            min-width: 80px;
        }
        
        .points-row .code-group .btn-verify:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .points-row .code-group .btn-verify.btn-disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .points-section .points-info { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-top: 8px; 
            font-size: 13px; 
            color: var(--text-muted, #6c757d); 
            font-weight: 500; 
            flex-wrap: wrap; 
            gap: 4px; 
        }
        
        .points-section .points-info .discount-amount { 
            color: var(--success-color, #28a745); 
            font-weight: 700; 
        }
        
        .points-section .points-info .hint { 
            font-size: 12px; 
            color: #6b7280; 
        }
        
        .discount-section { 
            background: var(--bg-hover, #f7fafc); 
            border-radius: var(--radius-sm, 12px); 
            padding: 14px 18px; 
            margin: 10px 0 12px 0; 
            border: 1px solid var(--border-color, #e2e8f0); 
            transition: all 0.3s ease; 
            flex-shrink: 0; 
        }
        
        .discount-section:hover { 
            border-color: #bee3f8; 
            box-shadow: 0 2px 8px rgba(49,130,206,0.06); 
        }
        
        .discount-section .discount-row { 
            display: flex; 
            align-items: center; 
            gap: 12px; 
            margin-bottom: 6px; 
        }
        
        .discount-section .discount-row:last-child { 
            margin-bottom: 0; 
        }
        
        .discount-section .discount-row label { 
            font-size: 13px; 
            font-weight: 600; 
            color: #4a5568; 
            min-width: 85px; 
        }
        
        .discount-section .discount-row input { 
            flex: 1; 
            padding: 6px 12px; 
            border: 2px solid #e2e8f0; 
            border-radius: 8px; 
            font-size: 14px; 
            font-weight: 600; 
            background: var(--bg-card, #ffffff); 
            color: #2d3748; 
            transition: all 0.3s ease; 
            width: 100px; 
            text-align: center; 
        }
        
        .discount-section .discount-row input:focus { 
            border-color: #4a6cf7; 
            outline: none; 
            box-shadow: 0 0 0 4px rgba(74,108,247,0.08); 
            background: var(--bg-primary, #ffffff); 
        }
        
        .discount-section .discount-row .discount-label { 
            font-size: 13px; 
            font-weight: 600; 
            color: #718096; 
        }
        
        .cart-totals { 
            background: #f8f9fe; 
            border-radius: var(--radius-sm, 12px); 
            padding: 16px 18px; 
            margin-top: 8px; 
            border: 1px solid var(--border-color, #e9ecef); 
            box-shadow: inset 0 1px 4px rgba(0,0,0,0.02); 
            flex-shrink: 0; 
        }
        
        .cart-totals .total-row { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            padding: 6px 4px; 
            font-size: 14px; 
            color: #2d3748; 
            border-bottom: 1px dashed #edf2f7; 
        }
        
        .cart-totals .total-row:last-of-type { 
            border-bottom: none; 
        }
        
        .cart-totals .total-row .value { 
            font-weight: 600; 
            color: #1a202c; 
        }
        
        .cart-totals .total-row.discount-row .value { 
            color: #e53e3e; 
        }
        
        .cart-totals .tax-row { 
            background: #edf2f7; 
            border-radius: 8px; 
            padding: 6px 12px; 
            margin: 4px 0; 
        }
        
        .cart-totals .tax-row .tax-toggle {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .cart-totals .tax-row .tax-toggle input[type="checkbox"] {
            width: 16px;
            height: 16px;
            cursor: pointer;
        }
        
        .cart-totals .total-row.grand-total { 
            background: linear-gradient(145deg, #ebf8ff, #e0edff); 
            border-radius: 10px; 
            padding: 12px 16px; 
            margin-top: 8px; 
            border: 2px solid #4a6cf7; 
            border-right: 6px solid #4a6cf7; 
        }
        
        .cart-totals .total-row.grand-total .value { 
            font-size: 22px; 
            font-weight: 800; 
            color: #4a6cf7; 
        }
        
        .btn { 
            padding: 10px 20px; 
            border: none; 
            border-radius: var(--radius-sm, 10px); 
            font-size: 14px; 
            font-weight: 700; 
            cursor: pointer; 
            transition: all 0.3s ease; 
            display: inline-flex; 
            align-items: center; 
            gap: 8px; 
            justify-content: center; 
        }
        
        .btn:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 8px 25px rgba(0,0,0,0.12); 
        }
        
        .btn:active { 
            transform: scale(0.95); 
        }
        
        .btn-success { 
            background: linear-gradient(145deg, #38a169, #2f855a); 
            color: #fff; 
        }
        
        .btn-success:hover { 
            background: linear-gradient(145deg, #2f855a, #276749); 
        }
        
        .btn-danger { 
            background: linear-gradient(145deg, #fc8181, #e53e3e); 
            color: #fff; 
        }
        
        .btn-danger:hover { 
            background: linear-gradient(145deg, #e53e3e, #c53030); 
        }
        
        .btn-primary { 
            background: linear-gradient(145deg, #4a6cf7, #6a4cf7); 
            color: #fff; 
        }
        
        .btn-primary:hover { 
            background: linear-gradient(145deg, #3b5de7, #5a3de7); 
        }
        
        .btn-secondary { 
            background: linear-gradient(145deg, #718096, #4a5568); 
            color: #fff; 
        }
        
        .btn-secondary:hover { 
            background: linear-gradient(145deg, #4a5568, #2d3748); 
        }
        
        .btn-warning { 
            background: linear-gradient(145deg, #ecc94b, #d69e2e); 
            color: #1a202c; 
        }
        
        .btn-warning:hover { 
            background: linear-gradient(145deg, #d69e2e, #b7791f); 
        }
        
        .btn-info { 
            background: linear-gradient(145deg, #3182ce, #2b6cb0); 
            color: #fff; 
        }
        
        .btn-info:hover { 
            background: linear-gradient(145deg, #2b6cb0, #2c5282); 
        }
        
        .btn-sm { 
            padding: 6px 14px; 
            font-size: 12px; 
            border-radius: 8px; 
        }
        
        .btn-group { 
            display: flex; 
            gap: 10px; 
            margin-top: 14px; 
            flex-wrap: wrap; 
            padding-top: 14px; 
            border-top: 2px solid var(--border-color, #e2e8f0); 
            flex-shrink: 0; 
        }
        
        .btn-group .btn { 
            flex: 1; 
            min-width: 80px; 
        }
        
        .modal { 
            display: none; 
            position: fixed; 
            top: 0; 
            left: 0; 
            width: 100%; 
            height: 100%; 
            background: rgba(0,0,0,0.5); 
            justify-content: center; 
            align-items: center; 
            z-index: 2000; 
            animation: fadeIn 0.3s ease; 
        }
        
        .modal.active { 
            display: flex; 
        }
        
        @keyframes fadeIn { 
            from { opacity: 0; } 
            to { opacity: 1; } 
        }
        
        .modal-content { 
            background: var(--bg-card, #ffffff); 
            border-radius: var(--radius, 16px); 
            padding: 30px; 
            max-width: 520px; 
            width: 95%; 
            max-height: 90vh; 
            overflow-y: auto; 
            animation: slideUp 0.3s ease; 
            border: 1px solid var(--border-color, #e9ecef); 
            box-shadow: 0 20px 60px rgba(0,0,0,0.2); 
        }
        
        @keyframes slideUp { 
            from { transform: translateY(30px); opacity: 0; } 
            to { transform: translateY(0); opacity: 1; } 
        }
        
        .modal-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 18px; 
            padding-bottom: 12px; 
            border-bottom: 2px solid var(--border-color, #e9ecef); 
        }
        
        .modal-header h3 { 
            margin: 0; 
            color: var(--text-primary, #1a1a2e); 
            font-size: 19px; 
            font-weight: 700; 
        }
        
        .modal-close { 
            background: none; 
            border: none; 
            font-size: 24px; 
            cursor: pointer; 
            color: var(--text-muted, #6c757d); 
            transition: all 0.3s; 
        }
        
        .modal-close:hover { 
            color: var(--text-primary, #1a1a2e); 
            transform: rotate(90deg); 
        }
        
        .modal-body .form-group { 
            margin-bottom: 14px; 
        }
        
        .modal-body .form-group label { 
            display: block; 
            font-weight: 700; 
            margin-bottom: 4px; 
            color: #495057; 
            font-size: 13px; 
        }
        
        .modal-body .form-group input, 
        .modal-body .form-group select, 
        .modal-body .form-group textarea { 
            width: 100%; 
            padding: 10px 14px; 
            border: 2px solid var(--border-color, #e9ecef); 
            border-radius: var(--radius-sm, 10px); 
            font-size: 14px; 
            background: var(--bg-input, #f8f9fa); 
            color: var(--text-primary, #1a1a2e); 
            transition: all 0.3s; 
        }
        
        .modal-body .form-group input:focus, 
        .modal-body .form-group select:focus, 
        .modal-body .form-group textarea:focus { 
            border-color: #4a6cf7; 
            outline: none; 
            background: var(--bg-primary, #ffffff); 
            box-shadow: 0 0 0 4px rgba(74,108,247,0.08); 
        }
        
        .modal-body .total-display { 
            background: #f8f9fe; 
            padding: 16px; 
            border-radius: var(--radius-sm, 12px); 
            margin-bottom: 18px; 
            text-align: center; 
            border: 1px solid var(--border-color, #e9ecef); 
        }
        
        .modal-body .total-display .amount { 
            font-size: 28px; 
            font-weight: 800; 
            color: #4a6cf7; 
        }
        
        .suspended-list { 
            max-height: 150px; 
            overflow-y: auto; 
            margin-bottom: 8px; 
        }
        
        .suspended-list .suspended-item { 
            padding: 8px 12px; 
            border-bottom: 1px solid var(--border-color, #e9ecef); 
            cursor: pointer; 
            font-size: 13px; 
            display: flex; 
            justify-content: space-between; 
            border-radius: 6px; 
            transition: all 0.2s; 
        }
        
        .suspended-list .suspended-item:hover { 
            background: #f0f7ff; 
            padding-right: 16px; 
        }
        
        .csrf-hidden { 
            display: none; 
        }
        
        @media (max-width: 768px) {
            .categories-tabs { 
                flex-wrap: nowrap; 
                overflow-x: auto; 
                gap: 4px; 
                padding-bottom: 8px; 
            }
            
            .category-tab { 
                font-size: 12px; 
                padding: 6px 12px; 
                white-space: nowrap; 
            }
            
            .category-products .products-grid { 
                grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); 
                max-height: 300px; 
            }
            
            .search-box { 
                flex-direction: column; 
            }
            
            .search-box .barcode-input { 
                flex: 1; 
            }
            
            .cart-section { 
                min-height: 400px; 
            }
            
            .cart-items { 
                max-height: 220px; 
                min-height: 150px; 
            }
            
            .btn-group { 
                flex-direction: column; 
            }
            
            .btn-group .btn { 
                width: 100%; 
            }
            
            .customer-search-box { 
                flex-direction: column; 
            }
            
            .discount-section .discount-row { 
                flex-wrap: wrap; 
            }
            
            .cart-item { 
                flex-direction: row; 
                flex-wrap: wrap; 
            }
            
            .cart-item .item-price-input { 
                width: 60px; 
            }
            
            .customer-search-results .result-item { 
                flex-direction: column; 
                align-items: flex-start; 
            }
            
            .customer-search-results { 
                max-height: 200px; 
            }
            
            .cart-totals .total-row.grand-total .value { 
                font-size: 18px; 
            }
            
            .points-row { 
                flex-direction: column; 
                align-items: stretch; 
            }
            
            .points-row .points-input-group { 
                flex: 1; 
            }
            
            .points-row .code-group { 
                flex: 1; 
            }
            
            .points-row .code-group .code-input { 
                min-width: 80px; 
            }
            
            .points-row .code-group .btn-verify { 
                min-width: 60px; 
                padding: 8px 12px; 
                font-size: 12px; 
            }
            
            .code-status-message { 
                font-size: 13px; 
                padding: 5px 10px; 
            }
        }
        
        @media print { 
            .sidebar, 
            .no-print, 
            .btn-group { 
                display: none !important; 
            } 
            
            .pos-main { 
                margin: 0 !important; 
                padding: 0 !important; 
            } 
            
            .pos-container { 
                display: block !important; 
            } 
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="pos-wrapper">
        <div class="pos-main main-content" id="posMain">
            <div class="pos-container">
                <div class="products-section">
                    <div class="header">
                        <h2><i class="fas fa-box" style="color: #4a6cf7;"></i> المنتجات</h2>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchProduct" placeholder="🔍 بحث عن منتج (اسم أو باركود)..." onkeyup="searchProducts(this.value)">
                        <input type="text" id="barcodeInput" class="barcode-input" placeholder="📷 مسح الباركود" onkeyup="if(event.key==='Enter') scanBarcode(this.value)">
                    </div>
                    
                    <div class="categories-wrapper">
                        <div class="categories-tabs" id="categoriesTabs">
                            <div class="category-tab best-selling active" data-category="best_selling" onclick="switchCategory('best_selling')">
                                <i class="fas fa-fire icon"></i> 🔥 الأكثر مبيعاً
                                <span class="count" id="count_best_selling"><?php echo count($best_selling); ?></span>
                            </div>
                            <?php foreach ($categories as $cat): ?>
                                <div class="category-tab" data-category="<?php echo $cat['id']; ?>" onclick="switchCategory(<?php echo $cat['id']; ?>)">
                                    <i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?> icon"></i>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                    <span class="count" id="count_<?php echo $cat['id']; ?>">
                                        <?php echo count($category_products[$cat['id']] ?? []); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="category-products active" id="category_best_selling">
                        <div class="category-title">
                            <span><i class="fas fa-fire" style="color:#ff6b35;"></i> 🔥 الأكثر مبيعاً</span>
                            <span class="count-info">أكثر 6 منتجات مبيعاً</span>
                        </div>
                        <div class="products-grid" id="productsGrid_best_selling">
                            <?php if (count($best_selling) > 0): 
                                foreach ($best_selling as $p): 
                            ?>
                                <div class="product-card" onclick="addToCart(<?php echo $p['id']; ?>,'<?php echo addslashes($p['name']); ?>',<?php echo $p['price']; ?>)">
                                    <span class="top-seller">🏆 الأكثر مبيعاً</span>
                                    <img src="../assets/images/products/<?php echo $p['image'] ?? 'default.jpg'; ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" onerror="this.src='../assets/images/default-product.jpg'">
                                    <h4><?php echo htmlspecialchars($p['name']); ?></h4>
                                    <div class="price"><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></div>
                                    <span class="stock <?php echo $p['quantity'] > 10 ? 'in-stock' : ($p['quantity'] > 0 ? 'low-stock' : 'out-of-stock'); ?>">
                                        <?php echo $p['quantity'] > 0 ? '📦 ' . $p['quantity'] . ' متوفر' : '❌ نفذ'; ?>
                                    </span>
                                    <div class="sold-count">🛒 <?php echo $p['total_sold']; ?> مبيعات</div>
                                </div>
                            <?php endforeach; 
                            else: ?>
                                <div class="no-products"><i class="fas fa-box-open"></i><p>لا توجد منتجات مبيعة بعد</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php foreach ($categories as $cat): ?>
                        <div class="category-products" id="category_<?php echo $cat['id']; ?>">
                            <div class="category-title">
                                <span><i class="fas <?php echo $cat['icon'] ?? 'fa-folder'; ?>"></i> <?php echo htmlspecialchars($cat['name']); ?></span>
                                <span class="count-info">جميع المنتجات</span>
                            </div>
                            <div class="products-grid" id="productsGrid_<?php echo $cat['id']; ?>">
                                <?php 
                                $products = $category_products[$cat['id']] ?? [];
                                if (count($products) > 0): 
                                    foreach ($products as $p): 
                                ?>
                                    <div class="product-card" onclick="addToCart(<?php echo $p['id']; ?>,'<?php echo addslashes($p['name']); ?>',<?php echo $p['price']; ?>)">
                                        <img src="../assets/images/products/<?php echo $p['image'] ?? 'default.jpg'; ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" onerror="this.src='../assets/images/default-product.jpg'">
                                        <h4><?php echo htmlspecialchars($p['name']); ?></h4>
                                        <div class="price"><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></div>
                                        <span class="stock <?php echo $p['quantity'] > 10 ? 'in-stock' : ($p['quantity'] > 0 ? 'low-stock' : 'out-of-stock'); ?>">
                                            <?php echo $p['quantity'] > 0 ? '📦 ' . $p['quantity'] . ' متوفر' : '❌ نفذ'; ?>
                                        </span>
                                        <?php if ($p['total_sold'] > 0): ?>
                                            <div class="sold-count">🛒 <?php echo $p['total_sold']; ?> مبيعات</div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; 
                                else: ?>
                                    <div class="no-products"><i class="fas fa-box-open"></i><p>لا توجد منتجات في هذا القسم</p></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="cart-section">
                    <div class="header">
                        <h3><i class="fas fa-shopping-cart" style="color: #4a6cf7;"></i> السلة</h3>
                        <span class="badge" id="cartCount">0</span>
                    </div>
                    <div class="customer-search-box">
                        <input type="text" id="customerSearch" placeholder="🔍 بحث عن عميل (اسم أو هاتف)..." onkeyup="searchCustomers(this.value)">
                        <button class="btn btn-primary btn-sm" onclick="openNewCustomer()"><i class="fas fa-user-plus"></i> جديد</button>
                        <div class="customer-search-results" id="customerResults"></div>
                    </div>
                    <div class="selected-customer" id="selectedCustomer">
                        <span class="name" id="selectedCustomerName">-</span>
                        <span class="points" id="customerPointsDisplay">⭐ 0</span>
                        <button class="remove-btn" onclick="clearCustomer()">✕</button>
                    </div>
                    <div class="cart-items" id="cartItems">
                        <div class="cart-empty"><i class="fas fa-shopping-basket"></i><p>السلة فارغة</p><small style="font-size: 12px; color: #adb5bd;">أضف منتجات من القائمة</small></div>
                    </div>
                    
                    <div class="points-section">
                        <div class="points-header">
                            <span class="title"><i class="fas fa-star" style="color:#d69e2e;"></i> الدفع بالنقاط</span>
                            <span class="customer-points">⭐ نقاط العميل: <span id="customerPointsDisplay2">0</span></span>
                        </div>
                        
                        <div id="codeStatusMessage" class="code-status-message">
                            <span class="icon"></span>
                            <span class="text"></span>
                        </div>
                        
                        <div class="points-row">
                            <div class="points-input-group">
                                <input type="number" id="pointsToUse" min="0" step="1" value="0" class="points-input" oninput="onPointsInputChange(this.value)" placeholder="عدد النقاط" disabled>
                                <span class="points-label">نقطة</span>
                                <span class="points-lock-status" id="pointsLockStatus"></span>
                            </div>
                            
                            <div class="code-group">
                                <input type="text" id="pointsVerificationCode" placeholder="كود الخصم" class="code-input" maxlength="5" oninput="this.value=this.value.replace(/[^0-9]/g,'')" disabled>
                                <button type="button" class="btn btn-primary btn-sm btn-verify btn-disabled" id="verifyBtn" onclick="verifyPointsCode()" disabled>
                                    <i class="fas fa-check-circle"></i> تأكيد
                                </button>
                            </div>
                        </div>
                        
                        <div class="points-info">
                            <span>قيمة النقطة: <strong id="pointsValueDisplay"><?php echo number_format($points_value, 2); ?></strong> <?php echo $currency_name; ?></span>
                            <span>الخصم: <span class="discount-amount" id="pointsDiscountDisplay">0.00</span> <?php echo $currency_name; ?></span>
                            <span class="hint">ℹ️ صلاحية الكود دقيقة واحدة</span>
                        </div>
                        <input type="hidden" name="verification_id" id="verificationId" value="">
                    </div>
                    
                    <div class="discount-section">
                        <div class="discount-row">
                            <label>🏷️ خصم %</label>
                            <input type="number" id="discountPercent" min="0" max="100" step="0.5" value="0" oninput="updateTotals()">
                            <span class="discount-label">%</span>
                        </div>
                        <div class="discount-row">
                            <label>💰 خصم مبلغ</label>
                            <input type="number" id="discountAmount" min="0" step="0.5" value="0" oninput="updateTotals()">
                            <span class="discount-label"><?php echo $currency_name; ?></span>
                        </div>
                    </div>
                    <div class="cart-totals">
                        <div class="total-row"><span>المجموع الفرعي</span><span class="value" id="subtotalAmount">0.00 <?php echo $currency_name; ?></span></div>
                        <div class="total-row discount-row"><span>الخصم</span><span class="value" id="discountTotal">- 0.00 <?php echo $currency_name; ?></span></div>
                        <div class="total-row"><span>المجموع بعد الخصم</span><span class="value" id="afterDiscountAmount">0.00 <?php echo $currency_name; ?></span></div>
                        <div class="tax-row">
                            <span style="font-weight: 500;">الضريبة (15%)</span>
                            <div class="tax-toggle">
                                <span class="value" id="taxAmount">0.00 <?php echo $currency_name; ?></span>
                                <label>
                                    <input type="checkbox" id="taxToggle" onchange="toggleTax()">
                                    <span style="font-size:11px;color:#6c757d;">إضافة</span>
                                </label>
                            </div>
                        </div>
                        <div class="total-row grand-total"><span>الإجمالي</span><span class="value" id="grandTotalAmount">0.00 <?php echo $currency_name; ?></span></div>
                    </div>
                    <div class="btn-group no-print">
                        <button class="btn btn-success" onclick="openPayment()"><i class="fas fa-credit-card"></i> دفع</button>
                        <button class="btn btn-warning" onclick="suspendInvoice()"><i class="fas fa-pause"></i> تعليق</button>
                        <button class="btn btn-info" onclick="toggleSuspended()"><i class="fas fa-undo"></i> استرجاع</button>
                        <button class="btn btn-danger" onclick="clearCart()"><i class="fas fa-trash"></i> إفراغ</button>
                    </div>
                    <div id="suspendedList" style="display:none;margin-top:10px;border-top:1px solid #e9ecef;padding-top:10px;flex-shrink:0;">
                        <div style="font-size:13px;font-weight:700;margin-bottom:6px;color:#1a1a2e;">📋 الفواتير المعلقة</div>
                        <div class="suspended-list" id="suspendedItems">
                            <?php if (count($suspended) > 0): ?>
                                <?php foreach ($suspended as $s): ?>
                                    <div class="suspended-item" onclick="restoreSuspend(<?php echo $s['id']; ?>)">
                                        <span><?php echo $s['suspend_no']; ?> - <?php echo htmlspecialchars($s['customer_name'] ?? 'بدون عميل'); ?></span>
                                        <span style="font-weight: 700; color: #4a6cf7;"><?php echo number_format($s['grand_total'], 2) . ' ' . $currency_name; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="text-align:center;color:#6c757d;font-size:13px;padding:12px;">لا توجد فواتير معلقة</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal" id="paymentModal">
        <div class="modal-content">
            <div class="modal-header"><h3><i class="fas fa-credit-card" style="color: #4a6cf7;"></i> إتمام الدفع</h3><button class="modal-close" onclick="closePayment()">&times;</button></div>
            <div class="modal-body">
                <div class="total-display">
                    <div style="font-size: 14px; color: #6c757d; font-weight: 500;">الإجمالي المستحق</div>
                    <div class="amount" id="modalTotal">0.00 <?php echo $currency_name; ?></div>
                    <div style="font-size:12px;color:#6c757d;margin-top:4px;" id="modalRemaining"></div>
                </div>
                <div class="form-group">
                    <label for="paidAmount">💰 المبلغ المدفوع</label>
                    <input type="number" id="paidAmount" step="0.01" placeholder="المبلغ المدفوع" onkeyup="updateRemaining()" value="0">
                </div>
                <div class="form-group">
                    <label>طريقة الدفع</label>
                    <select id="paymentMethod">
                        <?php foreach ($paymentMethods as $pm): ?>
                            <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>📝 ملاحظات</label>
                    <textarea id="invoiceNotes" rows="2" placeholder="ملاحظات على الفاتورة..."></textarea>
                </div>
                <div class="form-group">
                    <label>🖨️ الطباعة</label>
                    <select id="printOption">
                        <option value="print">🖨️ طباعة الفاتورة</option>
                        <option value="save">💾 حفظ بدون طباعة</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap;">
                    <button class="btn btn-success" style="flex:1;" onclick="processPayment()"><i class="fas fa-check"></i> تأكيد</button>
                    <button class="btn btn-secondary" style="flex:1;" onclick="closePayment()"><i class="fas fa-times"></i> إلغاء</button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal" id="newCustomerModal">
        <div class="modal-content">
            <div class="modal-header"><h3><i class="fas fa-user-plus" style="color: #4a6cf7;"></i> عميل جديد</h3><button class="modal-close" onclick="closeNewCustomer()">&times;</button></div>
            <div class="modal-body">
                <div class="form-group"><label>الاسم *</label><input type="text" id="newCustomerName" placeholder="اسم العميل"></div>
                <div class="form-group"><label>رقم الهاتف</label><input type="text" id="newCustomerPhone" placeholder="رقم الهاتف"></div>
                <div class="form-group"><label>العنوان</label><input type="text" id="newCustomerAddress" placeholder="العنوان"></div>
                <button class="btn btn-success" style="width:100%;" onclick="saveNewCustomer()"><i class="fas fa-save"></i> حفظ</button>
            </div>
        </div>
    </div>
    
    <input type="hidden" id="csrfToken" value="<?php echo $csrf_token; ?>">
    
    <script>
        let cart = [];
        let currency = '<?php echo $currency_name; ?>';
        let taxRate = 0.15;
        let taxEnabled = false;
        let selectedCustomerId = null;
        let selectedCustomerName = '';
        let pointsEnabled = <?php echo $points_enabled == 1 ? 'true' : 'false'; ?>;
        let pointsValue = <?php echo $points_value; ?>;
        let minPointsRedeem = <?php echo $min_points_redeem; ?>;
        let maxPointsDiscount = <?php echo $max_points_discount; ?>;
        let verifiedPointsCode = null;
        let verifiedPointsAmount = 0;
        let verifiedCustomerId = null;
        let verificationId = null;
        let isPointsLocked = false;
        let customerPoints = 0;
        
        function isCustomerSelected() {
            return selectedCustomerId !== null && selectedCustomerId > 0;
        }
        
        function updatePointsControls() {
            const codeInput = document.getElementById('pointsVerificationCode');
            const verifyBtn = document.getElementById('verifyBtn');
            const pointsInput = document.getElementById('pointsToUse');
            
            if (isCustomerSelected()) {
                codeInput.disabled = false;
                verifyBtn.disabled = false;
                verifyBtn.className = 'btn btn-primary btn-sm btn-verify';
                codeInput.placeholder = 'أدخل كود الخصم';
                showCodeStatus('👤 العميل: ' + selectedCustomerName + ' | أدخل الكود لتأكيد الخصم', 'info');
            } else {
                codeInput.disabled = true;
                verifyBtn.disabled = true;
                verifyBtn.className = 'btn btn-primary btn-sm btn-verify btn-disabled';
                codeInput.value = '';
                codeInput.placeholder = '⚠️ اختر عميلاً أولاً';
                pointsInput.disabled = true;
                pointsInput.value = 0;
                document.getElementById('pointsLockStatus').className = 'points-lock-status';
                document.getElementById('pointsLockStatus').textContent = '';
                showCodeStatus('⚠️ الرجاء اختيار عميل أولاً لتأكيد الكود', 'warning');
            }
        }
        
        function showCodeStatus(message, type) {
            const el = document.getElementById('codeStatusMessage');
            const icon = el.querySelector('.icon');
            const text = el.querySelector('.text');
            
            el.className = 'code-status-message';
            
            if (!message) {
                el.classList.remove('show');
                return;
            }
            
            el.classList.add('show');
            el.classList.add(type);
            
            const icons = {
                success: '✅',
                error: '❌',
                loading: '⏳',
                info: 'ℹ️',
                warning: '⚠️'
            };
            
            icon.textContent = icons[type] || 'ℹ️';
            text.textContent = message;
            
            if (type === 'success' || type === 'error' || type === 'warning') {
                clearTimeout(window.codeStatusTimeout);
                window.codeStatusTimeout = setTimeout(() => {
                    el.classList.remove('show');
                }, 5000);
            }
        }
        
        function switchCategory(categoryId) {
            document.querySelectorAll('.category-tab').forEach(tab => {
                const isActive = tab.dataset.category == categoryId;
                tab.classList.toggle('active', isActive);
            });
            document.querySelectorAll('.category-products').forEach(el => {
                const isActive = el.id == 'category_' + categoryId || el.id == 'category_best_selling' && categoryId == 'best_selling';
                el.classList.toggle('active', isActive);
            });
            if (categoryId == 'best_selling') return;
            const grid = document.getElementById('productsGrid_' + categoryId);
            if (grid && grid.children.length === 0) {
                loadCategoryProducts(categoryId);
            }
        }
        
        function searchProducts(query) {
            const t = query.toLowerCase().trim();
            if (!t) {
                document.querySelectorAll('.category-products').forEach(el => {
                    el.classList.remove('active');
                });
                const activeTab = document.querySelector('.category-tab.active');
                if (activeTab) {
                    const catId = activeTab.dataset.category;
                    const target = document.getElementById('category_' + catId) || document.getElementById('category_best_selling');
                    if (target) target.classList.add('active');
                }
                return;
            }
            let found = false;
            document.querySelectorAll('.category-products').forEach(el => {
                const cards = el.querySelectorAll('.product-card');
                let hasMatch = false;
                cards.forEach(card => {
                    const name = card.querySelector('h4')?.textContent?.toLowerCase() || '';
                    if (name.includes(t)) {
                        card.style.display = '';
                        hasMatch = true;
                    } else {
                        card.style.display = 'none';
                    }
                });
                if (hasMatch) {
                    el.classList.add('active');
                    found = true;
                } else {
                    el.classList.remove('active');
                }
            });
            if (!found) {
                const container = document.getElementById('productsContainer') || document.querySelector('.products-section');
                let noResult = document.getElementById('noSearchResult');
                if (!noResult) {
                    noResult = document.createElement('div');
                    noResult.id = 'noSearchResult';
                    noResult.className = 'category-products active';
                    noResult.innerHTML = `
                        <div class="no-products">
                            <i class="fas fa-search"></i>
                            <p>لا توجد نتائج للبحث عن "<strong>${t}</strong>"</p>
                        </div>
                    `;
                    container.appendChild(noResult);
                } else {
                    noResult.querySelector('p').innerHTML = `لا توجد نتائج للبحث عن "<strong>${t}</strong>"`;
                    noResult.classList.add('active');
                }
            } else {
                const noResult = document.getElementById('noSearchResult');
                if (noResult) noResult.remove();
            }
        }
        
        function scanBarcode(barcode) {
            if (!barcode.trim()) { showToast('❌ الرجاء إدخال الباركود', 'error'); return; }
            showToast('⏳ جاري البحث عن الباركود...', 'info');
            fetch('ajax/get_product_by_barcode.php?barcode=' + encodeURIComponent(barcode.trim()))
                .then(response => response.json())
                .then(product => {
                    if (product && product.id) {
                        addToCart(product.id, product.name, product.price);
                        document.getElementById('barcodeInput').value = '';
                        showToast('✅ تم إضافة ' + product.name + ' عن طريق الباركود', 'success');
                    } else {
                        showToast('❌ المنتج غير موجود أو نفذت الكمية', 'error');
                    }
                })
                .catch(() => showToast('❌ خطأ في البحث عن الباركود', 'error'));
        }
        
        // ============================================
        // ✅ دالة addToCart المعدلة - مع التحقق من الكمية
        // ============================================
        function addToCart(id, name, price) {
            // ✅ جلب الكمية المتوفرة من قاعدة البيانات مباشرة
            fetch('ajax/get_product_stock.php?id=' + id)
                .then(response => response.json())
                .then(data => {
                    console.log('📦 بيانات المنتج:', data);
                    
                    if (!data.success || data.quantity === undefined) {
                        showToast('⚠️ لا يمكن التحقق من كمية هذا المنتج', 'warning');
                        return;
                    }

                    const availableQuantity = parseInt(data.quantity);
                    console.log('📊 الكمية المتاحة:', availableQuantity);
                    
                    if (availableQuantity <= 0) {
                        showToast('⚠️ هذا المنتج غير متوفر حالياً (الكمية: 0)', 'warning');
                        return;
                    }
                    
                    let currentQuantity = 0;
                    const existingItem = cart.find(item => item.id === id);
                    if (existingItem) {
                        currentQuantity = existingItem.quantity;
                    }
                    console.log('🛒 الكمية في السلة:', currentQuantity);
                    
                    if (currentQuantity + 1 > availableQuantity) {
                        showToast('⚠️ الكمية المتوفرة ' + availableQuantity + ' فقط، لا يمكن إضافة المزيد', 'warning');
                        return;
                    }
                    
                    if (existingItem) {
                        existingItem.quantity++;
                        existingItem.subtotal = Math.round((existingItem.price * existingItem.quantity) * 100) / 100;
                    } else {
                        cart.push({ id, name, price, quantity: 1, subtotal: price });
                    }
                    updateCart();
                    showToast('✅ تم إضافة ' + name, 'success');
                })
                .catch((error) => {
                    console.error('❌ خطأ في جلب الكمية:', error);
                    showToast('⚠️ خطأ في الاتصال بالخادم، يرجى المحاولة مرة أخرى', 'warning');
                });
        }
        
        function updateCart() {
            const container = document.getElementById('cartItems');
            const count = document.getElementById('cartCount');
            const totalItems = cart.reduce((sum, item) => sum + item.quantity, 0);
            count.textContent = totalItems;
            if (cart.length === 0) {
                resetPointsCode();
                container.innerHTML = '<div class="cart-empty"><i class="fas fa-shopping-basket"></i><p>السلة فارغة</p></div>';
                updateTotals();
                return;
            }
            container.innerHTML = cart.map((item, index) => `
                <div class="cart-item">
                    <div class="item-info">
                        <div class="item-name">${item.name}</div>
                        <div class="item-price">${Number(item.price).toFixed(2)} ${currency}</div>
                    </div>
                    <input type="number" class="item-price-input" value="${Number(item.price).toFixed(2)}" step="0.01" min="0" onchange="updateItemPrice(${index}, this.value)" onfocus="this.select()">
                    <div class="item-qty">
                        <button onclick="updateQty(${index}, -1)">-</button>
                        <span>${item.quantity}</span>
                        <button onclick="updateQty(${index}, 1)">+</button>
                    </div>
                    <div class="item-total">${Number(item.subtotal).toFixed(2)} ${currency}</div>
                    <button class="remove-btn" onclick="removeFromCart(${index})">✕</button>
                </div>
            `).join('');
            updateTotals();
        }
        
        function updateItemPrice(index, newPrice) {
            const price = parseFloat(newPrice);
            if (isNaN(price) || price < 0) {
                showToast('❌ سعر غير صحيح', 'error');
                updateCart();
                return;
            }
            cart[index].price = price;
            cart[index].subtotal = Math.round((price * cart[index].quantity) * 100) / 100;
            updateCart();
            showToast('✅ تم تحديث السعر', 'success');
        }
        
        function updateQty(index, change) {
            const newQty = cart[index].quantity + change;
            if (newQty <= 0) {
                cart.splice(index, 1);
                if (cart.length === 0) resetPointsCode();
                updateCart();
                return;
            }
            cart[index].quantity = newQty;
            cart[index].subtotal = Math.round((cart[index].price * cart[index].quantity) * 100) / 100;
            updateCart();
        }
        
        function removeFromCart(index) {
            if (confirm('هل تريد حذف ' + cart[index].name + ' من السلة؟')) {
                cart.splice(index, 1);
                if (cart.length === 0) resetPointsCode();
                updateCart();
                showToast('🗑️ تم حذف المنتج', 'info');
            }
        }
        
        function clearCart() {
            if (cart.length === 0) return;
            if (confirm('هل تريد إفراغ السلة بالكامل؟')) {
                cart = [];
                document.getElementById('discountPercent').value = 0;
                document.getElementById('discountAmount').value = 0;
                resetPointsCode();
                updateCart();
                showToast('🗑️ تم إفراغ السلة', 'info');
            }
        }
        
        function resetPointsCode() {
            verifiedPointsCode = null;
            verifiedPointsAmount = 0;
            verifiedCustomerId = null;
            verificationId = null;
            isPointsLocked = false;
            
            const codeInput = document.getElementById('pointsVerificationCode');
            if (codeInput) {
                codeInput.value = '';
                codeInput.style.borderColor = '#e5e7eb';
                codeInput.className = 'code-input';
            }
            
            document.getElementById('pointsToUse').value = 0;
            document.getElementById('verificationId').value = '';
            document.getElementById('pointsDiscountDisplay').textContent = '0.00';
            document.getElementById('pointsLockStatus').className = 'points-lock-status';
            document.getElementById('pointsLockStatus').textContent = '';
            
            updatePointsControls();
            updateTotals();
        }
        
        function updateTotals() {
            let subtotal = 0;
            cart.forEach(item => { subtotal += item.price * item.quantity; });
            subtotal = Math.round(subtotal * 100) / 100;
            let discountPercent = parseFloat(document.getElementById('discountPercent').value) || 0;
            let discountAmount = parseFloat(document.getElementById('discountAmount').value) || 0;
            let pointsToUse = 0;
            if (isPointsLocked && verifiedPointsCode) {
                pointsToUse = verifiedPointsAmount;
                document.getElementById('pointsToUse').value = pointsToUse;
            } else {
                pointsToUse = parseInt(document.getElementById('pointsToUse').value) || 0;
            }
            let pointsDiscount = pointsToUse * pointsValue;
            let discountFromPercent = Math.round((subtotal * discountPercent / 100) * 100) / 100;
            let totalDiscount = Math.round((discountFromPercent + discountAmount + pointsDiscount) * 100) / 100;
            if (totalDiscount > subtotal) { totalDiscount = subtotal; }
            let afterDiscount = Math.round((subtotal - totalDiscount) * 100) / 100;
            let tax = taxEnabled ? Math.round((afterDiscount * taxRate) * 100) / 100 : 0;
            let grandTotal = Math.round((afterDiscount + tax) * 100) / 100;
            document.getElementById('subtotalAmount').textContent = subtotal.toFixed(2) + ' ' + currency;
            document.getElementById('discountTotal').textContent = '- ' + totalDiscount.toFixed(2) + ' ' + currency;
            document.getElementById('afterDiscountAmount').textContent = afterDiscount.toFixed(2) + ' ' + currency;
            document.getElementById('taxAmount').textContent = tax.toFixed(2) + ' ' + currency;
            document.getElementById('grandTotalAmount').textContent = grandTotal.toFixed(2) + ' ' + currency;
            document.getElementById('pointsDiscountDisplay').textContent = pointsDiscount.toFixed(2) + ' ' + currency;
            if (document.getElementById('paymentModal').classList.contains('active')) {
                updateModalTotal();
            }
        }
        
        function toggleTax() {
            taxEnabled = document.getElementById('taxToggle').checked;
            updateTotals();
        }
        
        function updateModalTotal() {
            let subtotal = 0;
            cart.forEach(item => { subtotal += item.price * item.quantity; });
            subtotal = Math.round(subtotal * 100) / 100;
            let discountPercent = parseFloat(document.getElementById('discountPercent').value) || 0;
            let discountAmount = parseFloat(document.getElementById('discountAmount').value) || 0;
            let pointsToUse = 0;
            if (isPointsLocked && verifiedPointsCode) {
                pointsToUse = verifiedPointsAmount;
            } else {
                pointsToUse = parseInt(document.getElementById('pointsToUse').value) || 0;
            }
            let pointsDiscount = pointsToUse * pointsValue;
            let discountFromPercent = Math.round((subtotal * discountPercent / 100) * 100) / 100;
            let totalDiscount = Math.round((discountFromPercent + discountAmount + pointsDiscount) * 100) / 100;
            if (totalDiscount > subtotal) totalDiscount = subtotal;
            let afterDiscount = Math.round((subtotal - totalDiscount) * 100) / 100;
            let tax = taxEnabled ? Math.round((afterDiscount * taxRate) * 100) / 100 : 0;
            let grandTotal = Math.round((afterDiscount + tax) * 100) / 100;
            document.getElementById('modalTotal').textContent = grandTotal.toFixed(2) + ' ' + currency;
            document.getElementById('paidAmount').value = '0';
            updateRemaining();
        }
        
        function getSubtotal() {
            let subtotal = 0;
            cart.forEach(item => { subtotal += item.price * item.quantity; });
            return Math.round(subtotal * 100) / 100;
        }
        
        function loadPointsSettings() {
            fetch('ajax/get_points_settings.php')
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        pointsValue = parseFloat(data.points_value) || 0.10;
                        minPointsRedeem = parseInt(data.min_points_redeem) || 10;
                        maxPointsDiscount = parseInt(data.max_points_discount) || 50;
                        pointsEnabled = data.points_enabled || false;
                        document.getElementById('pointsValueDisplay').textContent = pointsValue.toFixed(2);
                    }
                })
                .catch(() => {});
        }
        
        function loadCustomerPoints(customerId) {
            if (!customerId) {
                document.getElementById('customerPointsDisplay').textContent = '⭐ 0';
                document.getElementById('customerPointsDisplay2').textContent = '0';
                customerPoints = 0;
                resetPointsCode();
                return;
            }
            fetch('ajax/get_customer_points.php?id=' + customerId)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        customerPoints = parseInt(data.points) || 0;
                        document.getElementById('customerPointsDisplay').textContent = '⭐ ' + customerPoints.toLocaleString();
                        document.getElementById('customerPointsDisplay2').textContent = customerPoints.toLocaleString();
                        document.getElementById('pointsToUse').max = customerPoints;
                        resetPointsCode();
                    }
                })
                .catch(() => {});
        }
        
        function onPointsInputChange(value) {
            if (!isCustomerSelected()) {
                document.getElementById('pointsToUse').value = 0;
                showToast('⚠️ الرجاء اختيار عميل أولاً', 'warning');
                return;
            }
            if (isPointsLocked) {
                document.getElementById('pointsToUse').value = verifiedPointsAmount;
                showToast('⚠️ تم تأكيد كود الخصم، لا يمكن تغيير عدد النقاط', 'warning');
                return;
            }
            calculatePointsDiscount();
        }
        
        function calculatePointsDiscount() {
            if (!isCustomerSelected()) {
                document.getElementById('pointsToUse').value = 0;
                document.getElementById('pointsDiscountDisplay').textContent = '0.00';
                updateTotals();
                return;
            }
            
            let pointsToUse = parseInt(document.getElementById('pointsToUse').value) || 0;
            if (isPointsLocked && verifiedPointsCode) {
                pointsToUse = verifiedPointsAmount;
                document.getElementById('pointsToUse').value = pointsToUse;
            }
            if (pointsEnabled === false) {
                showToast('⚠️ نظام النقاط غير مفعل حالياً', 'warning');
                document.getElementById('pointsToUse').value = 0;
                document.getElementById('pointsDiscountDisplay').textContent = '0.00';
                updateTotals();
                return;
            }
            if (customerPoints === 0) {
                if (pointsToUse > 0) {
                    showToast('⚠️ لا توجد نقاط متاحة لهذا العميل', 'warning');
                }
                document.getElementById('pointsToUse').value = 0;
                pointsToUse = 0;
                document.getElementById('pointsDiscountDisplay').textContent = '0.00';
                updateTotals();
                return;
            }
            if (pointsToUse > customerPoints) {
                showToast('⚠️ لا يوجد لديك ' + pointsToUse + ' نقطة، المتاح: ' + customerPoints, 'warning');
                document.getElementById('pointsToUse').value = customerPoints;
                pointsToUse = customerPoints;
            }
            let discount = pointsToUse * pointsValue;
            let subtotal = getSubtotal();
            let maxDiscountAmount = subtotal * (maxPointsDiscount / 100);
            if (discount > maxDiscountAmount && maxDiscountAmount > 0) {
                discount = maxDiscountAmount;
                let maxPoints = Math.floor(maxDiscountAmount / pointsValue);
                document.getElementById('pointsToUse').value = maxPoints;
                pointsToUse = maxPoints;
                showToast('⚠️ أقصى خصم هو ' + maxPointsDiscount + '% من قيمة الفاتورة', 'warning');
            }
            document.getElementById('pointsDiscountDisplay').textContent = discount.toFixed(2);
            updateTotals();
        }
        
        function verifyPointsCode() {
            if (!isCustomerSelected()) {
                showCodeStatus('⚠️ الرجاء اختيار عميل أولاً', 'warning');
                showToast('⚠️ الرجاء اختيار عميل أولاً لتأكيد الكود', 'warning');
                return;
            }
            
            const codeInput = document.getElementById('pointsVerificationCode');
            const code = codeInput.value.trim();
            
            if (!code || code.length !== 5) {
                showCodeStatus('❌ كود غير صحيح (5 أرقام)', 'error');
                codeInput.className = 'code-input error';
                showToast('❌ الرجاء إدخال كود مكون من 5 أرقام', 'error');
                return;
            }
            if (!/^\d{5}$/.test(code)) {
                showCodeStatus('❌ الكود يجب أن يحتوي على أرقام فقط', 'error');
                codeInput.className = 'code-input error';
                showToast('❌ الكود يجب أن يحتوي على أرقام فقط', 'error');
                return;
            }
            
            showCodeStatus('⏳ جاري التحقق من الكود...', 'loading');
            codeInput.className = 'code-input';
            codeInput.disabled = true;
            document.getElementById('verifyBtn').disabled = true;
            
            fetch('ajax/verify_points_code.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'code=' + encodeURIComponent(code) + '&customer_id=' + selectedCustomerId
            })
            .then(response => {
                if (!response.ok) { throw new Error('HTTP error ' + response.status); }
                return response.json();
            })
            .then(result => {
                if (result.success) {
                    verifiedPointsCode = code;
                    verifiedPointsAmount = result.points_used;
                    verifiedCustomerId = result.customer_id;
                    verificationId = result.verification_id;
                    isPointsLocked = true;
                    
                    document.getElementById('pointsToUse').value = result.points_used;
                    document.getElementById('pointsToUse').disabled = true;
                    document.getElementById('verificationId').value = result.verification_id;
                    document.getElementById('pointsLockStatus').className = 'points-lock-status active locked';
                    document.getElementById('pointsLockStatus').textContent = '🔒 مقفل';
                    
                    calculatePointsDiscount();
                    
                    showCodeStatus('✅ تم التحقق! خصم ' + result.points_used + ' نقطة', 'success');
                    codeInput.className = 'code-input success';
                    codeInput.disabled = true;
                    document.getElementById('verifyBtn').disabled = true;
                    
                    showToast('✅ تم تأكيد الكود! خصم ' + result.points_used + ' نقطة', 'success');
                    localStorage.removeItem('pending_points_code');
                    localStorage.removeItem('pending_points_amount');
                    localStorage.removeItem('pending_customer_id');
                    
                } else {
                    showCodeStatus('❌ ' + result.message, 'error');
                    codeInput.className = 'code-input error';
                    codeInput.disabled = false;
                    document.getElementById('verifyBtn').disabled = false;
                    
                    verifiedPointsCode = null;
                    verifiedPointsAmount = 0;
                    verificationId = null;
                    isPointsLocked = false;
                    document.getElementById('pointsToUse').disabled = false;
                    document.getElementById('pointsLockStatus').className = 'points-lock-status';
                    document.getElementById('pointsLockStatus').textContent = '';
                    
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch((error) => {
                showCodeStatus('❌ خطأ في الاتصال بالخادم', 'error');
                codeInput.className = 'code-input error';
                codeInput.disabled = false;
                document.getElementById('verifyBtn').disabled = false;
                showToast('❌ خطأ في الاتصال بالخادم: ' + error.message, 'error');
            });
        }
        
        function checkForPendingCode() {
            if (!isCustomerSelected()) {
                console.log('⚠️ لا يوجد عميل مختار، يتم تجاهل الكود المعلق');
                return;
            }
            
            const pendingCode = localStorage.getItem('pending_points_code');
            const pendingPoints = localStorage.getItem('pending_points_amount');
            const pendingCustomerId = localStorage.getItem('pending_customer_id');
            
            if (pendingCode && pendingPoints && pendingCustomerId) {
                if (parseInt(pendingCustomerId) !== selectedCustomerId) {
                    console.log('⚠️ الكود المعلق يخص عميل آخر، يتم تجاهله');
                    showToast('⚠️ هذا الكود يخص عميل آخر، الرجاء اختيار العميل الصحيح', 'warning');
                    localStorage.removeItem('pending_points_code');
                    localStorage.removeItem('pending_points_amount');
                    localStorage.removeItem('pending_customer_id');
                    return;
                }
                
                const codeInput = document.getElementById('pointsVerificationCode');
                if (codeInput) {
                    codeInput.value = pendingCode;
                    showToast('📋 تم جلب كود خصم النقاط تلقائياً (' + pendingPoints + ' نقطة)', 'info');
                    setTimeout(function() { verifyPointsCode(); }, 800);
                }
            }
        }
        
        function searchCustomers(query) {
            const results = document.getElementById('customerResults');
            const t = query.trim();
            if (t.length < 2) {
                results.innerHTML = '';
                results.classList.remove('active');
                return;
            }
            fetch('ajax/search_customers.php?q=' + encodeURIComponent(t))
                .then(r => r.json())
                .then(data => {
                    if (data.length === 0) {
                        results.innerHTML = '<div class="result-item" style="color:#6c757d;cursor:default;justify-content:center;">❌ لا توجد نتائج</div>';
                        results.classList.add('active');
                        return;
                    }
                    results.innerHTML = data.map(c => `
                        <div class="result-item" onclick="selectCustomer(${c.id},'${c.name.replace(/'/g,"\\'")}')">
                            <span class="customer-name"><i class="fas fa-user" style="margin-left:8px;color:#4a6cf7;"></i> ${c.name}</span>
                            <span class="customer-phone">📱 ${c.phone || 'لا يوجد'}</span>
                            <span class="customer-points">⭐ ${c.points || 0}</span>
                            ${c.address ? `<span class="customer-address">📍 ${c.address}</span>` : ''}
                            <span class="customer-id">🆔 #${c.id}</span>
                        </div>
                    `).join('');
                    results.classList.add('active');
                })
                .catch(() => {
                    results.innerHTML = '<div class="result-item" style="color:#6c757d;cursor:default;justify-content:center;">❌ حدث خطأ</div>';
                    results.classList.add('active');
                });
        }
        
        function selectCustomer(id, name) {
            selectedCustomerId = id;
            selectedCustomerName = name;
            document.getElementById('customerResults').innerHTML = '';
            document.getElementById('customerResults').classList.remove('active');
            document.getElementById('customerSearch').value = '';
            document.getElementById('selectedCustomer').classList.add('active');
            document.getElementById('selectedCustomerName').textContent = '👤 ' + name;
            loadCustomerPoints(id);
            
            updatePointsControls();
            
            showToast('✅ تم اختيار العميل: ' + name, 'success');
            
            setTimeout(function() { checkForPendingCode(); }, 500);
        }
        
        function clearCustomer() {
            selectedCustomerId = null;
            selectedCustomerName = '';
            document.getElementById('selectedCustomer').classList.remove('active');
            document.getElementById('customerPointsDisplay').textContent = '⭐ 0';
            document.getElementById('customerPointsDisplay2').textContent = '0';
            customerPoints = 0;
            resetPointsCode();
            
            updatePointsControls();
            showToast('🗑️ تم إلغاء اختيار العميل', 'info');
        }
        
        function openNewCustomer() {
            document.getElementById('newCustomerName').value = '';
            document.getElementById('newCustomerPhone').value = '';
            document.getElementById('newCustomerAddress').value = '';
            document.getElementById('newCustomerModal').classList.add('active');
            document.getElementById('newCustomerModal').style.display = 'flex';
        }
        
        function closeNewCustomer() {
            document.getElementById('newCustomerModal').classList.remove('active');
            document.getElementById('newCustomerModal').style.display = 'none';
        }
        
        function saveNewCustomer() {
            const name = document.getElementById('newCustomerName').value.trim();
            const phone = document.getElementById('newCustomerPhone').value.trim();
            const address = document.getElementById('newCustomerAddress').value.trim();
            if (!name) { showToast('❌ الرجاء إدخال اسم العميل', 'error'); return; }
            fetch('ajax/save_customer.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'name=' + encodeURIComponent(name) + '&phone=' + encodeURIComponent(phone) + '&address=' + encodeURIComponent(address)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم إضافة العميل', 'success');
                    selectCustomer(result.id, name);
                    closeNewCustomer();
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ', 'error'));
        }
        
        function suspendInvoice() {
            if (cart.length === 0) { showToast('❌ السلة فارغة!', 'error'); return; }
            let s = 0;
            cart.forEach(item => { s += item.price * item.quantity; });
            s = Math.round(s * 100) / 100;
            let discountPercent = parseFloat(document.getElementById('discountPercent').value) || 0;
            let discountAmount = parseFloat(document.getElementById('discountAmount').value) || 0;
            let discountFromPercent = Math.round((s * discountPercent / 100) * 100) / 100;
            let totalDiscount = Math.round((discountFromPercent + discountAmount) * 100) / 100;
            if (totalDiscount > s) totalDiscount = s;
            let afterDiscount = Math.round((s - totalDiscount) * 100) / 100;
            let t = taxEnabled ? Math.round((afterDiscount * taxRate) * 100) / 100 : 0;
            let g = Math.round((afterDiscount + t) * 100) / 100;
            const data = {
                items: cart,
                customer_id: selectedCustomerId,
                subtotal: s,
                discount_percent: discountPercent,
                discount_amount: discountAmount,
                total_discount: totalDiscount,
                tax: t,
                grand_total: g,
                notes: document.getElementById('invoiceNotes')?.value || ''
            };
            fetch('ajax/suspend_invoice.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم تعليق الفاتورة', 'success');
                    cart = [];
                    document.getElementById('discountPercent').value = 0;
                    document.getElementById('discountAmount').value = 0;
                    resetPointsCode();
                    updateCart();
                    clearCustomer();
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ', 'error'));
        }
        
        function toggleSuspended() {
            const el = document.getElementById('suspendedList');
            el.style.display = el.style.display === 'none' ? 'block' : 'none';
        }
        
        function restoreSuspend(id) {
            if (!confirm('⚠️ هل تريد استرجاع هذه الفاتورة؟\nسيتم إضافة محتوياتها إلى السلة الحالية.')) { return; }
            showToast('⏳ جاري استرجاع الفاتورة...', 'info');
            fetch('ajax/restore_suspend.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + id + '&action=restore'
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    if (result.items && result.items.length > 0) {
                        result.items.forEach(item => {
                            if (item.id && item.name && item.price) {
                                addToCart(item.id, item.name, item.price);
                            }
                        });
                    }
                    if (result.customer_id) {
                        selectCustomer(result.customer_id, result.customer_name);
                    }
                    showToast('✅ تم استرجاع الفاتورة: ' + result.suspend_no, 'success');
                    updateCart();
                    document.getElementById('suspendedList').style.display = 'none';
                    if (confirm('🗑️ هل تريد حذف الفاتورة المعلقة بعد استرجاعها؟')) {
                        fetch('ajax/restore_suspend.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'id=' + id + '&action=delete'
                        })
                        .then(r => r.json())
                        .then(delResult => {
                            if (delResult.success) {
                                showToast('🗑️ تم حذف الفاتورة المعلقة', 'info');
                                const items = document.querySelectorAll('.suspended-item');
                                items.forEach(el => {
                                    if (el.getAttribute('onclick') && el.getAttribute('onclick').includes(id)) {
                                        el.remove();
                                    }
                                });
                            }
                        });
                    }
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        }
        
        function openPayment() {
            // ✅ التحقق من اختيار العميل
            if (!isCustomerSelected()) {
                showToast('⚠️ يجب اختيار عميل أولاً قبل إتمام الدفع', 'warning');
                document.getElementById('customerSearch').focus();
                return;
            }
            
            if (cart.length === 0) { showToast('❌ السلة فارغة!', 'error'); return; }
            
            let pointsToUse = 0;
            if (isPointsLocked && verifiedPointsCode) {
                pointsToUse = verifiedPointsAmount;
            } else {
                pointsToUse = parseInt(document.getElementById('pointsToUse').value) || 0;
            }
            
            let subtotal = getSubtotal();
            let discount = pointsToUse * pointsValue;
            let totalAfterPoints = subtotal - discount;
            let afterDiscount = Math.max(0, totalAfterPoints);
            let tax = taxEnabled ? Math.round((afterDiscount * taxRate) * 100) / 100 : 0;
            let grandTotal = Math.round((afterDiscount + tax) * 100) / 100;
            
            if (grandTotal <= 0) {
                if (confirm('⭐ مبلغ النقاط يساوي أو يزيد عن إجمالي الفاتورة\nسيتم خصم كامل المبلغ ولن يدفع العميل شيء\nهل تريد المتابعة؟')) {
                    document.getElementById('paidAmount').value = '0';
                    document.getElementById('paidAmount').disabled = true;
                    document.getElementById('modalRemaining').textContent = '✅ سيتم خصم كامل المبلغ بالنقاط';
                    document.getElementById('modalRemaining').style.color = '#28a745';
                } else {
                    return;
                }
            } else {
                document.getElementById('paidAmount').value = grandTotal.toFixed(2);
                document.getElementById('paidAmount').disabled = false;
                document.getElementById('modalRemaining').textContent = '💳 المبلغ المتبقي للدفع: ' + grandTotal.toFixed(2) + ' ' + currency;
                document.getElementById('modalRemaining').style.color = '#dc3545';
            }
            
            updateModalTotal();
            document.getElementById('invoiceNotes').value = '';
            document.getElementById('paymentModal').classList.add('active');
            document.getElementById('paymentModal').style.display = 'flex';
            updateRemaining();
        }
        
        function closePayment() {
            document.getElementById('paymentModal').classList.remove('active');
            document.getElementById('paymentModal').style.display = 'none';
        }
        
        function updateRemaining() {
            const totalText = document.getElementById('modalTotal').textContent;
            const total = parseFloat(totalText.replace(/[^\d.]/g, '')) || 0;
            const paid = parseFloat(document.getElementById('paidAmount').value) || 0;
            const remaining = Math.round((total - paid) * 100) / 100;
            const el = document.getElementById('modalRemaining');
            if (paid === 0) {
                el.textContent = '📝 المبلغ المستحق: ' + total.toFixed(2) + ' ' + currency;
                el.style.color = '#dc3545';
            } else if (remaining > 0.01) {
                el.textContent = '💳 المتبقي: ' + remaining.toFixed(2) + ' ' + currency;
                el.style.color = '#dc3545';
            } else if (remaining < -0.01) {
                el.textContent = '🔄 الباقي للعميل: ' + Math.abs(remaining).toFixed(2) + ' ' + currency;
                el.style.color = '#28a745';
            } else {
                el.textContent = '✅ تم دفع المبلغ بالكامل';
                el.style.color = '#28a745';
            }
        }
        
        function processPayment() {
            // ✅ التحقق من اختيار العميل مرة أخرى
            if (!isCustomerSelected()) {
                showToast('⚠️ يجب اختيار عميل أولاً', 'error');
                return;
            }
            
            let paid = parseFloat(document.getElementById('paidAmount').value) || 0;
            let subtotal = 0;
            cart.forEach(item => { subtotal += item.price * item.quantity; });
            subtotal = Math.round(subtotal * 100) / 100;
            
            let discountPercent = parseFloat(document.getElementById('discountPercent').value) || 0;
            let discountAmount = parseFloat(document.getElementById('discountAmount').value) || 0;
            
            let pointsToUse = 0;
            if (isPointsLocked && verifiedPointsCode) {
                pointsToUse = verifiedPointsAmount;
            } else {
                pointsToUse = parseInt(document.getElementById('pointsToUse').value) || 0;
            }
            
            let pointsDiscount = pointsToUse * pointsValue;
            let discountFromPercent = Math.round((subtotal * discountPercent / 100) * 100) / 100;
            let totalDiscount = Math.round((discountFromPercent + discountAmount + pointsDiscount) * 100) / 100;
            if (totalDiscount > subtotal) totalDiscount = subtotal;
            let afterDiscount = Math.round((subtotal - totalDiscount) * 100) / 100;
            let tax = taxEnabled ? Math.round((afterDiscount * taxRate) * 100) / 100 : 0;
            let grandTotal = Math.round((afterDiscount + tax) * 100) / 100;
            
            if (pointsToUse > 0 && grandTotal <= 0) {
                paid = 0;
                document.getElementById('paidAmount').value = '0';
            } else {
                paid = Math.round(paid * 100) / 100;
                if (paid < 0) { showToast('❌ أدخل المبلغ المدفوع', 'error'); return; }
            }
            
            if (paid > grandTotal) {
                paid = grandTotal;
                document.getElementById('paidAmount').value = paid.toFixed(2);
            }
            
            const remaining = Math.round((grandTotal - paid) * 100) / 100;
            const printOption = document.getElementById('printOption').value;
            let status = 'pending';
            if (paid >= grandTotal) { status = 'paid'; }
            else if (paid > 0 && paid < grandTotal) { status = 'partial'; }
            else if (paid === 0 && grandTotal > 0) { status = 'credit'; }
            else if (paid === 0 && grandTotal === 0) { status = 'paid'; }
            else { status = 'pending'; }
            
            const paymentMethod = document.getElementById('paymentMethod').value;
            let paymentMethodId = parseInt(paymentMethod);
            if (isNaN(paymentMethodId) || paymentMethodId <= 0) { paymentMethodId = 1; }
            
            let paymentMethodName = '';
            const select = document.getElementById('paymentMethod');
            if (select) {
                const option = select.options[select.selectedIndex];
                if (option) { paymentMethodName = option.text; }
            }
            
            const data = {
                items: cart,
                customer_id: selectedCustomerId,
                subtotal: subtotal,
                discount_percent: discountPercent,
                discount_amount: discountAmount,
                points_used: pointsToUse,
                points_discount: pointsDiscount,
                tax: tax,
                total: grandTotal,
                paid: paid,
                remaining: remaining,
                payment_method: paymentMethodId,
                payment_method_name: paymentMethodName,
                payment_type: pointsToUse > 0 ? 'points' : 'cash',
                notes: document.getElementById('invoiceNotes').value,
                status: status,
                verification_id: verificationId
            };
            
            const payBtn = document.querySelector('#paymentModal .btn-success');
            if (payBtn) {
                payBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
                payBtn.disabled = true;
            }
            
            fetch('ajax/save_invoice.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': document.getElementById('csrfToken').value
                },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    let pointsMsg = '';
                    
                    if (selectedCustomerId) {
                        fetch('ajax/get_customer_points.php?id=' + selectedCustomerId)
                            .then(r => r.json())
                            .then(pointsData => {
                                if (pointsData.success) {
                                    customerPoints = parseInt(pointsData.points) || 0;
                                    document.getElementById('customerPointsDisplay').textContent = '⭐ ' + customerPoints.toLocaleString();
                                    document.getElementById('customerPointsDisplay2').textContent = customerPoints.toLocaleString();
                                }
                            })
                            .catch(() => {});
                        
                        if (result.points_earned > 0) {
                            pointsMsg += ' (+' + result.points_earned + ' نقطة مكتسبة)';
                        }
                        if (pointsToUse > 0) {
                            pointsMsg += ' (-' + pointsToUse + ' نقطة مستخدمة)';
                        }
                    }
                    
                    if (printOption === 'print') {
                        window.open('ajax/get_sales_invoice.php?id=' + result.invoice_id + '&type=sales', '_blank', 'width=400,height=600');
                    }
                    
                    let statusText = '';
                    if (status === 'credit') statusText = 'آجلة';
                    else if (status === 'paid') statusText = 'مدفوعة';
                    else if (status === 'partial') statusText = 'مدفوع جزئياً';
                    else statusText = 'معلقة';
                    
                    showToast('✅ تم حفظ الفاتورة ' + statusText + ': ' + result.invoice_no + pointsMsg, 'success');
                    
                    cart = [];
                    document.getElementById('discountPercent').value = 0;
                    document.getElementById('discountAmount').value = 0;
                    resetPointsCode();
                    updateCart();
                    closePayment();
                    clearCustomer();
                    
                    // ✅ تحديث المنتجات مباشرة بعد البيع (بدون ريفريش)
                    loadProducts();
                    
                    if (payBtn) {
                        payBtn.innerHTML = '<i class="fas fa-check"></i> تأكيد';
                        payBtn.disabled = false;
                    }
                    
                } else {
                    showToast('❌ ' + result.message, 'error');
                    if (payBtn) {
                        payBtn.innerHTML = '<i class="fas fa-check"></i> تأكيد';
                        payBtn.disabled = false;
                    }
                }
            })
            .catch((error) => {
                showToast('❌ خطأ في الاتصال بالخادم: ' + error.message, 'error');
                if (payBtn) {
                    payBtn.innerHTML = '<i class="fas fa-check"></i> تأكيد';
                    payBtn.disabled = false;
                }
            });
        }
        
        // ✅ دالة تحديث المنتجات من قاعدة البيانات
        function loadProducts() {
            fetch('ajax/get_products.php')
                .then(r => r.json())
                .then(products => {
                    // ✅ تصفية المنتجات التي كميتها > 0
                    const filteredProducts = products.filter(p => p.quantity > 0);
                    
                    // تحديث عدد المنتجات
                    document.getElementById('productCount').textContent = filteredProducts.length + ' منتج';
                    
                    // ✅ تحديث الأقسام والمنتبات عن طريق إعادة تحميل الصفحة ديناميكياً
                    // نستخدم location.reload() لتحديث كل شيء
                    location.reload();
                })
                .catch(() => {
                    // في حالة فشل التحديث، نعمل ريفريش عادي
                    location.reload();
                });
        }
        
        function showToast(message, type) {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const colors = { success: '#28a745', error: '#dc3545', info: '#4a6cf7', warning: '#ecc94b' };
            toast.style.cssText = 'background:#ffffff;padding:14px 20px;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,0.12);margin-bottom:10px;border-right:5px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:12px;border:1px solid #e9ecef;font-size:14px;font-weight:500;';
            toast.innerHTML = '<span style="font-size:20px;">' + (type === 'success' ? '✅' : type === 'error' ? '❌' : type === 'warning' ? '⚠️' : 'ℹ️') + '</span><span style="flex:1;color:#1a1a2e;">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:#6c757d;transition:all 0.2s;">✕</button>';
            container.appendChild(toast);
            setTimeout(() => { toast.style.animation = 'slideOutRight 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 3500);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:20px;left:20px;z-index:9999;max-width:380px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('taxToggle').checked = false;
            document.getElementById('pointsToUse').disabled = true;
            updatePointsControls();
            loadPointsSettings();
            
            const sidebar = document.getElementById('sidebar');
            const posMain = document.getElementById('posMain');
            
            if (sidebar && posMain) {
                const observer = new MutationObserver(function() {
                    if (sidebar.classList.contains('collapsed')) {
                        posMain.classList.add('expanded');
                    } else {
                        posMain.classList.remove('expanded');
                    }
                });
                observer.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
                
                if (sidebar.classList.contains('collapsed')) {
                    posMain.classList.add('expanded');
                }
            }
        });
        
        window.onclick = function(event) {
            const modal1 = document.getElementById('paymentModal');
            const modal2 = document.getElementById('newCustomerModal');
            if (event.target === modal1) { closePayment(); }
            if (event.target === modal2) { closeNewCustomer(); }
        }
        
        document.addEventListener('click', function(event) {
            const searchBox = document.querySelector('.customer-search-box');
            const results = document.getElementById('customerResults');
            if (searchBox && results) {
                if (!searchBox.contains(event.target) && event.target.id !== 'customerSearch') {
                    results.classList.remove('active');
                }
            }
        });
    </script>
</body>
</html>