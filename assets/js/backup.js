/**
 * دوال النسخ الاحتياطي
 * المسار: assets/js/backup.js
 */

// ===== تهيئة صفحة النسخ الاحتياطي =====
function initBackup() {
    setupBackupButtons();
    setupRestoreForm();
    setupAutoBackup();
}

// ===== تفعيل أزرار النسخ الاحتياطي =====
function setupBackupButtons() {
    const createBtn = document.getElementById('createBackupBtn');
    if (createBtn) {
        createBtn.addEventListener('click', function() {
            if (confirm('هل تريد إنشاء نسخة احتياطية الآن؟')) {
                this.disabled = true;
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإنشاء...';

                fetch('backup.php?action=create', {
                    method: 'POST'
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        showToast('✅ تم إنشاء النسخة الاحتياطية بنجاح', 'success');
                        location.reload();
                    } else {
                        showToast('❌ ' + result.message, 'error');
                    }
                })
                .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'))
                .finally(() => {
                    this.disabled = false;
                    this.innerHTML = '<i class="fas fa-download"></i> إنشاء نسخة احتياطية الآن';
                });
            }
        });
    }
}

// ===== استعادة نسخة احتياطية =====
function setupRestoreForm() {
    const form = document.getElementById('restoreForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const file = document.getElementById('backupFile').value;
            if (!file) {
                e.preventDefault();
                showToast('❌ الرجاء اختيار ملف النسخة الاحتياطية', 'error');
                return;
            }

            if (!confirm('⚠️ تحذير: استعادة النسخة الاحتياطية ستستبدل جميع البيانات الحالية. هل أنت متأكد؟')) {
                e.preventDefault();
                return;
            }
        });
    }
}

// ===== تنزيل نسخة احتياطية =====
function downloadBackup(filename) {
    window.location.href = 'backups/' + filename;
}

// ===== حذف نسخة احتياطية =====
function deleteBackup(filename) {
    if (confirm('هل تريد حذف هذه النسخة الاحتياطية؟')) {
        fetch('backup.php?action=delete&file=' + encodeURIComponent(filename), {
            method: 'POST'
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                showToast('✅ تم حذف النسخة الاحتياطية', 'success');
                location.reload();
            } else {
                showToast('❌ ' + result.message, 'error');
            }
        })
        .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
    }
}

// ===== تفعيل النسخ الاحتياطي التلقائي =====
function setupAutoBackup() {
    const autoBackupCheck = document.getElementById('autoBackup');
    if (autoBackupCheck) {
        autoBackupCheck.addEventListener('change', function() {
            const enabled = this.checked ? 1 : 0;
            const frequency = document.getElementById('backupFrequency')?.value || 'daily';

            fetch('backup.php?action=auto_backup', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'enabled=' + enabled + '&frequency=' + frequency
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    showToast('✅ تم تحديث إعدادات النسخ الاحتياطي التلقائي', 'success');
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(() => showToast('❌ خطأ في الاتصال بالخادم', 'error'));
        });
    }
}

// ===== تهيئة عند تحميل الصفحة =====
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('backupContainer')) {
        initBackup();
    }
});