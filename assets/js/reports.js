/**
 * دوال التقارير والإحصائيات
 * المسار: assets/js/reports.js
 */

// ===== تهيئة صفحة التقارير =====
function initReports() {
    loadDashboardStats();
    setupDateFilters();
    setupReportButtons();
}

// ===== تحميل إحصائيات لوحة التحكم =====
function loadDashboardStats() {
    fetch('ajax/get_dashboard_stats.php')
        .then(response => response.json())
        .then(data => {
            document.getElementById('totalSales').textContent = data.total_sales || '0';
            document.getElementById('totalProducts').textContent = data.total_products || '0';
            document.getElementById('totalCustomers').textContent = data.total_customers || '0';
            document.getElementById('totalInvoices').textContent = data.total_invoices || '0';
            document.getElementById('totalRevenue').textContent = data.total_revenue || '0';
            document.getElementById('lowStockCount').textContent = data.low_stock || '0';
        })
        .catch(error => {
            console.error('Error loading stats:', error);
        });
}

// ===== تفعيل فلاتر التاريخ =====
function setupDateFilters() {
    const today = new Date().toISOString().split('T')[0];
    const monthAgo = new Date();
    monthAgo.setDate(monthAgo.getDate() - 30);
    const monthAgoStr = monthAgo.toISOString().split('T')[0];

    const fromDate = document.getElementById('fromDate');
    const toDate = document.getElementById('toDate');

    if (fromDate) fromDate.value = monthAgoStr;
    if (toDate) toDate.value = today;
}

// ===== تحميل التقرير =====
function loadReport(type) {
    const fromDate = document.getElementById('fromDate')?.value || '';
    const toDate = document.getElementById('toDate')?.value || '';

    const params = new URLSearchParams({
        type: type,
        from: fromDate,
        to: toDate
    });

    fetch('ajax/get_report.php?' + params.toString())
        .then(response => response.json())
        .then(data => {
            updateReportTable(data);
            updateReportCharts(data);
        })
        .catch(() => showToast('❌ خطأ في تحميل التقرير', 'error'));
}

// ===== تحديث جدول التقرير =====
function updateReportTable(data) {
    const tableBody = document.getElementById('reportTableBody');
    if (!tableBody) return;

    if (data.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="5" style="text-align: center; color: #999;">لا توجد بيانات</td></tr>`;
        return;
    }

    tableBody.innerHTML = data.map(row => `
        <tr>
            <td>${row.date || '-'}</td>
            <td>${row.invoice_no || '-'}</td>
            <td>${row.customer_name || '-'}</td>
            <td>${row.total || '0'}</td>
            <td>${row.status || 'pending'}</td>
        </tr>
    `).join('');
}

// ===== تحديث الرسوم البيانية =====
function updateReportCharts(data) {
    // يمكن استخدام Chart.js أو أي مكتبة رسوم بيانية
    console.log('Chart data:', data);
}

// ===== تصدير التقرير =====
function exportReport(type, format) {
    const fromDate = document.getElementById('fromDate')?.value || '';
    const toDate = document.getElementById('toDate')?.value || '';

    window.location.href = 'reports.php?action=export&type=' + type + '&format=' + format + '&from=' + fromDate + '&to=' + toDate;
}

// ===== تفعيل أزرار التقارير =====
function setupReportButtons() {
    document.querySelectorAll('.report-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const type = this.dataset.type;
            loadReport(type);
        });
    });
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('dashboardStats')) {
        initReports();
    }
});