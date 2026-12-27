<?php
/**
 * إضافة قسم جديد بسرعة (من نموذج إضافة المنتج)
 * المسار: admin/ajax/add_category_quick.php
 * ✅ معدل للعمل بشكل صحيح
 * ✅ إصلاح خطأ SQLSTATE[HY000]: General error: 1093
 */

// ✅ بدء الجلسة
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ تضمين الملفات المطلوبة
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

// ✅ تعيين نوع المحتوى
header('Content-Type: application/json');

// ✅ التحقق من طريقة الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'طريقة غير مسموحة']);
    exit;
}

// ✅ التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'غير مصرح']);
    exit;
}

// ✅ التحقق من الصلاحية (مدير فقط)
if ($_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'غير مصرح']);
    exit;
}

// ✅ الحصول على اسم القسم
$name = isset($_POST['name']) ? trim($_POST['name']) : '';

if (empty($name)) {
    echo json_encode(['success' => false, 'message' => 'الرجاء إدخال اسم القسم']);
    exit;
}

try {
    // ✅ التحقق من وجود قاعدة البيانات
    global $pdo;
    if (!isset($pdo)) {
        echo json_encode(['success' => false, 'message' => 'خطأ في الاتصال بقاعدة البيانات']);
        exit;
    }
    
    // ✅ التحقق من عدم وجود القسم مسبقاً
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
    $stmt->execute([$name]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'القسم موجود مسبقاً']);
        exit;
    }
    
    // ✅ حساب قيمة sort_order التالية (بدون استخدام SELECT الفرعية)
    $stmt = $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories");
    $next_sort_order = $stmt->fetchColumn();
    
    // ✅ إضافة القسم الجديد
    $stmt = $pdo->prepare("
        INSERT INTO categories (name, description, is_active, sort_order) 
        VALUES (?, ?, 1, ?)
    ");
    $stmt->execute([$name, 'تم إنشاؤه من نموذج إضافة المنتج', $next_sort_order]);
    
    $id = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'id' => $id,
        'message' => 'تم إضافة القسم بنجاح'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ: ' . $e->getMessage()
    ]);
}
?>