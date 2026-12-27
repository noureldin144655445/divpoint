<?php
/**
 * صفحة إتمام الطلب
 * المسار: store/checkout.php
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

// التحقق من تسجيل الدخول
if (!isset($_SESSION['store_customer_id'])) {
    header('Location: login.php?redirect=checkout');
    exit;
}

$customer_id = $_SESSION['store_customer_id'];
$customer_name = $_SESSION['store_customer_name'];

$currency_name = getCurrencySymbol();

// جلب بيانات العميل
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

// جلب إعدادات النقاط
$points_value = 0.10;
$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'points_value'");
$row = $stmt->fetch();
if ($row) {
    $points_value = floatval($row['setting_value']);
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إتمام الطلب - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .checkout-container {
            max-width: 900px;
            margin: 20px auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }
        .checkout-card {
            background: #fff;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            border: 1px solid #e9ecef;
        }
        .checkout-card h3 {
            margin-top: 0;
            padding-bottom: 10px;
            border-bottom: 2px solid #e9ecef;
            color: #1a1a2e;
        }
        .checkout-card .form-group {
            margin-bottom: 15px;
        }
        .checkout-card .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #495057;
            font-size: 14px;
        }
        .checkout-card .form-group input,
        .checkout-card .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }
        .checkout-card .form-group input:focus,
        .checkout-card .form-group textarea:focus {
            border-color: #1a1a2e;
            outline: none;
        }
        .order-summary-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f1f3f5;
            font-size: 14px;
        }
        .order-summary-item .name {
            color: #1a1a2e;
        }
        .order-summary-item .price {
            color: #28a745;
            font-weight: 600;
        }
        .order-total {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 2px solid #e9ecef;
        }
        .order-total .row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            font-size: 15px;
        }
        .order-total .row.grand {
            font-size: 22px;
            font-weight: bold;
            color: #28a745;
            border-top: 2px solid #e9ecef;
            padding-top: 12px;
            margin-top: 5px;
        }
        .points-box {
            background: #fef3c7;
            border-radius: 10px;
            padding: 15px;
            margin: 15px 0;
            border: 1px solid #fcd34d;
        }
        .points-box .points-info {
            color: #92400e;
            font-size: 14px;
        }
        .btn-place-order {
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
        .btn-place-order:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40,167,69,0.3);
        }
        .btn-place-order:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        @media (max-width: 768px) {
            .checkout-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="store-main">
        <div class="checkout-container">
            <!-- ===== معلومات العميل ===== -->
            <div class="checkout-card">
                <h3>👤 معلومات العميل</h3>
                <div style="margin-bottom:15px;">
                    <p><strong>الاسم:</strong> <?php echo htmlspecialchars($customer['name']); ?></p>
                    <p><strong>الهاتف:</strong> <?php echo $customer['phone']; ?></p>
                    <p><strong>النقاط:</strong> ⭐ <?php echo number_format($customer['points']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>📍 عنوان التوصيل</label>
                    <textarea id="deliveryAddress" rows="3" placeholder="أدخل عنوان التوصيل"><?php echo $customer['address'] ?? ''; ?></textarea>
                </div>
                
                <div class="form-group">
                    <label>📝 ملاحظات إضافية</label>
                    <textarea id="orderNotes" rows="2" placeholder="ملاحظات على الطلب..."></textarea>
                </div>
            </div>
            
            <!-- ===== ملخص الطلب ===== -->
            <div class="checkout-card">
                <h3>📋 ملخص الطلب</h3>
                <div id="orderItems">
                    <p style="color:#6c757d;text-align:center;padding:20px;">جاري تحميل المنتجات...</p>
                </div>
                
                <div class="order-total">
                    <div class="row">
                        <span>المجموع الفرعي</span>
                        <span id="subtotal">0.00 <?php echo $currency_name; ?></span>
                    </div>
                    <div class="row">
                        <span>الضريبة (15%)</span>
                        <span id="tax">0.00 <?php echo $currency_name; ?></span>
                    </div>
                    
                    <div class="points-box">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                            <div>
                                <label style="font-weight:600;color:#92400e;cursor:pointer;">
                                    <input type="checkbox" id="usePoints" onchange="togglePoints()">
                                    ⭐ استخدام النقاط للخصم
                                </label>
                            </div>
                            <span style="font-weight:bold;color:#f7971e;">
                                متاح: <?php echo number_format($customer['points']); ?> نقطة
                            </span>
                        </div>
                        <div id="pointsControls" style="display:none;margin-top:10px;">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <label style="font-weight:600;color:#92400e;">عدد النقاط:</label>
                                <input type="number" id="pointsToUse" min="0" max="<?php echo $customer['points']; ?>" 
                                       value="<?php echo min($customer['points'], 100); ?>" 
                                       onchange="updatePoints()" style="width:120px;padding:8px;border:2px solid #e9ecef;border-radius:5px;text-align:center;">
                                <span style="color:#92400e;font-size:13px;">
                                    = <span id="pointsValue">0.00</span> <?php echo $currency_name; ?>
                                </span>
                            </div>
                            <div style="font-size:12px;color:#92400e;margin-top:5px;">
                                ⚠️ كل 10 نقاط = 1.00 <?php echo $currency_name; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row grand">
                        <span>الإجمالي النهائي</span>
                        <span id="total">0.00 <?php echo $currency_name; ?></span>
                    </div>
                </div>
                
                <button class="btn-place-order" onclick="placeOrder()" id="placeOrderBtn">
                    <i class="fas fa-check"></i> تأكيد الطلب
                </button>
            </div>
        </div>
    </div>

    <input type="hidden" id="customerPoints" value="<?php echo $customer['points']; ?>">
    <input type="hidden" id="pointsValueRate" value="<?php echo $points_value; ?>">
    <input type="hidden" id="currency" value="<?php echo $currency_name; ?>">

    <script>
        let cart = [];
        let currency = document.getElementById('currency').value;
        let customerPoints = parseInt(document.getElementById('customerPoints').value) || 0;
        let pointsValueRate = parseFloat(document.getElementById('pointsValueRate').value) || 0.10;

        // ============================================
        // ✅ تحميل السلة
        // ============================================
        function loadCart() {
            const saved = localStorage.getItem('store_cart');
            if (saved) {
                try {
                    cart = JSON.parse(saved);
                    renderOrderSummary();
                } catch (e) {
                    cart = [];
                }
            }
            if (cart.length === 0) {
                document.getElementById('orderItems').innerHTML = `
                    <div style="text-align:center;padding:30px;color:#6c757d;">
                        <i class="fas fa-shopping-basket" style="font-size:48px;display:block;margin-bottom:10px;color:#dee2e6;"></i>
                        <p>السلة فارغة</p>
                        <a href="index.php" class="btn btn-primary btn-sm" style="display:inline-block;width:auto;margin-top:10px;">تسوق الآن</a>
                    </div>
                `;
                document.getElementById('placeOrderBtn').disabled = true;
            }
        }

        // ============================================
        // ✅ عرض ملخص الطلب
        // ============================================
        function renderOrderSummary() {
            const container = document.getElementById('orderItems');
            if (cart.length === 0) {
                container.innerHTML = `
                    <div style="text-align:center;padding:30px;color:#6c757d;">
                        <i class="fas fa-shopping-basket" style="font-size:48px;display:block;margin-bottom:10px;color:#dee2e6;"></i>
                        <p>السلة فارغة</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = cart.map(item => `
                <div class="order-summary-item">
                    <span class="name">${item.name} × ${item.quantity}</span>
                    <span class="price">${(item.price * item.quantity).toFixed(2)} ${currency}</span>
                </div>
            `).join('');

            updateTotals();
        }

        // ============================================
        // ✅ تحديث الإجماليات
        // ============================================
        function updateTotals() {
            const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
            const tax = subtotal * 0.15;
            let total = subtotal + tax;

            const usePoints = document.getElementById('usePoints')?.checked || false;
            if (usePoints) {
                const points = parseInt(document.getElementById('pointsToUse')?.value) || 0;
                const discount = points * pointsValueRate;
                total = Math.max(0, total - discount);
                document.getElementById('pointsValue').textContent = discount.toFixed(2);
            }

            document.getElementById('subtotal').textContent = subtotal.toFixed(2) + ' ' + currency;
            document.getElementById('tax').textContent = tax.toFixed(2) + ' ' + currency;
            document.getElementById('total').textContent = total.toFixed(2) + ' ' + currency;
        }

        // ============================================
        // ✅ تفعيل/إلغاء النقاط
        // ============================================
        function togglePoints() {
            const checked = document.getElementById('usePoints').checked;
            document.getElementById('pointsControls').style.display = checked ? 'block' : 'none';
            updateTotals();
        }

        function updatePoints() {
            const input = document.getElementById('pointsToUse');
            let points = parseInt(input.value) || 0;
            
            if (points > customerPoints) {
                points = customerPoints;
                input.value = points;
            }
            if (points < 0) {
                points = 0;
                input.value = 0;
            }
            
            updateTotals();
        }

        // ============================================
        // ✅ إتمام الطلب
        // ============================================
        function placeOrder() {
            if (cart.length === 0) {
                showToast('❌ السلة فارغة', 'error');
                return;
            }

            const address = document.getElementById('deliveryAddress').value.trim();
            if (!address) {
                showToast('❌ الرجاء إدخال عنوان التوصيل', 'error');
                document.getElementById('deliveryAddress').focus();
                return;
            }

            const usePoints = document.getElementById('usePoints')?.checked || false;
            const pointsToUse = parseInt(document.getElementById('pointsToUse')?.value) || 0;
            
            if (usePoints && pointsToUse > customerPoints) {
                showToast('❌ نقاط غير كافية', 'error');
                return;
            }

            const data = {
                items: cart,
                customer_id: <?php echo $customer_id; ?>,
                use_points: usePoints,
                points_to_use: pointsToUse,
                address: address,
                notes: document.getElementById('orderNotes').value.trim()
            };

            const btn = document.getElementById('placeOrderBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإتمام...';
            btn.disabled = true;

            fetch('api/place_order.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    cart = [];
                    localStorage.removeItem('store_cart');
                    showToast('✅ ' + result.message, 'success');
                    setTimeout(() => {
                        window.location.href = 'order_success.php?id=' + result.order_id;
                    }, 1500);
                } else {
                    showToast('❌ ' + result.message, 'error');
                    btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
                    btn.disabled = false;
                }
            })
            .catch(() => {
                showToast('❌ خطأ في الاتصال بالخادم', 'error');
                btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
                btn.disabled = false;
            });
        }

        // ============================================
        // ✅ Toast Notifications
        // ============================================
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            toast.className = 'store-toast show ' + type;
            const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
            toast.innerHTML = `
                <span style="font-size:20px;">${icons[type] || 'ℹ️'}</span>
                <span style="flex:1;">${message}</span>
                <button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:rgba(255,255,255,0.6);">✕</button>
            `;
            container.appendChild(toast);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;max-width:380px;width:100%;';
            document.body.appendChild(container);
            return container;
        }

        // ============================================
        // ✅ تهيئة الصفحة
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            loadCart();
        });
    </script>
<?php include 'footer.php'; ?>
</body>
</html>