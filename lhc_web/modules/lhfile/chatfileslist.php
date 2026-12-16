<?php

$chat = erLhcoreClassModelChat::fetch($Params['user_parameters']['chat_id']);

if (!($chat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::hasAccessToRead($chat)) {
    echo erLhcoreClassChat::safe_json_encode(array('result' => ''));
    exit;
}

$tpl = erLhcoreClassTemplate::getInstance( 'lhfile/chatfileslist.tpl.php');
$tpl->set('items', erLhcoreClassChat::getList(array('filter' => array('chat_id' => $chat->id),'limit' => 100,'sort' => 'id DESC'),'erLhcoreClassModelChatFile','lh_chat_file'));

echo erLhcoreClassChat::safe_json_encode(array('result' => $tpl->fetch()));
exit;

?>