<?php
/**
 * توليد باركود للمنتج - نسخة محسنة للطابعات
 * المسار: admin/ajax/generate_barcode.php
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../includes/auth.php';
checkLogin();

$text = $_GET['text'] ?? '1234567890';
$width = isset($_GET['width']) ? intval($_GET['width']) : 400;
$height = isset($_GET['height']) ? intval($_GET['height']) : 150;

// ============================================
// ✅ توليد باركود Code39 عالي الدقة
// ============================================
function generateHighQualityBarcode($text, $width, $height) {
    // خريطة Code39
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
    
    // إنشاء الصورة بدقة عالية
    $image = imagecreatetruecolor($width, $height);
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    
    // تعبئة الخلفية باللون الأبيض
    imagefilledrectangle($image, 0, 0, $width, $height, $white);
    
    // حساب عرض الشريط
    $bar_count = strlen($barcode);
    $bar_width = $width / $bar_count;
    
    // رسم الباركود بجودة عالية
    for ($i = 0; $i < $bar_count; $i++) {
        $bit = $barcode[$i];
        $x1 = $i * $bar_width;
        $x2 = ($i + 1) * $bar_width;
        $bar_height = ($bit == '1') ? $height * 0.85 : $height * 0.30;
        $y1 = $height - $bar_height;
        
        if ($bit == '1') {
            imagefilledrectangle($image, $x1, $y1, $x2, $height, $black);
        }
    }
    
    // إضافة النص أسفل الباركود
    $font_size = 5;
    $text_width = imagefontwidth($font_size) * strlen($text);
    $text_x = ($width - $text_width) / 2;
    $text_y = $height - 15;
    imagestring($image, $font_size, $text_x, $text_y, $text, $black);
    
    return $image;
}

// ============================================
// ✅ عرض الصورة
// ============================================
header('Content-Type: image/png');
$image = generateHighQualityBarcode($text, $width, $height);
imagepng($image);
imagedestroy($image);