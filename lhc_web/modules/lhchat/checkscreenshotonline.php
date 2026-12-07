<?php

$tpl = erLhcoreClassTemplate::getInstance('lhchat/online_user/online_screenshot_image.tpl.php');

if (is_numeric($Params['user_parameters']['online_id']))
{
	try {
	    $online = erLhcoreClassModelChatOnlineUser::fetch((int)$Params['user_parameters']['online_id']);
	    if (!\LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($online, array('current_user' => $currentUser))) {
	        exit;
	    }
	    $tpl->set('online',$online);
	    echo $tpl->fetch();
	    exit; 
	} catch (Exception $e) {
		exit;
	} 
}
exit;
?>