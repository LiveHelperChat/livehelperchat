<?php

namespace LiveHelperChat\Helpers;

class Anonymizer
{
    private static $maskEmailOptions = null;

    public static function maskPhone($phone) {

        if (strlen($phone) <= 4) {
            return $phone;
        }

        $hasSign = strpos($phone,'+') !== false ? '+' : '';

        $length = strlen($phone) - (4 + ($hasSign != '' ? 1 : 0));

        return $hasSign . str_repeat('*',  $length) . mb_substr($phone,strlen($phone)-4);

    }

    public static function maskEmail($email, $minLength = null, $maxLength = null, $mask = null, $maskDomain = null) {
        if ($minLength === null || $maxLength === null || $mask === null || $maskDomain === null) {
            if (self::$maskEmailOptions === null) {
                $mcOptions = \erLhcoreClassModelChatConfig::fetch('mailconv_options_masking');
                $data = (array)$mcOptions->data;

                self::$maskEmailOptions = [
                    'min_length' => isset($data['min_length']) && is_numeric($data['min_length']) ? (int)$data['min_length'] : 3,
                    'max_length' => isset($data['max_length']) && is_numeric($data['max_length']) ? (int)$data['max_length'] : 10,
                    'mask' => isset($data['mask']) && $data['mask'] !== '' ? (string)$data['mask'] : '***',
                    'mask_domain' => !empty($data['mask_domain'])
                ];
            }

            if ($minLength === null) {
                $minLength = self::$maskEmailOptions['min_length'];
            }

            if ($maxLength === null) {
                $maxLength = self::$maskEmailOptions['max_length'];
            }

            if ($mask === null) {
                $mask = self::$maskEmailOptions['mask'];
            }

            if ($maskDomain === null) {
                $maskDomain = self::$maskEmailOptions['mask_domain'];
            }
        }

        $atPos = strrpos($email, "@");
        $name = substr($email, 0, $atPos);
        $len = strlen($name);
        $domain = ($maskDomain === true && $atPos !== false) ? '@' . $mask : substr($email, $atPos);

        if (($len / 2) < $maxLength) $maxLength = floor($len / 2);

        $shortenedEmail = (($len > $minLength && $maxLength > 0) ? substr($name, 0, $maxLength) : "");
        return  "{$shortenedEmail}{$mask}{$domain}";
    }
}

?>