<?php

erLhcoreClassRestAPIHandler::setHeaders();

$definition = array(
    'msg' => new ezcInputFormDefinitionElement(
        ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
    )
);

$form = new ezcInputForm( INPUT_POST, $definition );
$r = '';
$error = false;

if ($form->hasValidData( 'msg' ) && trim($form->msg) != '' && trim(str_replace('[[msgitm]]', '',$form->msg)) != '' && mb_strlen($form->msg) <= (int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value)
{
    // restapi/addmsguser includes this file and sets this flag.
    // In that case request is authenticated by REST API credentials and chat hash is not required.
    $hashRequired = !(isset($addMsgUserRestAPI) && $addMsgUserRestAPI === true);

    $db = ezcDbInstance::get();
    $transactionStarted = false;

    try {

        if ($hashRequired === false) {
            erLhcoreClassRestAPIHandler::validateRequest();
        }

        $db->beginTransaction();
        $transactionStarted = true;

        $chat = isset($_POST['chat_id']) && is_numeric($_POST['chat_id']) ? erLhcoreClassModelChat::fetchAndLock((int)$_POST['chat_id']) : false;

        // Same error for missing chat and invalid hash, so chat id's can't be enumerated
        if (!($chat instanceof erLhcoreClassModelChat) || ($hashRequired === true && (!isset($_POST['hash']) || !is_string($_POST['hash']) || !hash_equals((string)$chat->hash, $_POST['hash'])))) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Chat could not be found!'));
        }

        // REST API request is not verified by chat hash, so API user has to be able to read and modify the chat
        if ($hashRequired === false && (!erLhcoreClassRestAPIHandler::hasAccessToRead($chat) || !erLhcoreClassRestAPIHandler::hasAccessToWrite($chat))) {
            throw new Exception('You do not have permission to modify this chat. Make sure you have assigned department');
        }

        // Stripped before the image check, because removed [html] tags can leave an [img] tag, [i[html][/html]mg]
        $msgText = erLhcoreClassChatValidator::stripHtmlBBCode($form->msg);

        // Do not allow to post images if file upload is disabled. Authenticated REST API calls are trusted
        // Config value is inlined during module compile, keep `->data['...']` format
        if ($hashRequired === true && stripos($msgText, '[img') !== false) {
            $chatVariables = $chat->chat_variables_array;
            if (!(erLhcoreClassModelChatConfig::fetch('file_configuration')->data['active_user_upload'] == true || (isset($chatVariables['lhc_fu']) && $chatVariables['lhc_fu'] == 1))) {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Upload disabled!'));
            }
        }

        $validStatuses = array(
            erLhcoreClassModelChat::STATUS_PENDING_CHAT,
            erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,
            erLhcoreClassModelChat::STATUS_BOT_CHAT,
        );

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.validstatus_chat',array('chat' => & $chat, 'valid_statuses' => & $validStatuses));

        if (in_array($chat->status,$validStatuses) && !in_array($chat->status_sub, array(erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW,erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM))) // Allow add messages only if chat is active
        {
            $messagesToStore = explode('[[msgitm]]', trim($msgText));

            foreach ($messagesToStore as $messageText)
            {
                if (trim($messageText) != '')
                {
                    $msg = new erLhcoreClassModelmsg();
                    $msg->msg = trim($messageText);
                    $msg->chat_id = $chat->id;
                    $msg->user_id = 0;
                    $msg->time = time();

                    if ($chat->chat_locale != '' && $chat->chat_locale_to != '') {
                        erLhcoreClassTranslate::translateChatMsgVisitor($chat, $msg);
                    }

                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.before_msg_user_saved',array('msg' => & $msg,'chat' => & $chat));

                    erLhcoreClassChat::getSession()->save($msg);
                }
            }

            if (!isset($msg)){
                $error = true;
                $r = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter a message, max characters').' - '.(int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value;
                http_response_code(400);
                echo erLhcoreClassChat::safe_json_encode(array('error' => $error, 'r' => $r));
                exit;
            }

            $triggers = [];
            if ($chat->gbot_id > 0 && (!isset($chat->chat_variables_array['gbot_disabled']) || $chat->chat_variables_array['gbot_disabled'] == 0)) {
                erLhcoreClassGenericBotWorkflow::userMessageAdded($chat, $msg);
                $triggers = erLhcoreClassGenericBotWorkflow::$triggerName;
            }

            $stmt = $db->prepare('UPDATE lh_chat SET last_user_msg_time = :last_user_msg_time, lsync = :lsync, last_msg_id = :last_msg_id, has_unread_messages = 1, unanswered_chat = :unanswered_chat WHERE id = :id');
            $stmt->bindValue(':id', $chat->id, PDO::PARAM_INT);
            $stmt->bindValue(':lsync', time(), PDO::PARAM_INT);
            $stmt->bindValue(':last_user_msg_time', $msg->time, PDO::PARAM_INT);
            $stmt->bindValue(':unanswered_chat',($chat->status == erLhcoreClassModelChat::STATUS_PENDING_CHAT ? 1 : 0), PDO::PARAM_INT);

            // Set last message ID
            if ($chat->last_msg_id < $msg->id) {
                $stmt->bindValue(':last_msg_id',$msg->id,PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':last_msg_id',$chat->last_msg_id,PDO::PARAM_INT);
            }

            $stmt->execute();

            if ($chat->has_unread_messages == 1 && $chat->last_user_msg_time < (time() - 5)) {
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.unread_chat',array('chat' => & $chat));
            }

            // Assign to last message all the texts
            $msg->msg = trim(implode("\n", $messagesToStore));

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.addmsguser',array('chat' => & $chat, 'msg' => & $msg, 'init' => 'restapi'));
        } else {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','You cannot send messages to this chat. Please refresh your browser.'));
        }

        $db->commit();
        echo erLhcoreClassChat::safe_json_encode(array('error' => $error, 'r' => $r, 'msg' => $msg->getState()));
        exit;

    } catch (Exception $e) {
        if ($transactionStarted === true) {
            $db->rollback();
        }
        http_response_code(400);
        echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'r' => $e->getMessage()));
        exit;
    }

} else {
    http_response_code(400);
    $r = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter a message, max characters').' - '.(int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value;
    echo erLhcoreClassChat::safe_json_encode(array('error' => true, 'r' => $r));
    exit;
}



?>