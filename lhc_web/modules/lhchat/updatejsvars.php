<?php

erLhcoreClassRestAPIHandler::setHeaders('Content-Type: application/json', (isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_POST['host']) && $_POST['host'] != '' ? $_POST['host'] : "*")));

$vid = false;
$chatID = null;
$hash = '';

// Chat variables are updated only with the chat hash. `vid` alone used to pick the visitor's current chat
// without any hash, so anyone knowing the `vid` could rewrite the variables of an ongoing chat.
if ($Params ['user_parameters_unordered'] ['hash'] != '') {
    list ( $chatID, $hash ) = array_pad(explode ( '_', (string)$Params ['user_parameters_unordered'] ['hash'], 2 ), 2, '');
} else if ($Params ['user_parameters_unordered'] ['hash_resume'] != '') {
    list ( $chatID, $hash ) = array_pad(explode ( '_', (string)$Params ['user_parameters_unordered'] ['hash_resume'], 2 ), 2, '');
}

if ($Params ['user_parameters_unordered'] ['vid'] != '') {
    $vid = erLhcoreClassModelChatOnlineUser::fetchByVid($Params ['user_parameters_unordered'] ['vid']);
}

try {

    if (is_numeric($chatID) && $chatID > 0) {
        $chat = erLhcoreClassChat::getSession ()->load ( 'erLhcoreClassModelChat', $chatID );
    } else {
        $chat = false;
    }

    if (is_object($vid) && isset($_POST ['data'])) {

        $data = $_POST ['data'];
        $jsonData = json_decode ( $data, true );

        if ($Params['user_parameters_unordered']['userinit'] !== 'true') {
            erLhcoreClassChatValidator::validateJSVarsVisitor ( $vid, $jsonData, $Params['user_parameters_unordered']['encrypted'] === 'true');
        }

        if (
            is_object($chat) && $hash !== '' && erLhcoreClassChat::safeHashEquals($chat->hash, $hash) &&
            ($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_PENDING_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_ACTIVE_CHAT) &&
            (!in_array($chat->status_sub, array(erLhcoreClassModelChat::STATUS_SUB_SURVEY_COMPLETED, erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT, erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW, erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM)))
        ) {

            $db = ezcDbInstance::get();
            $db->beginTransaction();
            $chat->syncAndLock();
            $state = $chat->getState();

            // Event for extensions to listen
            if ($Params['user_parameters_unordered']['userinit'] === 'true') {
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.update_chat_vars', array(
                    'chat' => & $chat,
                    'data' => $jsonData
                ));
                $db->commit();
                echo json_encode(array('userinit' => 'true'));
                exit;
            }

            // Update chat variables
            $needUpdate = erLhcoreClassChatValidator::validateJSVarsChat ($chat, $jsonData, $Params['user_parameters_unordered']['encrypted'] === 'true', false);
            $db->commit();
 
            $statusNew = $chat->getState();

            if (is_array($needUpdate) && $needUpdate['need_update'] === true) {
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.modified', array(
                    'log_data' => [
                        'file' => 'updatejsvars.php', 
                        'changes' => erLhcoreClassChat::getStateDiff($state, $statusNew)
                    ], 'chat' => & $chat, 'params' => array()));

                // Dispatch event for strictly vars change    
                if (!empty($needUpdate['vars_changed'])) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.chat_variables_changed', array(
                        'vars' => $needUpdate['vars_changed'],
                        'chat' => & $chat
                    ));
                }
            }

            // Force operators to check for new messages
            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed_chat', array(
                'chat' => & $chat
            ));
        }

        echo json_encode(array('stored' => 'true'));
        exit;
    } else {
        echo json_encode(array('stored' => 'false'));
        exit;
    }

} catch ( Exception $e ) {

}
exit ();

?>