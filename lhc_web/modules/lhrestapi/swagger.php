<?php 
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {

    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']))
        // may also be using PUT, PATCH, HEAD etc
        header("Access-Control-Allow-Methods: GET, POST, OPTIONS");

    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']))
        header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");

    exit(0);
}

header('Content-Type: application/json');

// Swagger documentation follows the same IP restrictions as a regular back office login
$passwordData = (array)erLhcoreClassModelChatConfig::fetch('password_data')->data;

if (isset($passwordData['allow_login_from_ip']) && $passwordData['allow_login_from_ip'] != '' && !erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(), explode(',', $passwordData['allow_login_from_ip']))) {
    echo json_encode(array('error' => true, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('lhexport/export','Access denied because of IP restrictions')));
    exit;
}

// Documentation is available only for logged in back office users or valid REST API credentials
/*if (!erLhcoreClassUser::instance()->isLogged()) {
    try {
        erLhcoreClassRestAPIHandler::validateRequest();
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(array('error' => true, 'message' => 'Authorization required'));
        exit;
    }
}*/

ob_start();
include 'modules/lhrestapi/swagger.json';
$content = ob_get_clean();

$append_definitions = '';
$append_paths = '';
$chats_parameters = '';
$elastic_definition = '';
$elastic_mail = '';
$elastic_mail_search_parameters = '';
$elastic_chat_search_parameters = '';

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('restapi.swagger', array(
    'elastic_mail_definition' => & $elastic_mail,
    'elastic_definition' => & $elastic_definition,
    'append_definitions' => & $append_definitions,
    'append_paths' => & $append_paths,
    'chats_parameters' => & $chats_parameters,
    'elastic_mail_search_parameters' => & $elastic_mail_search_parameters,
    'elastic_chat_search_parameters' => & $elastic_chat_search_parameters
));

echo str_replace(
    array(
        '{{base_path}}',
        '{{ts}}',
        '{{host}}',
        '{{append_definitions}}',
        '{{append_paths}}',
        '{{chats_parameters}}',
        '{{append_elastic_definitions}}',
        '{{append_elastic_mail_definitions}}',
        '{{elastic_mail_search_parameters}}',
        '{{elastic_chat_search_parameters}}'
    ),
    array(
        erLhcoreClassDesign::baseurldirect(),
        time(),
        str_replace(['http://','https://'],'',erLhcoreClassSystem::getHost()),
        $append_definitions,
        $append_paths,
        $chats_parameters,
        $elastic_definition,
        $elastic_mail,
        $elastic_mail_search_parameters,
        $elastic_chat_search_parameters
    )
    , $content);
exit;

?>