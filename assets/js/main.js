/**
 * الملف الرئيسي للجافاسكريبت - دوال عامة
 * المسار: assets/js/main.js
 */

// ===== تهيئة الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    initTheme();
    initToastContainer();
    initNotifications();
});

// ===== نظام التوست =====
function initToastContainer() {
    if (!document.getElementById('toast-container')) {
        const container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }
}

function showToast(message, type = 'success', duration = 3000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = 'toast';

    const icons = {
        success: '✅',
        error: '❌',
        warning: '⚠️',
        info: 'ℹ️'
    };

    toast.innerHTML = `
        <span style="font-size: 20px;">${icons[type] || '✅'}</span>
        <span style="flex: 1;">${message}</span>
        <button onclick="this.parentElement.remove()" style="background: none; border: none; font-size: 18px; cursor: pointer; color: #999;">✕</button>
    `;

    if (type === 'error') toast.classList.add('toast-error');
    if (type === 'warning') toast.classList.add('toast-warning');
    if (type === 'info') toast.classList.add('toast-info');

    container.appendChild(toast);

    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

// ===== نظام الثيم =====
function initTheme() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    updateThemeLabel(savedTheme);
}

function toggleTheme() {
    const html = document.documentElement;
    const currentTheme = html.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

    html.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    updateThemeLabel(newTheme);

    showToast(newTheme === 'dark' ? '🌙 تم تفعيل الوضع الليلي' : '☀️ تم تفعيل الوضع النهاري', 'info');
}

function updateThemeLabel(theme) {
    const label = document.getElementById('themeLabel');
    if (label) {
        label.textContent = theme === 'dark' ? '☀️ الوضع النهاري' : '🌙 الوضع الليلي';
    }
}

// ===== نسخ النص =====
function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(() => {
            showToast('✅ تم نسخ النص بنجاح', 'success');
        }).catch(() => {
            fallbackCopy(text);
        });
    } else {
        fallbackCopy(text);
    }
}

function fallbackCopy(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand('copy');
    document.body.removeChild(textarea);
    showToast('✅ تم نسخ النص بنجاح', 'success');
}

// ===== تأكيد الحذف =====
function confirmDelete(message) {
    return confirm(message || 'هل أنت متأكد من حذف هذا العنصر؟');
}

// ===== تنسيق الأرقام =====
function formatNumber(num, decimals = 2) {
    return Number(num).toFixed(decimals);
}

function formatCurrency(amount, currency = 'ريال') {
    return currency + ' ' + Number(amount).toFixed(2);
}

// ===== التحقق من البريد الإلكتروني =====
function validateEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

// ===== التحقق من رقم الجوال =====
function validatePhone(phone) {
    return /^[0-9]{10,15}$/.test(phone);
}

// ===== توليد رقم عشوائي =====
function randomNumber(min, max) {
    return Math.floor(Math.random() * (max - min + 1)) + min;
}

// ===== توليد كود عشوائي =====
function randomCode(length = 8) {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    let code = '';
    for (let i = 0; i < length; i++) {
        code += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return code;
}

// ===== الحصول على التاريخ الحالي =====
function getCurrentDate() {
    return new Date().toLocaleDateString('ar-SA');
}

// ===== الحصول على الوقت الحالي =====
function getCurrentTime() {
    return new Date().toLocaleTimeString('ar-SA');
}

// ===== تحميل الملف =====
function downloadFile(url, filename) {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename || 'download';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// ===== إغلاق المودال =====
function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
}

// ===== فتح المودال =====
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
    }
}

// ===== إعادة تحميل الصفحة =====
function refreshPage() {
    location.reload();
}

// ===== الانتقال إلى رابط =====
function goTo(url) {
    window.location.href = url;
}

// ===== الإشعارات =====
function initNotifications() {
    // يمكن إضافة إشعارات هنا
}