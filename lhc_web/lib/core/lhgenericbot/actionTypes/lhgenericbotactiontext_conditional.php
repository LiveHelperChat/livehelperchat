<?php

class erLhcoreClassGenericBotActionText_conditional {

    public static function process($chat, $action, $trigger, $params)
    {

        $params['current_trigger'] = $trigger;

        if (!isset($params['first_trigger'])) {
            $params['first_trigger'] = $params['current_trigger'];
        }



        $msg = new erLhcoreClassModelmsg();

        $metaMessage = array();

        foreach (['intro_us','full_us','readmore_us','intro_op','full_op','readmore_op'] as $attr) {
            if (isset($action['content'][$attr])) {
                $action['content'][$attr] = erLhcoreClassGenericBotWorkflow::translateMessage($action['content'][$attr], array('keep_visitor_mask' => true, 'chat' => $chat));
            } else {
                $action['content'][$attr] = null;
            }
        }



        if (isset($params['error_code'])) {
            $bot = erLhcoreClassModelGenericBotBot::fetch($trigger->bot_id);
            if ($bot instanceof erLhcoreClassModelGenericBotBot) {
                $configurationArray = $bot->configuration_array;
                if (isset($configurationArray['exc_group_id']) && !empty($configurationArray['exc_group_id'])){
                    $exceptionMessage = erLhcoreClassModelGenericBotExceptionMessage::findOne(array('limit' => 1, 'sort' => 'priority ASC', 'filter' => array('active' => 1,'code' => $params['error_code']), 'filterin' => array('exception_group_id' => $configurationArray['exc_group_id'])));
                    if ($exceptionMessage instanceof erLhcoreClassModelGenericBotExceptionMessage && $exceptionMessage->message != '') {
                        // Translated below together with the text, it can be inserted in the [html] block
                        $params['replace_array']['{error}'] = $exceptionMessage->message;
                    }
                }
            }
        }

        if (isset($params['replace_array'])) {
            foreach (['intro_us','full_us','readmore_us','intro_op','full_op','readmore_op'] as $attr) {
                if ($action['content'][$attr] !== null) {
                    $action['content'][$attr] = str_replace(array_keys($params['replace_array']), array_values($params['replace_array']), $action['content'][$attr]);
                }
            }

            // We need to translate again because some error messages can have translatable strings themself
            foreach (['intro_us','full_us','readmore_us','intro_op','full_op','readmore_op'] as $attr) {
                if ($action['content'][$attr] !== null) {
                    $action['content'][$attr] = erLhcoreClassGenericBotWorkflow::translateMessage($action['content'][$attr], array('keep_visitor_mask' => true, 'chat' => $chat, 'args' => $params));
                }
            }
        }

        foreach (['intro_us','full_us','readmore_us','intro_op','full_op','readmore_op'] as $attr) {
            $action['content'][$attr] = erLhcoreClassGenericBotWorkflow::restoreVisitorValues($action['content'][$attr]);
        }

        $metaMessage['content']['text_conditional'] = [
            'intro_us' => $action['content']['intro_us'],
            'full_us' => $action['content']['full_us'],
            'readmore_us' => $action['content']['readmore_us'],
            'intro_op' => $action['content']['intro_op'],
            'full_op' => $action['content']['full_op'],
            'readmore_op' => $action['content']['readmore_op'],
        ];
        
        if (isset($params['auto_responder']) && $params['auto_responder'] === true) {
            $metaMessage['content']['auto_responder'] = true;
        }

        $msg->meta_msg = !empty($metaMessage) ? json_encode($metaMessage) : (isset($params['meta_msg']) && !empty($params['meta_msg']) ? json_encode($params['meta_msg']) : '');
        $msg->chat_id = $chat->id;
        if (isset($params['override_nick']) && !empty($params['override_nick'])) {
            $msg->name_support = (string)$params['override_nick'];
        } else {
            $msg->name_support = erLhcoreClassGenericBotWorkflow::getDefaultNick($chat);
        }
        $msg->user_id = isset($params['override_user_id']) && $params['override_user_id'] > 0 ? (int)$params['override_user_id'] : -2;
        $msg->time = time();

        if (!isset($params['do_not_save']) || $params['do_not_save'] == false) {
            erLhcoreClassChat::getSession()->save($msg);
        }

        return $msg;
    }
}

?>