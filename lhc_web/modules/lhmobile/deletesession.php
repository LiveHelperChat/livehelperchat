<?php

if (!$currentUser->validateCSFRToken($Params['user_parameters_unordered']['csfr'])) {
    die('Invalid CSFR Token');
    exit;
}

$usession = erLhcoreClassModelUserSession::fetch($Params['user_parameters']['id']);
if ($usession instanceof erLhcoreClassModelUserSession) {
    $usession->removeThis();
}

erLhcoreClassModule::redirect('mobile/sessions');
exit;

?>