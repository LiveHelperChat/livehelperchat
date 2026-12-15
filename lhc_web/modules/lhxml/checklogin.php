<?php

// Debug
//erLhcoreClassLog::write(print_r($_POST,true));

header('Content-type: application/json');

@ini_set('session.cookie_samesite', 'None');
@ini_set('session.cookie_secure', true);

$options = erLhcoreClassModelChatConfig::fetch('mobile_options')->data;

if (!isset($options['notifications']) || !$options['notifications']) {
    exit;
}

// IP restrictions, failed attempts logging and account disabling are handled by the shared guard
echo json_encode(
    array('result' => erLhcoreClassUserUtils::authenticateNonInteractive($_POST['username'] ?? '', $_POST['password'] ?? '', 'XML_CHECK_LOGIN'))
);

exit;
?>