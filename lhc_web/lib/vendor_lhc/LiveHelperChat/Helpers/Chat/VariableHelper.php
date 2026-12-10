<?php

namespace LiveHelperChat\Helpers\Chat;

class VariableHelper
{
    public static function getDataTypes() : array
    {
        $items = array();

        $item = new \stdClass();
        $item->id = 0;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','String');
        $items[] = $item;

        $item = new \stdClass();
        $item->id = 1;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','Integer');
        $items[] = $item;

        $item = new \stdClass();
        $item->id = 2;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','Decimal');
        $items[] = $item;

        $item = new \stdClass();
        $item->id = 3;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','Encrypted');
        $items[] = $item;

        $item = new \stdClass();
        $item->id = 5;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','Website cookie');
        $items[] = $item;

        $item = new \stdClass();
        $item->id = 6;
        $item->name = \erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/proactivechatinvitation','JWT Token content field');
        $items[] = $item;

        return $items;
    }

    public static function getSampleCode($variable) : array
    {
        $varIdentifier = trim((string)$variable->var_identifier);
        $jsVar = trim((string)$variable->js_variable);
        if ($jsVar === '') {
            $fallbackKey = $varIdentifier !== '' ? str_replace('.', '_', $varIdentifier) : 'my_var';
            $jsVar = ((int)$variable->type === 5) ? $fallbackKey : ('lhc_var.' . $fallbackKey);
        }

        $isEncrypted = ((int)$variable->type === 3 || (int)$variable->try_decrypt === 1);
        $usesLhcVar = (strpos($jsVar, 'lhc_var.') === 0 || strpos($jsVar, 'window.lhc_var.') === 0);

        $sampleLiteral = "'sample_value'";
        $samplePhpValue = 'sample_value';
        if ((int)$variable->type === 1) {
            $sampleLiteral = '12345';
            $samplePhpValue = '12345';
        } elseif ((int)$variable->type === 2) {
            $sampleLiteral = '19.99';
            $samplePhpValue = '19.99';
        } elseif ((int)$variable->type === 6) {
            $sampleLiteral = "'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.signature'";
            $samplePhpValue = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.signature';
        } elseif ($varIdentifier === 'lhc.email') {
            $sampleLiteral = "'user@example.com'";
            $samplePhpValue = 'user@example.com';
        } elseif ($varIdentifier === 'lhc.nick') {
            $sampleLiteral = "'johndoe'";
            $samplePhpValue = 'johndoe';
        }

        $phpLines = array();
        $jsLines = array();

        if ((int)$variable->type === 5) {
            $phpLines[] = '<?php';
            $phpLines[] = 'setcookie(' . var_export($jsVar, true) . ', ' . var_export($samplePhpValue, true) . ", time() + 3600, '/');";
            $phpLines[] = '?>';

            $jsLines[] = '<script>';
            $jsLines[] = '    document.cookie = ' . json_encode($jsVar . '=' . $samplePhpValue . '; path=/') . ';';
            $jsLines[] = '</script>';
        } elseif ($isEncrypted) {
            $phpLines[] = '<?php';
            $phpLines[] = "// Helper class: https://github.com/LiveHelperChat/livehelperchat/blob/master/lhc_web/doc/autologin/lhsecurity.php";
            $phpLines[] = "\$encryptionKey = '<YOUR_ENCRYPTION_KEY_MIN_40_CHARS>';";

            if ((int)$variable->require_varexp === 1) {
                $phpLines[] = '$value = ' . var_export($samplePhpValue, true) . " . '__varex' . (time() + 600); // __varex expiration required";
            } else {
                $phpLines[] = '$value = ' . var_export($samplePhpValue, true) . '; // optional expiry: ' . var_export($samplePhpValue, true) . " . '__varex' . (time() + 600)";
            }

            if ($varIdentifier !== '') {
                if ((int)$variable->require_key_binding === 1) {
                    $phpLines[] = '$encryptedValue = lhSecurity::encrypt($value, $encryptionKey, ' . var_export($varIdentifier, true) . '); // key-value binding required';
                } else {
                    $phpLines[] = '$encryptedValue = lhSecurity::encrypt($value, $encryptionKey, ' . var_export($varIdentifier, true) . ');';
                }
            } else {
                $phpLines[] = '$encryptedValue = lhSecurity::encrypt($value, $encryptionKey);';
            }

            if ((int)$variable->require_auth_enc === 0 && (int)$variable->require_key_binding === 0) {
                $phpLines[] = '// Legacy AES-256-CBC (still accepted while strict options are unchecked):';
                $phpLines[] = '// $encryptedValue = lhSecurity::encryptLegacy($value, $encryptionKey);';
            }
            $phpLines[] = '?>';

            $jsLines[] = '<script>';
            if ($usesLhcVar) {
                $jsLines[] = "    if (typeof lhc_var === 'undefined') {";
                $jsLines[] = '        var lhc_var = {};';
                $jsLines[] = '    }';
            }
            $jsLines[] = '    ' . $jsVar . " = '<?php echo \$encryptedValue; ?>';";
            if ((int)$variable->try_decrypt === 1 && (int)$variable->type !== 3) {
                $jsLines[] = '    // Plain (unencrypted) value is also accepted without the _secure flag:';
                $jsLines[] = '    // ' . $jsVar . ' = ' . $sampleLiteral . ';';
            }
            $jsLines[] = '</script>';
        } else {
            $jsLines[] = '<script>';
            if ($usesLhcVar) {
                $jsLines[] = "    if (typeof lhc_var === 'undefined') {";
                $jsLines[] = '        var lhc_var = {};';
                $jsLines[] = '    }';
            }
            if ((int)$variable->type === 6 && trim((string)$variable->content_field) !== '') {
                $jsLines[] = '    // Extracts JWT payload field: ' . trim((string)$variable->content_field);
            }
            $jsLines[] = '    ' . $jsVar . ' = ' . $sampleLiteral . ';';
            $jsLines[] = '</script>';
        }

        $accessHints = array();
        if ($varIdentifier !== '') {
            if (strpos($varIdentifier, 'lhc.') === 0) {
                $coreAttr = substr($varIdentifier, 4);
                $accessHints[] = 'Chat field: $chat->' . $coreAttr;
                if ($isEncrypted) {
                    $accessHints[] = 'Secure flag: {args.chat.chat_variables_array.' . $coreAttr . '_secure}';
                }
            } elseif ((int)$variable->inv === 1) {
                $accessHints[] = 'Bot/template: {lhc.var.' . $varIdentifier . '} / {args.chat.chat_variables_array.' . $varIdentifier . '}';
                $accessHints[] = 'Column: chat_variable.' . $varIdentifier;
                if ($isEncrypted) {
                    $accessHints[] = 'Secure flag: {args.chat.chat_variables_array.' . $varIdentifier . '_secure}';
                }
            } else {
                $accessHints[] = 'Bot/template: {lhc.add.' . $varIdentifier . '}';
                $accessHints[] = 'Column: additional_data.' . $varIdentifier;
            }
        }
        if ($variable->id > 0 && (int)$variable->type !== 5) {
            $accessHints[] = 'Static URL param: ?jsvar[' . (int)$variable->id . ']=' . ($isEncrypted ? '<url_encoded_encrypted_value>' : rawurlencode($samplePhpValue));
        }

        return array(
            'php' => implode("\n", $phpLines),
            'js' => implode("\n", $jsLines),
            'combined' => trim(implode("\n\n", array_filter(array(implode("\n", $phpLines), implode("\n", $jsLines))))),
            'hints' => $accessHints,
        );
    }
}
