<?php

header ( 'content-type: application/json; charset=utf-8' );

try {
    $msg = erLhcoreClassModelmsg::fetch($Params['user_parameters']['id']);
    $chat = ($msg instanceof erLhcoreClassModelmsg) ? erLhcoreClassModelChat::fetch($msg->chat_id) : false;

    if ( $chat instanceof erLhcoreClassModelChat && erLhcoreClassChat::hasAccessToRead($chat) )
    {
        $array = array();
        $maskMessage = (int)erLhcoreClassModelChatConfig::fetch('guardrails_enabled')->current_value == 1 && !$currentUser->hasAccessTo('lhchat','see_sensitive_information');
        $maskParams = array('dep_id' => $chat->dep_id);

        if ($Params['user_parameters_unordered']['type'] == 'group') {

            $previousMessages = erLhcoreClassModelmsg::getList(array('limit' => 10, 'sort' => 'id DESC','filter' => array('chat_id' => $msg->chat_id),'filterlt' => array('id' => $msg->id)));
            $groupMessages = [];
            foreach ($previousMessages as $prevMessage) {
                if ($prevMessage->user_id == $msg->user_id || $prevMessage->user_id == -1) {
                    if ($prevMessage->user_id == $msg->user_id && trim($prevMessage->msg) != '') {
                        $msgBody = trim($prevMessage->msg);
                        if ($prevMessage->user_id == 0 && $maskMessage === true) {
                            $msgBody = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($msgBody, $maskParams);
                        }
                        $groupMessages[] = $msgBody;
                    }
                } else {
                    break;
                }
            }
            $groupMessages = array_reverse($groupMessages);

            $msgBody = trim($msg->msg);
            if ($msg->user_id == 0 && $maskMessage === true) {
                $msgBody = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($msgBody, $maskParams);
            }
            $groupMessages[] = $msgBody;

            $previousMessages = erLhcoreClassModelmsg::getList(array('limit' => 10, 'sort' => 'id ASC','filter' => array('chat_id' => $msg->chat_id),'filtergt' => array('id' => $msg->id)));
            foreach ($previousMessages as $prevMessage) {
                if ($prevMessage->user_id == $msg->user_id || $prevMessage->user_id == -1) {
                    if ($prevMessage->user_id == $msg->user_id && trim($prevMessage->msg) != '') {
                        $msgBody = trim($prevMessage->msg);
                        if ($prevMessage->user_id == 0 && $maskMessage === true) {
                            $msgBody = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($msgBody, $maskParams);
                        }
                        $groupMessages[] = $msgBody;
                    }
                } else {
                    break;
                }
            }

            $array['msg'] = implode("\n",$groupMessages);
        } else {
            $array['msg'] = preg_replace('#\[translation\](.*?)\[/translation\]#is', '', $msg->msg);
            if ($msg->user_id == 0 && $maskMessage === true) {
                $array['msg'] = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($array['msg'], $maskParams);
            }
        }

        $array['error'] = 'f';

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.before_quote_admin_returned',array('response' => & $array));

        echo json_encode($array);
    }

} catch (Exception $e) {
    echo json_encode(array('error' => 't'));
}

exit;

?>