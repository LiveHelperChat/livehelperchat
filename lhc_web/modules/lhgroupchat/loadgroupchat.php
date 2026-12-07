<?php

header ( 'content-type: application/json; charset=utf-8' );

try {
    if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
        throw new Exception('Invalid CSRF token!');
    }

    $groupChat = erLhcoreClassModelGroupChat::fetch($Params['user_parameters']['id']);

    if (!($groupChat instanceof erLhcoreClassModelGroupChat)) {
        throw new Exception('Group not found!');
    }

    if ($groupChat->type == erLhcoreClassModelGroupChat::PRIVATE_CHAT) {

        // User tries to join private chat, but they are not a member of it.
        // Throw an exception
        if (erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $currentUser->getUserID()))) == 0){
            throw new Exception('You are not a member of this private group!');
        }

    } else {
        if ($groupChat->type == erLhcoreClassModelGroupChat::SUPPORT_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $currentUser->getUserID()))) == 0) {
            $linkedChat = (int)$groupChat->chat_id > 0 ? erLhcoreClassModelChat::fetch((int)$groupChat->chat_id) : false;
            if (!($linkedChat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::hasAccessToRead($linkedChat)) {
                throw new Exception('You do not have permission to access this support chat!');
            }
        }

        // Auto join if it's public chat or authorized support chat
        if (erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $currentUser->getUserID()))) == 0) {
            $newMember = new erLhcoreClassModelGroupChatMember();
            $newMember->user_id = $currentUser->getUserID();
            $newMember->group_id = $groupChat->id;
            $newMember->last_activity = time();
            $newMember->jtime = time();
            $newMember->saveThis();

            $groupChat->updateMembersCount();
        }
    }

    echo json_encode(array(
        'chat' => $groupChat
    ));

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(array(
        'error' => $e->getMessage()
    ));
}


exit;

?>