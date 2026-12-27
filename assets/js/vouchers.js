/**
 * دوال السندات (قبض/صرف)
 * المسار: assets/js/vouchers.js
 */

// ===== تهيئة صفحة السندات =====
function initVouchers() {
    setupVoucherSearch();
    setupVoucherForm();
}

// ===== البحث عن السندات =====
function setupVoucherSearch() {
    const searchInput = document.getElementById('searchVoucher');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterVouchers(this.value);
        });
    }
}

function filterVouchers(query) {
    const rows = document.querySelectorAll('#vouchersTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال إضافة سند =====
function openVoucherModal(type) {
    document.getElementById('voucherForm').reset();
    document.getElementById('voucherType').value = type;

    if (type === 'receipt') {
        document.getElementById('voucherTitle').textContent = 'سند قبض';
        document.getElementById('voucherTypeLabel').textContent = 'من (عميل/مورد)';
    } else {
        document.getElementById('voucherTitle').textContent = 'سند صرف';
        document.getElementById('voucherTypeLabel').textContent = 'إلى (عميل/مورد)';
    }

    openModal('voucherModal');
}

// ===== جلب العملاء أو الموردين =====
function loadVoucherParties(type) {
    const select = document.getElementById('voucherParty');
    select.innerHTML = '<option value="">-- اختر --</option>';

    const endpoint = type === 'customer' ? 'get_customers_list.php' : 'get_suppliers_list.php';

    fetch('ajax/' + endpoint)
        .then(response => response.json())
        .then(data => {
            data.forEach(item => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.name + ' (' + (item.phone || '-') + ')';
                select.appendChild(option);
            });
        })
        .catch(() => showToast('❌ خطأ في جلب البيانات', 'error'));
}

// ===== حذف سند =====
function deleteVoucher(id, type) {
    if (confirm('هل أنت متأكد من حذف هذا السند؟')) {
        window.location.href = 'vouchers.php?action=delete&id=' + id + '&type=' + type;
    }
}

// ===== طباعة سند =====
function printVoucher(voucherNo, type) {
    window.open('vouchers.php?action=print&id=' + voucherNo + '&type=' + type, '_blank', 'width=800,height=600');
}

// ===== تهيئة نموذج السند =====
function setupVoucherForm() {
    const form = document.getElementById('voucherForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const party = document.getElementById('voucherParty').value;
            const amount = parseFloat(document.getElementById('voucherAmount').value);

            if (!party) {
                e.preventDefault();
                showToast('❌ الرجاء اختيار الطرف الآخر', 'error');
                return;
            }

            if (isNaN(amount) || amount <= 0) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال مبلغ صحيح', 'error');
                return;
            }
        });
    }
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('vouchersTable')) {
        initVouchers();
    }
});