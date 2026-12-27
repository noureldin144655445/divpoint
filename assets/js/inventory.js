/**
 * دوال نظام الجرد
 * المسار: assets/js/inventory.js
 */

// ===== تهيئة صفحة الجرد =====
function initInventory() {
    setupInventorySearch();
    setupInventoryForm();
}

// ===== البحث عن المنتجات في الجرد =====
function setupInventorySearch() {
    const searchInput = document.getElementById('searchInventory');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterInventory(this.value);
        });
    }
}

function filterInventory(query) {
    const rows = document.querySelectorAll('#inventoryTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال تعديل الجرد =====
function openInventoryModal(id, name, quantity) {
    document.getElementById('inventoryProductId').value = id;
    document.getElementById('inventoryProductName').textContent = name;
    document.getElementById('inventoryOldQuantity').textContent = quantity;
    document.getElementById('inventoryNewQuantity').value = quantity;
    openModal('inventoryModal');
}

// ===== تحديث الكمية =====
function updateInventory() {
    const productId = document.getElementById('inventoryProductId').value;
    const newQuantity = parseInt(document.getElementById('inventoryNewQuantity').value) || 0;
    const notes = document.getElementById('inventoryNotes').value;

    if (newQuantity < 0) {
        showToast('❌ الكمية لا يمكن أن تكون سالبة', 'error');
        return;
    }

    fetch('ajax/update_inventory.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'product_id=' + productId + '&quantity=' + newQuantity + '&notes=' + encodeURIComponent(notes)
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            showToast('✅ تم تحديث الكمية بنجاح', 'success');
            location.reload();
        } else {
            showToast('❌ ' + result.message, 'error');
        }
    })
    .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
}

// ===== تصدير تقرير الجرد =====
function exportInventory() {
    window.location.href = 'inventory.php?action=export';
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('inventoryTable')) {
        initInventory();
    }
});