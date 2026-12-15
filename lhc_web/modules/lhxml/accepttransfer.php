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

try {
	$chatTransfer = erLhcoreClassTransfer::getSession()->load( 'erLhcoreClassModelTransfer', $Params['user_parameters']['transfer_id']);
	$chat = erLhcoreClassChat::getSession()->load( 'erLhcoreClassModelChat', $chatTransfer->chat_id);
} catch (Exception $e) {
	exit;
}

$currentUser = erLhcoreClassUser::instance();

if ($chatTransfer->dep_id > 0) {
	$chat->dep_id = $chatTransfer->dep_id;

	// User does not have access to chat in this department, that mean we do not have to do anything
	if (!erLhcoreClassChat::hasAccessToRead($chat, array('scope' => 'dep')) || !erLhcoreClassChat::hasAccessToWrite($chat)) {
		echo json_encode(array('error' => 'true'));
		exit;
	}
} elseif ((int)$chatTransfer->transfer_to_user_id === (int)$currentUser->getUserID()) {
	if (!erLhcoreClassChat::hasAccessToRead($chat, array('scope' => 'dep'))) {
		$defaultDep = erLhcoreClassUserDep::getDefaultUserDepartment($currentUser->getUserID());
		if ($defaultDep > 0) {
			$chat->dep_id = $defaultDep;
		}
	}
} else {
	echo json_encode(array('error' => 'true'));
	exit; // User does not have permission to assign chat to himself
}

// Set new chat owner only after authorization succeeds
$chat->user_id = $currentUser->getUserID();

// All ok, we can make changes
erLhcoreClassChat::getSession()->update($chat);
erLhcoreClassTransfer::getSession()->delete($chatTransfer);

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.chat_transfer_accepted',array('chat' => & $chat));

echo json_encode(array('error' => 'false'));
exit;
?>