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

//erLhcoreClassLog::write(print_r($_POST,true));
//[chats] => 2|5,2,5,2;8|0,5,2,0,5,2
//$_POST['chats']   = '6|5,1,4;8|0,5,2,0,5,2';

if ($currentUser->isLogged() && isset($_POST['chats']))
{
    $arrayReturn = [];

    $chats = explode(';', $_POST['chats']);

    foreach ($chats as $chatContent)
    {
        $paramsExecution = explode('|',$chatContent);

        $chat_id = $paramsExecution[0];
        $msgIDs = isset($paramsExecution[1]) ? $paramsExecution[1] : '';

        $chatsMessages = [];
        $chatStatusMessage = '';

        // Get messages from with needs to synchronise
        $masgIDArray  = array_unique(explode(',',$msgIDs));

        // From this messages we can fetch msg's
        $minMessageID = min($masgIDArray);

        $Chat = erLhcoreClassChat::getSession()->load('erLhcoreClassModelChat', $chat_id);

        if ( erLhcoreClassChat::hasAccessToRead($Chat) )
        {
            if ( ($Chat->last_msg_id > (int)$minMessageID) && count($Messages = erLhcoreClassChat::getPendingMessages($chat_id,(int)$minMessageID)) > 0)
            {
                foreach ($Messages as $msgIndex => $msg)
                {
                    foreach ($masgIDArray as $msgID)
                    {
                        if ($msgID < $msg['id']) {

                            if (strpos($_SERVER['HTTP_USER_AGENT'],'Dart/') !== false) {
                                $msg['msg'] = str_replace('"//','"'. (erLhcoreClassSystem::$httpsMode == true ? 'https:' : 'http:') . '//' ,erLhcoreClassBBCode::make_clickable(htmlspecialchars($msg['msg']), ['sender' => $msg['user_id'], 'html_as_text' => true]));
                            } else {
                                $msg['msg'] = erLhcoreClassBBCodePlain::make_clickable($msg['msg'], ['sender' => $msg['user_id']]);
                            }

                            if (str_contains($msg['meta_msg'],'whisper')){
                                $msg['msg'] = '<div style="color: grey"><strong>🤫 ' .erTranslationClassLhTranslation::getInstance()->getTranslation('chat/userleftchat','Whisper message!') . ' 🤫</strong><br></div>' . $msg['msg'];
                            }

                            $chatsMessages[$msgID][] = $msg;
                        }
                    }
                }
                
                if ($Chat->has_unread_messages == 1 || $Chat->unread_messages_informed == 1 ) {
                	$Chat->has_unread_messages = 0;
                	$Chat->unread_messages_informed = 0;
                	// Only changed columns, full save wrote back stale status/owner over concurrent changes
                	$Chat->updateThis(['update' => ['has_unread_messages', 'unread_messages_informed']]);
                }                
            }

            if ($Chat->is_user_typing) {
                $chatStatusMessage = $Chat->user_typing_txt;
            } elseif ($Chat->user_status_front == 1) {
                $chatStatusMessage = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/userleftchat','Visitor has left the chat!');
            } elseif ($Chat->user_status_front == 0) {
                $chatStatusMessage = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/userjoined','Visitor has joined the chat!');
            }

            $arrayReturn[$chat_id]['messages'] = $chatsMessages;
            $arrayReturn[$chat_id]['chat_status'] = $chatStatusMessage;
            $arrayReturn[$chat_id]['chat_scode'] = (int)$Chat->user_status_front;

            if ($Chat->user_typing_txt != '') {
                $arrayReturn[$chat_id]['tt'] = $Chat->user_typing_txt;
            }
        }
    }

    echo json_encode(['error' => false, 'result' => $arrayReturn]);
} else {
    echo json_encode(['error' => true]);
}

exit;
