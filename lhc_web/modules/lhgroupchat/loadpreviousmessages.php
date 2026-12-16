<?php

$chat = erLhcoreClassModelGroupChat::fetch($Params['user_parameters']['id']);

if ($chat instanceof erLhcoreClassModelGroupChat)
{
    // Private group chats history is readable only by their members
    if ($chat->type == erLhcoreClassModelGroupChat::PRIVATE_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $chat->id, 'user_id' => $currentUser->getUserID()))) == 0) {
        echo erLhcoreClassChat::safe_json_encode(array('error' => true));
        exit;
    }

    // Support group chats are readable only by their members or operators with read access to the linked chat
    if ($chat->type == erLhcoreClassModelGroupChat::SUPPORT_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $chat->id, 'user_id' => $currentUser->getUserID()))) == 0) {
        $linkedChat = (int)$chat->chat_id > 0 ? erLhcoreClassModelChat::fetch((int)$chat->chat_id) : false;
        if (!($linkedChat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::hasAccessToRead($linkedChat)) {
            echo erLhcoreClassChat::safe_json_encode(array('error' => true));
            exit;
        }
    }

    $result = erLhcoreClassGroupChat::getChatHistory($chat, $Params['user_parameters']['msg_id']);

    $tpl = erLhcoreClassTemplate::getInstance('lhchat/loadpreviousmessages.tpl.php');
    $tpl->set('messages', $result['messages']);
    $tpl->set('chat', $chat);
    $tpl->set('initial', $Params['user_parameters_unordered']['initial'] == 1);

    echo erLhcoreClassChat::safe_json_encode(array(
        'result' => trim($tpl->fetch()),
        'has_messages' => $result['has_messages'],
        'message_id' => (int)$result['message_id'],
        'lmsop' => (int)$result['lmsop'],
        'msop' => (int)$result['msop'],
    ));

} else {
    echo erLhcoreClassChat::safe_json_encode(array('error' => true));
}

exit;

?>