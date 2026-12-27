<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (file_exists('../config/install.lock')) {
    echo '<h1>⚠️ النظام مثبت مسبقاً</h1>';
    echo '<p>يرجى حذف ملف <code>config/install.lock</code> لإعادة التثبيت</p>';
    echo '<a href="../index.php">الذهاب إلى تسجيل الدخول</a>';
    exit;
}

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
if ($step < 1 || $step > 4) { $step = 1; }

if ($step > 1 && !isset($_SESSION['step1_complete'])) {
    $_SESSION['step1_complete'] = true;
}

if ($step > 2 && !isset($_SESSION['db_name'])) {
    echo '<script>window.location.href="?step=2";</script>';
    exit;
}

if ($step > 3 && !isset($_SESSION['system_name'])) {
    echo '<script>window.location.href="?step=3";</script>';
    exit;
}

$stepFile = 'step' . $step . '.php';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>تثبيت النظام مبيعات شركة نقطة تطوير</title>
    <style>
        body { font-family: Arial; background: #f0f2f5; padding: 20px; direction: rtl; }
        .container { max-width: 700px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .step { display: inline-block; padding: 8px 20px; background: #ddd; border-radius: 20px; margin: 3px; }
        .step.active { background: #1a1a2e; color: #fff; }
        .step.done { background: #28a745; color: #fff; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
        input, select { width: 100%; padding: 10px; margin: 5px 0; border: 1px solid #ddd; border-radius: 5px; }
        .form-group { margin-bottom: 15px; }
        .alert { padding: 10px; border-radius: 5px; margin: 10px 0; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
    </style>
</head>
<body>
    <div class="container">
        <h1 style="text-align:center;">🚀 نظام المبيعات المتكامل من شركة نقطه تطوير </h1>
        <p style="text-align:center;color:#999;">معالج التثبيت - الخطوة <?php echo $step; ?> من 4</p>
        
        <div style="text-align:center;margin:20px 0;">
            <?php for($i=1; $i<=4; $i++): ?>
                <span class="step <?php echo $i==$step?'active':($i<$step?'done':''); ?>">
                    <?php echo $i; ?>
                </span>
            <?php endfor; ?>
        </div>
        
        <div style="background:#f8f9fa;padding:20px;border-radius:10px;">
            <?php if (file_exists($stepFile)): ?>
                <?php include $stepFile; ?>
            <?php else: ?>
                <div class="alert alert-danger">❌ ملف الخطوة غير موجود: <?php echo $stepFile; ?></div>
            <?php endif; ?>
        </div>
        
        <div style="text-align:center;margin-top:20px;color:#999;font-size:12px;">
            &copy; <?php echo date('Y'); ?> نظام المبيعات المتكامل - شركة نقطة تطوير 
        </div>
    </div>
</body>
</html>