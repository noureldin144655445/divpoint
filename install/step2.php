<?php
if (!isset($_SESSION['step1_complete'])) {
    echo '<script>window.location.href="?step=1";</script>';
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $_SESSION['db_host'] = $_POST['db_host'];
    $_SESSION['db_name'] = $_POST['db_name'];
    $_SESSION['db_user'] = $_POST['db_user'];
    $_SESSION['db_pass'] = $_POST['db_pass'];

    try {
        $pdo = new PDO("mysql:host={$_POST['db_host']};charset=utf8mb4", $_POST['db_user'], $_POST['db_pass']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$_POST['db_name']}`");
        $pdo->exec("USE `{$_POST['db_name']}`");
        
        if (file_exists('database.sql')) {
            $pdo->exec(file_get_contents('database.sql'));
        }
        
        echo '<script>window.location.href="?step=3";</script>';
        exit;
    } catch (PDOException $e) {
        $error = '❌ خطأ: ' . $e->getMessage();
    }
}
?>

<h3>📂 إعداد قاعدة البيانات</h3>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<form method="POST">
    <div class="form-group">
        <label>خادم قاعدة البيانات</label>
        <input type="text" name="db_host" value="localhost" required>
    </div>
    <div class="form-group">
        <label>اسم قاعدة البيانات</label>
        <input type="text" name="db_name" placeholder="pos_system" required>
    </div>
    <div class="form-group">
        <label>اسم المستخدم</label>
        <input type="text" name="db_user" value="root" required>
    </div>
    <div class="form-group">
        <label>كلمة المرور</label>
        <input type="password" name="db_pass" placeholder="اتركه فارغاً">
    </div>
    <button type="submit" class="btn btn-success">➜ التالي</button>
    <a href="?step=1" class="btn btn-secondary">↩ رجوع</a>
</form>