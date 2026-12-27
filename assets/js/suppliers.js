/**
 * دوال إدارة الموردين
 * المسار: assets/js/suppliers.js
 */

// ===== تهيئة صفحة الموردين =====
function initSuppliers() {
    setupSupplierSearch();
    setupSupplierForm();
}

// ===== البحث عن الموردين =====
function setupSupplierSearch() {
    const searchInput = document.getElementById('searchSupplier');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterSuppliers(this.value);
        });
    }
}

function filterSuppliers(query) {
    const rows = document.querySelectorAll('#suppliersTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال المورد =====
function openSupplierModal(action, id = null) {
    const modal = document.getElementById('supplierModal');
    const title = document.getElementById('modalTitle');
    const form = document.getElementById('supplierForm');

    if (action === 'add') {
        title.innerHTML = '<i class="fas fa-plus"></i> إضافة مورد جديد';
        form.action = 'suppliers.php?action=add';
        document.getElementById('supplierId').value = '';
        document.getElementById('supplierName').value = '';
        document.getElementById('supplierPhone').value = '';
        document.getElementById('supplierEmail').value = '';
        document.getElementById('supplierAddress').value = '';
        openModal('supplierModal');
    } else if (action === 'edit' && id) {
        title.innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات المورد';
        form.action = 'suppliers.php?action=edit&id=' + id;

        fetch('ajax/get_supplier.php?id=' + id)
            .then(response => response.json())
            .then(data => {
                document.getElementById('supplierId').value = data.id;
                document.getElementById('supplierName').value = data.name;
                document.getElementById('supplierPhone').value = data.phone;
                document.getElementById('supplierEmail').value = data.email;
                document.getElementById('supplierAddress').value = data.address;
                openModal('supplierModal');
            })
            .catch(() => showToast('❌ خطأ في جلب بيانات المورد', 'error'));
    }
}

// ===== حذف مورد =====
function deleteSupplier(id) {
    if (confirm('هل أنت متأكد من حذف هذا المورد؟')) {
        window.location.href = 'suppliers.php?action=delete&id=' + id;
    }
}

// ===== تهيئة نموذج المورد =====
function setupSupplierForm() {
    const form = document.getElementById('supplierForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const name = document.getElementById('supplierName').value.trim();
            const phone = document.getElementById('supplierPhone').value.trim();

            if (!name) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال اسم المورد', 'error');
                return;
            }

            if (!phone) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال رقم الهاتف', 'error');
                return;
            }
        });
    }
}

// ===== عرض تفاصيل المورد =====
function viewSupplier(id) {
    fetch('ajax/get_supplier.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            const details = `
                <p><strong>الاسم:</strong> ${data.name}</p>
                <p><strong>الهاتف:</strong> ${data.phone || '-'}</p>
                <p><strong>البريد الإلكتروني:</strong> ${data.email || '-'}</p>
                <p><strong>العنوان:</strong> ${data.address || '-'}</p>
                <p><strong>تاريخ الإضافة:</strong> ${data.created_at ? new Date(data.created_at).toLocaleDateString('ar-SA') : '-'}</p>
            `;
            alert(details);
        })
        .catch(() => showToast('❌ خطأ في جلب بيانات المورد', 'error'));
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('suppliersTable')) {
        initSuppliers();
    }
});