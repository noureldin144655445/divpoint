/**
 * دوال نقطة البيع (POS)
 * المسار: assets/js/pos.js
 * ✅ التحقق من الكمية قبل الإضافة إلى السلة
 */

// ============================================
// ✅ استقبال المتغيرات من PHP
// ============================================
let currency = window.posVars?.currency || 'جنيه مصري';
let pointsEnabled = window.posVars?.points_enabled || false;
let pointsValue = window.posVars?.points_value || 0.10;
let minPointsRedeem = window.posVars?.min_points_redeem || 10;
let maxPointsDiscount = window.posVars?.max_points_discount || 50;

// ============================================
// ✅ متغيرات النظام
// ============================================
let cart = [];
let taxRate = 0.15;
let taxEnabled = false;
let selectedCustomerId = null;
let selectedCustomerName = '';
let verifiedPointsCode = null;
let verifiedPointsAmount = 0;
let verifiedCustomerId = null;
let verificationId = null;
let isPointsLocked = false;
let customerPoints = 0;

// ============================================
// ✅ دوال العميل
// ============================================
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
    if (!el) return;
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
    
    if (icon) icon.textContent = icons[type] || 'ℹ️';
    if (text) text.textContent = message;
    
    if (type === 'success' || type === 'error' || type === 'warning') {
        clearTimeout(window.codeStatusTimeout);
        window.codeStatusTimeout = setTimeout(() => {
            el.classList.remove('show');
        }, 5000);
    }
}

// ============================================
// ✅ دوال الأقسام والمنتجات
// ============================================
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
// ✅ دوال السلة - المعدلة لحل مشكلة الكمية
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
    if (count) count.textContent = totalItems;
    if (cart.length === 0) {
        resetPointsCode();
        if (container) container.innerHTML = '<div class="cart-empty"><i class="fas fa-shopping-basket"></i><p>السلة فارغة</p></div>';
        updateTotals();
        return;
    }
    if (container) {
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
    }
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

// ============================================
// ✅ دوال النقاط
// ============================================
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

// ============================================
// ✅ دوال العملاء
// ============================================
function searchCustomers(query) {
    const results = document.getElementById('customerResults');
    const t = query.trim();
    if (t.length < 2) {
        if (results) { results.innerHTML = ''; results.classList.remove('active'); }
        return;
    }
    fetch('ajax/search_customers.php?q=' + encodeURIComponent(t))
        .then(r => r.json())
        .then(data => {
            if (!results) return;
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
            if (!results) return;
            results.innerHTML = '<div class="result-item" style="color:#6c757d;cursor:default;justify-content:center;">❌ حدث خطأ</div>';
            results.classList.add('active');
        });
}

function selectCustomer(id, name) {
    selectedCustomerId = id;
    selectedCustomerName = name;
    const results = document.getElementById('customerResults');
    if (results) { results.innerHTML = ''; results.classList.remove('active'); }
    document.getElementById('customerSearch').value = '';
    const selected = document.getElementById('selectedCustomer');
    if (selected) {
        selected.classList.add('active');
        document.getElementById('selectedCustomerName').textContent = '👤 ' + name;
    }
    loadCustomerPoints(id);
    
    updatePointsControls();
    
    showToast('✅ تم اختيار العميل: ' + name, 'success');
    
    setTimeout(function() { checkForPendingCode(); }, 500);
}

function clearCustomer() {
    selectedCustomerId = null;
    selectedCustomerName = '';
    const selected = document.getElementById('selectedCustomer');
    if (selected) selected.classList.remove('active');
    document.getElementById('customerPointsDisplay').textContent = '⭐ 0';
    document.getElementById('customerPointsDisplay2').textContent = '0';
    customerPoints = 0;
    resetPointsCode();
    
    updatePointsControls();
    showToast('🗑️ تم إلغاء اختيار العميل', 'info');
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

function openNewCustomer() {
    document.getElementById('newCustomerName').value = '';
    document.getElementById('newCustomerPhone').value = '';
    document.getElementById('newCustomerAddress').value = '';
    const modal = document.getElementById('newCustomerModal');
    if (modal) {
        modal.classList.add('active');
        modal.style.display = 'flex';
    }
}

function closeNewCustomer() {
    const modal = document.getElementById('newCustomerModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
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

// ============================================
// ✅ دوال الحسابات
// ============================================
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

// ============================================
// ✅ دوال المودال
// ============================================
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
    const modal = document.getElementById('paymentModal');
    if (modal) {
        modal.classList.add('active');
        modal.style.display = 'flex';
    }
    updateRemaining();
}

function closePayment() {
    const modal = document.getElementById('paymentModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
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

function updateRemaining() {
    const totalText = document.getElementById('modalTotal').textContent;
    const total = parseFloat(totalText.replace(/[^\d.]/g, '')) || 0;
    const paid = parseFloat(document.getElementById('paidAmount').value) || 0;
    const remaining = Math.round((total - paid) * 100) / 100;
    const el = document.getElementById('modalRemaining');
    if (!el) return;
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

// ============================================
// ✅ دوال الفواتير المعلقة والدفع
// ============================================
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
    if (el) {
        el.style.display = el.style.display === 'none' ? 'block' : 'none';
    }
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

// ============================================
// ✅ دوال الإشعارات
// ============================================
function showToast(message, type) {
    const container = document.getElementById('toast-container') || createToastContainer();
    const toast = document.createElement('div');
    const colors = { success: '#28a745', error: '#dc3545', info: '#4a6cf7', warning: '#ecc94b' };
    toast.style.cssText = 'background:#ffffff;padding:14px 20px;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,0.12);margin-bottom:10px;border-right:5px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:12px;border:1px solid #e9ecef;font-size:14px;font-weight:500;';
    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    toast.innerHTML = '<span style="font-size:20px;">' + (icons[type] || 'ℹ️') + '</span><span style="flex:1;color:#1a1a2e;">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:#6c757d;transition:all 0.2s;">✕</button>';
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

// ============================================
// ✅ تهيئة الصفحة والأحداث
// ============================================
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