<?php

$onlineUser = erLhcoreClassModelChatOnlineUser::fetch((int)$Params['user_parameters']['online_user_id']);

if (!\LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($onlineUser, array('current_user' => $currentUser, 'write' => true))) {
    echo erLhcoreClassChat::safe_json_encode(array('result' => ''));
    exit;
}

$tpl = erLhcoreClassTemplate::getInstance( 'lhfile/chatfileslist.tpl.php');
$tpl->set('items', erLhcoreClassChat::getList(array('filter' => array('online_user_id' => $onlineUser->id),'limit' => 100,'sort' => 'id DESC'),'erLhcoreClassModelChatFile','lh_chat_file'));

echo erLhcoreClassChat::safe_json_encode(array('result' => $tpl->fetch()));
exit;

?>