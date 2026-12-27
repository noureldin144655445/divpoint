/**
 * دوال إدارة العملاء
 * المسار: assets/js/customers.js
 */

// ===== تهيئة صفحة العملاء =====
function initCustomers() {
    setupCustomerSearch();
    setupCustomerForm();
}

// ===== البحث عن العملاء =====
function setupCustomerSearch() {
    const searchInput = document.getElementById('searchCustomer');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterCustomers(this.value);
        });
    }
}

function filterCustomers(query) {
    const rows = document.querySelectorAll('#customersTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال العميل =====
function openCustomerModal(action, id = null) {
    const modal = document.getElementById('customerModal');
    const title = document.getElementById('modalTitle');
    const form = document.getElementById('customerForm');

    if (action === 'add') {
        title.innerHTML = '<i class="fas fa-plus"></i> إضافة عميل جديد';
        form.action = 'customers.php?action=add';
        document.getElementById('customerId').value = '';
        document.getElementById('customerName').value = '';
        document.getElementById('customerPhone').value = '';
        document.getElementById('customerEmail').value = '';
        document.getElementById('customerAddress').value = '';
        openModal('customerModal');
    } else if (action === 'edit' && id) {
        title.innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات العميل';
        form.action = 'customers.php?action=edit&id=' + id;

        fetch('ajax/get_customer.php?id=' + id)
            .then(response => response.json())
            .then(data => {
                document.getElementById('customerId').value = data.id;
                document.getElementById('customerName').value = data.name;
                document.getElementById('customerPhone').value = data.phone;
                document.getElementById('customerEmail').value = data.email;
                document.getElementById('customerAddress').value = data.address;
                openModal('customerModal');
            })
            .catch(() => showToast('❌ خطأ في جلب بيانات العميل', 'error'));
    }
}

// ===== حذف عميل =====
function deleteCustomer(id) {
    if (confirm('هل أنت متأكد من حذف هذا العميل؟')) {
        window.location.href = 'customers.php?action=delete&id=' + id;
    }
}

// ===== تهيئة نموذج العميل =====
function setupCustomerForm() {
    const form = document.getElementById('customerForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const name = document.getElementById('customerName').value.trim();
            const phone = document.getElementById('customerPhone').value.trim();

            if (!name) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال اسم العميل', 'error');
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

// ===== عرض تفاصيل العميل =====
function viewCustomer(id) {
    fetch('ajax/get_customer.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            const details = `
                <p><strong>الاسم:</strong> ${data.name}</p>
                <p><strong>الهاتف:</strong> ${data.phone || '-'}</p>
                <p><strong>البريد الإلكتروني:</strong> ${data.email || '-'}</p>
                <p><strong>العنوان:</strong> ${data.address || '-'}</p>
                <p><strong>النقاط:</strong> ${data.points || 0}</p>
                <p><strong>تاريخ الإضافة:</strong> ${data.created_at ? new Date(data.created_at).toLocaleDateString('ar-SA') : '-'}</p>
            `;
            alert(details);
        })
        .catch(() => showToast('❌ خطأ في جلب بيانات العميل', 'error'));
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('customersTable')) {
        initCustomers();
    }
});