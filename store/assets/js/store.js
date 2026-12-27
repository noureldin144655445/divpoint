/**
 * دوال المتجر الإلكتروني
 * المسار: store/assets/js/store.js
 */

// ============================================
// ✅ متغيرات عامة
// ============================================
let cart = [];
let currency = 'جنيه مصري';
let currentSlide = 0;
let slideInterval = null;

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
        // حفظ العدد في الكوكيز للاستخدام في السيرفر
        document.cookie = 'cart_count=' + count + '; path=/';
        return count;
    } catch(e) {
        console.log('Error updating cart count:', e);
        return 0;
    }
}

// ============================================
// ✅ تحميل السلة من localStorage
// ============================================
function loadCart() {
    const saved = localStorage.getItem('store_cart');
    if (saved) {
        try {
            cart = JSON.parse(saved);
        } catch (e) {
            cart = [];
            localStorage.removeItem('store_cart');
        }
    } else {
        cart = [];
    }
    updateCartCount();
    return cart;
}

// ============================================
// ✅ حفظ السلة في localStorage
// ============================================
function saveCart() {
    localStorage.setItem('store_cart', JSON.stringify(cart));
    updateCartCount();
    updateCartUI();
}

// ============================================
// ✅ تحديث واجهة السلة (عدد العناصر)
// ============================================
function updateCartUI() {
    const countEl = document.getElementById('cartCount');
    if (countEl) {
        const total = cart.reduce((sum, item) => sum + (item.quantity || 0), 0);
        countEl.textContent = total;
    }
}

// ============================================
// ✅ التحقق من تسجيل الدخول عبر API
// ============================================
function checkLoginStatus(callback) {
    fetch('api/check_session.php')
        .then(response => response.json())
        .then(data => {
            if (data.logged_in) {
                isLoggedIn = true;
                isStaff = data.is_staff || false;
                customerId = data.customer_id || data.user_id;
                customerName = data.customer_name || data.user_name;
            } else {
                isLoggedIn = false;
                isStaff = false;
                customerId = 0;
                customerName = '';
            }
            if (typeof callback === 'function') {
                callback(data);
            }
        })
        .catch(() => {
            if (typeof callback === 'function') {
                callback({ logged_in: isLoggedIn, is_staff: isStaff });
            }
        });
}

// ============================================
// ✅ إضافة منتج للسلة
// ============================================
function addToCart(productId, productName, price) {
    // ✅ التحقق من صحة البيانات
    if (!productId || !productName || !price) {
        showToast('⚠️ بيانات المنتج غير صالحة', 'warning');
        return;
    }

    // ✅ التحقق من تسجيل الدخول
    const isLoggedIn = typeof isLoggedIn !== 'undefined' ? isLoggedIn : false;
    if (!isLoggedIn) {
        if (confirm('⚠️ يجب تسجيل الدخول أولاً للشراء. هل تريد التوجه إلى صفحة تسجيل الدخول؟')) {
            window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.pathname);
        }
        return;
    }

    // ✅ التحقق من الكمية المتوفرة
    fetch('api/get_product_stock.php?id=' + productId)
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                showToast('⚠️ ' + (data.message || 'لا يمكن التحقق من كمية المنتج'), 'warning');
                return;
            }

            const availableQuantity = parseInt(data.quantity) || 0;
            
            if (availableQuantity <= 0) {
                showToast('⚠️ هذا المنتج غير متوفر حالياً (الكمية: 0)', 'warning');
                return;
            }

            // البحث عن المنتج في السلة
            const existingItem = cart.find(item => item.id === productId);
            const currentQuantity = existingItem ? existingItem.quantity : 0;

            if (currentQuantity + 1 > availableQuantity) {
                showToast('⚠️ الكمية المتوفرة ' + availableQuantity + ' فقط، لا يمكن إضافة المزيد', 'warning');
                return;
            }

            // ✅ إضافة المنتج للسلة
            if (existingItem) {
                existingItem.quantity++;
                existingItem.subtotal = Math.round((existingItem.price * existingItem.quantity) * 100) / 100;
            } else {
                cart.push({
                    id: productId,
                    name: productName,
                    price: parseFloat(price),
                    quantity: 1,
                    subtotal: parseFloat(price)
                });
            }

            saveCart();
            showToast('✅ تم إضافة ' + productName + ' للسلة', 'success');
            updateAddButton(productId, true);

        })
        .catch(error => {
            console.error('❌ خطأ في جلب الكمية:', error);
            // في حالة فشل الاتصال، نضيف المنتج مع تحذير
            const existingItem = cart.find(item => item.id === productId);
            if (existingItem) {
                existingItem.quantity++;
                existingItem.subtotal = Math.round((existingItem.price * existingItem.quantity) * 100) / 100;
            } else {
                cart.push({
                    id: productId,
                    name: productName,
                    price: parseFloat(price),
                    quantity: 1,
                    subtotal: parseFloat(price)
                });
            }
            saveCart();
            showToast('✅ تم إضافة ' + productName + ' للسلة (⚠️ لم يتم التحقق من الكمية)', 'warning');
        });
}

// ============================================
// ✅ تحديث زر الإضافة بعد الإضافة
// ============================================
function updateAddButton(productId, added) {
    const cards = document.querySelectorAll('.product-card');
    cards.forEach(card => {
        const id = parseInt(card.dataset.id);
        if (id === productId) {
            const btn = card.querySelector('.add-to-cart');
            if (btn && added) {
                const originalHTML = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> تم الإضافة';
                btn.style.background = '#28a745';
                btn.style.borderColor = '#28a745';
                btn.disabled = true;
                setTimeout(() => {
                    btn.innerHTML = originalHTML;
                    btn.style.background = '';
                    btn.style.borderColor = '';
                    btn.disabled = false;
                }, 2000);
            }
        }
    });
}

// ============================================
// ✅ عرض السلة في صفحة السلة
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
        const summary = document.getElementById('cartSummary');
        if (summary) summary.style.display = 'none';
        return;
    }

    const summary = document.getElementById('cartSummary');
    if (summary) summary.style.display = 'block';

    container.innerHTML = cart.map((item, index) => `
        <div class="cart-item">
            <div class="cart-item-info">
                <span class="item-name">${escapeHTML(item.name)}</span>
                <span class="item-price">${Number(item.price).toFixed(2)} ${currency}</span>
            </div>
            <div class="cart-item-qty">
                <button onclick="updateQuantity(${index}, -1)" title="تقليل الكمية">−</button>
                <span>${item.quantity}</span>
                <button onclick="updateQuantity(${index}, 1)" title="زيادة الكمية">+</button>
            </div>
            <div class="cart-item-total">
                ${Number(item.price * item.quantity).toFixed(2)} ${currency}
            </div>
            <button class="btn btn-danger btn-sm" onclick="removeItem(${index})" title="حذف">✕</button>
        </div>
    `).join('');

    updateTotal();
}

// ============================================
// ✅ تحديث كمية منتج في السلة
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

    // ✅ التحقق من الكمية المتوفرة
    const productId = cart[index].id;
    fetch('api/get_product_stock.php?id=' + productId)
        .then(r => r.json())
        .then(data => {
            if (data.success && data.quantity >= newQty) {
                cart[index].quantity = newQty;
                cart[index].subtotal = Math.round((cart[index].price * cart[index].quantity) * 100) / 100;
                saveCart();
                renderCart();
            } else {
                showToast('⚠️ الكمية المتوفرة ' + (data.quantity || 0) + ' فقط', 'warning');
            }
        })
        .catch(() => {
            // في حالة فشل الاتصال، نسمح بالتحديث
            cart[index].quantity = newQty;
            cart[index].subtotal = Math.round((cart[index].price * cart[index].quantity) * 100) / 100;
            saveCart();
            renderCart();
        });
}

// ============================================
// ✅ حذف منتج من السلة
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
// ✅ إفراغ السلة بالكامل
// ============================================
function clearCart() {
    if (cart.length === 0) return;
    if (confirm('هل تريد إفراغ السلة بالكامل؟')) {
        cart = [];
        saveCart();
        renderCart();
        showToast('🗑️ تم إفراغ السلة', 'info');
    }
}

// ============================================
// ✅ تحديث الإجماليات
// ============================================
function updateTotal() {
    loadCart();
    const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    const tax = subtotal * 0.15;
    let total = subtotal + tax;

    // ✅ خصم النقاط (إذا كان مفعلاً)
    const usePoints = document.getElementById('usePoints');
    if (usePoints && usePoints.checked) {
        const pointsInput = document.getElementById('pointsToUse');
        const points = parseInt(pointsInput?.value) || 0;
        const pointsValue = parseFloat(document.getElementById('pointsValueRate')?.value) || 0.10;
        const discount = points * pointsValue;
        total = Math.max(0, total - discount);
        
        const pointsValueEl = document.getElementById('pointsValue');
        if (pointsValueEl) {
            pointsValueEl.textContent = discount.toFixed(2) + ' ' + currency;
        }
    }

    // ✅ تحديث العناصر في الصفحة
    const subtotalEl = document.getElementById('subtotal');
    const taxEl = document.getElementById('tax');
    const totalEl = document.getElementById('total');
    
    if (subtotalEl) subtotalEl.textContent = subtotal.toFixed(2) + ' ' + currency;
    if (taxEl) taxEl.textContent = tax.toFixed(2) + ' ' + currency;
    if (totalEl) totalEl.textContent = total.toFixed(2) + ' ' + currency;
}

// ============================================
// ✅ تفعيل/إلغاء النقاط في السلة
// ============================================
function togglePoints() {
    const checked = document.getElementById('usePoints')?.checked || false;
    const controls = document.getElementById('pointsControls');
    if (controls) {
        controls.style.display = checked ? 'block' : 'none';
    }
    updateTotal();
}

function updatePoints() {
    const input = document.getElementById('pointsToUse');
    if (!input) return;
    
    const maxPoints = parseInt(document.getElementById('customerPoints')?.value) || 0;
    let points = parseInt(input.value) || 0;
    
    if (points > maxPoints) {
        points = maxPoints;
        input.value = points;
    }
    if (points < 0) {
        points = 0;
        input.value = 0;
    }
    
    updateTotal();
}

// ============================================
// ✅ إتمام الطلب (من صفحة السلة)
// ============================================
function placeOrder() {
    loadCart();
    
    if (cart.length === 0) {
        showToast('❌ السلة فارغة', 'error');
        return;
    }

    // ✅ التحقق من تسجيل الدخول
    const isLoggedIn = typeof isLoggedIn !== 'undefined' ? isLoggedIn : false;
    if (!isLoggedIn) {
        if (confirm('⚠️ يجب تسجيل الدخول لإتمام الطلب. هل تريد التوجه إلى صفحة تسجيل الدخول؟')) {
            window.location.href = 'login.php?redirect=cart';
        }
        return;
    }

    const usePoints = document.getElementById('usePoints')?.checked || false;
    const pointsToUse = parseInt(document.getElementById('pointsToUse')?.value) || 0;
    
    // ✅ التحقق من النقاط
    if (usePoints) {
        const maxPoints = parseInt(document.getElementById('customerPoints')?.value) || 0;
        if (pointsToUse > maxPoints) {
            showToast('❌ نقاط غير كافية', 'error');
            return;
        }
    }

    const data = {
        items: cart,
        customer_id: parseInt(document.getElementById('customerId')?.value) || 0,
        use_points: usePoints,
        points_to_use: pointsToUse
    };

    const btn = document.getElementById('placeOrderBtn');
    if (btn) {
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإتمام...';
        btn.disabled = true;
    }

    fetch('api/place_order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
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
            }, 1500);
        } else {
            showToast('❌ ' + result.message, 'error');
            if (btn) {
                btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
                btn.disabled = false;
            }
        }
    })
    .catch(() => {
        showToast('❌ خطأ في الاتصال بالخادم', 'error');
        if (btn) {
            btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
            btn.disabled = false;
        }
    });
}

// ============================================
// ✅ إتمام الطلب (من صفحة الدفع)
// ============================================
function placeOrderFromCheckout() {
    loadCart();
    
    if (cart.length === 0) {
        showToast('❌ السلة فارغة', 'error');
        return;
    }

    const address = document.getElementById('deliveryAddress')?.value.trim() || '';
    if (!address) {
        showToast('❌ الرجاء إدخال عنوان التوصيل', 'error');
        if (document.getElementById('deliveryAddress')) {
            document.getElementById('deliveryAddress').focus();
        }
        return;
    }

    const usePoints = document.getElementById('usePoints')?.checked || false;
    const pointsToUse = parseInt(document.getElementById('pointsToUse')?.value) || 0;
    
    if (usePoints) {
        const maxPoints = parseInt(document.getElementById('customerPoints')?.value) || 0;
        if (pointsToUse > maxPoints) {
            showToast('❌ نقاط غير كافية', 'error');
            return;
        }
    }

    const data = {
        items: cart,
        customer_id: parseInt(document.getElementById('customerId')?.value) || 0,
        use_points: usePoints,
        points_to_use: pointsToUse,
        address: address,
        notes: document.getElementById('orderNotes')?.value || ''
    };

    const btn = document.getElementById('placeOrderBtn');
    if (btn) {
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإتمام...';
        btn.disabled = true;
    }

    fetch('api/place_order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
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
            }, 1500);
        } else {
            showToast('❌ ' + result.message, 'error');
            if (btn) {
                btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
                btn.disabled = false;
            }
        }
    })
    .catch(() => {
        showToast('❌ خطأ في الاتصال بالخادم', 'error');
        if (btn) {
            btn.innerHTML = '<i class="fas fa-check"></i> تأكيد الطلب';
            btn.disabled = false;
        }
    });
}

// ============================================
// ✅ جلب نقاط العميل
// ============================================
function loadCustomerPoints() {
    fetch('api/get_points.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const pointsEl = document.getElementById('customerPoints');
                const pointsDisplayEl = document.getElementById('customerPointsDisplay');
                const customerPointsDisplay2 = document.getElementById('customerPointsDisplay2');
                
                if (pointsEl) pointsEl.value = data.points;
                if (pointsDisplayEl) pointsDisplayEl.textContent = '⭐ ' + data.points.toLocaleString();
                if (customerPointsDisplay2) customerPointsDisplay2.textContent = data.points.toLocaleString();
                
                // تحديث max للنقاط
                const pointsInput = document.getElementById('pointsToUse');
                if (pointsInput) {
                    pointsInput.max = data.points;
                }
            }
        })
        .catch(() => {
            console.log('⚠️ فشل جلب نقاط العميل');
        });
}

// ============================================
// ✅ جلب المنتجات حسب القسم
// ============================================
function filterByCategory(categoryId) {
    const grid = document.getElementById('productsGrid');
    if (!grid) return;

    grid.innerHTML = '<div class="loading-spinner" style="text-align:center;padding:40px;"><i class="fas fa-spinner fa-spin fa-2x"></i></div>';

    fetch('api/get_products.php?category_id=' + categoryId)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.products.length > 0) {
                renderProducts(data.products);
                const count = document.getElementById('productsCount');
                if (count) count.textContent = data.total + ' منتج';
            } else {
                grid.innerHTML = `
                    <div class="no-products" style="grid-column:1/-1;">
                        <i class="fas fa-box-open"></i>
                        <p>لا توجد منتجات في هذا القسم</p>
                    </div>
                `;
            }
        })
        .catch(() => {
            grid.innerHTML = `
                <div class="no-products" style="grid-column:1/-1;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p>حدث خطأ في تحميل المنتجات</p>
                </div>
            `;
        });
}

// ============================================
// ✅ عرض المنتجات في الشبكة
// ============================================
function renderProducts(products) {
    const grid = document.getElementById('productsGrid');
    if (!grid) return;

    grid.innerHTML = products.map(p => `
        <div class="product-card" data-id="${p.id}">
            <div class="product-image">
                <img src="../assets/images/products/${p.image || 'default.jpg'}" 
                     alt="${escapeHTML(p.name)}"
                     onerror="this.src='../assets/images/default-product.jpg'">
                ${p.quantity <= 5 && p.quantity > 0 ? `<span class="stock-badge low">⚠️ متبقي ${p.quantity}</span>` : ''}
            </div>
            <div class="product-info">
                <h4>${escapeHTML(p.name)}</h4>
                <span class="product-category">${escapeHTML(p.category_name || 'عام')}</span>
                <div class="product-price">
                    ${Number(p.price).toFixed(2)} ${currency}
                </div>
                <div class="product-stock">
                    <span class="${p.quantity > 0 ? 'in-stock' : 'out-of-stock'}">
                        ${p.quantity > 0 ? '✅ متوفر (' + p.quantity + ')' : '❌ غير متوفر'}
                    </span>
                </div>
                ${p.quantity > 0 ? `
                    <button class="btn btn-primary btn-sm add-to-cart" 
                            onclick="addToCart(${p.id}, '${escapeHTML(p.name)}', ${p.price})">
                        <i class="fas fa-plus"></i> إضافة للسلة
                    </button>
                ` : `
                    <button class="btn btn-secondary btn-sm" disabled>غير متوفر</button>
                `}
            </div>
        </div>
    `).join('');
}

// ============================================
// ✅ البحث عن المنتجات
// ============================================
function searchProducts(query) {
    if (!query || query.trim().length < 2) {
        showToast('⚠️ أدخل حرفين على الأقل للبحث', 'warning');
        return;
    }
    window.location.href = 'index.php?search=' + encodeURIComponent(query.trim());
}

// ============================================
// ✅ تتبع الطلب
// ============================================
function trackOrder() {
    const phone = document.getElementById('trackPhone');
    if (!phone) return;
    
    const phoneValue = phone.value.trim();
    if (!phoneValue) {
        showToast('❌ الرجاء إدخال رقم الهاتف', 'error');
        phone.focus();
        return;
    }
    window.location.href = 'track_order.php?phone=' + encodeURIComponent(phoneValue);
}

// ============================================
// ✅ سلايد شو
// ============================================
function initSlider() {
    const slides = document.querySelectorAll('.slider-slide');
    const dots = document.querySelectorAll('.slider-dots .dot');
    
    if (slides.length === 0) return;
    
    // إخفاء جميع الشرائح
    slides.forEach(s => s.style.display = 'none');
    slides[0].style.display = 'flex';
    dots.forEach((d, i) => {
        d.classList.toggle('active', i === 0);
    });
    
    currentSlide = 0;
    startSlider();
}

function changeSlide(direction) {
    const slides = document.querySelectorAll('.slider-slide');
    const dots = document.querySelectorAll('.slider-dots .dot');
    
    if (slides.length === 0) return;
    
    slides.forEach(s => s.style.display = 'none');
    dots.forEach(d => d.classList.remove('active'));
    
    currentSlide = (currentSlide + direction + slides.length) % slides.length;
    
    slides[currentSlide].style.display = 'flex';
    dots[currentSlide].classList.add('active');
    
    resetSliderTimer();
}

function goToSlide(index) {
    const slides = document.querySelectorAll('.slider-slide');
    const dots = document.querySelectorAll('.slider-dots .dot');
    
    if (slides.length === 0 || index < 0 || index >= slides.length) return;
    
    slides.forEach(s => s.style.display = 'none');
    dots.forEach(d => d.classList.remove('active'));
    
    currentSlide = index;
    slides[currentSlide].style.display = 'flex';
    dots[currentSlide].classList.add('active');
    
    resetSliderTimer();
}

function startSlider() {
    if (slideInterval) clearInterval(slideInterval);
    slideInterval = setInterval(() => {
        changeSlide(1);
    }, 5000);
}

function resetSliderTimer() {
    if (slideInterval) clearInterval(slideInterval);
    startSlider();
}

// ============================================
// ✅ نسخ الكود
// ============================================
function copyCode() {
    const codeElement = document.getElementById('generatedCode');
    if (!codeElement) return;
    
    let codeText = codeElement.textContent.trim();
    codeText = codeText.replace('👆 انقر لنسخ الكود', '').trim();
    
    if (navigator.clipboard) {
        navigator.clipboard.writeText(codeText)
            .then(() => showToast('✅ تم نسخ الكود: ' + codeText, 'success'))
            .catch(() => fallbackCopy(codeText));
    } else {
        fallbackCopy(codeText);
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
    showToast('✅ تم نسخ الكود: ' + text, 'success');
}

// ============================================
// ✅ عرض الإشعارات (Toast)
// ============================================
function showToast(message, type = 'success', duration = 3500) {
    const container = document.getElementById('toast-container') || createToastContainer();
    const toast = document.createElement('div');
    
    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    const colors = { success: '#28a745', error: '#dc3545', warning: '#ffc107', info: '#17a2b8' };
    
    toast.className = 'store-toast show ' + type;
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
        <button onclick="this.parentElement.remove()" 
                style="background:none;border:none;font-size:18px;cursor:pointer;color:rgba(255,255,255,0.6);padding:0 5px;">
            ✕
        </button>
    `;
    
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, duration);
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
    
    // إضافة أنماط CSS للحركات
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
        .store-toast.show {
            display: flex !important;
        }
    `;
    document.head.appendChild(style);
    
    return container;
}

// ============================================
// ✅ دالة حماية من XSS
// ============================================
function escapeHTML(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// ============================================
// ✅ تحديث عداد السلة عند تحميل الصفحة
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // ✅ تحميل السلة
    loadCart();
    
    // ✅ تحديث العملة من الصفحة
    const currencyEl = document.getElementById('currency');
    if (currencyEl) {
        currency = currencyEl.value || 'جنيه مصري';
    }

    // ✅ تهيئة السلايد شو
    initSlider();

    // ✅ إضافة مستمعي الأحداث للبحث السريع
    const quickSearch = document.getElementById('quickSearch');
    if (quickSearch) {
        quickSearch.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchProducts(this.value);
            }
        });
    }

    // ✅ إضافة مستمعي الأحداث لتتبع الطلب
    const trackPhone = document.getElementById('trackPhone');
    if (trackPhone) {
        trackPhone.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                trackOrder();
            }
        });
    }

    // ✅ جلب نقاط العميل (إذا كان مسجل الدخول)
    const isLoggedIn = typeof isLoggedIn !== 'undefined' ? isLoggedIn : false;
    if (isLoggedIn) {
        loadCustomerPoints();
    }

    // ✅ تهيئة النقاط في صفحة السلة
    const usePointsCheckbox = document.getElementById('usePoints');
    if (usePointsCheckbox) {
        usePointsCheckbox.addEventListener('change', togglePoints);
    }

    const pointsInput = document.getElementById('pointsToUse');
    if (pointsInput) {
        pointsInput.addEventListener('input', updatePoints);
    }

    // ✅ الاستماع لتغييرات localStorage من نوافذ أخرى
    window.addEventListener('storage', function(e) {
        if (e.key === 'store_cart') {
            loadCart();
            if (typeof renderCart === 'function') {
                renderCart();
            }
        }
    });

    console.log('✅ المتجر الإلكتروني جاهز');
});

// ============================================
// ✅ دوال إضافية للتوافق مع الصفحات المختلفة
// ============================================

// ✅ تحديث زر الإضافة بعد الإضافة (نسخة احتياطية)
function updateAddButton(productId, added) {
    const cards = document.querySelectorAll('.product-card');
    cards.forEach(card => {
        const id = parseInt(card.dataset.id);
        if (id === productId) {
            const btn = card.querySelector('.add-to-cart');
            if (btn && added) {
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> تم الإضافة';
                btn.style.background = '#28a745';
                btn.style.borderColor = '#28a745';
                btn.disabled = true;
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.style.background = '';
                    btn.style.borderColor = '';
                    btn.disabled = false;
                }, 2000);
            }
        }
    });
}

// ✅ جلب منتجات حسب القسم (نسخة احتياطية)
function loadCategoryProducts(categoryId) {
    const grid = document.getElementById('productsGrid');
    if (!grid) return;

    grid.innerHTML = '<div class="loading" style="text-align:center;padding:40px;">⏳ جاري التحميل...</div>';

    fetch('api/get_products.php?category_id=' + categoryId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderProducts(data.products);
            } else {
                grid.innerHTML = `
                    <div class="no-products" style="grid-column:1/-1;">
                        <i class="fas fa-box-open"></i>
                        <p>لا توجد منتجات في هذا القسم</p>
                    </div>
                `;
            }
        })
        .catch(() => {
            grid.innerHTML = `
                <div class="no-products" style="grid-column:1/-1;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p>حدث خطأ في تحميل المنتجات</p>
                </div>
            `;
        });
}

// ✅ عرض المنتجات حسب القسم مع تحديث العدد
function filterByCategory(categoryId) {
    // تحديث التبويبات النشطة
    document.querySelectorAll('.category-tab').forEach(tab => {
        tab.classList.toggle('active', parseInt(tab.dataset.category) === categoryId);
    });
    
    loadCategoryProducts(categoryId);
}

// ✅ تصدير الدوال للاستخدام العالمي
window.addToCart = addToCart;
window.updateQuantity = updateQuantity;
window.removeItem = removeItem;
window.clearCart = clearCart;
window.placeOrder = placeOrder;
window.placeOrderFromCheckout = placeOrderFromCheckout;
window.togglePoints = togglePoints;
window.updatePoints = updatePoints;
window.searchProducts = searchProducts;
window.trackOrder = trackOrder;
window.filterByCategory = filterByCategory;
window.changeSlide = changeSlide;
window.goToSlide = goToSlide;
window.copyCode = copyCode;
window.showToast = showToast;
window.loadCustomerPoints = loadCustomerPoints;
window.renderCart = renderCart;
window.updateTotal = updateTotal;
window.loadCart = loadCart;
window.saveCart = saveCart;
window.updateCartCount = updateCartCount;

console.log('✅ store.js loaded successfully');