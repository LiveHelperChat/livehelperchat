<?php

// Check is there online user instance and user has messsages from operator in that case they have seen message from operator
if ( erLhcoreClassModelChatConfig::fetch('track_online_visitors')->current_value == 1 ) {

    $userInstance = erLhcoreClassModelChatOnlineUser::handleRequest(array('message_seen_timeout' => erLhcoreClassModelChatConfig::fetch('message_seen_timeout')->current_value, 'vid' => $_GET['vid']));

    if ($userInstance !== false && $userInstance->has_message_from_operator == true) {
        $userInstance->message_seen = 1;
        $userInstance->message_seen_ts = time();
        $userInstance->saveThis();
    }
}

if ($_GET['hash'] != '') {

    $hash = $_GET['hash'];

    $db = ezcDbInstance::get();
    $db->beginTransaction();

    try {
        // Locked, so a message or operator change made at the same moment is not overwritten
        $chat = erLhcoreClassModelChat::fetchAndLock((int)$_GET['chat_id']);

        if (!($chat instanceof erLhcoreClassModelChat)) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Chat could not be found!'));
        }

        if (erLhcoreClassChat::safeHashEquals($chat->hash, $hash) && $chat->user_status != 1) {

            $updateFields = array('user_status', 'support_informed', 'user_closed_ts');

            // User closed chat
            $chat->user_status = erLhcoreClassModelChat::USER_STATUS_CLOSED_CHAT;
            $chat->support_informed = 1;
            $chat->user_closed_ts = time();

            if ($chat->user_typing < (time()-12)) {
                $chat->user_typing = time()-5;// Show for shorter period these status messages
                $chat->is_user_typing = 1;
                $chat->user_typing_txt = htmlspecialchars_decode(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/userleftchat','Visitor has left the chat!'),ENT_QUOTES);
                array_push($updateFields, 'user_typing', 'is_user_typing', 'user_typing_txt');
            }

            // User Closed Chat
            if (isset($_GET['eclose']) && $_GET['eclose'] == true) {
                $chat->status_sub = erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT;

                $msg = new erLhcoreClassModelmsg();
                $msg->msg = htmlspecialchars_decode(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/userleftchat','Visitor has closed the chat explicitly!'),ENT_QUOTES);
                $msg->chat_id = $chat->id;
                $msg->user_id = -1;
                $msg->time = time();

                erLhcoreClassChat::getSession()->save($msg);

                $chat->last_user_msg_time = $msg->time;

                // Set last message ID
                if ($chat->last_msg_id < $msg->id) {
                    $chat->last_msg_id = $msg->id;
                }

                array_push($updateFields, 'status_sub', 'last_user_msg_time', 'last_msg_id');
            }

            if ( ($onlineuser = $chat->online_user) !== false) {
                $onlineuser->reopen_chat = 0;
                $onlineuser->saveThis();
            }

            $chat->updateThis(array('update' => $updateFields));

            if ($chat->has_unread_messages == 1 && $chat->last_user_msg_time < (time() - 5)) {
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.unread_chat',array('chat' => & $chat));
            }
        }

        $db->commit();

        echo erLhcoreClassRestAPIHandler::outputResponse(array(
            'error' => false,
            'result' => true
        ));

    } catch (Exception $e) {
        $db->rollback();

        echo erLhcoreClassRestAPIHandler::outputResponse(array(
            'error' => true,
            'result' => $e->getMessage()
        ));
    }
}

exit;

?>