<?php
if (!isset($_SESSION['db_name'])) {
    echo '<script>window.location.href="?step=2";</script>';
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (empty($_POST['system_name'])) {
        $error = '❌ الرجاء إدخال اسم النشاط';
    } else {
        $_SESSION['system_name'] = $_POST['system_name'];
        $_SESSION['business_type'] = $_POST['business_type'];
        
        // ============================================
        // ❌ تم إزالة رفع الشعار من هنا
        // ============================================
        // يمكن رفع الشعار لاحقاً من لوحة التحكم (admin/settings.php)
        
        echo '<script>window.location.href="?step=4";</script>';
        exit;
    }
}
?>

<h3>🏢 بيانات النشاط التجاري</h3>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<form method="POST">
    <div class="form-group">
        <label>اسم النشاط التجاري *</label>
        <input type="text" name="system_name" placeholder="مثال: متجر الأزياء" required>
    </div>
    <div class="form-group">
        <label>نوع النشاط</label>
        <select name="business_type">
            <option value="general">🛒 متجر عام</option>
            <option value="fashion">👗 ملابس</option>
            <option value="restaurant">🍽️ مطاعم</option>
            <option value="cafe">☕ كافيه</option>
            <option value="jewelry">💎 مجوهرات</option>
        </select>
    </div>
    
    <!-- ============================================ -->
    <!-- ❌ تم إزالة حقل رفع الشعار -->
    <!-- ============================================ -->
    
    <button type="submit" class="btn btn-success">➜ التالي</button>
    <a href="?step=2" class="btn btn-secondary">↩ رجوع</a>
</form>