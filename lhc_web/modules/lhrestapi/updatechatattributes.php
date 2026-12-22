<?php

try {
	
    erLhcoreClassRestAPIHandler::validateRequest();
    
	if (isset($_POST['chat_id'])) {
	    // Locked, attributes can change any column and chat is saved in full. An unlocked copy
	    // wrote back stale status/owner over a concurrent accept, close or transfer.
	    $db = ezcDbInstance::get();
	    $db->beginTransaction();
	    $transactionStarted = true;

	    $chat = erLhcoreClassModelChat::fetchAndLock($_POST['chat_id']);

	    if (!($chat instanceof erLhcoreClassModelChat)) {
	        throw new Exception('Chat could not be found!');
	    }
	} else {
	    throw new Exception('chat_id has to be provided!');
	}
	
	if (isset($_POST['hash'])) {
	    $hash = $_POST['hash'];
	} else {
	    throw new Exception('hash has to be provided!');
	}
	
	if (erLhcoreClassChat::safeHashEquals($chat->hash, $_POST['hash'])) {
		
		$data = $_POST ['data'];
		$jsonData = json_decode ( $data, true );
		
		erLhcoreClassChatValidator::validateUpdateAttribute ( $chat, $jsonData);
		
		$chat->user_typing = time();
		$chat->user_typing_txt = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/refreshcustomfields','Custom chat data was saved');
		$chat->operation_admin .= "lhinst.updateVoteStatus(".$chat->id.");";
		$chat->saveThis();

		$db->commit();
		$transactionStarted = false;

		// Force operators to check for new messages
		erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed_chat', array(
            'chat' => & $chat
		));
		
		echo erLhcoreClassRestAPIHandler::outputResponse(array('stored' => 'true'));
		exit;
	}

	// Hash did not match
	if (isset($transactionStarted) && $transactionStarted === true) {
	    $db->rollback();
	    $transactionStarted = false;
	}
} catch ( Exception $e ) {
    if (isset($transactionStarted) && $transactionStarted === true) {
        $db->rollback();
    }
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => array('errors' => $e->getMessage())
    ));
}
exit ();

?>