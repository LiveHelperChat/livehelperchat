<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhchatarchive/viewarchivedchat.tpl.php');

$archive = erLhcoreClassModelChatArchiveRange::fetch($Params['user_parameters']['archive_id']);

if (!is_object($archive)) {
    erLhcoreClassModule::redirect('chatarchive/list');
    exit;
}

$archive->setTables();

$chat = erLhcoreClassModelChatArchive::fetch($Params['user_parameters']['chat_id']);

if (!is_object($chat)) {
    erLhcoreClassModule::redirect('chatarchive/listarchivechats','/'.$archive->id);
    exit;
}

if (!erLhcoreClassChat::hasAccessToRead($chat)) {
    $tpl->setFile('lhchat/errors/adminchatnopermission.tpl.php');
    $Result['content'] = $tpl->fetch();
    return;
}

$tpl->set('chat',$chat);
$tpl->set('messages', erLhcoreClassModelChatArchiveMsg::getList(array('limit' => 1000,'filter' => array('chat_id' => $chat->id))));
$tpl->set('archive',$archive);

if (isset($Params['user_parameters_unordered']['mode']) && $Params['user_parameters_unordered']['mode'] == 'popup') {
    $Result['pagelayout'] = 'chattabs';
    $tpl->set('modeArchiveView','popup');
}

$tpl->set('Result',['path' => array(
    array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/departments','System configuration')),
    array('url' => erLhcoreClassDesign::baseurl('chatarchive/archive'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/archive','Chat archive')),
    array('url' => erLhcoreClassDesign::baseurl('chatarchive/list'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/list','Archives list')),
    array('url' => erLhcoreClassDesign::baseurl('chatarchive/listarchivechats').'/'.$archive->id,'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/list','Archived chats')),
    array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/viewarchivedchat','View archived chat'))
)]);


$Result['content'] = $tpl->fetch();
$Result['body_class'] = 'h-100 dashboard-height';


?>