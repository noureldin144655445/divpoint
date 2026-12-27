<?php
/**
 * دوال نظام الباركود
 * المسار: includes/barcode.php
 */

/**
 * توليد باركود
 */
function generateBarcode($productId, $prefix = 'BAR') {
    return $prefix . '-' . str_pad($productId, 6, '0', STR_PAD_LEFT);
}

/**
 * التحقق من صحة الباركود
 */
function validateBarcode($barcode) {
    return preg_match('/^[A-Z]{3}-[0-9]{6}$/', $barcode);
}

/**
 * استخراج معرف المنتج من الباركود
 */
function extractProductIdFromBarcode($barcode) {
    if (!validateBarcode($barcode)) {
        return null;
    }
    $parts = explode('-', $barcode);
    return (int)$parts[1];
}