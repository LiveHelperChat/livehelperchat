<?php

$response = '';

if (isset($_POST['op']) && isset($_POST['key']) && isset($_POST['val'])) {
    $operation = $_POST['op'];
    $key = $_POST['key'];
    $value = $_POST['val'];
    $aad = isset($_POST['aad']) && is_string($_POST['aad']) ? $_POST['aad'] : '';
    $mode = isset($_POST['mode']) && $_POST['mode'] === 'legacy' ? 'legacy' : 'v2';
    $ttl = isset($_POST['ttl']) && is_numeric($_POST['ttl']) ? (int)$_POST['ttl'] : 0;
    $requireAuth = isset($_POST['require_auth']) && (string)$_POST['require_auth'] === '1';
    $requireVarExp = isset($_POST['require_varexp']) && (string)$_POST['require_varexp'] === '1';
    $requireKeyBinding = isset($_POST['require_key_binding']) && (string)$_POST['require_key_binding'] === '1';

    if (strlen($key) < 40) {
        $response = 'Encryption key must be at least 40 characters long';
    } else {
        try {
            if ($operation == 'encrypt') {
                if ($ttl > 0 && strpos($value, '__varex') === false) {
                    $value .= '__varex' . (time() + $ttl);
                }

                if ($mode === 'legacy') {
                    $response = lhSecurity::encryptLegacy($value, $key);
                } else {
                    $response = lhSecurity::encrypt($value, $key, $aad);
                }
            } elseif ($operation == 'decrypt') {
                $response = erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($value, array(
                    'custom_fields_encryption' => $key,
                ), $aad, array(
                    'require_authenticated_encryption' => $requireAuth,
                    'require_varexp' => $requireVarExp,
                    'require_key_binding' => $requireKeyBinding,
                ));
            } else {
                $response = 'Invalid operation';
            }
        } catch (Exception $e) {
            $response = 'Error: ' . $e->getMessage();
        }
    }
}

echo $response;

exit;
?>