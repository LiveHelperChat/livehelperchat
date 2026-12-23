<?php

if (!isset($Params['user_parameters_unordered']['csfr']) || !$currentUser->validateCSFRToken($Params['user_parameters_unordered']['csfr'])) {
    http_response_code(403);
    die('Invalid CSFR Token');
}

$user = erLhcoreClassModelUser::fetch((int)$Params['user_parameters']['id']);

// Checked before logout, otherwise the operator would lose their session and still be refused
if (!erLhcoreClassUserUtils::isLoginIpAllowed()) {
    $Result = erLhcoreClassUserUtils::getLoginIpDeniedResult();
    return;
}

$ts = time();
$hash = sha1($user->id . '_' . $user->password . '_' . erConfigClassLhConfig::getInstance()->getSetting('site','secrethash') . '_' . $ts);

erLhcoreClassUser::instance()->logout();

erLhcoreClassModule::redirect('user/loginasuser','/' . $user->id . '/(hash)/' . $hash . '/(ts)/' . $ts . '/(showlogin)/1');

exit;

?>