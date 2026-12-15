<?php

if (isset($_GET['rest_api']) && $_GET['rest_api'] == 'true') {
    $restAPI = true;

    try {
        erLhcoreClassRestAPIHandler::validateRequest();
    } catch (Exception $e) {
        http_response_code(401);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => $e->getMessage()));
        exit;
    }

    $currentUserId = (int)erLhcoreClassRestAPIHandler::getUserId();

    $payload = $_POST;
    $userData = erLhcoreClassRestAPIHandler::getUser();

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhgroupchat', 'use')) {
        http_response_code(403);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'You do not have permission to use group chats.'));
        exit;
    }

} else {

    header ( 'content-type: application/json; charset=utf-8' );

    $currentUser = erLhcoreClassUser::instance();

    if (!$currentUser->hasAccessTo('lhgroupchat','use')) {
        http_response_code(403);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'You do not have permission to use group chats.'));
        exit;
    }

    $payload = json_decode(file_get_contents('php://input'),true);
    $userData = $currentUser->getUserData();
}

$db = ezcDbInstance::get();
$db->beginTransaction();

try {

    if (!(isset($_GET['rest_api']) && $_GET['rest_api'] == 'true') && (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN']))) {
        throw new Exception('Invalid CSRF token!');
    }

    $groupChat = erLhcoreClassModelGroupChat::fetch((int)$Params['user_parameters']['id']);

    // Private group chats accept messages only from their members
    if ($groupChat instanceof erLhcoreClassModelGroupChat && $groupChat->type == erLhcoreClassModelGroupChat::PRIVATE_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $userData->id))) == 0) {
        throw new Exception('You are not a member of this private group!');
    }

    if ($groupChat instanceof erLhcoreClassModelGroupChat && $groupChat->type == erLhcoreClassModelGroupChat::SUPPORT_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $userData->id))) == 0) {
        $linkedChat = (int)$groupChat->chat_id > 0 ? erLhcoreClassModelChat::fetch((int)$groupChat->chat_id) : false;
        if ((isset($restAPI) && $restAPI === true) || !($linkedChat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::hasAccessToRead($linkedChat)) {
            throw new Exception('You do not have permission to post to this support chat!');
        }
    }

    if (!isset($payload['msg']) || trim($payload['msg']) == '') {
        throw new Exception('Please enter a message!');
    }

    $hasHtmlPermission = (isset($restAPI) && $restAPI === true)
        ? erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'htmlbbcodeenabled')
        : $currentUser->hasAccessTo('lhchat', 'htmlbbcodeenabled');

    if (erLhcoreClassChatValidator::hasHtmlBBCode($payload['msg']) && !$hasHtmlPermission) {
        throw new Exception('[html] is disabled for you!');
    }

    $msg = new erLhcoreClassModelGroupMsg();
    $msg->time = time();
    $msg->user_id = $userData->id;
    $msg->msg = trim($payload['msg']);
    $msg->chat_id = $groupChat->id;
    $msg->name_support = $userData->name_official;
    $msg->saveThis();

    $options = [];

    // We join only if it's support chat and operator has not joined yet
    if ($groupChat->type == erLhcoreClassModelGroupChat::SUPPORT_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $groupChat->id, 'user_id' => $currentUser->getUserID()))) == 0) {

        $newMember = new erLhcoreClassModelGroupChatMember();
        $newMember->user_id = $currentUser->getUserID();
        $newMember->group_id = $groupChat->id;
        $newMember->last_activity = time();
        $newMember->jtime = time();
        $newMember->saveThis();

        $groupChat->updateMembersCount();
    }

    $options[] = 'status';
    $groupChat->last_msg_op_id = $userData->id;
    $groupChat->last_msg = mb_substr($msg->msg,0,200);
    $groupChat->last_user_msg_time = time();
    $groupChat->last_msg_id = $msg->id;
    $groupChat->updateThis(array('update' => array('last_msg_op_id','last_msg','last_user_msg_time','last_msg_id')));

    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('group_chat.web_add_msg_admin', array('msg' => & $msg,'chat' => & $groupChat));

    echo json_encode(array('result' => $options));
    $db->commit();

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(array('result' => $e->getMessage()));
    $db->rollback();
}

exit;
?>