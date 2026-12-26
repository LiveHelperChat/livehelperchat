<?php

erLhcoreClassRestAPIHandler::setHeaders();

if (isset($_POST['data']) && is_string($_POST['data'])) {
    $auditOptions = erLhcoreClassModelChatConfig::fetch('audit_configuration');
    $data = (array)$auditOptions->data;

    if (isset($data['log_js']) && $data['log_js'] == 1) {
        $dataLog = json_decode($_POST['data'], true);

        if (!is_array($dataLog)) {
            exit;
        }

        // Embed option do_not_track_url: page address only (no query string with tokens / reset keys)
        if (!empty($dataLog['dnt'])) {
            erLhcoreClassChatValidator::setDoNotTrackUrl(true);
        }

        $referrer = '';
        if (isset($_SERVER['HTTP_REFERER']) && !empty($_SERVER['HTTP_REFERER'])) {
            $referrer .= 'R: ' . erLhcoreClassChatValidator::trackedUrl($_SERVER['HTTP_REFERER']) . "\n";
        }

        if (isset($dataLog['location']) && !empty($dataLog['location']) && is_string($dataLog['location'])) {
            $referrer .= 'L: ' . erLhcoreClassChatValidator::trackedUrl($dataLog['location']) . "\n";
        }

        foreach (array('message', 'stack', 'file') as $textField) {
            if (isset($dataLog[$textField]) && is_string($dataLog[$textField])) {
                $dataLog[$textField] = erLhcoreClassChatValidator::trackedUrlsInText($dataLog[$textField]);
            }
        }

        $user_id = 0;

        if (session_status() == 2 && erLhcoreClassUser::instance()->isLogged()) {
            $referrer .= "User ID: " . erLhcoreClassUser::instance()->getUserID() . "\n";
            $user_id = erLhcoreClassUser::instance()->getUserID();
        }

        $messageLog = $referrer . erLhcoreClassIPDetect::getIP() . "\n" . trim((isset($dataLog['message']) ? $dataLog['message'] : '') . "\n" . json_decode($dataLog['stack'],true));

        // Ignore old browsers reporting errors and unfixable native errors
        if (strpos($messageLog,'@[native code]') !== false || strpos($messageLog,'SyntaxError: Cannot declare a let variable twice') !== false || strpos($messageLog,'Uncaught SyntaxError: Unexpected token function') !== false) {
            exit;
        }

        erLhcoreClassLog::write($messageLog,
            ezcLog::SUCCESS_AUDIT,
            array(
                'source' => 'lhc',
                'category' => 'js',
                'line' => (isset($dataLog['line']) ? (int)$dataLog['line'] : 0),
                'file' => (isset($dataLog['file']) ? $dataLog['file'] : ''),
                'object_id' => isset($dataLog['column']) ? (int)$dataLog['column'] : 0,
                'user_id' => $user_id
            )
        );
    }
} else {
    $cspSettings = erConfigClassLhConfig::getInstance()->getSetting('site', 'csp', false);
    $cspEnabled = !is_array($cspSettings) || !isset($cspSettings['enabled']) || !empty($cspSettings['enabled']);
    $logViolations = !is_array($cspSettings) || !isset($cspSettings['log_violations']) || !empty($cspSettings['log_violations']);

    if ($cspEnabled && $logViolations) {
        // Browsers send legacy report-uri reports as application/csp-report. Anything else is not a browser report.
        $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim(explode(';', (string)$_SERVER['CONTENT_TYPE'])[0])) : '';
        $rawInput = in_array($contentType, array('application/csp-report', 'application/json'), true) ? file_get_contents('php://input', false, null, 0, 16384) : false;
        $reportData = $rawInput !== false && $rawInput !== '' ? json_decode($rawInput, true, 4) : null;

        if (is_array($reportData) && isset($reportData['csp-report']) && is_array($reportData['csp-report'])) {

            /**
             * Returns a printable UTF-8 string capped at $maxLength bytes, or null if the value is unusable.
             * Control characters are stripped and invalid UTF-8 is rejected.
             */
            $cspCleanString = function ($value, $maxLength) {
                if (!is_string($value)) {
                    return null;
                }

                $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

                if ($value === null) {
                    return null; // Invalid UTF-8
                }

                $value = trim($value);

                if (strlen($value) > $maxLength) {
                    $value = function_exists('mb_strcut') ? mb_strcut($value, 0, $maxLength, 'UTF-8') : substr($value, 0, $maxLength);
                    if (preg_match('//u', $value) !== 1) {
                        $value = iconv('UTF-8', 'UTF-8//IGNORE', $value);
                    }
                }

                return $value === '' || $value === false ? null : $value;
            };

            // Only an http(s) URL, or one of the keywords browsers put into blocked-uri
            $cspCleanUri = function ($value, $allowKeywords = false) use ($cspCleanString) {
                $value = $cspCleanString($value, 2048);

                if ($value === null) {
                    return null;
                }

                if ($allowKeywords && preg_match('/^(inline|eval|wasm-eval|trusted-types-policy|trusted-types-sink|self|data|blob|about|filesystem|mediastream)$/i', $value)) {
                    return strtolower($value);
                }

                if (preg_match('#^https?://[^\s<>"\'`]+$#i', $value) !== 1 || filter_var($value, FILTER_VALIDATE_URL) === false) {
                    // Keep scheme only for e.g. "data:..." or "chrome-extension://..." so nothing attacker controlled is stored
                    if ($allowKeywords && preg_match('/^([a-z][a-z0-9+.\-]{0,31}):/i', $value, $schemeMatch)) {
                        return strtolower($schemeMatch[1]);
                    }
                    return null;
                }

                return $value;
            };

            $cspCleanDirective = function ($value, $allowValue) use ($cspCleanString) {
                $value = $cspCleanString($value, $allowValue ? 1024 : 64);

                if ($value === null) {
                    return null;
                }

                // Directive name followed optionally (legacy browsers) by its source list
                $pattern = $allowValue ? '/^[a-z][a-z0-9\-]{0,63}( [\x21-\x7E ]*)?$/i' : '/^[a-z][a-z0-9\-]{0,63}$/i';

                if (preg_match($pattern, $value) !== 1 || preg_match('/[<>"`]/', $value) === 1) {
                    return null;
                }

                return $value;
            };

            $rawReport = $reportData['csp-report'];
            $report = array();

            foreach (array('document-uri', 'referrer', 'source-file') as $cspField) {
                if (isset($rawReport[$cspField]) && ($cleanValue = $cspCleanUri($rawReport[$cspField])) !== null) {
                    $report[$cspField] = $cleanValue;
                }
            }

            if (isset($rawReport['blocked-uri']) && ($cleanValue = $cspCleanUri($rawReport['blocked-uri'], true)) !== null) {
                $report['blocked-uri'] = $cleanValue;
            }

            if (isset($rawReport['violated-directive']) && ($cleanValue = $cspCleanDirective($rawReport['violated-directive'], true)) !== null) {
                $report['violated-directive'] = $cleanValue;
            }

            if (isset($rawReport['effective-directive']) && ($cleanValue = $cspCleanDirective($rawReport['effective-directive'], false)) !== null) {
                $report['effective-directive'] = $cleanValue;
            }

            if (isset($rawReport['original-policy']) && ($cleanValue = $cspCleanString($rawReport['original-policy'], 4096)) !== null && preg_match('/[<>"`]/', $cleanValue) !== 1) {
                $report['original-policy'] = $cleanValue;
            }

            if (isset($rawReport['disposition']) && in_array($rawReport['disposition'], array('enforce', 'report'), true)) {
                $report['disposition'] = $rawReport['disposition'];
            }

            // Browsers limit the sample to 40 characters
            if (isset($rawReport['script-sample']) && ($cleanValue = $cspCleanString($rawReport['script-sample'], 256)) !== null) {
                $report['script-sample'] = $cleanValue;
            }

            foreach (array('status-code', 'line-number', 'column-number') as $cspField) {
                if (isset($rawReport[$cspField]) && (is_int($rawReport[$cspField]) || (is_string($rawReport[$cspField]) && ctype_digit($rawReport[$cspField])))) {
                    $report[$cspField] = max(0, min((int)$rawReport[$cspField], 2147483647));
                }
            }

            // A genuine violation report always names the directive and the document
            if ((isset($report['violated-directive']) || isset($report['effective-directive'])) && isset($report['document-uri'])) {
                $user_id = 0;

                if (session_status() == 2 && erLhcoreClassUser::instance()->isLogged()) {
                    $user_id = erLhcoreClassUser::instance()->getUserID();
                }

                $file = isset($report['source-file']) ? $report['source-file'] : $report['document-uri'];
                if (strlen($file) > 255) {
                    $file = function_exists('mb_strcut') ? mb_strcut($file, 0, 255, 'UTF-8') : substr($file, 0, 255);
                }

                // Violated directive can contain source list in legacy browsers, we need only directive name
                $directive = isset($report['effective-directive']) ? $report['effective-directive'] : $report['violated-directive'];
                $directive = strtolower(explode(' ', $directive)[0]);

                $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $cspCleanString($_SERVER['HTTP_USER_AGENT'], 512) : null;

                erLhcoreClassLog::write(
                    json_encode(array(
                        'ip' => erLhcoreClassIPDetect::getIP(),
                        'user_agent' => $userAgent === null ? '' : $userAgent,
                        'csp-report' => $report,
                    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
                    ezcLog::SUCCESS_AUDIT,
                    array(
                        'source' => 'lhc',
                        'category' => $directive === 'img-src' ? 'csp_img' : 'csp_other',
                        'line' => isset($report['line-number']) ? $report['line-number'] : 0,
                        'file' => $file,
                        'object_id' => isset($report['column-number']) ? $report['column-number'] : 0,
                        'user_id' => $user_id
                    )
                );
            }
        }

        http_response_code(204);
    }
}

exit;
?>