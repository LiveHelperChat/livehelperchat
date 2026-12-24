<?php

try {

    erLhcoreClassRestAPIHandler::validateRequest();

    if (isset($_POST['chat_id'])) {
        $chat = erLhcoreClassChat::getSession()->load( 'erLhcoreClassModelChat', $_POST['chat_id']);
    } else {
        throw new Exception('chat_id has to be provided!');
    }

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'use')) {
        throw new Exception('You do not have permission. `lhchat`, `use` is required.');
    }

    if (!erLhcoreClassRestAPIHandler::hasAccessToRead($chat) || !erLhcoreClassRestAPIHandler::hasAccessToWrite($chat)) {
        throw new Exception('You do not have permission to modify this chat. Make sure you have assigned department');
    }

    $validStatus = array(
        erLhcoreClassModelChat::STATUS_PENDING_CHAT,
        erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,
        erLhcoreClassModelChat::STATUS_CLOSED_CHAT,
        erLhcoreClassModelChat::STATUS_CHATBOX_CHAT,
        erLhcoreClassModelChat::STATUS_OPERATORS_CHAT,
        erLhcoreClassModelChat::STATUS_BOT_CHAT,
    );

    if (isset($_POST['status']) && in_array($_POST['status'], $validStatus)) {

        $userData = erLhcoreClassRestAPIHandler::getUser();

        $changeStatus = (int) $_POST['status'];

        if (!erLhcoreClassRestAPIHandler::canChangeChatStatus($chat, $changeStatus)) {
            throw new Exception(erLhcoreClassRestAPIHandler::getChatStatusPermissionError($changeStatus));
        }

        $previousAttributes = $chat->getState();

        erLhcoreClassChatHelper::changeStatus(array(
            'user' => $userData,
            'chat' => $chat,
            'status' => $changeStatus,
            'allow_close_remote' => erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'allowcloseremote')
        ));

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed',array('initiator' => 'restapi', 'chat' => & $chat, 'user_data' => $userData, 'previous_attributes' => $previousAttributes));

        echo erLhcoreClassRestAPIHandler::outputResponse(array(
            'error' => false,
            'result' => 'Status changed!'
        ));

    } else {
        throw new Exception('Unknown status!');
    }

} catch ( Exception $e ) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}
exit ();

?>