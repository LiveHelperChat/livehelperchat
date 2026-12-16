<?php

// REST API mode is used only by the mobile app. Dedicated endpoint is /restapi/groupchatsync
// `?rest_api=true` is kept for backward compatibility with older mobile app versions.
if ((isset($groupChatSyncRestAPI) && $groupChatSyncRestAPI === true) || (isset($_GET['rest_api']) && $_GET['rest_api'] == 'true')) {
    $restAPI = true;

    header('content-type: application/json; charset=utf-8');

    // Legacy `?rest_api=true` call is used only by the mobile app
    if (!isset($groupChatSyncRestAPI) || $groupChatSyncRestAPI !== true) {
        $mobileOptions = erLhcoreClassModelChatConfig::fetch('mobile_options')->data;

        if (!isset($mobileOptions['notifications']) || !$mobileOptions['notifications']) {
            http_response_code(403);
            echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'Mobile app is not enabled.'));
            exit;
        }
    }

    try {
        erLhcoreClassRestAPIHandler::validateRequest();
    } catch (Exception $e) {
        http_response_code(401);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => $e->getMessage()));
        exit;
    }

    $currentUserId = (int)erLhcoreClassRestAPIHandler::getUserId();

    $payload = json_decode(file_get_contents('php://input'),true);

    if (isset($payload['chats'])) {
        $payload = $payload['chats'];
    }

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhgroupchat', 'use')) {
        http_response_code(403);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'You do not have permission to use group chats.'));
        exit;
    }

} else {
    $restAPI = false;
    header ( 'content-type: application/json; charset=utf-8' );

    // Session based sync is allowed only from back office site access, same as user/login
    $possibleLoginSiteAccess = array();
    $adminSiteAccess = erConfigClassLhConfig::getInstance()->getSetting('site', 'default_admin_site_access', false);

    if (is_array($adminSiteAccess)) {
        $possibleLoginSiteAccess = $adminSiteAccess;
    } else {
        $possibleLoginSiteAccess[] = 'site_admin';
    }

    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.login_site_access', array('loginSiteAccess' => & $possibleLoginSiteAccess));

    if (!in_array(erLhcoreClassSystem::instance()->SiteAccess, $possibleLoginSiteAccess)) {
        http_response_code(403);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'Invalid back office URL'));
        exit;
    }

    $currentUser = erLhcoreClassUser::instance();
    if (!$currentUser->hasAccessTo('lhgroupchat','use')) {
        http_response_code(403);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'result' => 'You do not have permission to use group chats.'));
        exit;
    }
    $currentUserId = $currentUser->getUserID();
    $payload = json_decode(file_get_contents('php://input'),true);
}

$content = [];
$content_status = [];
$userOwner = 'true';

$hasAccessToReadArray = array();

if (is_array($payload) && count($payload) > 0)
{
    $ReturnMessages = array();
    $ReturnStatuses = array();

    $tpl = erLhcoreClassTemplate::getInstance( 'lhchat/syncadmin.tpl.php');

    // We do not need a session anymore
    session_write_close();

    $db = ezcDbInstance::get();

            foreach ($payload as $chat_id_list)
            {

                list($chat_id, $MessageID, $lastGroupSync) = explode(',',$chat_id_list);

            $chat_id = (int)$chat_id;
            $MessageID = (int)$MessageID;

            $Chat = erLhcoreClassModelGroupChat::fetch($chat_id);

            if (!is_object($Chat)) {
                continue;
            }

            // Private group chats messages, status and roster are available only to their members.
            // This check has to be done before any response branch, as lastGroupSync is client supplied
            // and can be used to skip the status branch where the membership was previously verified.
            if ($Chat->type == erLhcoreClassModelGroupChat::PRIVATE_CHAT && $Chat->user_id != $currentUserId && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $Chat->id, 'user_id' => $currentUserId))) == 0) {
                continue;
            }

            if ($Chat->type == erLhcoreClassModelGroupChat::SUPPORT_CHAT && erLhcoreClassModelGroupChatMember::getCount(array('filter' => array('group_id' => $Chat->id, 'user_id' => $currentUserId))) == 0) {
                $linkedChat = (int)$Chat->chat_id > 0 ? erLhcoreClassModelChat::fetch((int)$Chat->chat_id) : false;
                if ($restAPI == true || !($linkedChat instanceof erLhcoreClassModelChat) || !erLhcoreClassChat::hasAccessToRead($linkedChat)) {
                    continue;
                }
            }

            $Chat->updateIgnoreColumns = array('last_msg_id');

                $hasAccessToReadArray[$chat_id] = true;

                if ( ($Chat->last_msg_id > $MessageID) && count($Messages = erLhcoreClassGroupChat::getChatMessages($chat_id, erLhcoreClassChat::$limitMessages, $MessageID)) > 0)
                {

                    $restAPIContent = [];

                    foreach ($Messages as $messageIndex => $message) {
                        $Messages[$messageIndex] = $message;
                        if ($restAPI == true) {
                            $message['msg'] = str_replace('"//','"'. (erLhcoreClassSystem::$httpsMode == true ? 'https:' : 'http:') . '//' ,erLhcoreClassBBCode::make_clickable(htmlspecialchars($message['msg']), array('sender' => $message['user_id'], 'html_as_text' => true)));
                            $message['is_owner'] = $message['user_id'] == $currentUserId ? 1 : 2;
                            $restAPIContent[] = $message;
                        }
                    }

                    $newMessagesNumber = count($Messages);

                    $tpl->set('messages',$Messages);
                    $tpl->set('chat',$Chat);
                    $tpl->set('current_user_id',$currentUserId);

                    $msgText = '';
                    if ($userOwner == 'true') {
                        foreach ($Messages as $msg) {
                            if ($msg['user_id'] != $currentUserId) {
                                $userOwner = 'false';
                                $msgText = $msg['msg'];
                                break;
                            }
                        }
                    }
                    // Get first message opertor id
                    reset($Messages);
                    $firstNewMessage = current($Messages);

                    // Get last message
                    end($Messages);
                    $LastMessageIDs = current($Messages);

                    // Fetch content
                    if (empty($restAPIContent)) {
                        $templateResult = $tpl->fetch();
                    }

                    $response = array('chat_id' => $chat_id, 'nck' => $Chat->nick, 'msfrom' => $MessageID, 'msop' => $firstNewMessage['user_id'], 'lmsop' => $LastMessageIDs['user_id'], 'mn' => $newMessagesNumber, 'msg' => $msgText, 'content' => (!empty($restAPIContent) ? $restAPIContent : $templateResult), 'message_id' => $LastMessageIDs['id']);

                    $ReturnMessages[] = $response;
                }

                if ($lastGroupSync < time() - 15 || $Chat->last_msg_id > (int)$MessageID) {
                    // Update last activity group member
                    $q = ezcDbInstance::get()->createUpdateQuery();
                    $q->update( 'lh_group_chat_member' )
                        ->set('last_activity',time())
                        ->set('last_msg_id',$Chat->last_msg_id)
                        ->where(
                            $q->expr->eq( 'user_id', $currentUserId ),
                            $q->expr->eq( 'group_id', $chat_id )
                        );
                    $stmt = $q->prepare();
                    $stmt->execute();
                }

                if ($lastGroupSync < time() - 15 || (isset($Params['user_parameters_unordered']['opt']) && $Params['user_parameters_unordered']['opt'] == 'status')) {
                    $resultStatusItem = array(
                        'chat_id' => $chat_id,
                        'lgsync' => time(),
                        'operators' => erLhcoreClassGroupChat::getGroupChatMembers($Chat->id, $currentUserId)
                    );

                    // Non members are filtered out before this point, so we never expose a private chat roster.

                    // It was first call we have to check does chat has older messages?
                    if ($MessageID == 0 && isset($newMessagesNumber)) {
                        $resultStatusItem['has_more_messages'] = $newMessagesNumber == erLhcoreClassChat::$limitMessages;
                        $resultStatusItem['old_message_id'] = $firstNewMessage['id'];
                    }

                    $ReturnStatuses[] = $resultStatusItem;
                }
            }

        if (count($ReturnMessages) > 0) {
            $content = $ReturnMessages;
        }

        if (count($ReturnStatuses) > 0) {
            $content_status = $ReturnStatuses;
        }
}




echo erLhcoreClassChat::safe_json_encode(array('error' => 'false','uw' => $userOwner, 'result_status' => $content_status, 'result' => $content ));
exit;
?>