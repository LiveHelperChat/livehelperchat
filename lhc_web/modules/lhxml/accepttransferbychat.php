<?php

header('Content-type: application/json');

$options = erLhcoreClassModelChatConfig::fetch('mobile_options')->data;

if (!isset($options['notifications']) || !$options['notifications']) {
    exit;
}

$currentUser = erLhcoreClassUser::instance();
if (!$currentUser->isLogged() && !erLhcoreClassUserUtils::authenticateNonInteractive($_POST['username'] ?? '', $_POST['password'] ?? '', 'XML'))
{
    exit;
}

$transfer = erLhcoreClassTransfer::getTransferByChat($Params['user_parameters']['chat_id']);

if (!is_array($transfer)) {
    echo json_encode(array('error' => 'true'));
    exit;
}

$chatTransfer = erLhcoreClassTransfer::getSession()->load( 'erLhcoreClassModelTransfer', $transfer['id']);
$chat_id = $chatTransfer->chat_id;

$chat = erLhcoreClassChat::getSession()->load( 'erLhcoreClassModelChat', $chat_id);

if ($chatTransfer->dep_id > 0) {
    $chat->dep_id = $chatTransfer->dep_id;
    if (!erLhcoreClassChat::hasAccessToRead($chat)) {
        echo json_encode(array('error' => 'true'));
        exit;
    }
} elseif ((int)$chatTransfer->transfer_to_user_id != (int)$currentUser->getUserID()) {
    echo json_encode(array('error' => 'true'));
    exit;
}

erLhcoreClassTransfer::getSession()->delete($chatTransfer);

// Set new chat owner
$chat->user_id = $currentUser->getUserID();
    
erLhcoreClassChat::getSession()->update($chat);

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.chat_transfer_accepted',array('chat' => & $chat));

echo json_encode(array('error' => 'false'));
exit;

?>