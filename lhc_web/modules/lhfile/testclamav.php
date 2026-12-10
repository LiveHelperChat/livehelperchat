<?php

header('Content-Type: application/json; charset=utf-8');

$startedAt = microtime(true);

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

$getHintForError = function ($errorText, $context = '') {
    $lower = strtolower((string)$errorText);

    if ($context === 'sockets_ext' || strpos($lower, 'sockets extension') !== false) {
        return 'Install or enable the PHP sockets extension (e.g. php-sockets) and restart PHP-FPM / your web server.';
    }

    if ($context === 'connect') {
        if (strpos($lower, 'not found') !== false || strpos($lower, 'no such file or directory') !== false || strpos($lower, 'does not exist') !== false) {
            return 'Verify that clamd (clamav-daemon) is running and that LocalSocket in clamd.conf matches the saved clamd.sock path.';
        }
        if (strpos($lower, 'permission denied') !== false || strpos($lower, 'lack read/write permission') !== false) {
            return 'The PHP process user does not have permission to access the ClamAV socket. Check LocalSocketGroup / LocalSocketMode in clamd.conf or add the web server user to the clamav group.';
        }
        if (strpos($lower, 'connection refused') !== false) {
            return 'The socket file exists, but ClamAV daemon is not accepting connections. Restart clamav-daemon and check its logs.';
        }
    }

    if ($context === 'scan') {
        if (strpos($lower, 'lstat() failed') !== false || strpos($lower, 'permission denied') !== false || strpos($lower, 'access denied') !== false) {
            return 'ClamAV daemon (clamd) cannot read files in the upload directory. Ensure the clamav user has traverse (+x) permission on parent directories and read permission on var/storage/ (or add clamav to the web server group and enable AllowSupplementaryGroups in clamd.conf).';
        }
        if (strpos($lower, 'no such file or directory') !== false || strpos($lower, 'file path check failure') !== false) {
            return 'If PHP and ClamAV run in separate containers or chroots, the file path visible to PHP must also be mounted at the exact same path inside ClamAV.';
        }
    }

    return '';
};

$getUploadErrorText = function ($code) {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
            return 'Uploaded file exceeds upload_max_filesize (' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_FORM_SIZE:
            return 'Uploaded file exceeds MAX_FILE_SIZE.';
        case UPLOAD_ERR_PARTIAL:
            return 'File was only partially uploaded.';
        case UPLOAD_ERR_NO_FILE:
            return 'No file was uploaded.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Missing temporary upload folder on server.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Failed to write uploaded file to disk.';
        case UPLOAD_ERR_EXTENSION:
            return 'File upload stopped by a PHP extension.';
        default:
            return 'Unknown file upload error (code ' . (int)$code . ').';
    }
};

$resolveTestDir = function () {
    $candidates = array('var/storage', 'var/tmpfiles');
    foreach ($candidates as $dir) {
        if (is_dir($dir) && is_writable($dir)) {
            return array('dir' => $dir, 'is_storage' => ($dir === 'var/storage'));
        }
    }
    return array('dir' => null, 'is_storage' => false);
};

$parseClamavScanResponse = function ($rawResponse, $realPath) {
    $rawResponse = trim((string)$rawResponse);
    if ($rawResponse === '' || $realPath === '' || strpos($rawResponse, $realPath . ':') !== 0) {
        return array('valid' => false, 'kind' => 'invalid', 'detail' => '');
    }

    $detail = trim(substr($rawResponse, strlen($realPath) + 1));
    if ($detail === 'OK') {
        return array('valid' => true, 'kind' => 'ok', 'detail' => 'OK');
    }
    if (preg_match('/^[^\r\n]{1,200}\s+FOUND$/', $detail)) {
        return array('valid' => true, 'kind' => 'found', 'detail' => $detail);
    }
    if (preg_match('/^[^\r\n]{1,200}\s+ERROR$/', $detail)) {
        return array('valid' => true, 'kind' => 'error', 'detail' => $detail);
    }

    return array('valid' => false, 'kind' => 'invalid', 'detail' => '');
};

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(array('ok' => false, 'summary' => 'POST request required.'), $jsonFlags);
        exit;
    }

    $csrfToken = isset($_SERVER['HTTP_X_CSRFTOKEN']) ? $_SERVER['HTTP_X_CSRFTOKEN'] : (isset($_POST['csfr_token']) ? $_POST['csfr_token'] : '');
    if ($csrfToken === '' || !$currentUser->validateCSFRToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(array('ok' => false, 'summary' => 'Invalid CSRF token.'), $jsonFlags);
        exit;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // Always use saved configuration; never accept arbitrary socket paths from the test request.
    $fileData = erLhcoreClassModelChatConfig::fetch('file_configuration');
    $stored = (array)$fileData->data;

    $input = $_POST;
    if (empty($input) && empty($_FILES)) {
        $rawBody = file_get_contents('php://input');
        $decoded = json_decode((string)$rawBody, true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }

    $socketPath = isset($stored['clamd_sock']) && trim((string)$stored['clamd_sock']) !== ''
        ? trim((string)$stored['clamd_sock'])
        : '/var/run/clamav/clamd.sock';

    $socketLen = isset($stored['clamd_sock_len']) && (int)$stored['clamd_sock_len'] > 0
        ? (int)$stored['clamd_sock_len']
        : 20000;

    $mode = (isset($input['mode']) && $input['mode'] === 'file') ? 'file' : 'diagnostics';
    $includeEicar = !isset($input['include_eicar']) || ($input['include_eicar'] !== '0' && $input['include_eicar'] !== false && $input['include_eicar'] !== 'false');

    $configInfo = array(
        'clamav_enabled' => !empty($stored['clamav_enabled']),
        'clamd_sock' => $socketPath,
        'clamd_sock_len' => $socketLen,
        'version' => null,
    );

    if (!Clamav::isValidSocketPath($socketPath)) {
        echo json_encode(array(
            'ok' => false,
            'mode' => $mode,
            'summary' => 'Saved ClamAV socket path is invalid. It must be an absolute path ending with clamd.sock.',
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => array(
                array(
                    'id' => 'socket_path',
                    'label' => 'Socket path validation',
                    'status' => 'error',
                    'message' => 'Configured socket path must be an absolute path ending with clamd.sock and contain no path traversal segments.',
                    'raw' => '',
                    'hint' => 'Update ClamAV socket path (e.g. /var/run/clamav/clamd.sock) and click Save before testing.',
                ),
            ),
        ), $jsonFlags);
        exit;
    }

    $clamav = new Clamav(array(
        'clamd_sock' => $socketPath,
        'clamd_sock_len' => $socketLen,
    ));

    if ($mode === 'file') {
        if (!isset($_FILES['test_file'])) {
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'summary' => 'Please select a file to scan.',
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(),
            ), $jsonFlags);
            exit;
        }

        $uploaded = $_FILES['test_file'];
        if (!isset($uploaded['error']) || $uploaded['error'] !== UPLOAD_ERR_OK) {
            $errCode = isset($uploaded['error']) ? $uploaded['error'] : -1;
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'summary' => $getUploadErrorText($errCode),
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(),
            ), $jsonFlags);
            exit;
        }

        if (!function_exists('socket_create')) {
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'summary' => 'PHP sockets extension is not installed or enabled.',
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(
                    array(
                        'id' => 'php_sockets',
                        'label' => 'PHP sockets extension',
                        'status' => 'error',
                        'message' => 'Function socket_create() is not available.',
                        'raw' => '',
                        'hint' => $getHintForError('', 'sockets_ext'),
                    ),
                ),
            ), $jsonFlags);
            exit;
        }

        // Verify daemon responds with exact PONG before sending SCAN
        if (!$clamav->ping()) {
            $pingErr = (string)$clamav->getLastError();
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'verdict' => 'error',
                'summary' => 'ClamAV connection failed: ' . ($pingErr !== '' ? $pingErr : 'Unable to PING daemon.'),
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(
                    array(
                        'id' => 'ping',
                        'label' => 'Daemon connection (PING)',
                        'status' => 'error',
                        'message' => $pingErr !== '' ? $pingErr : 'PING failed.',
                        'raw' => '',
                        'hint' => $getHintForError($pingErr, 'connect'),
                    ),
                ),
            ), $jsonFlags);
            exit;
        }

        $dirInfo = $resolveTestDir();
        if ($dirInfo['dir'] === null) {
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'summary' => 'Neither var/storage nor var/tmpfiles is writable for temporary test scan.',
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(),
            ), $jsonFlags);
            exit;
        }

        $tmpName = $dirInfo['dir'] . '/clamav_test_' . bin2hex(random_bytes(8)) . '.tmp';
        $originalName = isset($uploaded['name']) ? basename((string)$uploaded['name']) : 'uploaded_file';
        $fileSize = isset($uploaded['size']) ? (int)$uploaded['size'] : 0;

        if (!@move_uploaded_file($uploaded['tmp_name'], $tmpName)) {
            echo json_encode(array(
                'ok' => false,
                'mode' => 'file',
                'summary' => 'Failed to move uploaded file to ' . $dirInfo['dir'] . ' for scanning.',
                'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                'config' => $configInfo,
                'checks' => array(),
            ), $jsonFlags);
            exit;
        }

        try {
            $realPath = realpath($tmpName);
            $scanOk = $clamav->scan($realPath);
            $rawResponse = (string)$clamav->getLastResponse();
            $lastError = (string)$clamav->getLastError();
        } finally {
            if (file_exists($tmpName)) {
                @unlink($tmpName);
            }
        }

        $parsed = $parseClamavScanResponse($rawResponse, (string)$realPath);
        $verdict = 'error';
        $checkStatus = 'error';
        $summary = '';
        $safeRaw = '';
        $hint = '';

        if ($scanOk && $parsed['valid'] && $parsed['kind'] === 'ok') {
            $verdict = 'clean';
            $checkStatus = 'ok';
            $summary = 'File "' . $originalName . '" is clean (ClamAV returned OK).';
            $safeRaw = $parsed['detail'];
        } elseif ($parsed['valid'] && $parsed['kind'] === 'found') {
            $verdict = 'infected';
            $checkStatus = 'warning';
            $summary = 'Threat detected in "' . $originalName . '": ' . $parsed['detail'];
            $safeRaw = $parsed['detail'];
        } elseif ($parsed['valid'] && $parsed['kind'] === 'error') {
            $verdict = 'error';
            $checkStatus = 'error';
            $summary = 'ClamAV scan error for "' . $originalName . '": ' . $parsed['detail'];
            $safeRaw = $parsed['detail'];
            $hint = $getHintForError($parsed['detail'], 'scan');
        } else {
            $verdict = 'error';
            $checkStatus = 'error';
            if ($rawResponse !== '') {
                $summary = 'Unexpected response from socket (not a valid ClamAV SCAN reply).';
            } else {
                $errMsg = $lastError !== '' ? $lastError : 'ClamAV scan failed without a detailed error.';
                $summary = 'ClamAV scan error for "' . $originalName . '": ' . $errMsg;
                $hint = $getHintForError($errMsg, 'connect');
            }
        }

        echo json_encode(array(
            'ok' => ($verdict !== 'error'),
            'mode' => 'file',
            'verdict' => $verdict,
            'summary' => $summary,
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => array(
                array(
                    'id' => 'file_scan',
                    'label' => 'Uploaded file scan (' . $originalName . ', ' . $fileSize . ' bytes)',
                    'status' => $checkStatus,
                    'message' => $summary,
                    'raw' => $safeRaw,
                    'hint' => $hint,
                ),
            ),
        ), $jsonFlags);
        exit;
    }

    // Diagnostics mode
    $checks = array();
    $allPassed = true;

    // 1. PHP sockets extension
    if (function_exists('socket_create')) {
        $checks[] = array(
            'id' => 'php_sockets',
            'label' => 'PHP sockets extension',
            'status' => 'ok',
            'message' => 'PHP sockets extension is loaded.',
            'raw' => '',
            'hint' => '',
        );
    } else {
        $allPassed = false;
        $checks[] = array(
            'id' => 'php_sockets',
            'label' => 'PHP sockets extension',
            'status' => 'error',
            'message' => 'PHP sockets extension is not installed or enabled.',
            'raw' => '',
            'hint' => $getHintForError('', 'sockets_ext'),
        );

        echo json_encode(array(
            'ok' => false,
            'mode' => 'diagnostics',
            'summary' => 'ClamAV test failed: PHP sockets extension is missing.',
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => $checks,
        ), $jsonFlags);
        exit;
    }

    // 2. Socket file check (strict clamd.sock target without exposing host stat metadata)
    clearstatcache(true, $socketPath);
    $realSock = @realpath($socketPath);
    if ($realSock === false) {
        $allPassed = false;
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'error',
            'message' => 'ClamAV socket was not found at the configured path.',
            'raw' => '',
            'hint' => $getHintForError('not found', 'connect'),
        );

        echo json_encode(array(
            'ok' => false,
            'mode' => 'diagnostics',
            'summary' => 'ClamAV socket was not found at the configured path.',
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => $checks,
        ), $jsonFlags);
        exit;
    }

    if (!Clamav::isValidSocketPath($realSock)) {
        $allPassed = false;
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'error',
            'message' => 'Configured socket path resolves to an invalid target (must be clamd.sock).',
            'raw' => '',
            'hint' => 'Verify LocalSocket in clamd.conf points to a clamd.sock socket.',
        );

        echo json_encode(array(
            'ok' => false,
            'mode' => 'diagnostics',
            'summary' => 'Configured ClamAV socket path resolves to an invalid target.',
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => $checks,
        ), $jsonFlags);
        exit;
    }

    if (@filetype($realSock) !== 'socket') {
        $allPassed = false;
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'error',
            'message' => 'Configured path is not a UNIX socket.',
            'raw' => '',
            'hint' => 'Verify LocalSocket path in clamd.conf.',
        );

        echo json_encode(array(
            'ok' => false,
            'mode' => 'diagnostics',
            'summary' => 'Configured ClamAV path is not a UNIX socket.',
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => $checks,
        ), $jsonFlags);
        exit;
    }

    if (!@is_readable($realSock) || !@is_writable($realSock)) {
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'warning',
            'message' => 'UNIX socket exists, but the PHP process may lack read/write permission.',
            'raw' => '',
            'hint' => $getHintForError('permission denied', 'connect'),
        );
    } else {
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'ok',
            'message' => 'ClamAV UNIX socket exists and is accessible.',
            'raw' => '',
            'hint' => '',
        );
    }

    // 3. PING test (strictly requires exact PONG; never echoes foreign socket banners)
    $pingOk = $clamav->ping();
    if ($pingOk) {
        $checks[] = array(
            'id' => 'ping',
            'label' => 'Daemon connection (PING)',
            'status' => 'ok',
            'message' => 'Connected to ClamAV daemon and received PONG.',
            'raw' => 'PONG',
            'hint' => '',
        );
    } else {
        $allPassed = false;
        $pingErr = (string)$clamav->getLastError();
        $checks[] = array(
            'id' => 'ping',
            'label' => 'Daemon connection (PING)',
            'status' => 'error',
            'message' => $pingErr !== '' ? $pingErr : 'PING failed.',
            'raw' => '',
            'hint' => $getHintForError($pingErr, 'connect'),
        );

        echo json_encode(array(
            'ok' => false,
            'mode' => 'diagnostics',
            'summary' => 'ClamAV connection failed: ' . ($pingErr !== '' ? $pingErr : 'Unable to PING daemon.'),
            'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'config' => $configInfo,
            'checks' => $checks,
        ), $jsonFlags);
        exit;
    }

    // 4. VERSION check (only echoed if matching expected ClamAV version format)
    $version = $clamav->version();
    if ($version !== false && preg_match('/^ClamAV\s+[0-9][^\r\n]{0,200}$/', $version)) {
        $configInfo['version'] = $version;
        $checks[] = array(
            'id' => 'version',
            'label' => 'Daemon version (VERSION)',
            'status' => 'ok',
            'message' => $version,
            'raw' => $version,
            'hint' => '',
        );
    } elseif ($version !== false) {
        $allPassed = false;
        $checks[] = array(
            'id' => 'version',
            'label' => 'Daemon version (VERSION)',
            'status' => 'error',
            'message' => 'Unexpected VERSION response (target socket does not appear to be a ClamAV daemon).',
            'raw' => '',
            'hint' => '',
        );
    } else {
        $checks[] = array(
            'id' => 'version',
            'label' => 'Daemon version (VERSION)',
            'status' => 'warning',
            'message' => 'Could not read version: ' . (string)$clamav->getLastError(),
            'raw' => '',
            'hint' => '',
        );
    }

    // 5. Clean file SCAN test
    $dirInfo = $resolveTestDir();
    if ($dirInfo['dir'] === null) {
        $allPassed = false;
        $checks[] = array(
            'id' => 'clean_scan',
            'label' => 'Clean file scan (SCAN)',
            'status' => 'error',
            'message' => 'Cannot create temporary test file: var/storage and var/tmpfiles are not writable.',
            'raw' => '',
            'hint' => 'Ensure var/storage/ exists and is writable by the PHP process user.',
        );
    } else {
        $cleanFile = $dirInfo['dir'] . '/clamav_test_clean_' . bin2hex(random_bytes(8)) . '.txt';
        $written = @file_put_contents($cleanFile, 'Live Helper Chat ClamAV clean test file ' . date('c'));
        if ($written === false) {
            $allPassed = false;
            $checks[] = array(
                'id' => 'clean_scan',
                'label' => 'Clean file scan (SCAN)',
                'status' => 'error',
                'message' => 'Failed to write temporary test file in ' . $dirInfo['dir'] . '.',
                'raw' => '',
                'hint' => 'Check directory permissions on ' . $dirInfo['dir'] . '.',
            );
        } else {
            try {
                $cleanRealPath = realpath($cleanFile);
                $cleanResult = $clamav->scan($cleanRealPath);
                $cleanRaw = (string)$clamav->getLastResponse();
                $cleanErr = (string)$clamav->getLastError();
            } finally {
                if (file_exists($cleanFile)) {
                    @unlink($cleanFile);
                }
            }

            $cleanParsed = $parseClamavScanResponse($cleanRaw, (string)$cleanRealPath);
            if ($cleanResult && $cleanParsed['valid'] && $cleanParsed['kind'] === 'ok') {
                $checks[] = array(
                    'id' => 'clean_scan',
                    'label' => 'Clean file scan (SCAN in ' . $dirInfo['dir'] . ')',
                    'status' => $dirInfo['is_storage'] ? 'ok' : 'warning',
                    'message' => $dirInfo['is_storage']
                        ? 'Clean test file scanned and passed (OK).'
                        : 'Clean test file passed in ' . $dirInfo['dir'] . ' (var/storage was not writable).',
                    'raw' => $cleanParsed['detail'],
                    'hint' => '',
                );
            } else {
                $allPassed = false;
                if ($cleanParsed['valid']) {
                    $errDetail = $cleanParsed['detail'];
                    $safeRaw = $cleanParsed['detail'];
                    $hint = $getHintForError($errDetail, 'scan');
                } elseif ($cleanRaw !== '') {
                    $errDetail = 'Unexpected response from socket (not a valid ClamAV SCAN reply).';
                    $safeRaw = '';
                    $hint = '';
                } else {
                    $errDetail = $cleanErr !== '' ? $cleanErr : 'Clean file scan returned false.';
                    $safeRaw = '';
                    $hint = $getHintForError($errDetail, 'connect');
                }
                $checks[] = array(
                    'id' => 'clean_scan',
                    'label' => 'Clean file scan (SCAN in ' . $dirInfo['dir'] . ')',
                    'status' => 'error',
                    'message' => 'Clean test file scan failed: ' . $errDetail,
                    'raw' => $safeRaw,
                    'hint' => $hint,
                );
            }
        }

        // 6. EICAR test virus signature check
        if ($includeEicar) {
            $eicarFile = $dirInfo['dir'] . '/clamav_test_eicar_' . bin2hex(random_bytes(8)) . '.txt';
            // Standard 68-byte EICAR antivirus test string assembled at runtime
            $eicarPayload = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$' . 'EICAR-STANDARD-' . 'ANTIVIRUS-TEST-FILE!$H+H*';
            $eicarWritten = @file_put_contents($eicarFile, $eicarPayload);
            if ($eicarWritten === false) {
                $allPassed = false;
                $checks[] = array(
                    'id' => 'eicar_scan',
                    'label' => 'EICAR test virus detection',
                    'status' => 'error',
                    'message' => 'Failed to write temporary EICAR test file in ' . $dirInfo['dir'] . '.',
                    'raw' => '',
                    'hint' => '',
                );
            } else {
                try {
                    $eicarRealPath = realpath($eicarFile);
                    $eicarResult = $clamav->scan($eicarRealPath);
                    $eicarRaw = (string)$clamav->getLastResponse();
                    $eicarErr = (string)$clamav->getLastError();
                } finally {
                    if (file_exists($eicarFile)) {
                        @unlink($eicarFile);
                    }
                }

                $eicarParsed = $parseClamavScanResponse($eicarRaw, (string)$eicarRealPath);
                if ($eicarResult === false && $eicarParsed['valid'] && $eicarParsed['kind'] === 'found') {
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'ok',
                        'message' => 'Test virus signature detected as expected (' . $eicarParsed['detail'] . ').',
                        'raw' => $eicarParsed['detail'],
                        'hint' => '',
                    );
                } elseif ($eicarResult === true && $eicarParsed['valid'] && $eicarParsed['kind'] === 'ok') {
                    $allPassed = false;
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'error',
                        'message' => 'ClamAV reported OK for the EICAR test virus file instead of detecting it.',
                        'raw' => $eicarParsed['detail'],
                        'hint' => 'Verify ClamAV virus signature databases are downloaded (run freshclam) and loaded by clamd.',
                    );
                } else {
                    $allPassed = false;
                    if ($eicarParsed['valid']) {
                        $errDetail = $eicarParsed['detail'];
                        $safeRaw = $eicarParsed['detail'];
                        $hint = $getHintForError($errDetail, 'scan');
                    } elseif ($eicarRaw !== '') {
                        $errDetail = 'Unexpected response from socket (not a valid ClamAV SCAN reply).';
                        $safeRaw = '';
                        $hint = '';
                    } else {
                        $errDetail = $eicarErr !== '' ? $eicarErr : 'EICAR scan failed with an error.';
                        $safeRaw = '';
                        $hint = $getHintForError($errDetail, 'connect');
                    }
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'error',
                        'message' => 'EICAR test scan returned an error instead of virus detection: ' . $errDetail,
                        'raw' => $safeRaw,
                        'hint' => $hint,
                    );
                }
            }
        }
    }

    $summary = $allPassed
        ? 'ClamAV antivirus is working properly.'
        : 'ClamAV antivirus test encountered errors. See details below.';

    echo json_encode(array(
        'ok' => $allPassed,
        'mode' => 'diagnostics',
        'summary' => $summary,
        'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
        'config' => $configInfo,
        'checks' => $checks,
    ), $jsonFlags);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array(
        'ok' => false,
        'summary' => $e->getMessage(),
        'elapsed_ms' => (int)round((microtime(true) - $startedAt) * 1000),
        'checks' => array(),
    ), $jsonFlags);
}

exit;
