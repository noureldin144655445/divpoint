<?php
/**
 * إدارة المنتجات مع رفع الصور - مع توليد SKU وباركود تلقائياً (أرقام فقط)
 * المسار: admin/products.php
 * ✅ تعطيل حقل الكمية عند التعديل
 * ✅ إضافة استيراد وتصدير Excel (يدعم xlsx)
 * ✅ إضافة زر تحميل نموذج فارغ (CSV)
 * ✅ إصلاح مشكلة الأقسام عند الاستيراد
 * ✅ إضافة قسم جديد مباشرة من نموذج الإضافة (AJAX)
 * ✅ تسجيل النشاطات (إضافة - تعديل - حذف)
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$currency_name = getCurrencySymbol();

// جلب الأقسام للقائمة المنسدلة
$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();

function generateUniqueSku($pdo, $prefix = 'PRD') {
    $stmt = $pdo->query("SELECT sku FROM products WHERE sku LIKE '$prefix-%' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch();
    if ($last) {
        $num = intval(substr($last['sku'], strlen($prefix) + 1)) + 1;
    } else {
        $num = 1;
    }
    return $prefix . '-' . str_pad($num, 6, '0', STR_PAD_LEFT);
}

function generateUniqueBarcode($pdo) {
    $stmt = $pdo->query("SELECT barcode FROM products WHERE barcode REGEXP '^[0-9]+$' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetch();
    if ($last && !empty($last['barcode']) && is_numeric($last['barcode'])) {
        $num = intval($last['barcode']) + 1;
    } else {
        $num = 1;
    }
    return str_pad($num, 6, '0', STR_PAD_LEFT);
}

// ============================================
// ✅ دالة البحث عن قسم أو إنشائه
// ============================================
function getOrCreateCategory($pdo, $category_name) {
    if (empty($category_name)) {
        return 1; // القسم الافتراضي
    }
    
    $category_name = trim($category_name);
    
    // ✅ البحث عن القسم بالضبط
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
    $stmt->execute([$category_name]);
    $cat = $stmt->fetch();
    if ($cat) {
        return $cat['id'];
    }
    
    // ✅ البحث عن قسم بنفس الاسم مع تجاهل المسافات
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE REPLACE(name, ' ', '') = REPLACE(?, ' ', '')");
    $stmt->execute([$category_name]);
    $cat = $stmt->fetch();
    if ($cat) {
        return $cat['id'];
    }
    
    // ✅ إنشاء القسم الجديد إذا لم يتم العثور عليه
    try {
        $stmt = $pdo->prepare("INSERT INTO categories (name, description, is_active, sort_order) VALUES (?, ?, 1, (SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories))");
        $stmt->execute([$category_name, 'تم إنشاؤه تلقائياً أثناء استيراد المنتجات']);
        return $pdo->lastInsertId();
    } catch (Exception $e) {
        return 1;
    }
}

// ============================================
// ✅ قراءة ملف XLSX (محسنة - تقرأ كل الأعمدة)
// ============================================
function readXLSX($filePath) {
    $zip = new ZipArchive();
    $data = [];
    
    if ($zip->open($filePath) === true) {
        // قراءة ملف sharedStrings.xml للحصول على النصوص
        $strings = [];
        $stringXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($stringXml) {
            $xml = simplexml_load_string($stringXml);
            if ($xml) {
                foreach ($xml->si as $si) {
                    $strings[] = (string)$si->t;
                }
            }
        }
        
        // قراءة ملف sheet1.xml
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml) {
            $xml = simplexml_load_string($sheetXml);
            if ($xml) {
                $rows = $xml->sheetData->row;
                foreach ($rows as $row) {
                    $rowData = [];
                    $colIndex = 0;
                    
                    // ✅ قراءة جميع الخلايا ومعرفة أقصى عمود
                    $maxCol = 0;
                    foreach ($row->c as $cell) {
                        $colRef = (string)$cell['r'];
                        preg_match('/[A-Z]+/', $colRef, $matches);
                        if (!empty($matches)) {
                            $colLetter = $matches[0];
                            $colNum = 0;
                            for ($i = 0; $i < strlen($colLetter); $i++) {
                                $colNum = $colNum * 26 + (ord($colLetter[$i]) - ord('A') + 1);
                            }
                            $colNum = $colNum - 1;
                            if ($colNum > $maxCol) {
                                $maxCol = $colNum;
                            }
                        }
                    }
                    
                    // ✅ تعبئة الصف بجميع الأعمدة (حتى الفارغة)
                    $rowData = array_fill(0, $maxCol + 1, '');
                    
                    foreach ($row->c as $cell) {
                        $colRef = (string)$cell['r'];
                        preg_match('/[A-Z]+/', $colRef, $matches);
                        if (!empty($matches)) {
                            $colLetter = $matches[0];
                            $colNum = 0;
                            for ($i = 0; $i < strlen($colLetter); $i++) {
                                $colNum = $colNum * 26 + (ord($colLetter[$i]) - ord('A') + 1);
                            }
                            $colNum = $colNum - 1;
                            
                            $type = (string)$cell['t'];
                            $value = (string)$cell->v;
                            
                            if ($type == 's' && isset($strings[(int)$value])) {
                                $rowData[$colNum] = $strings[(int)$value];
                            } else {
                                $rowData[$colNum] = $value;
                            }
                        }
                    }
                    
                    // ✅ إزالة الصفوف الفارغة تماماً
                    $hasData = false;
                    foreach ($rowData as $val) {
                        if (!empty(trim($val))) {
                            $hasData = true;
                            break;
                        }
                    }
                    
                    if ($hasData) {
                        $data[] = $rowData;
                    }
                }
            }
        }
        $zip->close();
    }
    
    return $data;
}

// ============================================
// ✅ تصدير المنتجات إلى Excel (xls)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'export_excel') {
    $products = $pdo->query("SELECT id, name, sku, barcode, price, cost, quantity, min_quantity, category_id FROM products ORDER BY id DESC")->fetchAll();
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="products_' . date('Y-m-d') . '.xls"');
    
    echo '<html><head><meta charset="UTF-8"></head><body>';
    echo '<h2>قائمة المنتجات</h2>';
    echo '<table border="1" cellpadding="5">';
    echo '<tr>
            <th>ID</th>
            <th>الاسم</th>
            <th>SKU</th>
            <th>الباركود</th>
            <th>سعر البيع</th>
            <th>التكلفة</th>
            <th>الكمية</th>
            <th>الحد الأدنى</th>
            <th>القسم</th>
          </tr>';
    
    foreach ($products as $p) {
        $cat_name = '';
        foreach ($categories as $cat) {
            if ($cat['id'] == $p['category_id']) {
                $cat_name = $cat['name'];
                break;
            }
        }
        echo '<tr>
                <td>' . $p['id'] . '</td>
                <td>' . $p['name'] . '</td>
                <td>' . $p['sku'] . '</td>
                <td>' . $p['barcode'] . '</td>
                <td>' . number_format($p['price'], 2) . '</td>
                <td>' . number_format($p['cost'], 2) . '</td>
                <td>' . $p['quantity'] . '</td>
                <td>' . $p['min_quantity'] . '</td>
                <td>' . $cat_name . '</td>
              </tr>';
    }
    
    echo '</table></body></html>';
    exit;
}

// ============================================
// ✅ تحميل نموذج فارغ (CSV - بدون مشاكل تنسيق)
// ============================================
if (isset($_GET['action']) && $_GET['action'] == 'download_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="products_template.csv"');
    
    $output = fopen('php://output', 'w');
    
    // ✅ إضافة BOM لدعم اللغة العربية
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // ✅ كتابة رؤوس الأعمدة
    fputcsv($output, [
        'الاسم',
        'SKU',
        'الباركود',
        'سعر البيع',
        'التكلفة',
        'الكمية',
        'الحد الأدنى',
        'القسم'
    ]);
    
    // ✅ كتابة أمثلة للبيانات
    fputcsv($output, [
        'قميص رجالي',
        'PRD-000001',
        '100001',
        '150.00',
        '100.00',
        '50',
        '5',
        'ملابس'
    ]);
    
    fputcsv($output, [
        'حذاء رياضي',
        '',
        '',
        '300.00',
        '200.00',
        '20',
        '5',
        'أحذية'
    ]);
    
    fputcsv($output, [
        'لابتوب',
        '',
        '',
        '15000.00',
        '12000.00',
        '10',
        '2',
        'إلكترونيات'
    ]);
    
    fclose($output);
    exit;
}

// ============================================
// ✅ استيراد المنتجات من Excel
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    $message = '';
    $message_type = '';
    
    if ($file['error'] == 0 && $file['size'] > 0) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (in_array($ext, ['xlsx', 'xls', 'csv'])) {
            $data = [];
            
            if ($ext == 'csv') {
                $content = file_get_contents($file['tmp_name']);
                $lines = explode("\n", $content);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $data[] = str_getcsv($line);
                    }
                }
            } elseif ($ext == 'xlsx') {
                $data = readXLSX($file['tmp_name']);
            } else {
                $content = file_get_contents($file['tmp_name']);
                $lines = explode("\n", $content);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $data[] = explode("\t", $line);
                    }
                }
            }
            
            // ✅ تخطي الصف الأول إذا كان يحتوي على عناوين
            if (!empty($data) && isset($data[0][0])) {
                $firstRow = $data[0];
                $isHeader = false;
                foreach ($firstRow as $cell) {
                    if (strpos(strtolower($cell), 'الاسم') !== false || 
                        strpos(strtolower($cell), 'name') !== false ||
                        strpos(strtolower($cell), 'sku') !== false) {
                        $isHeader = true;
                        break;
                    }
                }
                if ($isHeader) {
                    array_shift($data);
                }
            }
            
            $imported = 0;
            $errors = 0;
            
            foreach ($data as $row) {
                // ✅ التأكد من وجود 8 أعمدة
                while (count($row) < 8) {
                    $row[] = '';
                }
                
                $name = trim($row[0] ?? '');
                $sku = trim($row[1] ?? '');
                $barcode = trim($row[2] ?? '');
                $price = floatval($row[3] ?? 0);
                $cost = floatval($row[4] ?? 0);
                $quantity = intval($row[5] ?? 0);
                $min_quantity = intval($row[6] ?? 5);
                $category_name = trim($row[7] ?? '');
                
                if (empty($name) || $price <= 0) continue;
                
                // ✅ البحث عن القسم أو إنشائه
                $category_id = getOrCreateCategory($pdo, $category_name);
                
                // توليد SKU إذا كان فارغاً
                if (empty($sku)) {
                    $sku = generateUniqueSku($pdo);
                } else {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE sku = ?");
                    $stmt->execute([$sku]);
                    if ($stmt->fetchColumn() > 0) {
                        $sku = generateUniqueSku($pdo);
                    }
                }
                
                // توليد باركود إذا كان فارغاً
                if (empty($barcode)) {
                    $barcode = generateUniqueBarcode($pdo);
                } else {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ?");
                    $stmt->execute([$barcode]);
                    if ($stmt->fetchColumn() > 0) {
                        $barcode = generateUniqueBarcode($pdo);
                    }
                }
                
                try {
                    $stmt = $pdo->prepare("INSERT INTO products (name, sku, price, cost, quantity, min_quantity, category_id, barcode) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $sku, $price, $cost, $quantity, $min_quantity, $category_id, $barcode]);
                    $imported++;
                    
                    // ✅ تسجيل نشاط الإضافة
                    logActivity($pdo, 'add', 'product', $pdo->lastInsertId(), $name, null, json_encode($row), 'تم استيراد منتج جديد');
                    
                } catch (Exception $e) {
                    $errors++;
                }
            }
            
            // ✅ تحديث قائمة الأقسام بعد الاستيراد
            $categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();
            
            $message = "✅ تم استيراد $imported منتج بنجاح";
            if ($errors > 0) {
                $message .= " (فشل $errors منتج)";
            }
            $message_type = 'success';
        } else {
            $message = '❌ صيغة الملف غير مدعومة. يرجى استخدام ملف XLSX, XLS أو CSV';
            $message_type = 'error';
        }
    } else {
        $message = '❌ حدث خطأ في رفع الملف';
        $message_type = 'error';
    }
}

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($action == 'delete' && $id > 0) {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 1) {
        // ✅ جلب بيانات المنتج قبل الحذف لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        
        if ($product && $product['image'] && file_exists('../assets/images/products/' . $product['image'])) {
            unlink('../assets/images/products/' . $product['image']);
        }
        
        // ✅ تسجيل نشاط الحذف
        logActivity($pdo, 'delete', 'product', $id, $product['name'], json_encode($product), null, 'تم حذف المنتج');
        
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: products.php?msg=deleted');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['import_excel'])) {
    $name = trim($_POST['name']);
    $sku = trim($_POST['sku']);
    $price = floatval($_POST['price']);
    $cost = floatval($_POST['cost'] ?? 0);
    $quantity = intval($_POST['quantity']);
    $min_quantity = intval($_POST['min_quantity'] ?? 5);
    $category_id = intval($_POST['category_id'] ?? 1);
    $barcode = trim($_POST['barcode']);
    
    if (empty($sku)) {
        $sku = generateUniqueSku($pdo);
    } else {
        if ($action == 'edit' && $id > 0) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE sku = ? AND id != ?");
            $stmt->execute([$sku, $id]);
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE sku = ?");
            $stmt->execute([$sku]);
        }
        if ($stmt->fetchColumn() > 0) {
            $sku = $sku . '-' . rand(100, 999);
        }
    }
    
    if (empty($barcode)) {
        $barcode = generateUniqueBarcode($pdo);
    } else {
        if ($action == 'edit' && $id > 0) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ? AND id != ?");
            $stmt->execute([$barcode, $id]);
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ?");
            $stmt->execute([$barcode]);
        }
        if ($stmt->fetchColumn() > 0) {
            $barcode = $barcode . rand(100, 999);
        }
    }
    
    $image_name = '';
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] == 0) {
        $upload_dir = '../assets/images/products/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
        if (in_array($ext, $allowed)) {
            $image_name = 'product_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $upload_path = $upload_dir . $image_name;
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                if ($action == 'edit' && $id > 0) {
                    $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
                    $stmt->execute([$id]);
                    $old = $stmt->fetch();
                    if ($old && $old['image'] && file_exists($upload_dir . $old['image'])) {
                        unlink($upload_dir . $old['image']);
                    }
                }
            } else {
                $image_name = '';
            }
        }
    }
    
    if ($action == 'edit' && $id > 0 && empty($image_name)) {
        $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $old = $stmt->fetch();
        $image_name = $old['image'] ?? '';
    }
    
    if ($action == 'edit' && $id > 0) {
        // ✅ جلب البيانات القديمة لتسجيل النشاط
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $old_data = $stmt->fetch();
        
        $stmt = $pdo->prepare("UPDATE products SET name=?, sku=?, price=?, cost=?, min_quantity=?, category_id=?, barcode=?, image=? WHERE id=?");
        $stmt->execute([$name, $sku, $price, $cost, $min_quantity, $category_id, $barcode, $image_name, $id]);
        
        // ✅ تسجيل نشاط التعديل
        logActivity($pdo, 'edit', 'product', $id, $name, json_encode($old_data), json_encode($_POST), 'تم تعديل بيانات المنتج');
        
        header('Location: products.php?msg=updated');
    } else {
        $stmt = $pdo->prepare("INSERT INTO products (name, sku, price, cost, quantity, min_quantity, category_id, barcode, image) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$name, $sku, $price, $cost, $quantity, $min_quantity, $category_id, $barcode, $image_name]);
        $product_id = $pdo->lastInsertId();
        
        // ✅ تسجيل نشاط الإضافة
        logActivity($pdo, 'add', 'product', $product_id, $name, null, json_encode($_POST), 'تم إضافة منتج جديد');
        
        header('Location: products.php?msg=added');
    }
    exit;
}

$product = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
}

$filter = isset($_GET['filter']) ? $_GET['filter'] : '';
if ($filter == 'low') {
    $products = $pdo->query("SELECT * FROM products WHERE quantity <= min_quantity ORDER BY quantity ASC")->fetchAll();
} else {
    $products = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
}

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المنتجات - <?php echo $system_name; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .products-container { padding: 20px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-warning { background: #ffc107; color: #000; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .btn-info { background: #17a2b8; color: #fff; }
        .table-container { overflow-x: auto; background: var(--bg-card); border-radius: 10px; box-shadow: var(--shadow); border: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--bg-hover); padding: 12px; text-align: right; color: var(--text-secondary); border-bottom: 2px solid var(--border-color); }
        td { padding: 12px; border-bottom: 1px solid var(--border-color); color: var(--text-primary); }
        tr:hover { background: var(--bg-hover); }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); padding: 30px; border-radius: 10px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; border: 1px solid var(--border-color); }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; color: var(--text-secondary); }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-color); outline: none; }
        .form-group input[type="file"] { padding: 8px; border: 2px dashed var(--border-color); cursor: pointer; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .product-image-preview { max-width: 120px; max-height: 120px; border-radius: 8px; border: 1px solid var(--border-color); padding: 5px; margin-top: 5px; object-fit: cover; }
        .product-image-thumb { width: 50px; height: 50px; object-fit: cover; border-radius: 5px; border: 1px solid var(--border-color); }
        .sku-auto { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .sku-auto .badge { background: #28a745; color: #fff; padding: 2px 8px; border-radius: 4px; font-size: 10px; }
        .barcode-auto { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
        .barcode-auto .badge { background: #17a2b8; color: #fff; padding: 2px 8px; border-radius: 4px; font-size: 10px; }
        .barcode-code { font-size: 13px; font-weight: bold; color: var(--text-primary); font-family: monospace; letter-spacing: 1px; }
        
        .import-section {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            padding: 10px 15px;
            background: var(--bg-secondary);
            border-radius: 8px;
            border: 1px solid var(--border-color);
            margin-bottom: 10px;
        }
        .import-section .btn { padding: 6px 14px; font-size: 12px; }
        .import-section input[type="file"] { padding: 6px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-input); color: var(--text-primary); }
        .import-section .file-label { font-size: 13px; font-weight: bold; color: var(--text-secondary); }
        .template-note { font-size: 11px; color: var(--text-muted); }
        
        /* ✅ تنسيق إضافة قسم جديد */
        .new-category-btn {
            background: #28a745;
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 2px 10px;
            font-size: 11px;
            cursor: pointer;
            margin-right: 5px;
            white-space: nowrap;
        }
        .new-category-btn:hover {
            background: #218838;
        }
        .category-input-group {
            display: flex;
            gap: 5px;
            align-items: center;
        }
        .category-input-group select {
            flex: 1;
        }
        .new-category-row {
            display: none;
            margin-top: 8px;
            padding: 10px;
            background: var(--bg-secondary);
            border-radius: 6px;
            border: 1px solid var(--border-color);
        }
        .new-category-row input {
            width: 65%;
            padding: 6px 10px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            background: var(--bg-input);
            color: var(--text-primary);
        }
        .new-category-row .btn {
            padding: 6px 14px;
            font-size: 12px;
        }
        
        @media (max-width: 768px) { 
            .form-row { grid-template-columns: 1fr; } 
            .header-actions { flex-direction: column; align-items: stretch; } 
            .btn { width: 100%; justify-content: center; } 
            .import-section { flex-direction: column; align-items: stretch; }
            .new-category-row input { width: 100%; margin-bottom: 5px; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="products-container">
            <div class="header-actions">
                <h2><i class="fas fa-box"></i> إدارة المنتجات</h2>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <input type="text" id="searchProduct" placeholder="🔍 بحث عن منتج..." style="padding:10px;border:2px solid var(--border-color);border-radius:5px;background:var(--bg-input);color:var(--text-primary);" onkeyup="filterProducts(this.value)">
                    <button class="btn btn-primary" onclick="openModal('add')"><i class="fas fa-plus"></i> إضافة منتج</button>
                    <a href="products.php?action=export_excel" class="btn btn-success"><i class="fas fa-file-excel"></i> تصدير Excel</a>
                    <a href="products.php?action=download_template" class="btn btn-info"><i class="fas fa-download"></i> نموذج فارغ (CSV)</a>
                    <button class="btn btn-warning" onclick="document.getElementById('importFile').click()"><i class="fas fa-upload"></i> استيراد Excel</button>
                    <?php if ($filter == 'low'): ?>
                        <a href="products.php" class="btn btn-secondary">عرض الكل</a>
                    <?php else: ?>
                        <a href="products.php?filter=low" class="btn btn-warning"><i class="fas fa-exclamation-triangle"></i> المنخفضة</a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- ===== استيراد Excel ===== -->
            <div class="import-section">
                <span class="file-label"><i class="fas fa-file-excel"></i> استيراد منتجات:</span>
                <form method="POST" enctype="multipart/form-data" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <input type="file" name="excel_file" id="importFile" accept=".csv,.xls,.xlsx" style="display:none;" onchange="this.form.submit()">
                    <span style="font-size:13px;color:var(--text-muted);">اختر ملف XLSX, XLS أو CSV</span>
                    <input type="hidden" name="import_excel" value="1">
                </form>
                <span class="template-note">
                    <i class="fas fa-info-circle"></i> 
                    <a href="products.php?action=download_template" style="color:var(--primary-color);">تحميل النموذج (CSV)</a> لمعرفة تنسيق الأعمدة
                </span>
            </div>
            
            <?php if (isset($message)): ?>
                <div style="padding:15px;background:<?php echo $message_type == 'success' ? '#d4edda' : '#f8d7da'; ?>;color:<?php echo $message_type == 'success' ? '#155724' : '#721c24'; ?>;border-radius:5px;margin-bottom:20px;">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['msg'])): ?>
                <div style="padding:15px;background:#d4edda;color:#155724;border-radius:5px;margin-bottom:20px;">
                    <?php if ($_GET['msg'] == 'added') echo '✅ تم إضافة المنتج بنجاح';
                    elseif ($_GET['msg'] == 'updated') echo '✅ تم تحديث المنتج بنجاح (الكمية لم تتغير)';
                    elseif ($_GET['msg'] == 'deleted') echo '✅ تم حذف المنتج بنجاح'; ?>
                </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table>
                    <thead><tr><th>#</th><th>الصورة</th><th>المنتج</th><th>SKU</th><th>الباركود</th><th>سعر البيع</th><th>التكلفة</th><th>الكمية</th><th>القسم</th><th>الحالة</th><th>الإجراءات</th></tr></thead>
                    <tbody id="productsTable">
                        <?php if (count($products) > 0): ?>
                            <?php foreach ($products as $index => $p): 
                                $cat_name = '';
                                foreach ($categories as $cat) {
                                    if ($cat['id'] == $p['category_id']) {
                                        $cat_name = $cat['name'];
                                        break;
                                    }
                                }
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <?php if ($p['image'] && file_exists('../assets/images/products/' . $p['image'])): ?>
                                            <img src="../assets/images/products/<?php echo $p['image']; ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" class="product-image-thumb">
                                        <?php else: ?>
                                            <img src="../assets/images/default-product.jpg" alt="default" class="product-image-thumb" onerror="this.style.display='none'">
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($p['name']); ?></strong><br><small style="color:var(--text-muted);"><?php echo $cat_name; ?></small></td>
                                    <td><?php echo $p['sku']; ?></td>
                                    <td><span class="barcode-code"><?php echo $p['barcode'] ?? '-'; ?></span></td>
                                    <td><?php echo number_format($p['price'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo number_format($p['cost'], 2) . ' ' . $currency_name; ?></td>
                                    <td><?php echo $p['quantity']; ?></td>
                                    <td><span class="badge badge-info"><?php echo $cat_name; ?></span></td>
                                    <td>
                                        <?php if ($p['quantity'] > 10): ?>
                                            <span class="badge badge-success">متوفر</span>
                                        <?php elseif ($p['quantity'] > 0): ?>
                                            <span class="badge badge-warning">منخفض</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">نفذ</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-warning" style="padding:5px 10px;font-size:12px;" onclick="openModal('edit', <?php echo $p['id']; ?>)"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-danger" style="padding:5px 10px;font-size:12px;" onclick="confirmDelete(<?php echo $p['id']; ?>)"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="11" style="text-align:center;padding:40px;color:var(--text-muted);"><i class="fas fa-box-open" style="font-size:48px;display:block;margin-bottom:10px;"></i>لا توجد منتجات مسجلة</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- مودال إضافة/تعديل المنتج -->
    <div class="modal" id="productModal">
        <div class="modal-content">
            <h3 id="modalTitle"><i class="fas fa-plus"></i> إضافة منتج جديد</h3>
            <form method="POST" id="productForm" enctype="multipart/form-data">
                <input type="hidden" name="id" id="productId">
                <div class="form-row">
                    <div class="form-group">
                        <label>اسم المنتج *</label>
                        <input type="text" name="name" id="productName" required>
                    </div>
                    <div class="form-group">
                        <label>SKU</label>
                        <input type="text" name="sku" id="productSku" placeholder="اتركه فارغاً للتوليد التلقائي">
                        <div class="sku-auto"><span class="badge">⚡ سيتم توليده تلقائياً إذا تركته فارغاً</span></div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>سعر البيع *</label>
                        <input type="number" name="price" id="productPrice" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label>سعر التكلفة</label>
                        <input type="number" name="cost" id="productCost" step="0.01">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>الكمية *</label>
                        <input type="number" name="quantity" id="productQuantity" required <?php echo ($action == 'edit' && $id > 0) ? 'disabled' : ''; ?>>
                        <?php if ($action == 'edit' && $id > 0): ?>
                            <small style="color:#dc3545;display:block;margin-top:3px;">⛔ لا يمكن تعديل الكمية بعد الإضافة</small>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>الحد الأدنى</label>
                        <input type="number" name="min_quantity" id="productMinQuantity" value="5">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>التصنيف *</label>
                        <div class="category-input-group">
                            <select name="category_id" id="productCategory" required>
                                <option value="">-- اختر القسم --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php echo (isset($product) && $product['category_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="new-category-btn" onclick="toggleNewCategory()" title="إضافة قسم جديد">
                                <i class="fas fa-plus"></i> قسم
                            </button>
                        </div>
                        <div class="new-category-row" id="newCategoryRow">
                            <input type="text" id="newCategoryName" placeholder="أدخل اسم القسم الجديد">
                            <button type="button" class="btn btn-success btn-sm" onclick="saveNewCategory()"><i class="fas fa-save"></i> حفظ</button>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="cancelNewCategory()"><i class="fas fa-times"></i> إلغاء</button>
                        </div>
                        <small style="color:var(--text-muted);display:block;margin-top:3px;">
                            <a href="categories.php" target="_blank">📂 إدارة الأقسام</a>
                        </small>
                    </div>
                    <div class="form-group">
                        <label>🏷️ الباركود</label>
                        <input type="text" name="barcode" id="productBarcode" placeholder="اتركه فارغاً للتوليد التلقائي (أرقام فقط)">
                        <div class="barcode-auto"><span class="badge">⚡ سيتم توليده تلقائياً (أرقام فقط) إذا تركته فارغاً</span></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>🖼️ صورة المنتج</label>
                    <input type="file" name="image" id="productImage" accept="image/*" onchange="previewImage(event)">
                    <small style="color:var(--text-muted);display:block;margin-top:3px;">يُفضل استخدام صور بحجم 500x500 بكسل (jpg, png, gif, webp)</small>
                    <div id="imagePreview" style="margin-top:10px;display:none;">
                        <img id="previewImg" src="#" alt="معاينة الصورة" class="product-image-preview">
                        <button type="button" class="btn btn-danger btn-sm" onclick="removeImage()" style="padding:2px 8px;font-size:11px;">✕ إزالة</button>
                    </div>
                    <?php if ($product && $product['image'] && file_exists('../assets/images/products/' . $product['image'])): ?>
                        <div id="currentImage" style="margin-top:10px;">
                            <img src="../assets/images/products/<?php echo $product['image']; ?>" alt="الصورة الحالية" class="product-image-preview">
                            <small style="display:block;color:var(--text-muted);">الصورة الحالية</small>
                        </div>
                    <?php endif; ?>
                    <input type="hidden" name="old_image" id="oldImage" value="<?php echo $product['image'] ?? ''; ?>">
                </div>
                
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="submit" class="btn btn-success" style="flex:1;">💾 حفظ</button>
                    <button type="button" class="btn btn-danger" onclick="closeModal()" style="flex:1;">إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(action, id = null) {
            const modal = document.getElementById('productModal');
            const form = document.getElementById('productForm');
            const title = document.getElementById('modalTitle');
            const quantityInput = document.getElementById('productQuantity');
            
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('newCategoryRow').style.display = 'none';
            
            if (action === 'add') {
                title.innerHTML = '<i class="fas fa-plus"></i> إضافة منتج جديد';
                form.action = 'products.php?action=add';
                document.getElementById('productId').value = '';
                document.getElementById('productName').value = '';
                document.getElementById('productSku').value = '';
                document.getElementById('productPrice').value = '';
                document.getElementById('productCost').value = '';
                document.getElementById('productQuantity').value = '';
                document.getElementById('productQuantity').disabled = false;
                document.getElementById('productMinQuantity').value = '5';
                document.getElementById('productCategory').value = '';
                document.getElementById('productBarcode').value = '';
                document.getElementById('productImage').value = '';
                document.getElementById('oldImage').value = '';
                document.getElementById('currentImage')?.remove();
                document.querySelector('#productQuantity + small')?.remove();
            } else if (action === 'edit' && id) {
                title.innerHTML = '<i class="fas fa-edit"></i> تعديل المنتج';
                form.action = 'products.php?action=edit&id=' + id;
                
                fetch('ajax/get_product.php?id=' + id)
                    .then(r => r.json())
                    .then(data => {
                        document.getElementById('productId').value = data.id;
                        document.getElementById('productName').value = data.name;
                        document.getElementById('productSku').value = data.sku;
                        document.getElementById('productPrice').value = data.price;
                        document.getElementById('productCost').value = data.cost;
                        document.getElementById('productQuantity').value = data.quantity;
                        document.getElementById('productQuantity').disabled = true;
                        document.getElementById('productMinQuantity').value = data.min_quantity || 5;
                        document.getElementById('productCategory').value = data.category_id || '';
                        document.getElementById('productBarcode').value = data.barcode || '';
                        document.getElementById('oldImage').value = data.image || '';
                        
                        const qtyGroup = document.getElementById('productQuantity').closest('.form-group');
                        let small = qtyGroup.querySelector('small');
                        if (!small) {
                            small = document.createElement('small');
                            small.style.cssText = 'color:#dc3545;display:block;margin-top:3px;';
                            small.textContent = '⛔ لا يمكن تعديل الكمية بعد الإضافة';
                            qtyGroup.appendChild(small);
                        }
                        
                        if (data.image) {
                            const container = document.querySelector('.modal-content');
                            const existing = document.getElementById('currentImage');
                            if (existing) existing.remove();
                            
                            const div = document.createElement('div');
                            div.id = 'currentImage';
                            div.style.marginTop = '10px';
                            div.innerHTML = `
                                <img src="../assets/images/products/${data.image}" alt="الصورة الحالية" class="product-image-preview">
                                <small style="display:block;color:var(--text-muted);">الصورة الحالية</small>
                            `;
                            document.getElementById('imagePreview').parentNode.appendChild(div);
                        }
                    });
            }
            modal.classList.add('active');
            modal.style.display = 'flex';
        }
        
        function closeModal() {
            document.getElementById('productModal').classList.remove('active');
            document.getElementById('productModal').style.display = 'none';
        }
        
        function confirmDelete(id) {
            if (confirm('هل أنت متأكد من حذف هذا المنتج؟')) {
                window.location.href = 'products.php?action=delete&id=' + id + '&confirm=1';
            }
        }
        
        function filterProducts(query) {
            const rows = document.querySelectorAll('#productsTable tr');
            const t = query.toLowerCase().trim();
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(t) ? '' : 'none';
            });
        }
        
        function previewImage(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('imagePreview');
            const img = document.getElementById('previewImg');
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    img.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(file);
                const current = document.getElementById('currentImage');
                if (current) current.style.display = 'none';
            } else {
                preview.style.display = 'none';
            }
        }
        
        function removeImage() {
            document.getElementById('productImage').value = '';
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('oldImage').value = '';
            const current = document.getElementById('currentImage');
            if (current) current.style.display = 'block';
        }
        
        // ============================================
        // ✅ إضافة قسم جديد من نموذج المنتج (AJAX)
        // ============================================
        function toggleNewCategory() {
            const row = document.getElementById('newCategoryRow');
            if (row.style.display === 'none') {
                row.style.display = 'block';
                document.getElementById('newCategoryName').value = '';
                document.getElementById('newCategoryName').focus();
            } else {
                row.style.display = 'none';
            }
        }
        
        function cancelNewCategory() {
            document.getElementById('newCategoryRow').style.display = 'none';
            document.getElementById('newCategoryName').value = '';
        }
        
        function saveNewCategory() {
            const name = document.getElementById('newCategoryName').value.trim();
            if (!name) {
                showToast('❌ الرجاء إدخال اسم القسم', 'error');
                return;
            }
            
            showToast('⏳ جاري إضافة القسم...', 'info');
            
            fetch('ajax/add_category_quick.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'name=' + encodeURIComponent(name)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('HTTP error ' + response.status);
                }
                return response.json();
            })
            .then(result => {
                console.log('✅ Response from server:', result);
                
                if (result.success) {
                    const select = document.getElementById('productCategory');
                    const option = document.createElement('option');
                    option.value = result.id;
                    option.textContent = name;
                    select.appendChild(option);
                    select.value = result.id;
                    
                    document.getElementById('newCategoryRow').style.display = 'none';
                    document.getElementById('newCategoryName').value = '';
                    
                    showToast('✅ ' + result.message, 'success');
                } else {
                    showToast('❌ ' + result.message, 'error');
                }
            })
            .catch(error => {
                console.error('❌ Fetch error:', error);
                showToast('❌ حدث خطأ في إضافة القسم: ' + error.message, 'error');
            });
        }
        
        // ============================================
        // ✅ Toast Notifications
        // ============================================
        function showToast(message, type) {
            const oldToasts = document.querySelectorAll('.custom-toast');
            oldToasts.forEach(t => t.remove());
            
            const container = document.getElementById('toast-container') || createToastContainer();
            const toast = document.createElement('div');
            toast.className = 'custom-toast';
            
            const colors = { success: '#28a745', error: '#dc3545', info: '#17a2b8', warning: '#ffc107' };
            const icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
            
            toast.style.cssText = 'background:var(--bg-card);padding:12px 18px;border-radius:8px;box-shadow:var(--shadow-hover);margin-bottom:8px;border-right:4px solid ' + colors[type] + ';animation:slideInRight 0.3s ease;display:flex;align-items:center;gap:10px;border:1px solid var(--border-color);font-size:14px;z-index:9999;';
            toast.innerHTML = '<span>' + (icons[type] || 'ℹ️') + '</span><span style="flex:1;color:var(--text-primary);">' + message + '</span><button onclick="this.parentElement.remove()" style="background:none;border:none;font-size:16px;cursor:pointer;color:var(--text-muted);">✕</button>';
            container.appendChild(toast);
            
            setTimeout(() => { 
                toast.style.animation = 'slideOutRight 0.3s ease'; 
                setTimeout(() => toast.remove(), 300); 
            }, 4000);
        }
        
        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:15px;left:15px;z-index:9999;max-width:350px;width:100%;';
            document.body.appendChild(container);
            const style = document.createElement('style');
            style.textContent = '@keyframes slideInRight{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}@keyframes slideOutRight{from{transform:translateX(0);opacity:1;}to{transform:translateX(100%);opacity:0;}}';
            document.head.appendChild(style);
            return container;
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('productModal');
            if (event.target === modal) { closeModal(); }
        }
    </script>
</body>
</html>