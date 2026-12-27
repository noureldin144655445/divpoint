<?php
$_SESSION['step1_complete'] = true;
$errors = [];
$warnings = [];

if (version_compare(PHP_VERSION, '7.4.0', '<')) {
    $errors[] = 'PHP الإصدار ' . PHP_VERSION . ' غير مدعوم';
}

$extensions = ['pdo', 'pdo_mysql', 'mysqli', 'gd', 'mbstring', 'json', 'session'];
foreach ($extensions as $ext) {
    if (!extension_loaded($ext)) {
        $errors[] = 'ملحق PHP "' . $ext . '" غير مثبت';
    }
}

$folders = ['../config/', '../assets/images/', '../languages/', '../backups/', '../logs/', '../exports/'];
foreach ($folders as $folder) {
    if (!file_exists($folder)) { @mkdir($folder, 0777, true); }
    if (!is_writable($folder)) {
        $warnings[] = 'المجلد "' . $folder . '" غير قابل للكتابة';
    }
}

if (file_exists('../config/config.php')) {
    $warnings[] = 'يوجد ملف config.php سابق. سيتم استبداله';
}
?>

<?php if (count($errors) > 0): ?>
    <div class="alert alert-danger">
        <h3>❌ مشاكل:</h3>
        <ul><?php foreach ($errors as $e): ?><li><?php echo $e; ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if (count($warnings) > 0): ?>
    <div class="alert alert-info">
        <h3>⚠️ تحذيرات:</h3>
        <ul><?php foreach ($warnings as $w): ?><li><?php echo $w; ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="alert alert-info">
    <strong>ℹ️ معلومات النظام:</strong><br>
    PHP: <?php echo PHP_VERSION; ?><br>
    نظام التشغيل: <?php echo PHP_OS; ?>
</div>

<?php if (count($errors) === 0): ?>
    <div class="alert alert-success">✅ جميع المتطلبات مستوفاة</div>
    <form method="GET" action="index.php">
        <input type="hidden" name="step" value="2">
        <button type="submit" class="btn btn-success">➜ المتابعة</button>
    </form>
<?php else: ?>
    <div class="alert alert-danger">❌ يرجى حل المشاكل أعلاه</div>
<?php endif; ?>