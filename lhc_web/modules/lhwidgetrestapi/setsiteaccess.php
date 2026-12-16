<?php

erLhcoreClassRestAPIHandler::setHeaders();

$payload = json_decode(file_get_contents('php://input'),true);

if (!is_array($payload)) {
    $payload = [];
}

$validStatuses = array(
    erLhcoreClassModelChat::STATUS_PENDING_CHAT,
    erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,
    erLhcoreClassModelChat::STATUS_BOT_CHAT,
);

$chat = isset($payload['id']) && is_numeric($payload['id']) ? erLhcoreClassModelChat::fetch($payload['id']) : false;

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.validstatus_chat',array('chat' => & $chat, 'valid_statuses' => & $validStatuses));

if ($chat instanceof erLhcoreClassModelChat && erLhcoreClassChat::safeHashEquals($chat->hash, $payload['hash'] ?? null) && (in_array($chat->status,$validStatuses)) && isset($payload['lng']) && in_array($payload['lng'],erConfigClassLhConfig::getInstance()->getSetting( 'site', 'available_site_access' )))
{
    $settings = erConfigClassLhConfig::getInstance()->getSetting( 'site_access_options', $payload['lng']);
    $chat->chat_locale = $settings['content_language']; // So internal translations will work out of the box
    $chat->updateThis(array('update' => array('chat_locale')));
}

echo erLhcoreClassChat::safe_json_encode(array('error' =>  false));
exit;

?>
