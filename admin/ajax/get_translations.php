<?php
/**
 * جلب الترجمات عبر AJAX
 * المسار: admin/ajax/get_translations.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/language.php';

$lang = isset($_GET['lang']) ? $_GET['lang'] : getCurrentLanguage();
$translations = loadLanguageFile($lang);

// ✅ التأكد من وجود الترجمات
if (empty($translations)) {
    $translations = ['error' => 'لا توجد ترجمات لهذه اللغة'];
}

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'language' => $lang,
    'translations' => $translations
]);