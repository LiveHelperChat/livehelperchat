<?php

erLhcoreClassRestAPIHandler::setHeaders();

erTranslationClassLhTranslation::$htmlEscape = false;

header('Cache-Control: max-age=84600');
header("Expires:".gmdate('D, d M Y H:i:s \G\M\T', time() + 3600));
header("Last-Modified: ".gmdate("D, d M Y H:i:s", time())." GMT");
header("Pragma: cache");
header("User-Cache-Control: max-age=84600");

if ($Params['user_parameters']['ns'] == 'group_chat') {
    include 'modules/lhrestapipublic/trans/group_chat.php';
} else if ($Params['user_parameters']['ns'] == 'chat_tabs') {
    include 'modules/lhrestapipublic/trans/chat_tabs.php';
} else if ($Params['user_parameters']['ns'] == 'chat_canned') {
    include 'modules/lhrestapipublic/trans/chat_canned.php';
} else if ($Params['user_parameters']['ns'] == 'lhcbo') {
    include 'modules/lhrestapipublic/trans/lhcbo.php';
} else if ($Params['user_parameters']['ns'] == 'voice_call') {
    include 'modules/lhrestapipublic/trans/voice_call.php';
} else if ($Params['user_parameters']['ns'] == 'masking') {
    include 'modules/lhrestapipublic/trans/masking.php';
} else if ($Params['user_parameters']['ns'] == 'mail_chat') {
    include 'modules/lhmailconv/trans/mail_chat.php';
} else if (in_array($Params['user_parameters']['ns'], ['bo_canned_replace', 'bo_conditions', 'bo_brand', 'bo_translations', 'bo_invitation', 'bo_incoming_webhook', 'bo_rest_api', 'bo_start_chat_form', 'bo_theme_resources', 'bo_views'], true)) {
    include 'modules/lhrestapipublic/trans/' . $Params['user_parameters']['ns'] . '.php';
}

exit;
?>