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
        if (strpos($lower, 'no such file or directory') !== false || strpos($lower, 'does not exist') !== false) {
            return 'Verify that clamd (clamav-daemon) is running and that LocalSocket in clamd.conf matches the configured socket path.';
        }
        if (strpos($lower, 'permission denied') !== false) {
            return 'The PHP process user does not have permission to access the ClamAV socket. Check LocalSocketGroup / LocalSocketMode in clamd.conf or add the web server user to the clamav group.';
        }
        if (strpos($lower, 'connection refused') !== false) {
            return 'The socket file exists, but ClamAV daemon is not accepting connections. Restart clamav-daemon and check its logs.';
        }
    }

    if ($context === 'scan') {
        if (strpos($lower, 'lstat() failed') !== false || strpos($lower, 'permission denied') !== false || strpos($lower, 'access denied') !== false) {
            return 'ClamAV daemon (clamd) cannot read the file in the upload directory. Ensure the clamav user has traverse (+x) permission on parent directories and read permission on var/storage/ (or add clamav to the web server group and enable AllowSupplementaryGroups in clamd.conf).';
        }
        if (strpos($lower, 'no such file or directory') !== false || strpos($lower, 'file path check failure') !== false) {
            return 'If PHP and ClamAV run in separate containers or chroots, the file path visible to PHP must also be mounted at the exact same path inside ClamAV.';
        }
    }

    return '';
};

$getPhpUserLabel = function () {
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $euid = posix_geteuid();
        $egid = function_exists('posix_getegid') ? posix_getegid() : null;
        $pw = @posix_getpwuid($euid);
        $gr = ($egid !== null && function_exists('posix_getgrgid')) ? @posix_getgrgid($egid) : null;
        $user = is_array($pw) && isset($pw['name']) ? $pw['name'] : ('uid:' . $euid);
        $group = is_array($gr) && isset($gr['name']) ? $gr['name'] : ($egid !== null ? ('gid:' . $egid) : '');
        return $group !== '' ? ($user . ':' . $group . ' (uid ' . $euid . ', gid ' . $egid . ')') : ($user . ' (uid ' . $euid . ')');
    }
    return function_exists('get_current_user') ? get_current_user() : 'unknown';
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

    $socketPath = isset($input['clamd_sock']) && trim((string)$input['clamd_sock']) !== ''
        ? trim((string)$input['clamd_sock'])
        : (isset($stored['clamd_sock']) && $stored['clamd_sock'] !== '' ? (string)$stored['clamd_sock'] : '/var/run/clamav/clamd.sock');

    if (strpos($socketPath, "\0") !== false) {
        http_response_code(400);
        echo json_encode(array('ok' => false, 'summary' => 'Invalid socket path.'), $jsonFlags);
        exit;
    }

    $socketLen = isset($input['clamd_sock_len']) && (int)$input['clamd_sock_len'] > 0
        ? (int)$input['clamd_sock_len']
        : (isset($stored['clamd_sock_len']) && (int)$stored['clamd_sock_len'] > 0 ? (int)$stored['clamd_sock_len'] : 20000);

    $mode = (isset($input['mode']) && $input['mode'] === 'file') ? 'file' : 'diagnostics';
    $includeEicar = !isset($input['include_eicar']) || ($input['include_eicar'] !== '0' && $input['include_eicar'] !== false && $input['include_eicar'] !== 'false');

    $clamav = new Clamav(array(
        'clamd_sock' => $socketPath,
        'clamd_sock_len' => $socketLen,
    ));

    $configInfo = array(
        'clamav_enabled' => !empty($stored['clamav_enabled']),
        'clamd_sock' => $socketPath,
        'clamd_sock_len' => $socketLen,
        'php_user' => $getPhpUserLabel(),
        'version' => null,
    );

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

        $verdict = 'error';
        $checkStatus = 'error';
        $summary = '';
        $hint = '';

        if ($scanOk) {
            $verdict = 'clean';
            $checkStatus = 'ok';
            $summary = 'File "' . $originalName . '" is clean (ClamAV returned OK).';
        } elseif ($rawResponse !== '' && preg_match('/FOUND$/i', $rawResponse)) {
            $verdict = 'infected';
            $checkStatus = 'warning';
            $parts = explode(':', $rawResponse, 2);
            $detail = isset($parts[1]) ? trim($parts[1]) : $rawResponse;
            $summary = 'Threat detected in "' . $originalName . '": ' . $detail;
        } else {
            $verdict = 'error';
            $checkStatus = 'error';
            $errMsg = $lastError !== '' ? $lastError : 'ClamAV scan failed without a detailed error.';
            $summary = 'ClamAV scan error for "' . $originalName . '": ' . $errMsg;
            $hint = $getHintForError($errMsg, $rawResponse === '' ? 'connect' : 'scan');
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
                    'raw' => $rawResponse !== '' ? $rawResponse : $lastError,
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

    // 2. Socket file inspection
    clearstatcache(true, $socketPath);
    if (@file_exists($socketPath)) {
        $fileType = @filetype($socketPath);
        $perms = @fileperms($socketPath);
        $permsOctal = $perms !== false ? substr(sprintf('%o', $perms), -4) : 'unknown';

        $ownerLabel = '';
        if (function_exists('posix_getpwuid') && function_exists('posix_getgrgid')) {
            $uid = @fileowner($socketPath);
            $gid = @filegroup($socketPath);
            $pw = $uid !== false ? @posix_getpwuid($uid) : false;
            $gr = $gid !== false ? @posix_getgrgid($gid) : false;
            $uName = is_array($pw) && isset($pw['name']) ? $pw['name'] : (string)$uid;
            $gName = is_array($gr) && isset($gr['name']) ? $gr['name'] : (string)$gid;
            $ownerLabel = ', owner ' . $uName . ':' . $gName;
        }

        $readable = @is_readable($socketPath) ? 'yes' : 'no';
        $writable = @is_writable($socketPath) ? 'yes' : 'no';
        $details = 'type=' . ($fileType ?: 'unknown') . ', mode=' . $permsOctal . $ownerLabel . ', readable=' . $readable . ', writable=' . $writable;

        if ($fileType !== 'socket') {
            $allPassed = false;
            $checks[] = array(
                'id' => 'socket_path',
                'label' => 'Socket path check',
                'status' => 'error',
                'message' => 'Path exists but is not a UNIX socket (' . $details . ').',
                'raw' => $socketPath,
                'hint' => 'Verify LocalSocket path in clamd.conf.',
            );
        } elseif ($readable === 'no' || $writable === 'no') {
            $checks[] = array(
                'id' => 'socket_path',
                'label' => 'Socket path check',
                'status' => 'warning',
                'message' => 'Socket exists but may lack permissions for PHP user (' . $details . ').',
                'raw' => $socketPath,
                'hint' => $getHintForError('permission denied', 'connect'),
            );
        } else {
            $checks[] = array(
                'id' => 'socket_path',
                'label' => 'Socket path check',
                'status' => 'ok',
                'message' => 'Socket exists (' . $details . ').',
                'raw' => $socketPath,
                'hint' => '',
            );
        }
    } else {
        $allPassed = false;
        $parentDir = dirname($socketPath);
        $parentNote = is_dir($parentDir) ? ('Parent directory "' . $parentDir . '" exists.') : ('Parent directory "' . $parentDir . '" does not exist or is not accessible.');
        $checks[] = array(
            'id' => 'socket_path',
            'label' => 'Socket path check',
            'status' => 'error',
            'message' => 'Socket file not found at "' . $socketPath . '". ' . $parentNote,
            'raw' => $socketPath,
            'hint' => $getHintForError('does not exist', 'connect'),
        );
    }

    // 3. PING test
    $pingOk = $clamav->ping();
    if ($pingOk) {
        $checks[] = array(
            'id' => 'ping',
            'label' => 'Daemon connection (PING)',
            'status' => 'ok',
            'message' => 'Connected to ClamAV daemon and received PONG.',
            'raw' => (string)$clamav->getLastResponse(),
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
            'raw' => (string)$clamav->getLastResponse(),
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

    // 4. VERSION check
    $version = $clamav->version();
    if ($version !== false && $version !== '') {
        $configInfo['version'] = $version;
        $checks[] = array(
            'id' => 'version',
            'label' => 'Daemon version (VERSION)',
            'status' => 'ok',
            'message' => $version,
            'raw' => $version,
            'hint' => '',
        );
    } else {
        $checks[] = array(
            'id' => 'version',
            'label' => 'Daemon version (VERSION)',
            'status' => 'warning',
            'message' => 'Could not read version: ' . (string)$clamav->getLastError(),
            'raw' => (string)$clamav->getLastResponse(),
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

            if ($cleanResult) {
                $checks[] = array(
                    'id' => 'clean_scan',
                    'label' => 'Clean file scan (SCAN in ' . $dirInfo['dir'] . ')',
                    'status' => $dirInfo['is_storage'] ? 'ok' : 'warning',
                    'message' => $dirInfo['is_storage']
                        ? 'Clean test file scanned and passed (OK).'
                        : 'Clean test file passed in ' . $dirInfo['dir'] . ' (var/storage was not writable).',
                    'raw' => $cleanRaw,
                    'hint' => '',
                );
            } else {
                $allPassed = false;
                $errDetail = $cleanErr !== '' ? $cleanErr : 'Clean file scan returned false.';
                $checks[] = array(
                    'id' => 'clean_scan',
                    'label' => 'Clean file scan (SCAN in ' . $dirInfo['dir'] . ')',
                    'status' => 'error',
                    'message' => 'Clean test file scan failed: ' . $errDetail,
                    'raw' => $cleanRaw !== '' ? $cleanRaw : $errDetail,
                    'hint' => $getHintForError($errDetail, 'scan'),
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

                if ($eicarResult === false && preg_match('/FOUND$/i', $eicarRaw)) {
                    $parts = explode(':', $eicarRaw, 2);
                    $sig = isset($parts[1]) ? trim($parts[1]) : $eicarRaw;
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'ok',
                        'message' => 'Test virus signature detected as expected (' . $sig . ').',
                        'raw' => $eicarRaw,
                        'hint' => '',
                    );
                } elseif ($eicarResult === true) {
                    $allPassed = false;
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'error',
                        'message' => 'ClamAV reported OK for the EICAR test virus file instead of detecting it.',
                        'raw' => $eicarRaw,
                        'hint' => 'Verify ClamAV virus signature databases are downloaded (run freshclam) and loaded by clamd.',
                    );
                } else {
                    $allPassed = false;
                    $errDetail = $eicarErr !== '' ? $eicarErr : 'EICAR scan failed with an error.';
                    $checks[] = array(
                        'id' => 'eicar_scan',
                        'label' => 'EICAR test virus detection',
                        'status' => 'error',
                        'message' => 'EICAR test scan returned an error instead of virus detection: ' . $errDetail,
                        'raw' => $eicarRaw !== '' ? $eicarRaw : $errDetail,
                        'hint' => $getHintForError($errDetail, 'scan'),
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
