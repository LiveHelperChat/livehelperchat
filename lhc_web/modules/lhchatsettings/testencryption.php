<?php

$response = '';
$phpCode = '';

if (isset($_POST['op']) && isset($_POST['key']) && isset($_POST['val'])) {
    $operation = $_POST['op'];
    $key = $_POST['key'];
    $rawValue = $_POST['val'];
    $value = $rawValue;
    $aad = isset($_POST['aad']) && is_string($_POST['aad']) ? $_POST['aad'] : '';
    $jsVar = isset($_POST['js_var']) && is_string($_POST['js_var']) ? trim($_POST['js_var']) : '';
    $mode = isset($_POST['mode']) && $_POST['mode'] === 'legacy' ? 'legacy' : 'v2';
    $ttl = isset($_POST['ttl']) && is_numeric($_POST['ttl']) ? (int)$_POST['ttl'] : 0;
    $requireAuth = isset($_POST['require_auth']) && (string)$_POST['require_auth'] === '1';
    $requireVarExp = isset($_POST['require_varexp']) && (string)$_POST['require_varexp'] === '1';
    $requireKeyBinding = isset($_POST['require_key_binding']) && (string)$_POST['require_key_binding'] === '1';

    $usingSavedKey = false;
    if ($key === '' && isset($_POST['settings_id']) && is_numeric($_POST['settings_id']) && (int)$_POST['settings_id'] >= 0) {
        // Key field is empty because the saved key is never sent to the browser. Use the saved one.
        $settingsId = (int)$_POST['settings_id'];
        $savedData = array();
        if ($settingsId > 0) {
            $startSettings = erLhcoreClassModelChatStartSettings::fetch($settingsId);
            if ($startSettings instanceof erLhcoreClassModelChatStartSettings) {
                $savedData = (array)$startSettings->data_array;
            }
        } else {
            $savedData = (array)erLhcoreClassModelChatConfig::fetch('start_chat_data')->data;
        }
        if (isset($savedData['custom_fields_encryption']) && $savedData['custom_fields_encryption'] != '') {
            $key = $savedData['custom_fields_encryption'];
            $usingSavedKey = true;
        }
    }

    // Never echo the saved key back to the browser.
    $keyForSnippet = ($key !== '' && $usingSavedKey === false) ? $key : 'YOUR_ENCRYPTION_KEY_MIN_40_CHARS';
    $lines = array('$key = ' . var_export($keyForSnippet, true) . ';');

    if ($operation == 'encrypt') {
        if ($ttl > 0 && strpos($rawValue, '__varex') === false) {
            $lines[] = '$value = ' . var_export($rawValue, true) . " . '__varex' . (time() + " . $ttl . ');';
        } else {
            $lines[] = '$value = ' . var_export($rawValue, true) . ';';
        }

        if ($mode === 'legacy') {
            $lines[] = '$encrypted = lhSecurity::encryptLegacy($value, $key);';
        } elseif ($aad !== '') {
            $lines[] = '$encrypted = lhSecurity::encrypt($value, $key, ' . var_export($aad, true) . ');';
        } else {
            $lines[] = '$encrypted = lhSecurity::encrypt($value, $key);';
        }

        if ($jsVar !== '') {
            $lines[] = '// ' . $jsVar . " = '<?php echo \$encrypted; ?>';";
        } elseif ($aad === 'ignore_bot') {
            $lines[] = "// Widget argument, e.g. window.\$_LHC.eventListener.emitEvent('sendChildEvent',[{'cmd' : 'attr_set', 'arg' : {'type':'attr_set','attr': ['api_data'], data : {'ignore_bot' : '<?php echo \$encrypted; ?>'}}}]);";
        } elseif (preg_match('/^message_invisible_([1-9]|10)$/', $aad)) {
            $lines[] = "// Widget argument trigger_args, e.g. window.\$_LHC.eventListener.emitEvent('sendChildEvent',[{'cmd' : 'attr_set', 'arg' : {'type':'attr_set','attr': ['api_data'], data : {'trigger_args' : {'{" . $aad . "}' : '<?php echo \$encrypted; ?>'}}}}]);";
        } elseif (in_array($aad, erLhcoreClassChatValidator::getProtectableWidgetArguments(), true)) {
            $lines[] = '// Widget argument, e.g. LHC_API.args.' . $aad . " = '<?php echo \$encrypted; ?>';";
        }
        $phpCode = implode("\n", $lines);
    } elseif ($operation == 'decrypt') {
        $lines[] = '$encrypted = ' . var_export($rawValue, true) . ';';
        if ($requireVarExp || $requireKeyBinding) {
            $lines[] = '$decrypted = erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($encrypted, [';
            $lines[] = "    'custom_fields_encryption' => \$key,";
            $lines[] = '], ' . var_export($aad, true) . ', [';
            $lines[] = "    'require_authenticated_encryption' => " . ($requireAuth ? 'true' : 'false') . ',';
            $lines[] = "    'require_varexp' => " . ($requireVarExp ? 'true' : 'false') . ',';
            $lines[] = "    'require_key_binding' => " . ($requireKeyBinding ? 'true' : 'false') . ',';
            $lines[] = ']);';
        } elseif ($requireAuth) {
            $lines[] = '$decrypted = lhSecurity::decrypt($encrypted, $key, ' . var_export($aad, true) . ', false);';
        } elseif ($aad !== '') {
            $lines[] = '$decrypted = lhSecurity::decrypt($encrypted, $key, ' . var_export($aad, true) . ');';
        } else {
            $lines[] = '$decrypted = lhSecurity::decrypt($encrypted, $key);';
        }
        $phpCode = implode("\n", $lines);
    }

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

if (isset($_POST['format']) && $_POST['format'] === 'json') {
    header('Content-Type: application/json');
    echo json_encode(array(
        'result' => $response,
        'php_code' => $phpCode,
    ));
} else {
    echo $response;
}

exit;
?>