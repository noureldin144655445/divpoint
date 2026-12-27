/**
 * دوال المرتجعات
 * المسار: assets/js/returns.js
 */

// ===== تهيئة صفحة المرتجعات =====
function initReturns() {
    setupReturnSearch();
    setupReturnForm();
}

// ===== البحث عن المرتجعات =====
function setupReturnSearch() {
    const searchInput = document.getElementById('searchReturn');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            filterReturns(this.value);
        });
    }
}

function filterReturns(query) {
    const rows = document.querySelectorAll('#returnsTable tbody tr');
    const searchTerm = query.toLowerCase().trim();

    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
}

// ===== فتح مودال إضافة مرتجع =====
function openReturnModal(type) {
    document.getElementById('returnForm').reset();
    document.getElementById('returnItems').innerHTML = '';
    document.getElementById('returnType').value = type;
    document.getElementById('returnTotal').textContent = '0.00';

    if (type === 'sales') {
        document.getElementById('returnTitle').textContent = 'مرتجع مبيعات';
        // تحميل فواتير البيع
        loadInvoices('sales');
    } else {
        document.getElementById('returnTitle').textContent = 'مرتجع مشتريات';
        // تحميل فواتير الشراء
        loadInvoices('purchase');
    }

    openModal('returnModal');
}

// ===== تحميل الفواتير =====
function loadInvoices(type) {
    const select = document.getElementById('returnInvoice');
    select.innerHTML = '<option value="">-- اختر الفاتورة --</option>';

    fetch('ajax/get_invoices.php?type=' + type)
        .then(response => response.json())
        .then(data => {
            data.forEach(invoice => {
                const option = document.createElement('option');
                option.value = invoice.id;
                option.textContent = invoice.invoice_no + ' - ' + invoice.customer_name;
                select.appendChild(option);
            });
        })
        .catch(() => showToast('❌ خطأ في جلب الفواتير', 'error'));
}

// ===== جلب تفاصيل الفاتورة =====
function loadInvoiceDetails() {
    const invoiceId = document.getElementById('returnInvoice').value;
    if (!invoiceId) return;

    const type = document.getElementById('returnType').value;
    const endpoint = type === 'sales' ? 'get_invoice_items.php' : 'get_purchase_items.php';

    fetch('ajax/' + endpoint + '?id=' + invoiceId)
        .then(response => response.json())
        .then(data => {
            const itemsContainer = document.getElementById('returnItems');
            itemsContainer.innerHTML = '';

            data.forEach(item => {
                const itemRow = document.createElement('div');
                itemRow.className = 'return-item';
                itemRow.innerHTML = `
                    <input type="checkbox" name="return_products[]" value="${item.product_id}" 
                           onchange="updateReturnTotal()">
                    <span>${item.product_name}</span>
                    <span>سعر: ${item.price}</span>
                    <input type="number" name="return_quantities[]" value="${item.quantity}" 
                           min="1" max="${item.quantity}" style="width: 60px; padding: 5px;"
                           onchange="updateReturnTotal()">
                    <span>المتبقي: ${item.quantity}</span>
                `;
                itemsContainer.appendChild(itemRow);
            });

            updateReturnTotal();
        })
        .catch(() => showToast('❌ خطأ في جلب تفاصيل الفاتورة', 'error'));
}

// ===== تحديث إجمالي المرتجع =====
function updateReturnTotal() {
    const items = document.querySelectorAll('.return-item');
    let total = 0;

    items.forEach(item => {
        const checkbox = item.querySelector('input[type="checkbox"]');
        const qtyInput = item.querySelector('input[name="return_quantities[]"]');

        if (checkbox && checkbox.checked) {
            const qty = parseInt(qtyInput?.value) || 0;
            const priceText = item.textContent.match(/سعر:\s*([\d.]+)/);
            const price = priceText ? parseFloat(priceText[1]) : 0;
            total += price * qty;
        }
    });

    document.getElementById('returnTotal').textContent = total.toFixed(2);
}

// ===== حذف مرتجع =====
function deleteReturn(id) {
    if (confirm('هل أنت متأكد من حذف هذا المرتجع؟')) {
        window.location.href = 'returns.php?action=delete&id=' + id;
    }
}

// ===== طباعة مرتجع =====
function printReturn(returnNo) {
    window.open('returns.php?action=print&id=' + returnNo, '_blank', 'width=800,height=600');
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('returnsTable')) {
        initReturns();
    }
});