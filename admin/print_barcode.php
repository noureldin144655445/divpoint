<?php
/**
 * طباعة باركود المنتجات - متوافق مع طابعات الباركود
 * المسار: admin/print_barcode.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../includes/auth.php';
checkLogin();
checkActivation();
require_once '../includes/database.php';
require_once '../includes/functions.php';

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();

// جلب إعدادات الطباعة
$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'print_%'");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$barcode_width = $settings['print_barcode_width'] ?? 2;
$barcode_height = $settings['print_barcode_height'] ?? 1;
$per_row = $settings['print_barcode_per_row'] ?? 1;
$paper_width = $settings['print_barcode_paper_width'] ?? 25;
$paper_height = $settings['print_barcode_paper_height'] ?? 38;

// جلب المنتجات
$products = $pdo->query("SELECT id, name, sku, price, barcode FROM products ORDER BY name ASC")->fetchAll();

// دالة توليد باركود SVG
function generateBarcodeSVG($text, $width = 300, $height = 100) {
    $code39 = [
        '0' => '101001101101', '1' => '110100101011', '2' => '101100101011',
        '3' => '110110010101', '4' => '101001101011', '5' => '110100110101',
        '6' => '101100110101', '7' => '101001011011', '8' => '110100101101',
        '9' => '101100101101', 'A' => '110101001011', 'B' => '101101001011',
        'C' => '110110100101', 'D' => '101011001011', 'E' => '110101100101',
        'F' => '101101100101', 'G' => '101010011011', 'H' => '110101001101',
        'I' => '101101001101', 'J' => '101011001101', 'K' => '110101010011',
        'L' => '101101010011', 'M' => '110110101001', 'N' => '101011010011',
        'O' => '110101101001', 'P' => '101101101001', 'Q' => '101010110011',
        'R' => '110101011001', 'S' => '101101011001', 'T' => '101011011001',
        'U' => '110010101011', 'V' => '100110101011', 'W' => '110011010101',
        'X' => '100101101011', 'Y' => '110010110101', 'Z' => '100110110101',
        '-' => '100101011011', '.' => '110010101101', ' ' => '100110101101',
        '$' => '100100100101', '/' => '100100101001', '+' => '100101001001',
        '%' => '101001001001', '*' => '100101101101'
    ];

    $display_text = $text;
    $text = strtoupper($text);
    $text = '*' . $text . '*';
    
    $barcode = '';
    for ($i = 0; $i < strlen($text); $i++) {
        $char = $text[$i];
        if (isset($code39[$char])) {
            $barcode .= $code39[$char];
            if ($i < strlen($text) - 1) {
                $barcode .= '0';
            }
        }
    }
    
    $bar_count = strlen($barcode);
    $bar_width = $width / $bar_count;
    
    $text_height = 18;
    $total_height = $height + $text_height;
    
    $svg = '<svg width="' . $width . '" height="' . $total_height . '" xmlns="http://www.w3.org/2000/svg">';
    $svg .= '<rect width="100%" height="100%" fill="white"/>';
    
    for ($i = 0; $i < $bar_count; $i++) {
        $bit = $barcode[$i];
        if ($bit == '1') {
            $bar_height = $height * 0.85;
            $y = $height - $bar_height;
            $svg .= '<rect x="' . ($i * $bar_width) . '" y="' . $y . '" width="' . $bar_width . '" height="' . $bar_height . '" fill="black"/>';
        }
    }
    
    $svg .= '<text x="50%" y="' . ($height + 14) . '" font-family="monospace" font-size="12" text-anchor="middle" fill="black">' . $display_text . '</text>';
    $svg .= '</svg>';
    
    return $svg;
}

// معالجة طباعة الباركود
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'])) {
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    
    $print_items = [];
    foreach ($product_ids as $index => $id) {
        if (!empty($id) && isset($quantities[$index]) && $quantities[$index] > 0) {
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$id]);
            $product = $stmt->fetch();
            if ($product) {
                $print_items[] = [
                    'product' => $product,
                    'quantity' => intval($quantities[$index])
                ];
            }
        }
    }
    
    if (count($print_items) > 0) {
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>طباعة باركود</title>
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body { font-family: 'Tahoma', Arial, sans-serif; padding: 20px; direction: rtl; background: #fff; }
                .barcode-grid { display: grid; grid-template-columns: repeat(<?php echo $per_row; ?>, 1fr); gap: 15px; max-width: 100%; }
                .barcode-item { border: 1px solid #ddd; padding: 12px 8px; text-align: center; border-radius: 4px; background: #fff; page-break-inside: avoid; }
                .barcode-item .product-name { font-size: 13px; font-weight: bold; margin-bottom: 6px; }
                .barcode-item .product-price { font-size: 12px; color: #28a745; margin-top: 4px; font-weight: bold; }
                .barcode-item .product-sku { font-size: 10px; color: #999; margin-top: 2px; }
                .barcode-item svg { max-width: 100%; height: auto; display: block; margin: 5px auto; }
                .print-header { text-align: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #333; }
                .print-header h1 { font-size: 18px; }
                .print-header .info { font-size: 12px; color: #999; }
                .btn-print { display: block; margin: 20px auto; padding: 10px 30px; background: #1a1a2e; color: #fff; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; }
                .btn-print:hover { background: #2d2d4a; }
                @media print { .btn-print { display: none !important; } body { padding: 5px; } .barcode-item { border-color: #ccc; } .print-header { display: none !important; } }
                @media (max-width: 768px) { .barcode-grid { grid-template-columns: repeat(2, 1fr); } }
                @media (max-width: 480px) { .barcode-grid { grid-template-columns: 1fr; } }
                @media print { @page { size: <?php echo $paper_width; ?>mm <?php echo $paper_height; ?>mm; margin: 1mm; } body { padding: 1mm !important; margin: 0 !important; font-size: 7px !important; } .barcode-grid { grid-template-columns: 1fr !important; gap: 2px !important; } .barcode-item { padding: 2px !important; border: none !important; border-radius: 0 !important; } .barcode-item .product-name { font-size: 6px !important; margin-bottom: 1px !important; } .barcode-item .product-price { font-size: 6px !important; margin-top: 1px !important; } .barcode-item .product-sku { font-size: 5px !important; margin-top: 1px !important; } .barcode-item svg { max-width: 100% !important; height: auto !important; margin: 1px auto !important; } .print-header { display: none !important; } .btn-print { display: none !important; } }
            </style>
        </head>
        <body>
            <div class="print-header">
                <h1>🏷️ باركود المنتجات</h1>
                <div class="info"><?php echo $system_name; ?> | <?php echo date('Y-m-d H:i'); ?></div>
            </div>
            
            <div class="barcode-grid">
                <?php foreach ($print_items as $item): 
                    $product = $item['product'];
                    for ($i = 0; $i < $item['quantity']; $i++): 
                        $svg = generateBarcodeSVG($product['barcode'] ?? $product['sku'], $barcode_width * 80, $barcode_height * 50);
                ?>
                    <div class="barcode-item">
                        <div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                        <?php echo $svg; ?>
                        <div class="product-price"><?php echo number_format($product['price'], 2) . ' ' . $currency_name; ?></div>
                        <div class="product-sku"><?php echo $product['sku']; ?></div>
                    </div>
                <?php endfor; endforeach; ?>
            </div>
            
            <button class="btn-print" onclick="window.print()">🖨️ طباعة الباركود</button>
        </body>
        </html>
        <?php
        exit;
    } else {
        $error = '❌ لم يتم اختيار أي منتج';
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طباعة باركود</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .barcode-container { padding: 20px; max-width: 900px; margin: 0 auto; }
        .card { background: var(--bg-card); border-radius: 10px; padding: 25px; box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 20px; }
        .card-title { font-size: 18px; font-weight: bold; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--border-color); }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #28a745; color: #fff; }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .product-item { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
        .product-item select { flex: 2; min-width: 150px; padding: 8px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); }
        .product-item input { width: 70px; padding: 8px; border: 2px solid var(--border-color); border-radius: 5px; background: var(--bg-input); color: var(--text-primary); text-align: center; }
        .settings-info { background: #d1ecf1; padding: 12px 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #bee5eb; color: #0c5460; font-size: 13px; }
        .alert-danger { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
        @media (max-width: 768px) { .product-item { flex-direction: column; align-items: stretch; } .product-item select { flex: 1; } .product-item input { width: 100%; } .btn { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="barcode-container">
            <h2><i class="fas fa-barcode"></i> طباعة باركود المنتجات</h2>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="settings-info">
                <strong>⚙️ إعدادات طباعة الباركود:</strong>
                مقاس الورق: <strong><?php echo $paper_width; ?> × <?php echo $paper_height; ?> ملم</strong> |
                عرض الباركود: <strong><?php echo $barcode_width; ?> سم</strong> |
                ارتفاع الباركود: <strong><?php echo $barcode_height; ?> سم</strong> |
                عدد الباركودات في الصف: <strong><?php echo $per_row; ?></strong>
                <br>
                <small>يمكنك تغيير هذه الإعدادات من <a href="settings.php">الإعدادات</a></small>
            </div>
            
            <div class="card">
                <div class="card-title">📋 اختيار المنتجات</div>
                <form method="POST">
                    <div id="productsList">
                        <div class="product-item">
                            <select name="product_id[]">
                                <option value="">-- اختر منتج --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> (<?php echo $p['sku']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="quantity[]" value="1" min="1" max="100" placeholder="عدد">
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeProductRow(this)"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    
                    <div style="display:flex;gap:10px;margin-top:15px;flex-wrap:wrap;">
                        <button type="button" class="btn btn-primary" onclick="addProductRow()"><i class="fas fa-plus"></i> إضافة منتج</button>
                        <button type="submit" class="btn btn-success"><i class="fas fa-print"></i> طباعة الباركود</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let productOptions = <?php 
            $options = '<option value="">-- اختر منتج --</option>';
            foreach ($products as $p) {
                $options .= '<option value="' . $p['id'] . '">' . addslashes($p['name']) . ' (' . $p['sku'] . ')</option>';
            }
            echo json_encode($options);
        ?>;
        
        function addProductRow() {
            const container = document.getElementById('productsList');
            const row = document.createElement('div');
            row.className = 'product-item';
            row.innerHTML = `
                <select name="product_id[]">
                    ${productOptions}
                </select>
                <input type="number" name="quantity[]" value="1" min="1" max="100" placeholder="عدد">
                <button type="button" class="btn btn-danger btn-sm" onclick="removeProductRow(this)"><i class="fas fa-times"></i></button>
            `;
            container.appendChild(row);
        }
        
        function removeProductRow(btn) {
            const rows = document.querySelectorAll('.product-item');
            if (rows.length > 1) {
                btn.parentElement.remove();
            } else {
                alert('❌ لا يمكن حذف الصف الأخير');
            }
        }
    </script>
</body>
</html>