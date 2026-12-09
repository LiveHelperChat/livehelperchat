<?php

class lhSecurity {

    public static $method = 'aes-256-gcm';
    public static $legacyMethod = 'AES-256-CBC';
    public static $v2Prefix = 'v2:';

    /**
     * Encrypts data using authenticated encryption (AES-256-GCM).
     *
     * Format: "v2:" . base64_encode(iv[12] . tag[16] . ciphertext)
     * Key is derived via SHA-256 so all bytes of keys >= 40 chars contribute entropy.
     * Optional $aad (e.g. variable identifier) cryptographically binds the token to a field.
     */
    public static function encrypt(string $data, string $key, string $aad = '') : string
    {
        try {
            $ivSize = openssl_cipher_iv_length(self::$method);
            if ($ivSize === false) {
                throw new Exception('Invalid cipher method');
            }

            $iv = random_bytes($ivSize);
            $tag = '';
            $derivedKey = hash('sha256', $key, true);

            $encrypted = openssl_encrypt($data, self::$method, $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
            if ($encrypted === false || strlen($tag) !== 16) {
                throw new Exception('Encryption failed: ' . openssl_error_string());
            }

            return self::$v2Prefix . base64_encode($iv . $tag . $encrypted);
        } catch (Exception $e) {
            throw new Exception('Encryption error: ' . $e->getMessage());
        }
    }

    /**
     * Legacy AES-256-CBC encryption kept for backwards-compatibility testing only.
     * Prefer encrypt() (AES-256-GCM) for all new integrations.
     */
    public static function encryptLegacy(string $data, string $key) : string
    {
        $ivSize = openssl_cipher_iv_length(self::$legacyMethod);
        $iv = random_bytes($ivSize);

        $encrypted = openssl_encrypt($data, self::$legacyMethod, $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypts an authenticated v2 (AES-256-GCM) token, or legacy AES-256-CBC when $allowLegacy is true.
     */
    public static function decrypt(string $data, string $key, string $aad = '', bool $allowLegacy = true) : string
    {
        try {
            if (strpos($data, self::$v2Prefix) === 0) {
                $raw = base64_decode(substr($data, strlen(self::$v2Prefix)), true);
                if ($raw === false) {
                    throw new Exception('Invalid base64 encoding');
                }

                $ivSize = openssl_cipher_iv_length(self::$method);
                if ($ivSize === false) {
                    throw new Exception('Invalid cipher method');
                }

                $tagSize = 16;
                if (strlen($raw) < ($ivSize + $tagSize)) {
                    throw new Exception('Data is too short');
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
            if ($ivSize === false) {
                throw new Exception('Invalid cipher method');
            }

            if (strlen($raw) <= $ivSize) {
                throw new Exception('Data is too short');
            }

            $iv = substr($raw, 0, $ivSize);
            $decrypted = openssl_decrypt(substr($raw, $ivSize), self::$legacyMethod, $key, OPENSSL_RAW_DATA, $iv);

            if ($decrypted === false) {
                throw new Exception('Decryption failed: ' . openssl_error_string());
            }

            return $decrypted;
        } catch (Exception $e) {
            throw new Exception('Decryption error: ' . $e->getMessage());
        }
    }
}