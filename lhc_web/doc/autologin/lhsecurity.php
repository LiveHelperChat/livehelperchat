<?php

class lhSecurity {

    public static $method = 'aes-256-gcm';
    public static $legacyMethod = 'AES-256-CBC';
    public static $v2Prefix = 'v2:';

    /**
     * Authenticated encryption (AES-256-GCM) with optional variable identifier binding ($aad).
     * Append "__varex" . (time() + 600) to $data to enforce token expiration.
     */
    public static function encrypt(string $data, string $key, string $aad = '') : string
    {
        $ivSize = openssl_cipher_iv_length(self::$method);
        $iv = random_bytes($ivSize);
        $tag = '';
        $derivedKey = hash('sha256', $key, true);

        $encrypted = openssl_encrypt($data, self::$method, $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
        if ($encrypted === false || strlen($tag) !== 16) {
            throw new Exception('Encryption failed: ' . openssl_error_string());
        }

        // Authenticated v2 format: "v2:" . base64(iv[12] || tag[16] || ciphertext)
        return self::$v2Prefix . base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Legacy AES-256-CBC encryption kept for backwards compatibility.
     * Prefer encrypt() (AES-256-GCM v2) for all new integrations.
     */
    public static function encryptLegacy(string $data, string $key) : string
    {
        $ivSize = openssl_cipher_iv_length(self::$legacyMethod);
        $iv = random_bytes($ivSize);

        $encrypted = openssl_encrypt($data, self::$legacyMethod, $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode($iv . $encrypted);
    }

    public static function decrypt(string $data, string $key, string $aad = '', bool $allowLegacy = true) : string
    {
        if (strpos($data, self::$v2Prefix) === 0) {
            $raw = base64_decode(substr($data, strlen(self::$v2Prefix)), true);
            $ivSize = openssl_cipher_iv_length(self::$method);
            $tagSize = 16;

            if ($raw === false || strlen($raw) < ($ivSize + $tagSize)) {
                throw new Exception('Invalid encrypted payload');
            }

            $iv = substr($raw, 0, $ivSize);
            $tag = substr($raw, $ivSize, $tagSize);
            $ciphertext = substr($raw, $ivSize + $tagSize);
            $derivedKey = hash('sha256', $key, true);

            $decrypted = openssl_decrypt($ciphertext, self::$method, $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, $aad);
            if ($decrypted === false) {
                throw new Exception('Authentication failed');
            }

            return $decrypted;
        }

        if ($allowLegacy !== true) {
            throw new Exception('Legacy unauthenticated encryption format is not allowed');
        }

        $raw = base64_decode($data, true);
        if ($raw === false) {
            throw new Exception('Invalid base64 encoding');
        }

        $ivSize = openssl_cipher_iv_length(self::$legacyMethod);
        if (strlen($raw) <= $ivSize) {
            throw new Exception('Data is too short');
        }

        $iv = substr($raw, 0, $ivSize);
        $decrypted = openssl_decrypt(substr($raw, $ivSize), self::$legacyMethod, $key, OPENSSL_RAW_DATA, $iv);
        if ($decrypted === false) {
            throw new Exception('Decryption failed: ' . openssl_error_string());
        }

        return $decrypted;
    }
}

$encryptionKey = 'd-fD_f90sF_Sdf0sdf_SDFSDF)SDF_SDF_SD)F_F';
$expiresAt = time() + 600;

?>

<script>
    var LHC_API = LHC_API || {};

    if (typeof lhc_var === 'undefined') {
        var lhc_var = {};
    }

    // Recommended: Authenticated AES-256-GCM (v2) with __varex expiration and variable-identifier (key-value) binding
    lhc_var.playerClass = '<?php echo lhSecurity::encrypt('new_player__varex' . $expiresAt, $encryptionKey, 'playerClass')?>';
    lhc_var.login = '<?php echo lhSecurity::encrypt('johndoe__varex' . $expiresAt, $encryptionKey, 'lhc.nick')?>';
    lhc_var.email = '<?php echo lhSecurity::encrypt('john.doe@example.com__varex' . $expiresAt, $encryptionKey, 'lhc.email')?>';

    // Legacy AES-256-CBC (still supported on variables where "Require authenticated encryption" and "Require key-value binding" are unchecked)
    // lhc_var.playerClass = '<?php echo lhSecurity::encryptLegacy('new_player__varex' . $expiresAt, $encryptionKey)?>';
    // lhc_var.login = '<?php echo lhSecurity::encryptLegacy('johndoe', $encryptionKey)?>';
    // lhc_var.email = '<?php echo lhSecurity::encryptLegacy('john.doe@example.com', $encryptionKey)?>';

    LHC_API.args = {
        mode: 'widget',
        lhc_base_url: '//example.com/index.php/',
        wheight: 450,
        wwidth: 350,
        pheight: 520,
        pwidth: 500,
        leaveamessage: true,
        check_messages: true
    };

    (function() {
        var po = document.createElement('script'); po.type = 'text/javascript'; po.setAttribute('crossorigin', 'anonymous'); po.async = true;
        var date = new Date();
        po.src = '//example.com/design/defaulttheme/js/widgetv2/index.js?' + ("" + date.getFullYear() + date.getMonth() + date.getDate());
        var s = document.getElementsByTagName('script')[0]; s.parentNode.insertBefore(po, s);
    })();
</script>