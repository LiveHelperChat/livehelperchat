<?php

erLhcoreClassRestAPIHandler::setHeaders();

try {

    // restapi/isonlinechat includes this file and sets this flag.
    // In that case request is authenticated by REST API credentials and chat hash is not required.
    $hashRequired = !(isset($isOnlineChatRestAPI) && $isOnlineChatRestAPI === true);

    if ($hashRequired === false) {
        erLhcoreClassRestAPIHandler::validateRequest();
    }

    $chat = erLhcoreClassModelChat::fetch((int)$Params['user_parameters']['chat_id']);

    // Same error for missing chat and invalid hash, so chat id's can't be enumerated
    if (!($chat instanceof erLhcoreClassModelChat) || ($hashRequired === true && (!isset($_GET['hash']) || !is_string($_GET['hash']) || !hash_equals((string)$chat->hash, $_GET['hash'])))) {
        throw new Exception('Chat could not be found!');
    }

    // REST API request is not verified by chat hash, so API user has to be able to read the chat
    if ($hashRequired === false && !erLhcoreClassRestAPIHandler::hasAccessToRead($chat)) {
        throw new Exception('You do not have permission to read this chat!');
    }

    $statusWorkflow = false;

    $paramsOnline = array (
        'online_timeout' => (int)erLhcoreClassModelChatConfig::fetch('sync_sound_settings')->data['online_timeout'],
        'exclude_bot' => (isset($_GET['exclude_bot']) && $_GET['exclude_bot'] == 'true'),
        'ignore_user_status' => (isset($_GET['ignore_user_status']) && $_GET['ignore_user_status'] == 'true'),
        'include_users' => (isset($_GET['include_users']) && $_GET['include_users'] == 'true'),
        'exclude_online_hours' => (isset($_GET['exclude_online_hours']) && $_GET['exclude_online_hours'] == 'true')
    );

    if (!empty($_GET['event'])) {
        $statusWorkflow = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('api.isonlinechat',array('chat' => & $chat, 'params_execution' => $paramsOnline, 'event' => $_GET['event']));
    }

    if ($statusWorkflow === false) {
        $isOnline = erLhcoreClassChat::isOnline(
            (int)$chat->dep_id,
            true,
            $paramsOnline
        );
    } else {
        $isOnline = $statusWorkflow['is_online'];
    }

    erLhcoreClassRestAPIHandler::outputResponse(array(
        'isonline' => $isOnline
    ));

} catch (Exception $e) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}
exit();
