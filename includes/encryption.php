<?php
/**
 * نظام التشفير المخصص للتفعيل
 * المسار: includes/encryption.php
 */

class LicenseEncryption {

    // المفتاح السري (يجب أن يكون مطابقاً للموجود في مولد الأكواد)
    private $secretKey = 'YourSuperSecretKey_2026_System';

    /**
     * توليد بصمة ثابتة للجهاز
     */
    public function generateFingerprint($domain, $ip) {

        // معلومات الجهاز والخادم
        $machine = php_uname();

        // بيانات البصمة
        $data = $domain . '|' . $ip . '|' . $machine;

        return hash('sha256', $data . $this->secretKey);
    }

    /**
     * توليد كود التفعيل
     */
    public function generateActivationCode($fingerprint, $durationMonths) {

        $expiryDate = date(
            'Y-m-d',
            strtotime("+$durationMonths months")
        );

        $data =
            $fingerprint .
            '|' .
            $expiryDate .
            '|' .
            $this->secretKey;

        $encoded = base64_encode($data);

        $xored = '';

        for ($i = 0; $i < strlen($encoded); $i++) {

            $xored .= chr(
                ord($encoded[$i]) ^
                ord($this->secretKey[$i % strlen($this->secretKey)])
            );
        }

        return base64_encode($xored);
    }

    /**
     * التحقق من كود التفعيل
     */
    public function verifyActivationCode($code, $fingerprint) {

        try {

            $decoded = base64_decode($code);

            if ($decoded === false) {
                return false;
            }

            $unxored = '';

            for ($i = 0; $i < strlen($decoded); $i++) {

                $unxored .= chr(
                    ord($decoded[$i]) ^
                    ord($this->secretKey[$i % strlen($this->secretKey)])
                );
            }

            $original = base64_decode($unxored);

            if ($original === false) {
                return false;
            }

            $parts = explode('|', $original);

            if (count($parts) !== 3) {
                return false;
            }

            $storedFingerprint = $parts[0];
            $expiryDate = $parts[1];

            // التحقق من البصمة
            if ($storedFingerprint !== $fingerprint) {
                return false;
            }

            // التحقق من انتهاء الصلاحية
            if (strtotime($expiryDate) < time()) {
                return false;
            }

            return [
                'valid' => true,
                'expiry' => $expiryDate,
                'days_left' => ceil(
                    (strtotime($expiryDate) - time()) / 86400
                )
            ];

        } catch (Exception $e) {

            return false;
        }
    }
}

