<?php
/**
 * صفحة السلة - مع خيارات الدفع
 * المسار: store/cart.php

 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

require_once '../includes/database.php';
require_once '../includes/functions.php';

$is_logged_in = isset($_SESSION['store_customer_id']);
$is_staff = isset($_SESSION['store_user_id']);
$customer_points = 0;
$customer_id = 0;

if ($is_logged_in) {
    $customer_id = $_SESSION['store_customer_id'];
    $stmt = $pdo->prepare("SELECT points FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();
    $customer_points = $customer ? $customer['points'] : 0;
}

// جلب إعدادات النقاط
$points_value = 0.10;
$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'points_value'");
$row = $stmt->fetch();
if ($row) {
    $points_value = floatval($row['setting_value']);
}

// ✅ جلب إعدادات الدفع من قاعدة البيانات
$payment_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'payment_%'");
while ($row = $stmt->fetch()) {
    $payment_settings[$row['setting_key']] = $row['setting_value'];
}

// ✅ إعدادات فودافون كاش
$vodafone_number = $payment_settings['payment_vodafone_number'] ?? '01000000000';
$vodafone_qr = $payment_settings['payment_vodafone_qr'] ?? '';

// ✅ إعدادات إنستا باي
$instapay_number = $payment_settings['payment_instapay_number'] ?? '01000000000';
$instapay_qr = $payment_settings['payment_instapay_qr'] ?? '';

$currency_name = getCurrencySymbol();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
<?php include 'header.php'; ?>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>السلة - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>

        /* نفس الأنماط السابقة */
        .cart-container {
            max-width: 900px;
            margin: 20px auto;
            background: #fff;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
        }
        .cart-container h2 {
            margin-bottom: 20px;
            color: #1a1a2e;
        }
        .cart-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #e9ecef;
            flex-wrap: wrap;
        }
        .cart-item-info {
            flex: 1;
            min-width: 150px;
        }
        .cart-item-info .item-name {
            font-weight: bold;
            font-size: 15px;
            color: #1a1a2e;
        }
        .cart-item-info .item-price {
            font-size: 13px;
            color: #6c757d;
            display: block;
        }
        .cart-item-qty {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .cart-item-qty button {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: 1px solid #e9ecef;
            background: #fff;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: all 0.3s;
        }
        .cart-item-qty button:hover {
            background: #1a1a2e;
            color: #fff;
            border-color: #1a1a2e;
        }
        .cart-item-qty span {
            min-width: 30px;
            text-align: center;
            font-weight: bold;
            font-size: 16px;
        }
        .cart-item-total {
            font-weight: bold;
            color: #28a745;
            font-size: 16px;
            min-width: 80px;
            text-align: left;
        }
        .empty-cart {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        .empty-cart i {
            font-size: 48px;
            display: block;
            margin-bottom: 10px;
            color: #dee2e6;
        }
        .cart-summary {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid #e9ecef;
        }
        .cart-summary .row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 15px;
        }
        .cart-summary .row.total {
            font-size: 22px;
            font-weight: bold;
            color: #28a745;
            border-top: 2px solid #e9ecef;
            padding-top: 12px;
            margin-top: 5px;
        }
        .cart-summary .row.tax-row {
            display: none !important;
        }
        .points-section {
            background: #fef3c7;
            border-radius: 10px;
            padding: 15px 20px;
            margin: 15px 0;
            border: 1px solid #fcd34d;
        }
        .points-section label {
            font-weight: 600;
            color: #92400e;
        }
        .points-section input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin-left: 8px;
            cursor: pointer;
        }
        .points-section .points-info {
            font-size: 13px;
            color: #92400e;
            margin-top: 5px;
        }

        /* ===== خيارات الدفع ===== */
        .payment-options {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin: 15px 0;
            border: 2px solid #e9ecef;
        }
        .payment-options h4 {
            color: #1a1a2e;
            margin-bottom: 15px;
            font-size: 16px;
        }
        .payment-options .payment-methods {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
        }
        .payment-method-card {
            background: #fff;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
        }
        .payment-method-card:hover {
            border-color: #1a1a2e;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        .payment-method-card.active {
            border-color: #28a745;
            background: #f0fff4;
            box-shadow: 0 4px 15px rgba(40,167,69,0.15);
        }
        .payment-method-card.active::after {
            content: '✓';
            position: absolute;
            top: -8px;
            right: -8px;
            background: #28a745;
            color: #fff;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: bold;
        }
        .payment-method-card .icon {
            font-size: 32px;
            display: block;
            margin-bottom: 8px;
        }
        .payment-method-card .name {
            font-weight: 600;
            color: #1a1a2e;
            font-size: 14px;
        }
        .payment-method-card .sub {
            font-size: 12px;
            color: #6c757d;
            display: block;
            margin-top: 3px;
        }

        /* ===== تفاصيل الدفع ===== */
        .payment-details {
            display: none;
            background: #fff;
            border-radius: 10px;
            padding: 20px;
            margin-top: 15px;
            border: 1px solid #e9ecef;
        }
        .payment-details.active {
            display: block;
        }
        .payment-details .qr-container {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            justify-content: center;
        }
        .payment-details .qr-container .qr-code {
            width: 200px;
            height: 200px;
            border: 2px dashed #e9ecef;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
        }
        .payment-details .qr-container .qr-code img {
            max-width: 180px;
            max-height: 180px;
        }
        .payment-details .qr-container .qr-code .no-qr {
            color: #6c757d;
            font-size: 14px;
            text-align: center;
        }
        .payment-details .qr-container .info {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .payment-details .qr-container .info .number-box {
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 18px;
            font-weight: bold;
            color: #1a1a2e;
            border: 1px solid #e9ecef;
        }
        .payment-details .qr-container .info .number-box .copy-btn {
            background: #1a1a2e;
            color: #fff;
            border: none;
            border-radius: 5px;
            padding: 5px 15px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.3s;
        }
        .payment-details .qr-container .info .number-box .copy-btn:hover {
            background: #2d2d4a;
        }
        .payment-details .upload-section {
            margin-top: 15px;
            border-top: 1px solid #e9ecef;
            padding-top: 15px;
        }
        .payment-details .upload-section label {
            font-weight: 600;
            color: #495057;
            display: block;
            margin-bottom: 8px;
        }
        .payment-details .upload-section input[type="file"] {
            width: 100%;
            padding: 10px;
            border: 2px dashed #e9ecef;
            border-radius: 8px;
            cursor: pointer;
        }
        .payment-details .upload-section input[type="file"]:hover {
            border-color: #1a1a2e;
        }
        .payment-details .upload-section .file-name {
            font-size: 13px;
            color: #28a745;
            margin-top: 5px;
            display: none;
        }

        .btn-checkout {
            width: 100%;
            padding: 14px;
            font-size: 18px;
            font-weight: bold;
            background: #28a745;
            color: #fff;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-checkout:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40,167,69,0.3);
        }
        .btn-checkout:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }
        .btn-continue {
            background: #6c757d;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 10px 20px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-continue:hover {
            background: #5a6268;
        }
        .checkout-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        .checkout-actions .btn {
            flex: 1;
        }
        .checkout-actions .btn-continue {
            text-align: center;
            text-decoration: none;
            color: #fff;
            font-weight: 600;
        }
        .checkout-actions .btn-continue:hover {
            color: #fff;
        }

        @media (max-width: 600px) {
            .cart-item {
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }
            .cart-item-total {
                text-align: center;
            }
            .checkout-actions {
                flex-direction: column;
            }
            .checkout-actions .btn {
                width: 100%;
            }
            .payment-details .qr-container {
                flex-direction: column;
                text-align: center;
            }
            .payment-details .qr-container .info .number-box {
                flex-wrap: wrap;
                justify-content: center;
            }
            .payment-options .payment-methods {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    
    <div class="store-main">
        <div class="cart-container">
            <h2>🛒 سلة المشتريات</h2>
            
            <div id="cartItems">
                <div class="empty-cart">
                    <i class="fas fa-shopping-basket"></i>
                    <p>السلة فارغة</p>
                    <a href="index.php" class="btn btn-primary" style="display:inline-block;width:auto;margin-top:10px;">تسوق الآن</a>
                </div>
            </div>
            
            <div class="cart-summary" id="cartSummary" style="display:none;">
                <div class="row">
                    <span>المجموع الفرعي</span>
                    <span id="subtotal">0.00 <?php echo $currency_name; ?></span>
                </div>
                
                <!-- ===== نقاط العميل ===== -->
                <div class="points-section" id="pointsSection">
                    <div class="row" style="border-bottom:none;padding:0;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <input type="checkbox" id="usePoints" onchange="togglePoints()">
                            <label for="usePoints">⭐ استخدام النقاط للخصم</label>
                        </div>
                        <span id="customerPointsDisplay" style="font-weight:bold;color:#f7971e;">
                            <?php echo number_format($customer_points); ?> نقطة
                        </span>
                    </div>
                    <div class="points-info" id="pointsInfo" style="display:none;">
                        <div class="row" style="border-bottom:none;padding:5px 0;">
                            <span>عدد النقاط المستخدمة</span>
                            <input type="number" id="pointsToUse" min="0" max="<?php echo $customer_points; ?>" 
                                   value="<?php echo min($customer_points, 100); ?>" 
                                   onchange="updatePointsDiscount()" style="width:100px;padding:5px;border:2px solid #e9ecef;border-radius:5px;text-align:center;">
                        </div>
                        <div class="row" style="border-bottom:none;padding:5px 0;">
                            <span>قيمة النقاط</span>
                            <span id="pointsValue">0.00 <?php echo $currency_name; ?></span>
                        </div>
                    </div>
                </div>

                <!-- ===== خيارات الدفع ===== -->
                <div class="payment-options">
                    <h4>💳 طريقة الدفع</h4>
                    <div class="payment-methods" id="paymentMethods">
                        <div class="payment-method-card active" data-method="cod" onclick="selectPayment('cod')">
                            <span class="icon">💵</span>
                            <span class="name">الدفع عند الاستلام</span>
                            <span class="sub">ادفع عند استلام الطلب</span>
                        </div>
                        <div class="payment-method-card" data-method="vodafone" onclick="selectPayment('vodafone')">
                            <span class="icon">📱</span>
                            <span class="name">فودافون كاش</span>
                            <span class="sub">دفع إلكتروني عبر فودافون</span>
                        </div>
                        <div class="payment-method-card" data-method="instapay" onclick="selectPayment('instapay')">
                            <span class="icon">🏦</span>
                            <span class="name">إنستا باي</span>
                            <span class="sub">دفع إلكتروني عبر إنستا باي</span>
                        </div>
                    </div>
                </div>

                <!-- ===== تفاصيل الدفع ===== -->
                <div id="paymentDetails">
                    <!-- الدفع عند الاستلام -->
                    <div class="payment-details active" id="payment-cod">
                        <p style="color:#6c757d;text-align:center;padding:10px;">
                            <i class="fas fa-check-circle" style="color:#28a745;"></i>
                            سيتم دفع المبلغ عند استلام الطلب
                        </p>
                    </div>

                    <!-- فودافون كاش -->
                    <div class="payment-details" id="payment-vodafone">
                        <div class="qr-container">
                            <div class="qr-code">
                                <?php if (!empty($vodafone_qr) && file_exists('../' . $vodafone_qr)): ?>
                                    <img src="../<?php echo $vodafone_qr; ?>" alt="QR Code فودافون كاش">
                                <?php else: ?>
                                    <div class="no-qr">
                                        <i class="fas fa-qrcode" style="font-size:48px;display:block;margin-bottom:10px;color:#dee2e6;"></i>
                                        <span>لم يتم إضافة باركود</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="info">
                                <div class="number-box">
                                    <i class="fas fa-phone" style="color:#f7971e;"></i>
                                    <span id="vodafoneNumber"><?php echo htmlspecialchars($vodafone_number); ?></span>
                                    <button class="copy-btn" onclick="copyNumber('vodafoneNumber')">📋 نسخ</button>
                                </div>
                                <p style="color:#6c757d;font-size:13px;margin:0;">
                                    <i class="fas fa-info-circle"></i>
                                    قم بتحويل المبلغ إلى الرقم أعلاه ثم ارفع صورة الإيصال
                                </p>
                            </div>
                        </div>
                        <div class="upload-section">
                            <label>📎 رفع صورة إيصال التحويل</label>
                            <input type="file" id="vodafoneReceipt" accept="image/*" onchange="handleFileUpload(this, 'vodafone')">
                            <div class="file-name" id="vodafoneFileName"></div>
                        </div>
                    </div>

                    <!-- إنستا باي -->
                    <div class="payment-details" id="payment-instapay">
                        <div class="qr-container">
                            <div class="qr-code">
                                <?php if (!empty($instapay_qr) && file_exists('../' . $instapay_qr)): ?>
                                    <img src="../<?php echo $instapay_qr; ?>" alt="QR Code إنستا باي">
                                <?php else: ?>
                                    <div class="no-qr">
                                        <i class="fas fa-qrcode" style="font-size:48px;display:block;margin-bottom:10px;color:#dee2e6;"></i>
                                        <span>لم يتم إضافة باركود</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="info">
                                <div class="number-box">
                                    <i class="fas fa-phone" style="color:#4a6cf7;"></i>
                                    <span id="instapayNumber"><?php echo htmlspecialchars($instapay_number); ?></span>
                                    <button class="copy-btn" onclick="copyNumber('instapayNumber')">📋 نسخ</button>
                                </div>
                                <p style="color:#6c757d;font-size:13px;margin:0;">
                                    <i class="fas fa-info-circle"></i>
                                    قم بتحويل المبلغ إلى الرقم أعلاه ثم ارفع صورة الإيصال
                                </p>
                            </div>
                        </div>
                        <div class="upload-section">
                            <label>📎 رفع صورة إيصال التحويل</label>
                            <input type="file" id="instapayReceipt" accept="image/*" onchange="handleFileUpload(this, 'instapay')">
                            <div class="file-name" id="instapayFileName"></div>
                        </div>
                    </div>
                </div>

                <div class="row total">
                    <span>الإجمالي النهائي</span>
                    <span id="total">0.00 <?php echo $currency_name; ?></span>
                </div>
                
                <div class="checkout-actions">
                    <a href="index.php" class="btn-continue">
                        <i class="fas fa-arrow-right"></i> متابعة التسوق
                    </a>
                    <button class="btn-checkout" onclick="placeOrder()" id="checkoutBtn">
                        <i class="fas fa-check"></i> إتمام الطلب
                    </button>
                </div>
            </div>
        </div>
    </div>

    <input type="hidden" id="customerPoints" value="<?php echo $customer_points; ?>">
    <input type="hidden" id="customerId" value="<?php echo $customer_id; ?>">
    <input type="hidden" id="currency" value="<?php echo $currency_name; ?>">
    <input type="hidden" id="pointsValueRate" value="<?php echo $points_value; ?>">
    <input type="hidden" id="selectedPayment" value="cod">

    <script>
        // ✅ متغيرات JavaScript
        let isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
        let isStaff = <?php echo $is_staff ? 'true' : 'false'; ?>;
        let customerId = <?php echo $customer_id; ?>;
        let customerPoints = <?php echo $customer_points; ?>;
        let cart = [];
        let currency = document.getElementById('currency').value;
        let pointsValueRate = parseFloat(document.getElementById('pointsValueRate').value) || 0.10;
        let selectedPayment = 'cod';
        let receiptFiles = {
            vodafone: null,
            instapay: null
        };

        // ============================================
        // ✅ تحديث عداد السلة
        // ============================================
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
                return count;
            } catch(e) {
                return 0;
            }
        }

        // ============================================
        // ✅ تحميل السلة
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
            return cart;
        }

        function saveCart() {
            localStorage.setItem('store_cart', JSON.stringify(cart));
            updateCartCount();
            updateCartUI();
        }

        function updateCartUI() {
            const count = document.getElementById('cartCount');
            if (count) {
                const total = cart.reduce((sum, item) => sum + item.quantity, 0);
                count.textContent = total;
            }
        }

        // ============================================
        // ✅ عرض السلة
        // ============================================
        function renderCart() {
            const container = document.getElementById('cartItems');
            if (!container) return;

            loadCart();

            if (cart.length === 0) {
                container.innerHTML = `
                    <div class="empty-cart">
                        <i class="fas fa-shopping-basket"></i>
                        <p>السلة فارغة</p>
                        <a href="index.php" class="btn btn-primary" style="display:inline-block;width:auto;margin-top:10px;">تسوق الآن</a>
                    </div>
                `;
                document.getElementById('cartSummary').style.display = 'none';
                return;
            }

            document.getElementById('cartSummary').style.display = 'block';

            container.innerHTML = cart.map((item, index) => `
                <div class="cart-item">
                    <div class="cart-item-info">
                        <span class="item-name">${escapeHTML(item.name)}</span>
                        <span class="item-price">${Number(item.price).toFixed(2)} ${currency}</span>
                    </div>
                    <div class="cart-item-qty">
                        <button onclick="updateQuantity(${index}, -1)">−</button>
                        <span>${item.quantity}</span>
                        <button onclick="updateQuantity(${index}, 1)">+</button>
                    </div>
                    <div class="cart-item-total">
                        ${Number(item.price * item.quantity).toFixed(2)} ${currency}
                    </div>
                    <button class="btn btn-danger btn-sm" onclick="removeItem(${index})">✕</button>
                </div>
            `).join('');

            updateTotal();
        }

        // ============================================
        // ✅ تحديث الكمية
        // ============================================
        function updateQuantity(index, change) {
            loadCart();
            const newQty = cart[index].quantity + change;
            
            if (newQty <= 0) {
                if (confirm('هل تريد حذف ' + cart[index].name + ' من السلة؟')) {
                    cart.splice(index, 1);
                    saveCart();
                    renderCart();
                    showToast('🗑️ تم حذف المنتج', 'info');
                }
                return;
            }

            const productId = cart[index].id;
            fetch('api/get_product_stock.php?id=' + productId)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.quantity >= newQty) {
                        cart[index].quantity = newQty;
                        saveCart();
                        renderCart();
                    } else {
                        showToast('⚠️ الكمية المتوفرة ' + (data.quantity || 0) + ' فقط', 'warning');
                    }
                })
                .catch(() => {
                    cart[index].quantity = newQty;
                    saveCart();
                    renderCart();
                });
        }

        // ============================================
        // ✅ حذف منتج
        // ============================================
        function removeItem(index) {
            loadCart();
            if (confirm('هل تريد حذف ' + cart[index].name + ' من السلة؟')) {
                cart.splice(index, 1);
                saveCart();
                renderCart();
                showToast('🗑️ تم حذف المنتج', 'info');
            }
        }

        // ============================================
        // ✅ تحديث الإجمالي
        // ============================================
        function updateTotal() {
            loadCart();
            let total = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);

            const usePoints = document.getElementById('usePoints');
            if (usePoints && usePoints.checked) {
                const pointsInput = document.getElementById('pointsToUse');
                const points = parseInt(pointsInput?.value) || 0;
                const discount = points * pointsValueRate;
                total = Math.max(0, total - discount);
                
                const pointsValueEl = document.getElementById('pointsValue');
                if (pointsValueEl) {
                    pointsValueEl.textContent = discount.toFixed(2) + ' ' + currency;
                }
            }

            document.getElementById('subtotal').textContent = total.toFixed(2) + ' ' + currency;
            document.getElementById('total').textContent = total.toFixed(2) + ' ' + currency;
        }

        // ============================================
        // ✅ تفعيل/إلغاء النقاط
        // ============================================
        function togglePoints() {
            const checked = document.getElementById('usePoints').checked;
            document.getElementById('pointsInfo').style.display = checked ? 'block' : 'none';
            if (checked) {
                updatePointsDiscount();
            } else {
                updateTotal();
            }
        }

        function updatePointsDiscount() {
            const pointsInput = document.getElementById('pointsToUse');
            const maxPoints = parseInt(document.getElementById('customerPoints').value) || 0;
            let points = parseInt(pointsInput.value) || 0;
            
            if (points > maxPoints) {
                points = maxPoints;
                pointsInput.value = points;
            }
            if (points < 0) {
                points = 0;
                pointsInput.value = 0;
            }
            
            updateTotal();
        }

        // ============================================
        // ✅ اختيار طريقة الدفع
        // ============================================
        function selectPayment(method) {
            selectedPayment = method;
            document.getElementById('selectedPayment').value = method;

            document.querySelectorAll('.payment-method-card').forEach(card => {
                card.classList.toggle('active', card.dataset.method === method);
            });

            document.querySelectorAll('.payment-details').forEach(detail => {
                detail.classList.remove('active');
            });
            document.getElementById('payment-' + method).classList.add('active');
        }

        // ============================================
        // ✅ نسخ الرقم
        // ============================================
        function copyNumber(elementId) {
            const element = document.getElementById(elementId);
            if (!element) return;
            
            const text = element.textContent.trim();
            
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(() => {
                    showToast('✅ تم نسخ الرقم: ' + text, 'success');
                }).catch(() => fallbackCopy(text));
            } else {
                fallbackCopy(text);
            }
        }

        function fallbackCopy(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            showToast('✅ تم نسخ الرقم: ' + text, 'success');
        }

        // ============================================
        // ✅ رفع الملف
        // ============================================
        function handleFileUpload(input, type) {
            const file = input.files[0];
            if (!file) return;

            if (file.size > 5 * 1024 * 1024) {
                showToast('⚠️ حجم الملف كبير جداً (حد أقصى 5MB)', 'warning');
                input.value = '';
                return;
            }

            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                showToast('⚠️ نوع الملف غير مدعوم (JPG, PNG, GIF, WebP فقط)', 'warning');
                input.value = '';
                return;
            }

            receiptFiles[type] = file;

            const fileNameEl = document.getElementById(type + 'FileName');
            if (fileNameEl) {
                fileNameEl.textContent = '📎 ' + file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
                fileNameEl.style.display = 'block';
            }

            showToast('✅ تم رفع الملف بنجاح', 'success');
        }

        // ============================================
        // ✅ إتمام الطلب - النسخة المصححة
        // ============================================
        function placeOrder() {
            loadCart();
            
            if (cart.length === 0) {
                showToast('❌ السلة فارغة', 'error');
                return;
            }

            if (!isLoggedIn) {
                if (confirm('⚠️ يجب تسجيل الدخول لإتمام الطلب. هل تريد التوجه إلى صفحة تسجيل الدخول؟')) {
                    window.location.href = 'login.php?redirect=cart';
                }
                return;
            }

            // ✅ التحقق من رفع الإيصال للدفع الإلكتروني
            if (selectedPayment === 'vodafone' || selectedPayment === 'instapay') {
                const file = receiptFiles[selectedPayment];
                if (!file) {
                    showToast('⚠️ الرجاء رفع صورة إيصال التحويل', 'warning');
                    return;
                }
            }

            const usePoints = document.getElementById('usePoints')?.checked || false;
            const pointsToUse = parseInt(document.getElementById('pointsToUse')?.value) || 0;
            
            if (usePoints) {
                const maxPoints = parseInt(document.getElementById('customerPoints').value) || 0;
                if (pointsToUse > maxPoints) {
                    showToast('❌ نقاط غير كافية', 'error');
                    return;
                }
            }

            const btn = document.getElementById('checkoutBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإتمام...';
            btn.disabled = true;

            // ✅ إذا كان دفع إلكتروني، نستخدم FormData
            if (selectedPayment === 'vodafone' || selectedPayment === 'instapay') {
                const formData = new FormData();
                formData.append('items', JSON.stringify(cart));
                formData.append('customer_id', customerId);
                formData.append('use_points', usePoints ? '1' : '0');
                formData.append('points_to_use', pointsToUse);
                formData.append('payment_method', selectedPayment);
                formData.append('receipt', receiptFiles[selectedPayment]);

                fetch('api/place_order.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        cart = [];
                        saveCart();
                        showToast('✅ ' + result.message, 'success');
                        setTimeout(() => {
                            window.location.href = 'order_success.php?id=' + result.order_id;
                        }, 2000);
                    } else {
                        showToast('❌ ' + (result.message || 'حدث خطأ أثناء إنشاء الطلب'), 'error');
                        btn.innerHTML = '<i class="fas fa-check"></i> إتمام الطلب';
                        btn.disabled = false;
                    }
                })
                .catch((error) => {
                    console.error('Error:', error);
                    showToast('❌ خطأ في الاتصال بالخادم. يرجى المحاولة مرة أخرى.', 'error');
                    btn.innerHTML = '<i class="fas fa-check"></i> إتمام الطلب';
                    btn.disabled = false;
                });
            } else {
                // ✅ الدفع عند الاستلام - استخدام JSON
                const data = {
                    items: cart,
                    customer_id: customerId,
                    use_points: usePoints,
                    points_to_use: pointsToUse,
                    payment_method: selectedPayment
                };

                fetch('api/place_order.php', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        cart = [];
                        saveCart();
                        showToast('✅ ' + result.message, 'success');
                        setTimeout(() => {
                            window.location.href = 'order_success.php?id=' + result.order_id;
                        }, 2000);
                    } else {
                        showToast('❌ ' + (result.message || 'حدث خطأ أثناء إنشاء الطلب'), 'error');
                        btn.innerHTML = '<i class="fas fa-check"></i> إتمام الطلب';
                        btn.disabled = false;
                    }
                })
                .catch((error) => {
                    console.error('Error:', error);
                    showToast('❌ خطأ في الاتصال بالخادم. يرجى المحاولة مرة أخرى.', 'error');
                    btn.innerHTML = '<i class="fas fa-check"></i> إتمام الطلب';
                    btn.disabled = false;
                });
            }
        }

        // ============================================
        // ✅ Toast Notifications
        // ============================================
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
            const colors = { success: '#28a745', error: '#dc3545', warning: '#ffc107', info: '#17a2b8' };
            
            toast.style.cssText = `
                background: #1a1a2e;
                color: #fff;
                padding: 14px 20px;
                border-radius: 10px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.3);
                margin-bottom: 10px;
                border-right: 4px solid ${colors[type]};
                animation: slideUp 0.3s ease;
                display: flex;
                align-items: center;
                gap: 12px;
                font-size: 14px;
                max-width: 380px;
                width: 100%;
                z-index: 9999;
            `;
            
            toast.innerHTML = `
                <span style="font-size:20px;">${icons[type] || 'ℹ️'}</span>
                <span style="flex:1;">${message}</span>
                <button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:rgba(255,255,255,0.6);">✕</button>
            `;
            
            container.appendChild(toast);
            setTimeout(() => {
                toast.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3500);
        }

        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = `
                position: fixed;
                bottom: 20px;
                right: 20px;
                z-index: 9999;
                max-width: 400px;
                width: 100%;
                display: flex;
                flex-direction: column;
                align-items: flex-end;
                gap: 5px;
            `;
            document.body.appendChild(container);
            
            const style = document.createElement('style');
            style.textContent = `
                @keyframes slideUp {
                    from { transform: translateY(20px); opacity: 0; }
                    to { transform: translateY(0); opacity: 1; }
                }
                @keyframes slideOut {
                    from { transform: translateY(0); opacity: 1; }
                    to { transform: translateY(20px); opacity: 0; }
                }
                .store-toast.show { display: flex !important; }
            `;
            document.head.appendChild(style);
            
            return container;
        }

        function escapeHTML(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function loadCustomerPoints() {
            fetch('api/get_points.php')
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const pointsEl = document.getElementById('customerPoints');
                        const displayEl = document.getElementById('customerPointsDisplay');
                        if (pointsEl) pointsEl.value = data.points;
                        if (displayEl) displayEl.textContent = data.points.toLocaleString() + ' نقطة';
                        
                        const pointsInput = document.getElementById('pointsToUse');
                        if (pointsInput) {
                            pointsInput.max = data.points;
                            if (parseInt(pointsInput.value) > data.points) {
                                pointsInput.value = data.points;
                            }
                        }
                    }
                })
                .catch(() => {});
        }

        // ============================================
        // ✅ تهيئة الصفحة
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            updateCartCount();
            renderCart();
            
            if (isLoggedIn) {
                loadCustomerPoints();
            }

            window.addEventListener('storage', function(e) {
                if (e.key === 'store_cart') {
                    renderCart();
                    updateCartCount();
                }
            });
        });
    </script>
<?php include 'footer.php'; ?>
</body>
</html>