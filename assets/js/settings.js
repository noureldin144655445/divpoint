/**
 * دوال الإعدادات
 * المسار: assets/js/settings.js
 */

// ===== تهيئة صفحة الإعدادات =====
function initSettings() {
    setupSettingsForm();
    setupThemeSelector();
    setupCurrencyInput();
    setupLanguageSelector();
}

// ===== تهيئة نموذج الإعدادات =====
function setupSettingsForm() {
    const form = document.getElementById('settingsForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const systemName = document.getElementById('systemName')?.value.trim();
            const currency = document.getElementById('systemCurrency')?.value.trim();

            if (!systemName) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال اسم النظام', 'error');
                return;
            }

            if (!currency) {
                e.preventDefault();
                showToast('❌ الرجاء إدخال العملة', 'error');
                return;
            }
        });
    }
}

// ===== اختيار الثيم =====
function setupThemeSelector() {
    const themeSelect = document.getElementById('themeSelect');
    if (themeSelect) {
        themeSelect.addEventListener('change', function() {
            const theme = this.value;
            // تطبيق الثيم فوراً
            document.querySelectorAll('.theme-preview').forEach(el => {
                el.style.display = 'none';
            });
            const preview = document.querySelector('.theme-preview-' + theme);
            if (preview) preview.style.display = 'block';
        });
    }
}

// ===== تنسيق العملة =====
function setupCurrencyInput() {
    const currencyInput = document.getElementById('systemCurrency');
    if (currencyInput) {
        currencyInput.addEventListener('blur', function() {
            this.value = this.value.trim();
        });
    }
}

// ===== اختيار اللغة =====
function setupLanguageSelector() {
    const langSelect = document.getElementById('languageSelect');
    if (langSelect) {
        langSelect.addEventListener('change', function() {
            // تغيير اللغة فوراً
            window.location.href = 'settings.php?lang=' + this.value;
        });
    }
}

// ===== إعادة ضبط المنتجات =====
function resetProducts() {
    if (confirm('⚠️ هل أنت متأكد من إعادة ضبط جميع المنتجات؟ هذا الإجراء لا يمكن التراجع عنه!')) {
        document.getElementById('resetProductsForm').submit();
    }
}

// ===== إعادة ضبط النظام =====
function resetSystem() {
    if (confirm('⚠️ هل أنت متأكد من إعادة ضبط النظام بالكامل؟ هذا الإجراء لا يمكن التراجع عنه!')) {
        document.getElementById('resetSystemForm').submit();
    }
}

// ===== تفعيل/إلغاء طريقة دفع =====
function togglePaymentMethod(id, status) {
    fetch('ajax/toggle_payment_method.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id=' + id + '&status=' + status
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            showToast('✅ تم تحديث حالة طريقة الدفع', 'success');
            location.reload();
        } else {
            showToast('❌ ' + result.message, 'error');
        }
    })
    .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
}

// ===== إضافة طريقة دفع جديدة =====
function addPaymentMethod() {
    const name = document.getElementById('newPaymentName').value.trim();
    const type = document.getElementById('newPaymentType').value;
    const account = document.getElementById('newPaymentAccount').value.trim();

    if (!name) {
        showToast('❌ الرجاء إدخال اسم طريقة الدفع', 'error');
        return;
    }

    fetch('ajax/add_payment_method.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'name=' + encodeURIComponent(name) + '&type=' + type + '&account=' + encodeURIComponent(account)
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            showToast('✅ تم إضافة طريقة الدفع بنجاح', 'success');
            location.reload();
        } else {
            showToast('❌ ' + result.message, 'error');
        }
    })
    .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('settingsForm')) {
        initSettings();
    }
});