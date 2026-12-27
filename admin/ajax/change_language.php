<?php
/**
 * تغيير اللغة عبر AJAX
 * المسار: admin/ajax/change_language.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/language.php';

$lang = isset($_POST['lang']) ? $_POST['lang'] : 'ar';
$allowed = ['ar', 'en', 'fr', 'es', 'de'];

if (in_array($lang, $allowed)) {
    // ✅ تغيير اللغة
    setLanguage($lang);
    
    // ✅ تحميل الترجمات
    $translations = loadLanguageFile($lang);
    
    echo json_encode([
        'success' => true,
        'language' => $lang,
        'language_name' => getLanguageName($lang),
        'direction' => getLanguageDirection($lang),
        'translations' => $translations
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'لغة غير مدعومة'
    ]);
}