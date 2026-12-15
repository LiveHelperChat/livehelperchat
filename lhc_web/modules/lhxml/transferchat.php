<?php

$options = erLhcoreClassModelChatConfig::fetch('mobile_options')->data;

if (!isset($options['notifications']) || !$options['notifications']) {
    exit;
}

header('Content-type: application/json');

$currentUser = erLhcoreClassUser::instance();
if (!$currentUser->isLogged() && !erLhcoreClassUserUtils::authenticateNonInteractive($_POST['username'] ?? '', $_POST['password'] ?? '', 'XML'))
{
    exit;
}

$onlineUsers = erLhcoreClassChat::getOnlineUsers([$currentUser->getUserID()]);

// Temporary un-till we release a new version of mobile app
foreach ($onlineUsers as & $onlineUser) {
    $onlineUser['id'] = (string) $onlineUser['id'];
}

echo json_encode(['result' => $onlineUsers]);

exit;
