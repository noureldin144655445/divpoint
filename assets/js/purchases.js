/**
 * دوال فواتير المشتريات
 * المسار: assets/js/purchases.js
 */

// ===== تهيئة صفحة المشتريات =====
function initPurchases() {
    setupPurchaseSearch();
    setupPurchaseForm();
}

// ===== البحث عن فواتير المشتريات =====
function setupPurchaseSearch() {
    const searchInput = document.getElementById('searchPurchase');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterPurchases(this.value);
        });
    }
}

function filterPurchases(query) {
    const rows = document.querySelectorAll('#purchasesTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال إضافة فاتورة شراء =====
function openPurchaseModal() {
    document.getElementById('purchaseForm').reset();
    document.getElementById('purchaseItems').innerHTML = '';
    document.getElementById('purchaseTotal').textContent = '0.00';
    openModal('purchaseModal');
}

// ===== إضافة منتج لفاتورة الشراء =====
function addPurchaseItem() {
    const productSelect = document.getElementById('purchaseProduct');
    const quantityInput = document.getElementById('purchaseQuantity');
    const priceInput = document.getElementById('purchasePrice');

    const productId = productSelect.value;
    const productName = productSelect.options[productSelect.selectedIndex]?.text || '';
    const quantity = parseInt(quantityInput.value) || 1;
    const price = parseFloat(priceInput.value) || 0;

    if (!productId) {
        showToast('❌ الرجاء اختيار منتج', 'error');
        return;
    }

    if (quantity <= 0) {
        showToast('❌ الرجاء إدخال كمية صحيحة', 'error');
        return;
    }

    if (price <= 0) {
        showToast('❌ الرجاء إدخال سعر صحيح', 'error');
        return;
    }

    const itemsContainer = document.getElementById('purchaseItems');
    const itemRow = document.createElement('div');
    itemRow.className = 'purchase-item';
    itemRow.innerHTML = `
        <input type="hidden" name="products[]" value="${productId}">
        <input type="hidden" name="quantities[]" value="${quantity}">
        <input type="hidden" name="prices[]" value="${price}">
        <span>${productName}</span>
        <span>× ${quantity}</span>
        <span>${price} × ${quantity} = ${(price * quantity).toFixed(2)}</span>
        <button type="button" onclick="removePurchaseItem(this)" class="btn btn-danger btn-sm">✕</button>
    `;
    itemsContainer.appendChild(itemRow);

    updatePurchaseTotal();

    // إعادة تعيين الحقول
    productSelect.value = '';
    quantityInput.value = 1;
    priceInput.value = '';
}

function removePurchaseItem(button) {
    button.parentElement.remove();
    updatePurchaseTotal();
}

function updatePurchaseTotal() {
    const items = document.querySelectorAll('.purchase-item');
    let total = 0;

    items.forEach(item => {
        const priceInputs = item.querySelectorAll('input[name="prices[]"]');
        const qtyInputs = item.querySelectorAll('input[name="quantities[]"]');
        if (priceInputs.length > 0 && qtyInputs.length > 0) {
            const price = parseFloat(priceInputs[0].value) || 0;
            const qty = parseInt(qtyInputs[0].value) || 0;
            total += price * qty;
        }
    });

    document.getElementById('purchaseTotal').textContent = total.toFixed(2);
    document.getElementById('purchaseGrandTotal').value = total.toFixed(2);
}

// ===== حذف فاتورة شراء =====
function deletePurchase(id) {
    if (confirm('هل أنت متأكد من حذف هذه الفاتورة؟')) {
        window.location.href = 'purchases.php?action=delete&id=' + id;
    }
}

// ===== تهيئة نموذج الشراء =====
function setupPurchaseForm() {
    const form = document.getElementById('purchaseForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const items = document.querySelectorAll('.purchase-item');
            if (items.length === 0) {
                e.preventDefault();
                showToast('❌ الرجاء إضافة منتجات للفاتورة', 'error');
                return;
            }
        });
    }
}

// ===== جلب سعر المنتج =====
function getProductPrice() {
    const productId = document.getElementById('purchaseProduct').value;
    if (!productId) return;

    fetch('ajax/get_product_for_purchase.php?id=' + productId)
        .then(response => response.json())
        .then(data => {
            document.getElementById('purchasePrice').value = data.cost || 0;
        })
        .catch(() => {});
}

// ===== طباعة فاتورة الشراء =====
function printPurchase(invoiceNo) {
    window.open('purchases.php?action=print&id=' + invoiceNo, '_blank', 'width=800,height=600');
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('purchasesTable')) {
        initPurchases();
    }
});