<?php
/**
 * استرجاع فاتورة معلقة
 * المسار: admin/ajax/restore_suspend.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/auth.php';
checkLogin();
require_once '../../includes/database.php';

// السماح فقط بطلبات POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'طريقة غير مسموحة']);
    exit;
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$action = isset($_POST['action']) ? $_POST['action'] : 'restore';

if ($id == 0) {
    echo json_encode(['success' => false, 'message' => 'رقم الفاتورة غير صحيح']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM suspended_invoices WHERE id = ?");
    $stmt->execute([$id]);
    $suspend = $stmt->fetch();

    if (!$suspend) {
        echo json_encode(['success' => false, 'message' => 'الفاتورة غير موجودة']);
        exit;
    }

    // إذا كان الطلب استرجاع فقط (لا حذف)
    if ($action === 'restore') {
        $items = json_decode($suspend['items'], true);
        $customer_name = '';
        $customer_id = null;
        
        if ($suspend['customer_id']) {
            $stmt = $pdo->prepare("SELECT id, name FROM customers WHERE id = ?");
            $stmt->execute([$suspend['customer_id']]);
            $customer = $stmt->fetch();
            if ($customer) {
                $customer_name = $customer['name'];
                $customer_id = $customer['id'];
            }
        }

        echo json_encode([
            'success' => true,
            'items' => $items,
            'customer_id' => $customer_id,
            'customer_name' => $customer_name,
            'suspend_id' => $suspend['id'],
            'suspend_no' => $suspend['suspend_no'],
            'message' => 'تم استرجاع الفاتورة بنجاح'
        ]);
        exit;
    }

    // إذا كان الطلب حذف (بعد تأكيد المستخدم)
    if ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM suspended_invoices WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode([
            'success' => true,
            'message' => 'تم حذف الفاتورة المعلقة'
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'إجراء غير معروف']);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>