/**
 * دوال إدارة المنتجات
 * المسار: assets/js/products.js
 */

// ===== تهيئة صفحة المنتجات =====
function initProducts() {
    setupProductSearch();
    setupProductForm();
}

// ===== البحث عن المنتجات =====
function setupProductSearch() {
    const searchInput = document.getElementById('searchProduct');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterProducts(this.value);
        });
    }
}

function filterProducts(query) {
    const rows = document.querySelectorAll('#productsTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال المنتج =====
function openProductModal(action, id = null) {
    const modal = document.getElementById('productModal');
    const title = document.getElementById('modalTitle');
    const form = document.getElementById('productForm');

    if (action === 'add') {
        title.innerHTML = '<i class="fas fa-plus"></i> إضافة منتج جديد';
        form.action = 'products.php?action=add';
        document.getElementById('productId').value = '';
        document.getElementById('productName').value = '';
        document.getElementById('productSku').value = '';
        document.getElementById('productPrice').value = '';
        document.getElementById('productCost').value = '';
        document.getElementById('productQuantity').value = '';
        document.getElementById('productMinQuantity').value = '5';
        document.getElementById('productCategory').value = '';
        document.getElementById('productBarcode').value = '';
        openModal('productModal');
    } else if (action === 'edit' && id) {
        title.innerHTML = '<i class="fas fa-edit"></i> تعديل المنتج';
        form.action = 'products.php?action=edit&id=' + id;

        fetch('ajax/get_product.php?id=' + id)
            .then(response => response.json())
            .then(data => {
                document.getElementById('productId').value = data.id;
                document.getElementById('productName').value = data.name;
                document.getElementById('productSku').value = data.sku;
                document.getElementById('productPrice').value = data.price;
                document.getElementById('productCost').value = data.cost;
                document.getElementById('productQuantity').value = data.quantity;
                document.getElementById('productMinQuantity').value = data.min_quantity || 5;
                document.getElementById('productCategory').value = data.category;
                document.getElementById('productBarcode').value = data.barcode;
                openModal('productModal');
            })
            .catch(() => showToast('❌ خطأ في جلب بيانات المنتج', 'error'));
    }
}

// ===== حذف منتج =====
function deleteProduct(id) {
    if (confirm('هل أنت متأكد من حذف هذا المنتج؟')) {
        window.location.href = 'products.php?action=delete&id=' + id;
    }
}

// ===== تهيئة نموذج المنتج =====
function setupProductForm() {
    const form = document.getElementById('productForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const name = document.getElementById('productName').value.trim();
            const price = parseFloat(document.getElementById('productPrice').value);
            const quantity = parseInt(document.getElementById('productQuantity').value);

            if (!name) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال اسم المنتج', 'error');
                return;
            }

            if (isNaN(price) || price <= 0) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال سعر صحيح', 'error');
                return;
            }

            if (isNaN(quantity) || quantity < 0) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال كمية صحيحة', 'error');
                return;
            }
        });
    }
}

// ===== توليد SKU تلقائي =====
function generateSKU() {
    const prefix = document.getElementById('productCategory').value || 'PRD';
    const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
    document.getElementById('productSku').value = prefix.toUpperCase() + '-' + random;
}

// ===== توليد باركود تلقائي =====
function generateBarcode() {
    const random = Math.floor(Math.random() * 1000000).toString().padStart(6, '0');
    document.getElementById('productBarcode').value = 'BAR-' + random;
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('productsTable')) {
        initProducts();
    }
});