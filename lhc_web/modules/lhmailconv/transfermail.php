<?php

$chat = erLhcoreClassModelMailconvConversation::fetch($Params['user_parameters']['id']);

if (!($chat instanceof erLhcoreClassModelMailconvConversation) || !erLhcoreClassChat::hasAccessToRead($chat) || !erLhcoreClassChat::hasAccessToWrite($chat)) {
    $tpl = erLhcoreClassTemplate::getInstance('lhkernel/error_modal.tpl.php');
    $tpl->set('msg', erTranslationClassLhTranslation::getInstance()->getTranslation('chat/transferchat', 'No permission to access this chat.'));
    print $tpl->fetch();
    exit;
}

$tpl = erLhcoreClassTemplate::getInstance('lhchat/transferchat.tpl.php');

$tpl->set('chat', $chat);
$currentUser = erLhcoreClassUser::instance();
$tpl->set('user_id',$currentUser->getUserID());
$tpl->set('transferMode','mail');

print $tpl->fetch();
exit;

?>