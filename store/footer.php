<?php
/**
 * الفوتر الموحد للمتجر - تصميم احترافي
 * المسار: store/footer.php
 * ✅ جلب جميع البيانات من إعدادات المتجر
 * ✅ تصميم احترافي أنيق وبسيط
 * ✅ عرض اسم المتجر ومعلومات التواصل
 * ✅ عرض حقوق النشر
 */

// ✅ بدء الجلسة باسم المتجر
if (session_status() === PHP_SESSION_NONE) {
    session_name('STORE_SESSION');
    session_start();
}

// ✅ جلب المتغيرات العامة
global $pdo;

$system_name = $_SESSION['system_name'] ?? 'نظام المبيعات';
$currency_name = getCurrencySymbol();

// ✅ جلب إعدادات المتجر من قاعدة البيانات
$store_settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'store_%'");
while ($row = $stmt->fetch()) {
    $store_settings[$row['setting_key']] = $row['setting_value'];
}

// ✅ استخدام اسم المتجر من الإعدادات إذا كان موجوداً
if (!empty($store_settings['store_name'])) {
    $system_name = $store_settings['store_name'];
}

// ✅ نص حقوق النشر
$copyright_text = $store_settings['store_footer_copyright'] ?? 'جميع الحقوق محفوظة';
$footer_text = $store_settings['store_footer_text'] ?? '';

// ✅ معلومات التواصل
$store_phone = $store_settings['store_phone'] ?? '';
$store_email = $store_settings['store_email'] ?? '';
$store_address = $store_settings['store_address'] ?? '';
$store_working_hours = $store_settings['store_working_hours'] ?? '';

// ✅ روابط التواصل الاجتماعي
$social_facebook = $store_settings['store_social_facebook'] ?? '';
$social_instagram = $store_settings['store_social_instagram'] ?? '';
$social_whatsapp = $store_settings['store_social_whatsapp'] ?? '';
?>

<footer class="footer-premium">
    <div class="footer-container">
        
        <!-- ===== المحتوى الرئيسي ===== -->
        <div class="footer-main">
            
            <!-- ✅ العمود 1: اسم المتجر -->
            <div class="footer-brand">
                <div class="footer-logo">
                    <span class="logo-icon">🛒</span>
                    <span class="logo-text"><?php echo htmlspecialchars($system_name); ?></span>
                </div>
                <?php if (!empty($footer_text)): ?>
                    <p class="footer-tagline"><?php echo nl2br(htmlspecialchars($footer_text)); ?></p>
                <?php endif; ?>
            </div>
            
            <!-- ✅ العمود 2: معلومات التواصل -->
            <div class="footer-info">
                <h4 class="info-title">معلومات التواصل</h4>
                <ul class="info-list">
                    <?php if (!empty($store_phone)): ?>
                        <li>
                            <i class="fas fa-phone-alt"></i>
                            <span><?php echo htmlspecialchars($store_phone); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($store_email)): ?>
                        <li>
                            <i class="fas fa-envelope"></i>
                            <span><?php echo htmlspecialchars($store_email); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($store_address)): ?>
                        <li>
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($store_address); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($store_working_hours)): ?>
                        <li>
                            <i class="fas fa-clock"></i>
                            <span><?php echo htmlspecialchars($store_working_hours); ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
            
            <!-- ✅ العمود 3: وسائل التواصل الاجتماعي -->
            <div class="footer-social">
                <h4 class="social-title">تابعنا</h4>
                <div class="social-icons">
                    <?php if (!empty($social_facebook)): ?>
                        <a href="<?php echo htmlspecialchars($social_facebook); ?>" target="_blank" class="social-link fb" aria-label="فيسبوك">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($social_instagram)): ?>
                        <a href="<?php echo htmlspecialchars($social_instagram); ?>" target="_blank" class="social-link ig" aria-label="إنستغرام">
                            <i class="fab fa-instagram"></i>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($social_whatsapp)): ?>
                        <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $social_whatsapp); ?>" target="_blank" class="social-link wa" aria-label="واتساب">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
        </div>
        
        <!-- ===== الخط الفاصل ===== -->
        <div class="footer-divider"></div>
        
        <!-- ===== حقوق النشر ===== -->
        <div class="footer-bottom">
            <p class="copyright">
                &copy; <?php echo date('Y'); ?> 
                <span class="brand-name"><?php echo htmlspecialchars($system_name); ?></span>
                <span class="separator">•</span>
                <?php echo htmlspecialchars($copyright_text); ?>
            </p>
            <p class="credit">

                تم التصميم بواسطة <span class="dev">شركة نقط تطوير - DIV POINT</span>
            </p>
        </div>
        
    </div>
</footer>

<style>
/* ============================================ */
/* ✅ الفوتر - تصميم احترافي أنيق */
/* ============================================ */

.footer-premium {
    background: linear-gradient(160deg, #0a0a1a 0%, #141432 40%, #0f0c29 100%);
    color: rgba(255, 255, 255, 0.85);
    border-top: 3px solid #f7971e;
    margin-top: 50px;
    padding: 40px 0 20px;
    position: relative;
    overflow: hidden;
}

/* ✅ تأثير خلفية متحركة */
.footer-premium::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(ellipse at 30% 50%, rgba(247, 151, 30, 0.04) 0%, transparent 60%);
    animation: premiumGlow 20s ease-in-out infinite alternate;
    pointer-events: none;
}

@keyframes premiumGlow {
    0% { transform: translate(0, 0) scale(1); }
    100% { transform: translate(5%, 5%) scale(1.3); }
}

/* ✅ خط متوهج في الأعلى */
.footer-premium::after {
    content: '';
    position: absolute;
    top: -3px;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, transparent, #f7971e, #ff6b35, #f7971e, transparent);
    background-size: 200% 100%;
    animation: shimmerLine 4s linear infinite;
    z-index: 2;
}

@keyframes shimmerLine {
    0% { background-position: -200% 0; }
    100% { background-position: 200% 0; }
}

.footer-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 25px;
    position: relative;
    z-index: 1;
}

/* ===== المحتوى الرئيسي ===== */
.footer-main {
    display: grid;
    grid-template-columns: 1.2fr 1.5fr 1fr;
    gap: 50px;
    padding: 10px 0 25px;
    align-items: start;
}

/* ===== العلامة التجارية ===== */
.footer-brand {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.footer-logo {
    display: flex;
    align-items: center;
    gap: 14px;
}

.logo-icon {
    font-size: 36px;
    animation: floatLogo 4s ease-in-out infinite;
}

@keyframes floatLogo {
    0%, 100% { transform: translateY(0) rotate(0deg); }
    50% { transform: translateY(-6px) rotate(-3deg); }
}

.logo-text {
    font-size: 28px;
    font-weight: 800;
    background: linear-gradient(135deg, #ffffff 0%, #f7971e 80%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    letter-spacing: 1px;
}

.footer-tagline {
    color: rgba(255, 255, 255, 0.4);
    font-size: 14px;
    line-height: 1.8;
    margin: 5px 0 0;
    max-width: 300px;
}

/* ===== معلومات التواصل ===== */
.footer-info {
    display: flex;
    flex-direction: column;
}

.info-title {
    color: #f7971e;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 15px;
    position: relative;
    padding-bottom: 10px;
    letter-spacing: 0.5px;
}

.info-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    right: 0;
    width: 35px;
    height: 3px;
    background: linear-gradient(90deg, #f7971e, #ff6b35);
    border-radius: 3px;
}

.info-list {
    list-style: none;
    padding: 0;
    margin: 0;
}

.info-list li {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 7px 0;
    color: rgba(255, 255, 255, 0.7);
    font-size: 14px;
    transition: all 0.3s ease;
    border-bottom: 1px solid rgba(255, 255, 255, 0.03);
}

.info-list li:last-child {
    border-bottom: none;
}

.info-list li:hover {
    color: #fff;
    transform: translateX(-4px);
}

.info-list li i {
    width: 20px;
    color: #f7971e;
    font-size: 15px;
    text-align: center;
    transition: all 0.3s ease;
}

.info-list li:hover i {
    transform: scale(1.2);
}

/* ===== وسائل التواصل الاجتماعي ===== */
.footer-social {
    display: flex;
    flex-direction: column;
}

.social-title {
    color: #f7971e;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 15px;
    position: relative;
    padding-bottom: 10px;
    letter-spacing: 0.5px;
}

.social-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    right: 0;
    width: 35px;
    height: 3px;
    background: linear-gradient(90deg, #f7971e, #ff6b35);
    border-radius: 3px;
}

.social-icons {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.social-link {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    border-radius: 14px;
    color: #fff;
    font-size: 18px;
    text-decoration: none;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.08);
    transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
    position: relative;
    overflow: hidden;
}

.social-link::before {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 14px;
    opacity: 0;
    transition: opacity 0.4s ease;
}

.social-link:hover {
    transform: translateY(-5px) scale(1.08);
    box-shadow: 0 12px 40px rgba(0,0,0,0.4);
}

.social-link i {
    position: relative;
    z-index: 1;
}

/* ✅ ألوان كل منصة */
.social-link.fb::before {
    background: linear-gradient(135deg, #1877f2, #0d65d9);
}
.social-link.fb:hover {
    border-color: #1877f2;
    box-shadow: 0 8px 30px rgba(24, 119, 242, 0.3);
}

.social-link.ig::before {
    background: linear-gradient(135deg, #f09433, #e6683c, #dc2743, #cc2366, #bc1888);
}
.social-link.ig:hover {
    border-color: #e4405f;
    box-shadow: 0 8px 30px rgba(228, 64, 95, 0.3);
}

.social-link.wa::before {
    background: linear-gradient(135deg, #25d366, #1da851);
}
.social-link.wa:hover {
    border-color: #25d366;
    box-shadow: 0 8px 30px rgba(37, 211, 102, 0.3);
}

.social-link:hover::before {
    opacity: 1;
}

/* ===== الخط الفاصل ===== */
.footer-divider {
    border: none;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(247, 151, 30, 0.2), transparent);
    margin: 10px 0 15px;
}

/* ===== القسم السفلي ===== */
.footer-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    padding: 10px 0 5px;
}

.copyright {
    color: rgba(255, 255, 255, 0.35);
    font-size: 13px;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.copyright .brand-name {
    color: rgba(255, 255, 255, 0.7);
    font-weight: 600;
}

.copyright .separator {
    color: rgba(255, 255, 255, 0.15);
}

.credit {
    color: rgba(255, 255, 255, 0.2);
    font-size: 12px;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.credit i {
    color: #f7971e;
    font-size: 12px;
}

.credit .dev {
    color: rgba(255, 255, 255, 0.3);
    font-weight: 500;
    transition: all 0.3s ease;
}

.credit .dev:hover {
    color: #f7971e;
}

/* ===== التوافق مع الأجهزة ===== */
@media (max-width: 992px) {
    .footer-main {
        grid-template-columns: 1fr 1fr;
        gap: 35px;
    }
    
    .footer-brand {
        grid-column: 1 / -1;
        text-align: center;
        align-items: center;
    }
    
    .footer-tagline {
        max-width: 100%;
        text-align: center;
    }
    
    .info-title::after,
    .social-title::after {
        right: 50%;
        transform: translateX(50%);
    }
    
    .footer-info,
    .footer-social {
        align-items: center;
        text-align: center;
    }
    
    .info-list li {
        justify-content: center;
    }
    
    .info-list li:hover {
        transform: translateX(0);
    }
    
    .social-icons {
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .footer-main {
        grid-template-columns: 1fr;
        gap: 30px;
        text-align: center;
    }
    
    .footer-brand {
        align-items: center;
    }
    
    .footer-logo {
        justify-content: center;
    }
    
    .footer-tagline {
        text-align: center;
    }
    
    .footer-info {
        align-items: center;
    }
    
    .info-list li {
        justify-content: center;
    }
    
    .footer-social {
        align-items: center;
    }
    
    .social-icons {
        justify-content: center;
    }
    
    .footer-bottom {
        flex-direction: column;
        text-align: center;
        gap: 8px;
    }
    
    .copyright {
        justify-content: center;
    }
    
    .credit {
        justify-content: center;
    }
    
    .logo-text {
        font-size: 22px;
    }
    
    .logo-icon {
        font-size: 28px;
    }
}

@media (max-width: 480px) {
    .footer-premium {
        padding: 25px 0 15px;
    }
    
    .footer-container {
        padding: 0 15px;
    }
    
    .footer-main {
        gap: 20px;
        padding: 5px 0 15px;
    }
    
    .logo-text {
        font-size: 20px;
    }
    
    .logo-icon {
        font-size: 24px;
    }
    
    .footer-tagline {
        font-size: 13px;
    }
    
    .info-title,
    .social-title {
        font-size: 14px;
    }
    
    .info-list li {
        font-size: 13px;
        padding: 5px 0;
    }
    
    .info-list li i {
        font-size: 13px;
        width: 18px;
    }
    
    .social-link {
        width: 42px;
        height: 42px;
        font-size: 16px;
        border-radius: 12px;
    }
    
    .copyright {
        font-size: 12px;
    }
    
    .credit {
        font-size: 11px;
    }
}
</style>