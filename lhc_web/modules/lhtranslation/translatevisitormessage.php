<?php

header ( 'content-type: application/json; charset=utf-8' );

$chat = erLhcoreClassModelChat::fetch($Params['user_parameters']['chat_id']);

if (erLhcoreClassChat::hasAccessToRead($chat) && erLhcoreClassChat::hasAccessToWrite($chat)) {
    try {

        if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
            throw new Exception('Invalid CSRF token!');
        }

        if (!erLhcoreClassTranslate::isEnabled()) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation', 'Translation service is not enabled'));
        }

        $msg = erLhcoreClassModelmsg::fetch($Params['user_parameters']['msg_id']);

        // Message must belong to the chat we have checked access for
        if (!($msg instanceof erLhcoreClassModelmsg) || (int)$msg->chat_id !== (int)$chat->id) {
            throw new Exception('Message could not be found!');
        }

        $msg->msg = preg_replace('#\[translation\](.*?)\[/translation\]#is', '', $msg->msg);

        if ($msg->user_id > 0) {
            $translatedMessage = erLhcoreClassTranslate::translateTo($msg->msg, ($chat->chat_locale_to != '' ? $chat->chat_locale_to : substr(erLhcoreClassSystem::instance()->Language, 0, 2)), $chat->chat_locale, erLhcoreClassTranslate::MESSAGE_OPERATOR);
        } else {
            $translatedMessage = erLhcoreClassTranslate::translateTo($msg->msg, $chat->chat_locale, $chat->chat_locale_to != '' ? $chat->chat_locale_to : substr(erLhcoreClassSystem::instance()->Language, 0, 2), erLhcoreClassTranslate::MESSAGE_VISITOR);
        }

        $msg->msg .= "[translation]{$translatedMessage}[/translation]";
        $msg->saveThis();

        if ($msg->user_id > 0) {
            $chat->operation = "lhinst.updateMessageRow({$msg->id});\n";
            $chat->updateThis(array('update' => array('operation')));
        }

        echo json_encode(array('error' => false));
    } catch (Exception $e){
        echo json_encode(array('error' => true, 'msg' => $e->getMessage()));
    }
}

exit;


?>