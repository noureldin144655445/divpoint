/**
 * دوال تعدد اللغات - معدلة بالكامل
 * المسار: assets/js/language.js
 * ✅ تغيير اللغة عبر AJAX
 * ✅ تحديث واجهة المستخدم
 * ✅ تخزين اللغة في الجلسة
 */

// ============================================
// ✅ متغيرات عامة
// ============================================
let currentLanguage = document.documentElement.lang || 'ar';
let translations = {};

// ============================================
// ✅ تهيئة نظام اللغات
// ============================================
function initLanguage() {
    // تحميل اللغة الحالية
    loadLanguage(currentLanguage);
    
    // إعداد محدد اللغة
    setupLanguageSelector();
    
    // ترجمة العناصر في الصفحة
    translatePage();
}

// ============================================
// ✅ تحميل ملف اللغة
// ============================================
function loadLanguage(lang) {
    return fetch('ajax/get_translations.php?lang=' + lang)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                translations = data.translations;
                currentLanguage = lang;
                return true;
            }
            return false;
        })
        .catch(() => {
            console.error('❌ فشل تحميل اللغة');
            return false;
        });
}

// ============================================
// ✅ تغيير اللغة
// ============================================
function changeLanguage(lang) {
    if (lang === currentLanguage) {
        showToast('✅ اللغة هي ' + getLanguageName(lang) + ' بالفعل', 'info');
        return;
    }
    
    // ✅ إرسال طلب تغيير اللغة
    fetch('ajax/change_language.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'lang=' + encodeURIComponent(lang)
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            currentLanguage = lang;
            translations = result.translations || {};
            
            // ✅ تحديث واجهة المستخدم
            translatePage();
            updateDirection(lang);
            updateLanguageSelector(lang);
            
            showToast('✅ تم تغيير اللغة إلى ' + getLanguageName(lang), 'success');
            
            // ✅ تحديث الجلسة
            document.cookie = 'language=' + lang + '; path=/';
        } else {
            showToast('❌ ' + result.message, 'error');
        }
    })
    .catch(() => {
        showToast('❌ خطأ في تغيير اللغة', 'error');
    });
}

// ============================================
// ✅ ترجمة الصفحة
// ============================================
function translatePage() {
    // ✅ ترجمة النصوص في العناصر
    document.querySelectorAll('[data-translate]').forEach(el => {
        const key = el.dataset.translate;
        if (translations[key]) {
            el.textContent = translations[key];
        }
    });
    
    // ✅ ترجمة الـ placeholder
    document.querySelectorAll('[data-translate-placeholder]').forEach(el => {
        const key = el.dataset.translatePlaceholder;
        if (translations[key]) {
            el.placeholder = translations[key];
        }
    });
    
    // ✅ ترجمة الـ title
    document.querySelectorAll('[data-translate-title]').forEach(el => {
        const key = el.dataset.translateTitle;
        if (translations[key]) {
            el.title = translations[key];
        }
    });
    
    // ✅ ترجمة الـ value (للأزرار)
    document.querySelectorAll('[data-translate-value]').forEach(el => {
        const key = el.dataset.translateValue;
        if (translations[key]) {
            el.value = translations[key];
        }
    });
}

// ============================================
// ✅ تحديث اتجاه الصفحة
// ============================================
function updateDirection(lang) {
    const rtlLangs = ['ar', 'he', 'ur', 'fa'];
    const isRtl = rtlLangs.includes(lang);
    
    document.documentElement.dir = isRtl ? 'rtl' : 'ltr';
    document.documentElement.lang = lang;
    
    // ✅ تحديث class على body
    document.body.classList.remove('rtl', 'ltr');
    document.body.classList.add(isRtl ? 'rtl' : 'ltr');
    
    // ✅ تحديث الـ stylesheet (اختياري)
    // يمكن إضافة تبديل CSS هنا إذا كان هناك ملفات منفصلة
}

// ============================================
// ✅ تحديث محدد اللغة
// ============================================
function updateLanguageSelector(lang) {
    const select = document.getElementById('languageSelect');
    if (select) {
        select.value = lang;
    }
    
    // ✅ تحديث أزرار اللغة
    document.querySelectorAll('.lang-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.lang === lang);
    });
}

// ============================================
// ✅ إعداد محدد اللغة
// ============================================
function setupLanguageSelector() {
    // ✅ قائمة منسدلة
    const langSelect = document.getElementById('languageSelect');
    if (langSelect) {
        langSelect.value = currentLanguage;
        langSelect.addEventListener('change', function() {
            changeLanguage(this.value);
        });
    }
    
    // ✅ أزرار اللغة
    document.querySelectorAll('.lang-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const lang = this.dataset.lang;
            changeLanguage(lang);
        });
    });
}

// ============================================
// ✅ الحصول على اسم اللغة
// ============================================
function getLanguageName(code) {
    const names = {
        'ar': 'العربية',
        'en': 'English',
        'fr': 'Français',
        'es': 'Español',
        'de': 'Deutsch'
    };
    return names[code] || code;
}

// ============================================
// ✅ دالة Toast للتنبيهات
// ============================================
function showToast(message, type = 'success', duration = 3000) {
    const container = document.getElementById('toast-container') || createToastContainer();
    const toast = document.createElement('div');
    const colors = { success: '#28a745', error: '#dc3545', warning: '#ffc107', info: '#17a2b8' };
    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    
    toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,0.15);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;z-index:9999;';
    toast.innerHTML = '<span>' + icons[type] + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

function createToastContainer() {
    const container = document.createElement('div');
    container.id = 'toast-container';
    container.style.cssText = 'position:fixed;top:20px;left:20px;z-index:9999;max-width:380px;width:100%;';
    document.body.appendChild(container);
    return container;
}

// ============================================
// ✅ تهيئة عند تحميل الصفحة
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    initLanguage();
});