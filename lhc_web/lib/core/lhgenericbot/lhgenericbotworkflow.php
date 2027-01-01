<?php

class erLhcoreClassGenericBotWorkflow {

    public static $startChat = false;
    public static $setBotFlow = false;

    public static function findEvent($text, $botId, $type = 0, $paramsFilter = array(), $paramsExecution = array())
    {
        $bot = erLhcoreClassModelGenericBotBot::fetch($botId);

        if (!($bot instanceof erLhcoreClassModelGenericBotBot)) {
            return null;
        }

        // Avoid double execution
        if (self::$currentAlwaysEvent !== null) {
            $paramsFilter['filternot']['id'] = self::$currentAlwaysEvent->id;
        }

        $events = erLhcoreClassModelGenericBotTriggerEvent::getList(array_merge_recursive(array('sort' => 'priority ASC', 'filterin' => array('bot_id' => $bot->getBotIds()),'filter' => array('skip' => 0, 'type' => $type),'filterlikeright' => array('pattern' => $text)),$paramsFilter));

        foreach ($events as $event) {
            $configurationMatching = $event->configuration_array;

            if (!is_array($configurationMatching)) {
                $configurationMatching = array();
            }

            $wordsFound = true;

            if (isset($paramsExecution['dep_id']) && is_numeric($paramsExecution['dep_id']) && isset($configurationMatching['dep_inc']) && !empty($configurationMatching['dep_inc'])) {
                $depIds = explode(',', str_replace(' ', '', $configurationMatching['dep_inc']));
                if (!in_array($paramsExecution['dep_id'], $depIds)) {
                    $wordsFound = false;
                }
            }

            if ($wordsFound == true && isset($paramsExecution['dep_id']) && is_numeric($paramsExecution['dep_id']) && isset($configurationMatching['dep_exc']) && !empty($configurationMatching['dep_exc'])) {
                $depIds = explode(',', str_replace(' ', '', $configurationMatching['dep_exc']));
                if (in_array($paramsExecution['dep_id'], $depIds)) {
                    $wordsFound = false;
                }
            }

            if ($wordsFound == true) {
                return $event;
            }
        }

        return null;
    }

    public static function findTextMatchingEvent($messageText, $botId, $paramsFilter = array(), $paramsExecution = array())
    {
        $bot = erLhcoreClassModelGenericBotBot::fetch($botId);

        if (!($bot instanceof erLhcoreClassModelGenericBotBot)) {
            return null;
        }

        // Avoid double execution
        if (self::$currentAlwaysEvent !== null) {
            $paramsFilter['filternot']['id'] = self::$currentAlwaysEvent->id;
        }

        $rulesMatching = erLhcoreClassModelGenericBotTriggerEvent::getList(array_merge_recursive(array('sort' => 'priority ASC', 'filterin' => array('bot_id' => $bot->getBotIds()), 'filter' => array('skip' => 0, 'type' => 2)), $paramsFilter));

        // We want always want to return trigger with lowest number of typos
        $validRules = []; // trigger id => typos detected

        foreach ($rulesMatching as $ruleMatching) {

            if ($ruleMatching->pattern != '') {

                $configurationMatching = $ruleMatching->configuration_array;

                if (!is_array($configurationMatching)) {
                    $configurationMatching = array();
                }

                $wordsFound = true;

                if (isset($paramsExecution['dep_id']) && is_numeric($paramsExecution['dep_id']) && isset($configurationMatching['dep_inc']) && !empty($configurationMatching['dep_inc'])) {
                    $depIds = explode(',', str_replace(' ', '', $configurationMatching['dep_inc']));
                    if (!in_array($paramsExecution['dep_id'], $depIds)) {
                        $wordsFound = false;
                    }
                }

                if ($wordsFound == true && isset($paramsExecution['dep_id']) && is_numeric($paramsExecution['dep_id']) && isset($configurationMatching['dep_exc']) && !empty($configurationMatching['dep_exc'])) {
                    $depIds = explode(',', str_replace(' ', '', $configurationMatching['dep_exc']));
                    if (in_array($paramsExecution['dep_id'], $depIds)) {
                        $wordsFound = false;
                    }
                }

                $wordsTypo = isset($configurationMatching['words_typo']) && is_numeric($configurationMatching['words_typo']) ? (int)$configurationMatching['words_typo'] : 0;
                $wordsTypoExc = isset($configurationMatching['exc_words_typo']) && is_numeric($configurationMatching['exc_words_typo']) ? (int)$configurationMatching['exc_words_typo'] : 0;

                $typosUsed = 0;

                // // We should include at-least one word from group
                if ($wordsFound == true && isset($configurationMatching['only_these']) && $configurationMatching['only_these'] == true) {
                    $words = explode(' ', $messageText);
                    $mustCombinations = explode('&&', $ruleMatching->pattern);
                    foreach ($words as $messageWord) {
                        foreach ($mustCombinations as $mustCombination) {
                            $presenceData = self::checkPresence(explode(',', $mustCombination), $messageWord, $wordsTypo, ['stats' => true]);
                            if (!$presenceData['valid']) {
                                $wordsFound = false;
                                break;
                            } else {
                                $typosUsed += $presenceData['number'];
                            }
                        }
                    }
                } else if (isset($ruleMatching->pattern) && $ruleMatching->pattern != '') {

                    $presenceOutcome = self::checkPresenceMessage(array(
                        'pattern' => $ruleMatching->pattern,
                        'msg' => $messageText,
                        'words_typo' => $wordsTypo,
                    ));

                    if (!$presenceOutcome['found']) {
                        $wordsFound = false;
                    } else {
                        $typosUsed += $presenceOutcome['typos_used'];
                    }
                }

                // We should NOT include any of these words
                if ($wordsFound == true && isset($ruleMatching->pattern_exc) && $ruleMatching->pattern_exc != '') {

                    $presenceOutcome = self::checkPresenceMessage(array(
                        'pattern' => $ruleMatching->pattern_exc,
                        'msg' => $messageText,
                        'words_typo' => $wordsTypoExc,
                    ));

                    if ($presenceOutcome['found']) {
                        $wordsFound = false;
                    }
                }

                if ($wordsFound == true) {
                    $validRules[$ruleMatching->id] = $typosUsed;
                }
            }
        }

        if (!empty($validRules)) {
            // Sort to get matching rules with lowest typo number
            asort($validRules);

            // Flip id with values
            $flipped = array_keys($validRules);

            // Take ID
            $item = array_shift($flipped);

            // return element by id
            return $rulesMatching[$item];
        }
    }

    public static $currentEvent = null;

    public static $currentAlwaysEvent = null;

    public static $triggerName = [];
    public static $triggerNameDebug = [];
    public static $auditCategory = 'bot';

    public static function removePreviousEvents($chat_id)
    {
        foreach (erLhcoreClassModelGenericBotChatEvent::getList(array('filter' => array('chat_id' => $chat_id))) as $chatEvent) {
            $chatEvent->removeThis();
        }
    }

    public static function userMessageAdded(& $chat, $msg) {

        // Execute rest workflow if chat is in full bot mode
        if ($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT)
        {
            $response = self::sendAlwaysDefault($chat, $chat->gbot_id, $msg);

            if ($response === true) {
                self::removePreviousEvents($chat->id);
                return;
            }
        }

        // Try to find current callback handler just
        $chatEvent = erLhcoreClassModelGenericBotChatEvent::findOne(array('sort' => '`id` ASC', 'filter' => array('chat_id' => $chat->id)));
        if ($chatEvent instanceof erLhcoreClassModelGenericBotChatEvent) {
            self::$currentEvent = $chatEvent;
            self::processEvent($chatEvent, $chat, array('msg' => $msg));
            return;
        }

        // Try to find current workflow
        $workflow = erLhcoreClassModelGenericBotChatWorkflow::findOne(array('filterin' => array('status' => array(0,1)), 'filter' => array('chat_id' => $chat->id)));
        if ($workflow instanceof erLhcoreClassModelGenericBotChatWorkflow) {
            self::processWorkflow($workflow, $chat, array('msg' => $msg));
            return;
        }

        // Execute rest workflow if chat is in full bot mode
        if ($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT)
        {
            // There is no current workflow in progress
            $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_message', array(
                'chat' => & $chat,
                'msg' => $msg,
                'payload' => $msg->msg,
            ));

            if ($handler !== false) {
                $event = $handler['event'];
            } else {
                // There is no current workflow in progress
                $event = self::findEvent($msg->msg, $chat->gbot_id, 0, array(), array('dep_id' => $chat->dep_id));
            }

            if (!($event instanceof erLhcoreClassModelGenericBotTriggerEvent)){
                $event = self::findTextMatchingEvent($msg->msg, $chat->gbot_id, array(), array('dep_id' => $chat->dep_id));
            }

            if ($event instanceof erLhcoreClassModelGenericBotTriggerEvent) {
                $responseTrigger = self::processTrigger($chat, $event->trigger, true, array('args' => array('chat' => $chat, 'msg' => $msg)));
                if (!is_array($responseTrigger) || !isset($responseTrigger['ignore_trigger']) || $responseTrigger['ignore_trigger'] === false) {
                    return;
                }
            }

            self::sendDefault($chat, $chat->gbot_id, $msg);
        }
    }

    public static function getDefaultNick($chat)
    {
        $nameSupport = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Live Support');

        if ($chat->gbot_id > 0) {

            $department = $chat->department;
            $nameSet = false;
            if ($department !== false) {
                $configuration = $department->bot_configuration_array;
                if (isset($configuration['bot_tr_id']) && $configuration['bot_tr_id'] > 0) {
                    $trGroup = erLhcoreClassModelGenericBotTrGroup::fetch($configuration['bot_tr_id']);
                    if ($trGroup instanceof erLhcoreClassModelGenericBotTrGroup && $trGroup->nick != '') {
                        $nameSupport = $trGroup->nick;
                        $nameSet = true;
                    }
                }
            }

            if ($nameSet == false) {
                $bot = erLhcoreClassModelGenericBotBot::fetch($chat->gbot_id);
                if ($bot instanceof erLhcoreClassModelGenericBotBot && $bot->nick != '') {
                    $nameSupport = $bot->nick;
                }
            }
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_nick', array(
            'nick' => & $nameSupport,
            'chat' => $chat
        ));

        return $nameSupport;
    }

    /**
     *
     * @desc Overrides bot frontend attributes by chat.
     *
     * @param $chat
     * @param $bot
     */
    public static function setDefaultPhotoNick($chat, $bot)
    {
        $department = $chat->department;
        if ($department !== false) {
            $configuration = $department->bot_configuration_array;
            if (isset($configuration['bot_tr_id']) && $configuration['bot_tr_id'] > 0) {
                $trGroup = erLhcoreClassModelGenericBotTrGroup::fetch($configuration['bot_tr_id']);
                if ($trGroup instanceof erLhcoreClassModelGenericBotTrGroup) {

                    if ($trGroup->nick != '') {
                        $bot->name_support = $trGroup->nick;
                    }

                    if ($trGroup->has_photo == true) {
                        $bot->has_photo = true;
                        $bot->photo_path = $trGroup->photo_path;
                    }
                }
            }
        }
    }

    // Send default message if there is any
    public static function sendDefault(& $chat, $botId, $msg = null)
    {
        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_default_message', array(
            'chat' => & $chat,
            'bot_id' => $botId
        ));

        if ($handler !== false) {
            $trigger = $handler['trigger'];
        } else {
            $bot = erLhcoreClassModelGenericBotBot::fetch($botId);
            $trigger = erLhcoreClassModelGenericBotTrigger::findOne(array('filterin' => array('bot_id' => $bot->getBotIds()), 'filter' => array('default_unknown' => 1)));
        }

        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
            $message = erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, false, array('args' => array('chat' => $chat, 'msg' => $msg)));
            if (isset($message) && $message instanceof erLhcoreClassModelmsg && $message->id > 0) {
                self::setLastMessageId($chat, $message->id, true);
            }
        }
    }

    // Send default always message if there is any
    public static function sendAlwaysDefault(& $chat, $botId, $msg = null)
    {
        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_send_always', array(
            'chat' => & $chat,
            'bot_id' => $botId,
            'msg' => $msg
        ));

        if ($handler !== false) {
            return;
        }

        $bot = erLhcoreClassModelGenericBotBot::fetch($botId);

        $trigger = erLhcoreClassModelGenericBotTrigger::findOne(array('filterin' => array('bot_id' => $bot->getBotIds()), 'filter' => array('default_always' => 1)));

        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {

            $event = self::findTextMatchingEvent($msg->msg, $chat->gbot_id, array('filter' => array('trigger_id' => $trigger->id)), array('dep_id' => $chat->dep_id));

            if (!($event instanceof erLhcoreClassModelGenericBotTriggerEvent)){
                $event = self::findEvent($msg->msg, $chat->gbot_id, 0, array('filter' => array('trigger_id' => $trigger->id)), array('dep_id' => $chat->dep_id));
            }

            if ($event instanceof erLhcoreClassModelGenericBotTriggerEvent) {
                
                self::processTrigger($chat, $event->trigger, true, array('args' => array('chat' => $chat, 'msg' => $msg)));

                self::$currentAlwaysEvent = $event;

                if ($event->on_start_type == 2) {
                    return true;
                } else {
                    return false;
                }
            }
        }

        return false;
    }

    public static function getWordParams($word){
        $matches = array();
        preg_match('/\{[0-9]\}/',$word,$matches);

        $numberTypos = null;
        foreach ($matches as $match) {
            $numberTypos = str_replace(array('{','}'),'',$match);
            $word = str_replace($match,'',$word);
        }

        $noEndTypo = false;
        if (preg_match('/\$$/is',$word)) {
            $noEndTypo = true;
            $word = str_replace('$','',$word);
        }

        $wildCardEnd = false;
        if (preg_match('/\*$/is',$word)) {
            $wildCardEnd = true;
            $word = preg_replace('/\*$/is','',$word);
        }

        $wildCardStart = false;
        if (preg_match('/^\*/is',$word)) {
            $wildCardStart = true;
            $word = preg_replace('/^\*/is','',$word);
        }

        return array('typos' => $numberTypos, 'word' => $word, 'noendtypo' => $noEndTypo, 'wildcardend' => $wildCardEnd, 'wildcardstart' => $wildCardStart);
    }

    public static function checkPresenceMessage($params) {

        $resultCheck = [
            'found' => true,
            'typos_used' => 0,
        ];

        // First part is pattern
        // Second part is params
        $paramsSentence = explode('[params ',$params['pattern']);

        if (isset($paramsSentence[1])) {
            $paramsCleaned = explode(' ',rtrim($paramsSentence[1],']'));
            foreach ($paramsCleaned as $paramPair) {
                $paramsPairItem = explode('=',$paramPair);
                if (isset($paramsPairItem[0]) && $paramsPairItem[1]) {
                    if ($paramsPairItem[0] == 'max_words' ) {
                        $wordsCount = count(explode(' ',str_replace(array('"',',',"'",':','.','?','!'),'',mb_strtolower(str_replace(array("\r\n","\n")," ", $params['msg'])))));
                        if ($wordsCount > $paramsPairItem[1]) {
                            $resultCheck['found'] = false;
                            return $resultCheck; // Main rule failed validation
                        }
                    }
                }
            }
        }

        $mustCombinations = explode('&&', trim($paramsSentence[0]));
        foreach ($mustCombinations as $mustCombination) {
            $presenceData = self::checkPresence(explode(',', $mustCombination), $params['msg'], (isset($params['words_typo']) ? $params['words_typo'] : 0), ['stats' => true]);
            if (!$presenceData['valid']) {
                $resultCheck['found'] = false;
                break;
            } else {
                $resultCheck['typos_used'] += $presenceData['number'];
            }
        }

        return $resultCheck;
    }
    
    public static function checkPresence($words, $text, $mistypeLetters = 1, $paramsExecution = []) {

        foreach ($words as $word) {

            if (preg_match('/^\/(.*?)((\/[a-z]+)|(\/))$/',$word)) {
                if (preg_match(str_replace('_com_',',',$word),$text) === 1) {
                    if (isset($paramsExecution['stats']) && $paramsExecution['stats'] == true) {
                        return ['valid' => true, 'number' => 0];
                    } else {
                        return true;
                    }
                } else {
                    continue;
                }
            }

            $textLetters = self::splitWord($text);

            $word = trim($word);
            
            if ($word == '') {
                continue;
            }

            $wordSettings = self::getWordParams(trim($word));

            $wordLetters = self::splitWord($wordSettings['word']);

            if ($wordSettings['wildcardstart'] == true) {
                $indexFirstLetter = array_search($wordLetters[0], $textLetters);
                if ($indexFirstLetter !== false) {
                    $textLetters = array_splice($textLetters, $indexFirstLetter);
                }
            }

            $currentWordLetterIndex = 0;
            $mistypedCount = 0;

            // allow word to have custom mistype number configuration
            $mistypeLettersWord = $wordSettings['typos'] !== null ? $wordSettings['typos'] : $mistypeLetters;

            foreach ($textLetters as $indexLetter => $letter) {

                $lastLetterMatch = true;
                if ($letter != $wordLetters[$currentWordLetterIndex]) {
                    $mistypedCount++;
                    $lastLetterMatch = false;
                }

                // We do not allow first letter to be mistaken
                if ($mistypedCount > $mistypeLettersWord || $mistypedCount == 1 && $currentWordLetterIndex == 0) {
                    $currentWordLetterIndex = 0;
                    $mistypedCount = 0;
                } else {
                    // It has to be not the end of previous word
                    if ($currentWordLetterIndex > 0 || $mistypedCount == 0 && $currentWordLetterIndex == 0 && !isset($textLetters[$indexLetter-1]) || in_array($textLetters[$indexLetter-1],array('"',',',' ',"'",':','.','?','!'))){
                        $currentWordLetterIndex++;
                    } else {
                        $currentWordLetterIndex = 0;
                        $mistypedCount = 0;
                    }
                }

                if (count($wordLetters) == $currentWordLetterIndex) {
                    if (!isset($textLetters[$indexLetter+1]) || (isset($textLetters[$indexLetter+1]) && $wordSettings['wildcardend'] == true) || in_array($textLetters[$indexLetter+1],array('"',',',' ',"'",':','.','?','!'))){
                        if ($wordSettings['noendtypo'] == true && $lastLetterMatch == false) {
                            $currentWordLetterIndex = 0;
                            $mistypedCount = 0;
                        } else {
                            if (isset($paramsExecution['stats']) && $paramsExecution['stats'] == true) {
                                return ['valid' => true, 'number' => $mistypedCount];
                            } else {
                                return true;
                            }
                        }
                    } else {
                        $currentWordLetterIndex = 0;
                        $mistypedCount = 0;
                    }
                }
            }
        }

        if (isset($paramsExecution['stats']) && $paramsExecution['stats'] == true) {
            return ['valid' => false];
        } else {
            return false;
        }
    }

    public static function splitWord($word){
        $word = str_replace(array("\r\n","\n")," ",$word);
        $len = mb_strlen($word, 'UTF-8');
        $result = [];
        for ($i = 0; $i < $len; $i++) {
            $result[] = mb_strtolower(mb_substr($word, $i, 1, 'UTF-8'));
        }
        return $result;
    }

    public static function processEvent($chatEvent, & $chat, $params = array()) {

        if (isset($params['msg'])) {
            if (is_object($params['msg'])) {
                $payload = $params['msg']->msg;
            } elseif (is_string($params['msg'])) {
                $payload = $params['msg'];
            } else {
                $payload = '';
            }
        } elseif (isset($params['msg_text']) && !empty($params['msg_text'])) {
            $payload = $params['msg_text'];
        } else {
            $payload = $params['payload'];
        }

        $db = ezcDbInstance::get();

        try {

            // Cancel workflow
            if ($payload == 'cancel_wf') {

                $chatEvent->removeThis();

                if (isset($chatEvent->content_array['callback_list'][0]['content']['attr_options']['collection_callback_cancel']) && is_numeric($chatEvent->content_array['callback_list'][0]['content']['attr_options']['collection_callback_cancel'])) {
                       $trigger = erLhcoreClassModelGenericBotTrigger::fetch($chatEvent->content_array['callback_list'][0]['content']['attr_options']['collection_callback_cancel']);
                        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                            $paramsTrigger = array();
                            erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                        }
                } elseif (isset($chatEvent->content_array['callback_list'][0]['content']['cancel_message']) && $chatEvent->content_array['callback_list'][0]['content']['cancel_message'] != '') {
                    throw new Exception($chatEvent->content_array['callback_list'][0]['content']['cancel_message']);
                } else {
                    throw new Exception('Canceled!');
                }

                return;
            }

            $keepEvent = false;
            $defaultInProgress = false;

            // Event was processed we can remove it now
            foreach ($chatEvent->content_array['callback_list'] as $eventData) {

                $handler = false;

                // Perhaps there is extension which listens for a specific event
                if (isset($eventData['content']['event']) && !empty($eventData['content']['event']) && (!isset($eventData['content']['type']) || $eventData['content']['type'] != 'intent')) {

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_event_handler', array(
                        'render' => $eventData['content']['event'],
                        'render_args' => (isset($eventData['content']['event_args']) ? $eventData['content']['event_args'] : array()),
                        'chat' => & $chat,
                        'event' => & $chatEvent,
                        'event_data' => $eventData,
                        'payload' => & $payload,
                    ));

                    if (isset($handler['keep_event']) && $handler['keep_event'] == true) {
                        $defaultInProgress = $keepEvent = true;
                    }
                }
                
                if (isset($handler) && $handler !== false && isset($handler['render']) && is_callable($handler['render'])){

                    // Extension itself has to update chat
                    $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                    if (isset($dataProcess['valid']) && $dataProcess['valid'] == false) {
                        if (isset($dataProcess['message']) && !empty($dataProcess['message'])) {
                            throw new erLhcoreClassGenericBotException($dataProcess['message'], 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                        } else {
                            throw new erLhcoreClassGenericBotException('Your message does not match required format!', 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                        }
                    } elseif (!isset($dataProcess['valid'])) {
                        throw new erLhcoreClassGenericBotException('Returned format is incorrect and data could not be validated!', 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                    }

                } else {
                    
                    if (isset($eventData['content']['type']) && $eventData['content']['type'] == 'intent') {

                        $args = array();
                        if (isset($eventData['content']['replace_array'])) {
                            $args['args']['replace_array'] = $eventData['content']['replace_array'];
                        }

                        $args['args']['msg_text'] = $payload;
                        
                        if (isset($params['msg']) && is_object($params['msg'])) {
                            $args['args']['msg'] = $params['msg'];
                        }

                        $responseTrigger = null;

                        if (isset($eventData['content']['event_args']['callback_match']) && is_numeric($eventData['content']['event_args']['callback_match'])) {
                            $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['event_args']['callback_match']);
                            if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                $responseTrigger = erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                            }
                        }

                        if ($responseTrigger === null) {

                            $renderArgs = (isset($eventData['content']['event_args']) ? $eventData['content']['event_args'] : array());

                            // Extract arguments if any
                            if (isset($eventData['content']['validation']['validation_args']) && $eventData['content']['validation']['validation_args'] != '') {
                                $validationArgs = array();

                                $validationArgsAsJson = json_decode($eventData['content']['validation']['validation_args'],true);

                                if (json_last_error() === JSON_ERROR_NONE && is_array($validationArgsAsJson) && !empty($validationArgsAsJson)) {
                                    $validationArgs = $validationArgsAsJson;
                                } else {
                                    $rule = str_replace("\r","\n",$eventData['content']['validation']['validation_args']);
                                    $rules = array_filter(explode("\n",$rule));
                                    foreach ($rules as $ruleItem) {
                                        $ruleItemData = explode('==>',$ruleItem);
                                        $matches = array();
                                        preg_match($ruleItemData[0], $payload,$matches);
                                        if (!empty($matches) && isset($matches[$ruleItemData[1]]) && trim($matches[$ruleItemData[1]]) != '') {
                                            $validationArgs[$ruleItemData[2]] = trim($matches[$ruleItemData[1]]);
                                        }
                                    }
                                }

                                if (!empty($validationArgs)) {
                                    if (isset($renderArgs['validation_args'])) {
                                        $renderArgs['validation_args'] = array_merge($renderArgs['validation_args'],$validationArgs);
                                    } else {
                                        $renderArgs['validation_args'] = $validationArgs;
                                    }
                                }
                            }

                            $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_event_handler', array(
                                'render' => $eventData['content']['event'],
                                'render_args' => $renderArgs,
                                'chat' => & $chat,
                                'event' => & $chatEvent,
                                'event_data' => $eventData,
                                'payload' => & $payload,
                            ));

                            if (isset($handler['keep_event']) && $handler['keep_event'] == true) {
                                $defaultInProgress = $keepEvent = true;
                            }

                            if (isset($eventData['content']['validation']['words']) && $eventData['content']['validation']['words'] != '') {

                                $pregMatchValid = false;

                                // First letter is /, means we are in preg match mode
                                if ($eventData['content']['validation']['words'][0] == '/' && preg_match($eventData['content']['validation']['words'], mb_strtolower($payload)) === 1) {
                                    $pregMatchValid = true;
                                } else {
                                    $words = explode(',',$eventData['content']['validation']['words']);
                                }

                                $wordsExc = array();
                                if (isset($eventData['content']['validation']['words_exc']) && $eventData['content']['validation']['words_exc'] != '') {
                                    $wordsExc = explode(',',$eventData['content']['validation']['words_exc']);
                                }

                                if (
                                    ($pregMatchValid === true || self::checkPresence($words,mb_strtolower($payload),(isset($eventData['content']['validation']['typos']) ? (int)$eventData['content']['validation']['typos'] : 0)) === true) &&
                                    (empty($wordsExc) || self::checkPresence($wordsExc,mb_strtolower($payload),(isset($eventData['content']['validation']['typos_exc']) ? (int)$eventData['content']['validation']['typos_exc'] : 0)) === false)
                                ) {
                                     if (isset($eventData['content']['event_args']['valid']) && is_numeric($eventData['content']['event_args']['valid'])){
                                         $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['event_args']['valid']);
                                         if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                             erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                                         }
                                     }
                                } else {

                                    $trigger = null;
                                    if (isset($eventData['content']['event_args']['check_default']) && $eventData['content']['event_args']['check_default'] == true) {
                                        $triggerEvent = self::findTextMatchingEvent(mb_strtolower($payload), $chat->gbot_id, array(), array('dep_id' => $chat->dep_id));
                                        if ($triggerEvent instanceof erLhcoreClassModelGenericBotTriggerEvent) {
                                            $trigger = $triggerEvent->trigger;
                                        }
                                    }

                                    if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                        erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                                    } else {
                                        if (isset($eventData['content']['validation']['words_alt']) && self::checkPresence(explode(',',$eventData['content']['validation']['words_alt']),mb_strtolower($payload),(isset($eventData['content']['validation']['typos']) ? (int)$eventData['content']['validation']['typos'] : 0)) === true){
                                            if (isset($eventData['content']['event_args']['valid_alt']) && is_numeric($eventData['content']['event_args']['valid_alt'])) {
                                                $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['event_args']['valid_alt']);
                                                if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                                    erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                                                }
                                            }
                                        } else if (isset($eventData['content']['event_args']['invalid']) && is_numeric($eventData['content']['event_args']['invalid'])){
                                            $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['event_args']['invalid']);
                                            if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                                erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    } else if (isset($eventData['content']['type']) && $eventData['content']['type'] == 'rest_api_next_msg') {

                        $args = array();
                        $args['args']['msg_text'] = $payload;
                        if (isset($params['msg'])) {
                            $args['args']['msg'] = $params['msg'];
                        }

                        if (isset($eventData['content']['replace_array'])) {
                            $args['args']['replace_array'] = $eventData['content']['replace_array'];
                        }

                        // Build a fake trigger and set actions
                        $trigger = new erLhcoreClassModelGenericBotTrigger();
                        $trigger->bot_id = $chat->gbot_id;
                        $trigger->group_id = 0;
                        $trigger->actions_front = array(array('type' => 'restapi', 'content' => $eventData['content']['content']));

                        erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);

                    } else if (isset($eventData['content']['type']) && $eventData['content']['type'] == 'default_actions') {

                        $args = array();
                        $args['args']['msg_text'] = $payload;

                        $filter = array();

                        if (isset($eventData['content']['event_args']['on_start_type']) && is_numeric($eventData['content']['event_args']['on_start_type']) && $eventData['content']['event_args']['on_start_type'] != 5) {
                            $filter = array('filter' => array('on_start_type' => $eventData['content']['event_args']['on_start_type']));
                        }

                        $event = self::findTextMatchingEvent($payload, $chat->gbot_id, $filter, array('dep_id' => $chat->dep_id));

                        if (!($event instanceof erLhcoreClassModelGenericBotTriggerEvent)) {
                            $event = self::findEvent($payload, $chat->gbot_id,0, $filter, array('dep_id' => $chat->dep_id));
                        }

                        if ($event instanceof erLhcoreClassModelGenericBotTriggerEvent) {
                            erLhcoreClassGenericBotWorkflow::processTrigger($chat, $event->trigger, true, $args);
                        } elseif (isset($eventData['content']['event_args']['alternative_callback']) && is_numeric($eventData['content']['event_args']['alternative_callback'])) {
                            $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['event_args']['alternative_callback']);
                            if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $args);
                            }
                        }

                    } else if (isset($eventData['content']['type']) && $eventData['content']['type'] == 'chat') {
                        if ($eventData['content']['field'] == 'email') {
                            if (filter_var($payload, FILTER_VALIDATE_EMAIL)) {
                                $q = $db->createUpdateQuery();
                                $q->update( 'lh_chat' )
                                    ->set( 'email', $q->bindValue($payload) )
                                    ->where( $q->expr->eq( 'id', $chat->id ) );
                                $stmt = $q->prepare();
                                $stmt->execute();
                                $chat->email = $payload;

                            } else {
                                throw new Exception('Invalid e-mail address');
                            }
                        } else if ($eventData['content']['field'] == 'phone') {

                            if ($payload == '' || mb_strlen($payload) < erLhcoreClassModelChatConfig::fetch('min_phone_length')->current_value) {
                                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your phone'));
                            }

                            if (mb_strlen($payload) > 100)
                            {
                                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum 100 characters for phone'));
                            }

                            $q = $db->createUpdateQuery();
                            $q->update( 'lh_chat' )
                                ->set( 'phone', $q->bindValue($payload) )
                                ->where( $q->expr->eq( 'id', $chat->id ) );
                            $stmt = $q->prepare();
                            $stmt->execute();
                            $chat->phone = $payload;
                        }
                    } elseif (isset($eventData['content']['type']) && $eventData['content']['type'] == 'chat_attr') {

                        // Make sure field is not empty
                        if (empty($payload)) {
                            if (isset($eventData['content']['validation_error']) && !empty($eventData['content']['validation_error'])) {
                                throw new erLhcoreClassGenericBotException($eventData['content']['validation_error'], (isset($eventData['content']['attr_options']['collection_callback_fail']) && is_numeric($eventData['content']['attr_options']['collection_callback_fail']) ? (int)$eventData['content']['attr_options']['collection_callback_fail'] : 0));
                            } else {
                                throw new erLhcoreClassGenericBotException('Your message does not match required format!', (isset($eventData['content']['attr_options']['collection_callback_fail']) && is_numeric($eventData['content']['attr_options']['collection_callback_fail']) ? (int)$eventData['content']['attr_options']['collection_callback_fail'] : 0));
                            }
                        }

                        $invalidMessage = false;

                        if (isset($eventData['content']['attr_options']['identifier']) && $eventData['content']['attr_options']['identifier'] == '[file]') {
                            // Make sure visitor has uploaded a file

                            $invalidMessage = true;
                            $fileAttributes = array();

                            preg_match_all('/\[file="?(.*?)"?\]/is', $payload, $fileAttributes);

                            if (isset($fileAttributes[0][0]) && isset($fileAttributes[1][0])) {

                                $partsFile = explode('_',$fileAttributes[1][0]);

                                $file = erLhcoreClassModelChatFile::fetch($partsFile[0]);

                                if (is_object($file)) {
                                    // Check that user has permission to see the chat. Let say if user purposely types file bbcode
                                    if (erLhcoreClassChat::safeHashEquals($file->security_hash, $partsFile[1])) {
                                        if (preg_match('/' . $eventData['content']['preg_match'] . '/', $file->extension)) {
                                            $invalidMessage = false;
                                        } else {
                                            // Remove file and message because it's an invalid file
                                            $file->removeThis();
                                            $params['msg']->removeThis();
                                        }
                                    }
                                }
                            }

                        } else if (isset($eventData['content']['preg_match']) && !empty($eventData['content']['preg_match']) && $eventData['content']['preg_match'] == 'validate_email' && !filter_var($payload, FILTER_VALIDATE_EMAIL)) { // E-mail validation
                            $invalidMessage = true;
                        } else if (isset($eventData['content']['preg_match']) && !empty($eventData['content']['preg_match']) && $eventData['content']['preg_match'] != 'validate_email' && !preg_match('/' . $eventData['content']['preg_match'] . '/',$payload)) { // Preg match validation
                            $invalidMessage = true;
                        }

                        if ($invalidMessage === true) {
                            $metaMessage = array();

                            if (isset($eventData['content']['attr_options']['cancel_button_enabled']) && $eventData['content']['attr_options']['cancel_button_enabled'] == true) {
                                $metaMessage = array('content' =>
                                    array (
                                        'quick_replies' =>
                                            array (
                                                0 =>
                                                    array (
                                                        'type' => 'button',
                                                        'content' =>
                                                            array (
                                                                'name' => (($eventData['content']['cancel_button'] && $eventData['content']['cancel_button'] != '') ? $eventData['content']['cancel_button'] : 'Cancel?'),
                                                                'payload' => 'cancel_wf',
                                                                'no_name' => true
                                                            ),
                                                    )
                                            ),
                                    ));
                            }

                            if (isset($eventData['content']['validation_error']) && !empty($eventData['content']['validation_error'])) {
                                throw new erLhcoreClassGenericBotException($eventData['content']['validation_error'], (isset($eventData['content']['attr_options']['collection_callback_fail']) && is_numeric($eventData['content']['attr_options']['collection_callback_fail']) ? (int)$eventData['content']['attr_options']['collection_callback_fail'] : 0), null, $metaMessage);
                            } else {
                                throw new erLhcoreClassGenericBotException('Your message does not match required format!', (isset($eventData['content']['attr_options']['collection_callback_fail']) && is_numeric($eventData['content']['attr_options']['collection_callback_fail']) ? (int)$eventData['content']['attr_options']['collection_callback_fail'] : 0), null, $metaMessage);
                            }
                        }

                        if (!(isset($eventData['content']['attr_options']['identifier']) && ($eventData['content']['attr_options']['identifier'] == '[msg]' || $eventData['content']['attr_options']['identifier'] == '[file]'))) {
                            if (!empty($chat->additional_data)) {
                                $chatAttributes = (array)json_decode($chat->additional_data,true);
                            } else {
                                $chatAttributes = array();
                            }

                            $attrIdToUpdate = (isset($eventData['content']['attr_options']['identifier']) ? $eventData['content']['attr_options']['identifier'] : $eventData['content']['attr_options']['name']);

                            foreach ($chatAttributes as $key => $attr) {
                                if ($attr['identifier'] == $attrIdToUpdate) {
                                    unset($chatAttributes[$key]);
                                }
                            }

                            if ($attrIdToUpdate == 'lhc.email') {
                                $chat->email = $payload;
                            } elseif ($attrIdToUpdate == 'lhc.nick') {
                                $chat->nick = $payload;
                            } elseif ($attrIdToUpdate == 'lhc.phone') {
                                $chat->phone = $payload;
                            } else {
                                $chatAttributes[] = array('key' => (isset($eventData['content']['attr_options']['name']) ? $eventData['content']['attr_options']['name'] : $attrIdToUpdate), 'identifier' => $attrIdToUpdate, 'value' => $payload);
                            }

                            $chat->additional_data = json_encode(array_values($chatAttributes));

                            $q = $db->createUpdateQuery();
                            $q->update( 'lh_chat' )
                                ->set( 'additional_data', $q->bindValue($chat->additional_data) )
                                ->set( 'email', $q->bindValue($chat->email) )
                                ->set( 'nick', $q->bindValue($chat->nick) )
                                ->set( 'phone', $q->bindValue($chat->phone) )
                                ->where( $q->expr->eq( 'id', $chat->id ) );
                            $stmt = $q->prepare();
                            $stmt->execute();
                        }

                    } elseif (isset($eventData['content']['type']) && $eventData['content']['type'] == 'rest_api') {

                        if (isset($eventData['content']['action']['content']['rest_api_method_output']['long_taking_trigger']) && is_numeric($eventData['content']['action']['content']['rest_api_method_output']['long_taking_trigger'])) {

                            $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['action']['content']['rest_api_method_output']['long_taking_trigger']);

                            if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {

                                $paramsTrigger = array();

                                if (isset($params['msg'])) {
                                    $paramsTrigger['args']['msg'] = $params['msg'];
                                }

                                $paramsTrigger['args']['msg_text'] = $payload;

                                $paramsTrigger['args']['chat_event'] = $chatEvent;

                                if (isset($eventData['content']['action']['content']['rest_api_method_output']['long_taking_action_id']) && $eventData['content']['action']['content']['rest_api_method_output']['long_taking_action_id'] != '') {
                                    $paramsTrigger['trigger_action_id'] = $eventData['content']['action']['content']['rest_api_method_output']['long_taking_action_id'];
                                }

                                erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                            }
                        }

                        // Rest API in progress
                        // Ignore any customer request for a while
                        $keepEvent = true;
                    }
                }

                // Success message
                if (isset($eventData['content']['success_message']) && !empty($eventData['content']['success_message'])) {
                    self::sendAsBot($chat, self::translateMessage($eventData['content']['success_message'], array('chat' => $chat)));
                }

                // Initiate payload based callback if there is any
                if (isset($eventData['content']['success_callback']) && !empty($eventData['content']['success_callback'])) {
                    self::reprocessPayload($eventData['content']['success_callback'], $chat, 1);
                }

                // Initiate text based callback if there is any
                if (isset($eventData['content']['success_text_pattern']) && !empty($eventData['content']['success_text_pattern'])) {
                    self::reprocessPayload($eventData['content']['success_text_pattern'], $chat, 0);
                }

                // Execute next trigger if set
                if (isset($eventData['content']['attr_options']['collection_callback_pattern']) && is_numeric($eventData['content']['attr_options']['collection_callback_pattern'])) {
                    $trigger = erLhcoreClassModelGenericBotTrigger::fetch($eventData['content']['attr_options']['collection_callback_pattern']);

                    if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                        $paramsTrigger = array();

                        if (isset($params['msg'])) {
                            $paramsTrigger['args']['msg'] = $params['msg'];
                        }

                        $paramsTrigger['args']['msg_text'] = $payload;

                        if (isset($file) && $file instanceof erLhcoreClassModelChatFile) {
                            $paramsTrigger['args']['file'] = $file;
                        }

                        erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                    }
                }
            }

            if ($keepEvent === false) {
                $chatEvent->removeThis();
            } else {

                $chatEvent->counter++;
                $chatEvent->saveThis();

                // Perhaps there is trigger we should send if work has not finished yet
                if ($defaultInProgress == true) {

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_in_progress', array(
                        'chat' => & $chat,
                        'bot_id' => $chat->gbot_id,
                        'chat_event' => $chatEvent
                    ));

                    $trigger = null;

                    if ($handler !== false) {
                        $trigger = $handler['trigger'];
                    } else {

                        $bot = erLhcoreClassModelGenericBotBot::fetch($chat->gbot_id);

                        if ($bot instanceof erLhcoreClassModelGenericBotBot) {
                            $trigger = erLhcoreClassModelGenericBotTrigger::findOne(array('filterin' => array('bot_id' => $bot->getBotIds()), 'filter' => array('in_progress' => 1)));
                        }
                    }

                    if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {

                        $paramsTrigger = array();

                        if (isset($params['msg'])) {
                            $paramsTrigger['args']['msg'] = $params['msg'];
                        }

                        $paramsTrigger['args']['msg_text'] = $payload;
                        $paramsTrigger['args']['chat_event'] = $chatEvent;

                        erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                    }
                }

            }

        } catch (Exception $e) {
             if ($e instanceof erLhcoreClassGenericBotException) {

                 // We have trigger to execute on failure
                 $hasTrigger = false;

                 if ($e->getCode() > 0) {
                     $hasTrigger = true;

                     $trigger = erLhcoreClassModelGenericBotTrigger::fetch($e->getCode());
                     if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                         $paramsTrigger = array();
                         $paramsTrigger['args']['msg_text'] = $payload;
                         erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                     }
                 }

                 if ($hasTrigger === false || !empty($e->getContent())) {
                     $message = $e->getMessage();

                     $translatedMessage = false;

                     $bot = erLhcoreClassModelGenericBotBot::fetch($chat->gbot_id);
                     if ($bot instanceof erLhcoreClassModelGenericBotBot) {
                         $configurationArray = $bot->configuration_array;
                         if (isset($configurationArray['exc_group_id']) && !empty($configurationArray['exc_group_id'])){
                             $exceptionMessage = erLhcoreClassModelGenericBotExceptionMessage::findOne(array('limit' => 1, 'sort' => 'priority ASC', 'filter' => array('active' => 1, 'code' => $e->getCode()), 'filterin' => array('exception_group_id' => $configurationArray['exc_group_id'])));
                             if ($exceptionMessage instanceof erLhcoreClassModelGenericBotExceptionMessage && $exceptionMessage->message != '') {
                                 $message = erLhcoreClassGenericBotWorkflow::translateMessage($exceptionMessage->message, array('chat' => $chat));
                                 $translatedMessage = true;
                             }
                         }
                     }

                     if ($translatedMessage === false) {
                         $message = erLhcoreClassGenericBotWorkflow::translateMessage($message, array('chat' => $chat));
                     }

                     self::sendAsBot($chat, $message, $e->getContent());
                 }
             } else {
                 self::sendAsBot($chat, erLhcoreClassGenericBotWorkflow::translateMessage($e->getMessage(), array('chat' => $chat)));
             }
        }
    }

    public static function reprocessPayload($payload, $chat, $type = 1)
    {
        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_message', array(
            'chat' => & $chat,
            'payload' => $payload,
        ));

        if ($handler !== false) {
            $event = $handler['event'];
        } else {
            $event = self::findEvent($payload, $chat->gbot_id, $type, array(), array('dep_id' => $chat->dep_id));
        }

        if ($event instanceof erLhcoreClassModelGenericBotTriggerEvent) {
            $message = self::processTrigger($chat, $event->trigger);
        }

        if (isset($message) && $message instanceof erLhcoreClassModelmsg) {
            self::setLastMessageId($chat, $message->id);
        } else {
            if (erConfigClassLhConfig::getInstance()->getSetting( 'site', 'debug_output' ) == true) {
                self::sendAsBot($chat,erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Button action could not be found!'));
            }
        }
    }

    public static function processWorkflow($workflow, & $chat, $params = array())
    {
        $reprocess = false;
        try {
            $currentStep = $workflow->collected_data_array['current_step'];
            $currentStepId = $workflow->collected_data_array['step'];

            if (isset($params['msg'])) {
                $payload = $params['msg']->msg;
            } else {
                $payload =  $params['payload'];
            }

            if ($payload == 'cancel_wf') {
                $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_CANCELED;
            }

            if (isset($workflow->collected_data_array['collectable_options']['expires_in']) && is_numeric($workflow->collected_data_array['collectable_options']['expires_in']) && $workflow->collected_data_array['collectable_options']['expires_in'] > 0) {
                if ($workflow->time < (time() - ($workflow->collected_data_array['collectable_options']['expires_in'] * 60))) {
                    $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_EXPIRED;
                }
            }

            if (!in_array($workflow->status,array(erLhcoreClassModelGenericBotChatWorkflow::STATUS_CANCELED,erLhcoreClassModelGenericBotChatWorkflow::STATUS_EXPIRED)))
            {
                if ($currentStep['type'] == 'text') {

                    if (isset($currentStep['content']['validation_callback']) && !empty($currentStep['content']['validation_callback'])) {
                        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                            'render' => $currentStep['content']['validation_callback'],
                            'render_args' => (isset($currentStep['content']['validation_argument']) ? $currentStep['content']['validation_argument'] : null),
                            'chat' => & $chat,
                            'workflow' => & $workflow,
                            'payload' => & $payload,
                        ));

                        if ($handler !== false && isset($handler['render']) && is_callable($handler['render'])) {

                            $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                            if ($dataProcess['valid'] == false) {
                                if (isset($dataProcess['message']) && !empty($dataProcess['message'])){
                                    throw new erLhcoreClassGenericBotException($dataProcess['message'], 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                                } else if (isset($currentStep['content']['validation_error']) && !empty($currentStep['content']['validation_error'])){
                                    throw new erLhcoreClassGenericBotException($currentStep['content']['validation_error'], 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                                } else {
                                    throw new erLhcoreClassGenericBotException('Your message does not match required format!', 0, null, (isset($dataProcess['params_exception']) ? $dataProcess['params_exception'] : array()));
                                }
                            }
                        }
                    }

                    if (isset($currentStep['content']['validation']) && !empty($currentStep['content']['validation'])) {
                        if (!preg_match('/' . $currentStep['content']['validation'] . '/',$payload)) {
                            if (isset($currentStep['content']['validation_error']) && !empty($currentStep['content']['validation_error'])){
                                throw new erLhcoreClassGenericBotException($currentStep['content']['validation_error']);
                            } else {
                                throw new erLhcoreClassGenericBotException('Your message does not match required format!');
                            }
                        }
                    }

                    $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                        'value' => $payload,
                        'name' => $currentStep['content']['name'],
                        'step' => $currentStepId
                    );

                    if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                        $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                    }

                } else if ($currentStep['type'] == 'email') {
                    if (filter_var($payload, FILTER_VALIDATE_EMAIL)) {
                        $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                            'value' => $payload,
                            'name' => $currentStep['content']['name'],
                            'step' => $currentStepId
                        );
                    } else {
                        throw new erLhcoreClassGenericBotException('Invalid e-mail address');
                    }

                    if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                        $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                    }

                } else if ($currentStep['type'] == 'phone') {

                    if ($payload == '' || mb_strlen($payload) < erLhcoreClassModelChatConfig::fetch('min_phone_length')->current_value) {
                        throw new erLhcoreClassGenericBotException(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your phone'));
                    }

                    if (mb_strlen($payload) > 100)
                    {
                        throw new erLhcoreClassGenericBotException(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum 100 characters for phone'));
                    }

                    $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                        'value' => $payload,
                        'name' => $currentStep['content']['name'],
                        'step' => $currentStepId
                    );

                    if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                        $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                    }

                } else if ($currentStep['type'] == 'dropdown') {

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                        'render' => $currentStep['content']['provider_dropdown'],
                        'render_args' => (isset($currentStep['content']['provider_argument']) ? $currentStep['content']['provider_argument'] : null),
                        'chat' => & $chat,
                        'workflow' => & $workflow,
                        'payload' => & $payload,
                    ));

                    if ($handler !== false && isset($handler['render']) && is_callable($handler['render'])) {

                        $content = array(
                            'content' => array(
                                'dropdown' => array(
                                    'provider_dropdown' => $handler['render'],
                                    'provider_name' => $currentStep['content']['provider_name'],
                                    'provider_id' => $currentStep['content']['provider_id'],
                                )
                            )
                        );

                        $messageClick = self::getValueName($content, $payload);

                        if (empty($messageClick)) {
                            $reprocess = true;
                            throw new Exception('Please choose a value from dropdown!');
                        } else {
                            $message = self::sendAsUser($chat, $messageClick);
                            self::setLastMessageId($chat, $message->id);
                        }

                        $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                            'value' => $payload,
                            'value_literal' => $messageClick,
                            'name' => $currentStep['content']['name'],
                            'step' => $currentStepId
                        );

                        if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                            $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                        }

                    } else {
                        throw new erLhcoreClassGenericBotException('Validation function could not be found! Have you defined listener for ' . $currentStep['content']['provider_dropdown'] . ' identifier');
                    }

                } else if ($currentStep['type'] == 'buttons') {

                    $reprocess = true;

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                        'render' => $currentStep['content']['render_validate'],
                        'render_args' => $currentStep['content']['render_args'],
                        'chat' => & $chat,
                        'workflow' => & $workflow,
                        'payload' => & $payload,
                    ));

                    if ($handler !== false && isset($handler['render']) && is_callable($handler['render']))
                    {
                        $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                        $message = self::sendAsUser($chat, $dataProcess['chosen_value_literal']);
                        self::setLastMessageId($chat, $message->id);

                        $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                            'value' => $dataProcess['chosen_value'],
                            'value_literal' => $dataProcess['chosen_value_literal'],
                            'name' => $currentStep['content']['name'],
                            'step' => $currentStepId
                        );

                        if (isset($dataProcess['reset_step']) && is_array($dataProcess['reset_step']) && !empty($dataProcess['reset_step'])) {
                            foreach ($dataProcess['reset_step'] as $fieldName) {
                                unset($workflow->collected_data_array['collected'][$fieldName]);
                            }
                        }

                        if (isset($dataProcess['go_to_step'])) {
                            $workflow->collected_data_array['step'] = $currentStepId = $dataProcess['go_to_step'];
                        } else if (isset($dataProcess['go_to_next']) && $dataProcess['go_to_next'] == true) {
                            // Do nothing at the moment
                        } else if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                            $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                        }

                    } else {
                        throw new erLhcoreClassGenericBotException('Validation function could not be found! Have you defined listener for ' . $currentStep['content']['render_validate'] . ' identifier');
                    }

                } else if ($currentStep['type'] == 'custom') {
                    $reprocess = true;

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                        'render' => $currentStep['content']['render_validate'],
                        'render_args' => $currentStep['content']['render_args'],
                        'chat' => & $chat,
                        'workflow' => & $workflow,
                        'payload' => & $payload,
                        'step_id' => $currentStepId
                    ));

                    if ($handler !== false && isset($handler['render']) && is_callable($handler['render']))
                    {
                        $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                        if ($dataProcess['valid'] == false) {
                            if (isset($dataProcess['message']) && !empty($dataProcess['message'])) {
                                throw new erLhcoreClassGenericBotException($dataProcess['message']);
                            } else {
                                throw new erLhcoreClassGenericBotException('Your message does not match required format!');
                            }
                        }

                        $message = self::sendAsUser($chat, $dataProcess['chosen_value_literal']);
                        self::setLastMessageId($chat, $message->id);

                        $workflow->collected_data_array['collected'][$currentStep['content']['field']] = array(
                            'value' => $dataProcess['chosen_value'],
                            'value_literal' => $dataProcess['chosen_value_literal'],
                            'name' => $currentStep['content']['name'],
                            'step' => $currentStepId
                        );

                        if (isset($dataProcess['reset_step']) && is_array($dataProcess['reset_step']) && !empty($dataProcess['reset_step'])) {
                            foreach ($dataProcess['reset_step'] as $fieldName) {
                                unset($workflow->collected_data_array['collected'][$fieldName]);
                            }
                        }

                        if (isset($dataProcess['go_to_step'])) {
                            $workflow->collected_data_array['step'] = $currentStepId = $dataProcess['go_to_step'];
                        } else if (isset($dataProcess['go_to_next']) && $dataProcess['go_to_next'] == true) {
                            // Do nothing at the moment
                        } else if (isset($workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary']) && $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] == true) {
                            $workflow->collected_data_array['step'] = $currentStepId = count($workflow->collected_data_array['steps']);
                        }

                    } else {
                        throw new erLhcoreClassGenericBotException('Validation function could not be found!');
                    }
                }
            }
            if ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_PENDING_CONFIRM) {
                $reprocess = true;

                if ($payload == 'confirm') {

                    // Send message as user confirmed it
                    $message = self::sendAsUser($chat, 'Confirm');
                    self::setLastMessageId($chat, $message->id);

                    if (isset($workflow->collected_data_array['collectable_options']['collection_callback']) && $workflow->collected_data_array['collectable_options']['collection_callback'] !== '') {

                        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                            'render' => $workflow->collected_data_array['collectable_options']['collection_callback'],
                            'render_args' => (isset($workflow->collected_data_array['collectable_options']['collection_argument']) ? $workflow->collected_data_array['collectable_options']['collection_argument'] : null),
                            'chat' => & $chat,
                            'workflow' => & $workflow,
                            'payload' => & $payload,
                        ));

                        if ($handler !== false && isset($handler['render']) && is_callable($handler['render']))
                        {
                            $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                            if (isset($dataProcess['chosen_value_literal']) && !empty($dataProcess['chosen_value_literal'])) {
                                $message = self::sendAsBot($chat, $dataProcess['chosen_value_literal']);
                            }
                            
                            $collectedInfo = array (
								'info' => $dataProcess['info'],
                            );
                            
                            if (isset($dataProcess['args_next'])) {
                            	$collectedInfo['args_next'] = $dataProcess['args_next'];
                            }
                            
                            $workflow->collected_data_array['collected_confirm'] = $collectedInfo;
                        }
                    }

                    $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_COMPLETED;
                    $workflow->collected_data_array['current_step'] = array();

                } else {
                    if (isset($workflow->collected_data_array['collectable_options']['collection_confirm_missing']) && !empty($workflow->collected_data_array['collectable_options']['collection_confirm_missing'])) {
                        throw new erLhcoreClassGenericBotException($workflow->collected_data_array['collectable_options']['collection_confirm_missing']);
                    } else {
                        throw new erLhcoreClassGenericBotException('Information was unconfirmed!');
                    }
                }
            }

            // There is more steps to proceed
            if (count($workflow->collected_data_array['steps']) >= $currentStepId+1 && isset($workflow->collected_data_array['steps'][$currentStepId+1]) && !in_array($workflow->status,array(erLhcoreClassModelGenericBotChatWorkflow::STATUS_CANCELED,erLhcoreClassModelGenericBotChatWorkflow::STATUS_EXPIRED))) {
                $workflow->collected_data_array['current_step'] = $workflow->collected_data_array['steps'][$currentStepId+1];
                $workflow->collected_data_array['step'] = $currentStepId+1;

                erLhcoreClassGenericBotActionCollectable::processStep($chat, $workflow->collected_data_array['current_step']);
               
            } else {

                // Collected information should be confirmed by user
                if ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_STARTED && isset($workflow->collected_data_array['collectable_options']['show_summary']) && $workflow->collected_data_array['collectable_options']['show_summary'] == true) {

                    $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_PENDING_CONFIRM;

                    if (isset($workflow->collected_data_array['collectable_options']['show_summary_callback']) &&
                        $workflow->collected_data_array['collectable_options']['show_summary_callback'] !== ''
                    ) {
                        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                            'render' => $workflow->collected_data_array['collectable_options']['show_summary_callback'],
                            'render_args' => (isset($workflow->collected_data_array['collectable_options']['collection_argument']) ? $workflow->collected_data_array['collectable_options']['collection_argument'] : null),
                            'chat' => & $chat,
                            'workflow' => & $workflow,
                            'payload' => & $payload,
                        ));

                        if ($handler !== false && isset($handler['render']) && is_callable($handler['render'])) {
                            $stepData = call_user_func_array($handler['render'], $handler['render_args']);
                        } else {
                            $stepData = erLhcoreClassGenericBotActionCollectable::sendSummary($chat, $workflow);
                        }

                    } else {
                       $stepData = erLhcoreClassGenericBotActionCollectable::sendSummary($chat, $workflow);
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['show_summary_confirm_name']) && !empty($workflow->collected_data_array['collectable_options']['show_summary_confirm_name'])) {
                        $stepData['content']['collectable_options']['show_summary_confirm_name'] = $workflow->collected_data_array['collectable_options']['show_summary_confirm_name'];
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['show_summary_checkbox_name']) && !empty($workflow->collected_data_array['collectable_options']['show_summary_checkbox_name'])) {
                        $stepData['content']['collectable_options']['show_summary_checkbox_name'] = $workflow->collected_data_array['collectable_options']['show_summary_checkbox_name'];
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['show_summary_cancel_name']) && !empty($workflow->collected_data_array['collectable_options']['show_summary_cancel_name'])) {
                        $stepData['content']['collectable_options']['show_summary_cancel_name'] = $workflow->collected_data_array['collectable_options']['show_summary_cancel_name'];
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['edit_image_url']) && !empty($workflow->collected_data_array['collectable_options']['edit_image_url'])) {
                        $stepData['content']['collectable_options']['edit_image_url'] = $workflow->collected_data_array['collectable_options']['edit_image_url'];
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['show_summary_checkbox']) && $workflow->collected_data_array['collectable_options']['show_summary_checkbox'] == true) {
                        $stepData['content']['collectable_options']['show_summary_checkbox'] = $workflow->collected_data_array['collectable_options']['show_summary_checkbox'];
                    }

                    $workflow->identifier = $workflow->collected_data_array['collectable_options']['identifier_collection'];
                    $workflow->collected_data_array['current_step'] = $stepData;
                    erLhcoreClassGenericBotActionCollectable::processStep($chat, $workflow->collected_data_array['current_step']);

                } elseif ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_COMPLETED || $workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_STARTED) {

                    // Finish workflow if no more steps were found and no STATUS_PENDING_CONFIRM is pending
                    if ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_STARTED) {

                        if (isset($workflow->collected_data_array['collectable_options']['collection_callback']) && $workflow->collected_data_array['collectable_options']['collection_callback'] !== '') {

                            $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_handler', array(
                                'render' => $workflow->collected_data_array['collectable_options']['collection_callback'],
                                'render_args' => (isset($workflow->collected_data_array['collectable_options']['collection_argument']) ? $workflow->collected_data_array['collectable_options']['collection_argument'] : null),
                                'chat' => & $chat,
                                'workflow' => & $workflow,
                                'payload' => & $payload,
                            ));

                            if ($handler !== false && isset($handler['render']) && is_callable($handler['render']))
                            {
                                $dataProcess = call_user_func_array($handler['render'], $handler['render_args']);

                                if (isset($dataProcess['chosen_value_literal']) && !empty($dataProcess['chosen_value_literal'])) {
                                    $message = self::sendAsBot($chat, $dataProcess['chosen_value_literal']);
                                }
                                
                                $collectedInfo = array (
                                		'info' => $dataProcess['info'],
                                );
                                
                                if (isset($dataProcess['args_next'])) {
                                	$collectedInfo['args_next'] = $dataProcess['args_next'];
                                }
                                
                                $workflow->collected_data_array['collected_confirm'] = $collectedInfo;
                            }
                        }

                        $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_COMPLETED;
                        $workflow->collected_data_array['current_step'] = array();
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['confirmation_message']) && $workflow->collected_data_array['collectable_options']['confirmation_message'] != '') {
                        if (isset($workflow->collected_data_array['collected_confirm']['info']) && !empty($workflow->collected_data_array['collected_confirm']['info'])) {

                            $replaceArray = array();
                            foreach ($workflow->collected_data_array['collected_confirm']['info'] as $key => $value) {
                                $replaceArray['{'.$key.'}'] = $value;
                            }

                            self::sendAsBot($chat, str_replace(array_keys($replaceArray),$replaceArray,$workflow->collected_data_array['collectable_options']['confirmation_message']));
                        } else {
                            self::sendAsBot($chat, $workflow->collected_data_array['collectable_options']['confirmation_message']);
                        }
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['collection_callback_pattern']) && is_numeric($workflow->collected_data_array['collectable_options']['collection_callback_pattern'])) {
                        $trigger = erLhcoreClassModelGenericBotTrigger::fetch($workflow->collected_data_array['collectable_options']['collection_callback_pattern']);

                        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                        	                        	
                        	$paramsTrigger = array();
                        	if (isset($workflow->collected_data_array['collected_confirm']['args_next'])) {
                        		$paramsTrigger['args'] = $workflow->collected_data_array['collected_confirm']['args_next'];
                        	}

                        	erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, $paramsTrigger);
                        }
                    }

                } elseif ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_CANCELED) {

                    if (isset($workflow->collected_data_array['collectable_options']['cancel_message']) && !empty($workflow->collected_data_array['collectable_options']['cancel_message'])) {
                       self::sendAsBot($chat, $workflow->collected_data_array['collectable_options']['cancel_message']);
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['collection_cancel_callback_pattern']) && is_numeric($workflow->collected_data_array['collectable_options']['collection_cancel_callback_pattern'])) {
                        $trigger = erLhcoreClassModelGenericBotTrigger::fetch($workflow->collected_data_array['collectable_options']['collection_cancel_callback_pattern']);

                        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                            erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true);
                        }
                    }
                } elseif ($workflow->status == erLhcoreClassModelGenericBotChatWorkflow::STATUS_EXPIRED) {

                    if (isset($workflow->collected_data_array['collectable_options']['expire_message']) && !empty($workflow->collected_data_array['collectable_options']['expire_message'])) {
                       self::sendAsBot($chat, $workflow->collected_data_array['collectable_options']['expire_message']);
                    }

                    if (isset($workflow->collected_data_array['collectable_options']['collection_expire_callback_pattern']) && is_numeric($workflow->collected_data_array['collectable_options']['collection_expire_callback_pattern'])) {
                        $trigger = erLhcoreClassModelGenericBotTrigger::fetch($workflow->collected_data_array['collectable_options']['collection_expire_callback_pattern']);

                        if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                            erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true);
                        }
                    }
                }
            }

            $workflow->collected_data = json_encode($workflow->collected_data_array);
            $workflow->saveThis();

        } catch (Exception $e) {

            $metaError = array();

            if ($e instanceof erLhcoreClassGenericBotException) {

                $message = $e->getMessage();

                $bot = erLhcoreClassModelGenericBotBot::fetch($chat->gbot_id);
                if ($bot instanceof erLhcoreClassModelGenericBotBot) {
                    $configurationArray = $bot->configuration_array;
                    if (isset($configurationArray['exc_group_id']) && !empty($configurationArray['exc_group_id'])){
                        $exceptionMessage = erLhcoreClassModelGenericBotExceptionMessage::findOne(array('limit' => 1, 'sort' => 'priority ASC', 'filter' => array('active' => 1, 'code' => $e->getCode()), 'filterin' => array('exception_group_id' => $configurationArray['exc_group_id'])));
                        if ($exceptionMessage instanceof erLhcoreClassModelGenericBotExceptionMessage && $exceptionMessage->message != '') {
                            $message = erLhcoreClassGenericBotWorkflow::translateMessage($exceptionMessage->message, array('chat' => $chat));
                        }
                    }
                }
                
                if ($reprocess) {
                    $metaError['meta_error']['message'] = $message;
                    $metaError['meta_error']['content'] = $e->getContent();
                } else {
                    self::sendAsBot($chat, $message, $e->getContent());
                }
            } else {
                self::sendAsBot($chat, $e->getMessage());
            }

            if ($reprocess == true) {
                $message = erLhcoreClassGenericBotActionCollectable::processStep($chat, $workflow->collected_data_array['current_step'], $metaError);

                if ($message instanceof erLhcoreClassModelmsg) {
                    self::setLastMessageId($chat, $message->id);
                }
            }

        }
    }

    /**
     * Evaluate trigger condition expression with support for logical operators and parentheses
     * 
     * @param string $conditionExpression The condition expression to evaluate (e.g., "is_vip && (-is_private_ip || -is_uk)")
     * @param object $chat The chat object
     * @param array $params Parameters array that may contain replace_array
     * @return bool True if condition is met, false otherwise
     */
    public static function evaluateTriggerCondition($conditionExpression, $chat, $params = array())
    {
        // Helper function to evaluate a single condition identifier
        $evaluateCondition = function($identifier) use ($chat, $params) {
            $identifier = trim($identifier);
            $negative = str_starts_with($identifier, '-');
            $conditionId = ltrim($identifier, '-');
            $conditionId = trim($conditionId);
            
            $conditionsToValidate = \LiveHelperChat\Models\Bot\Condition::getList(['filter' => ['identifier' => $conditionId]]);
            
            if (empty($conditionsToValidate)) {
                // If condition doesn't exist, return false for safety
                return false;
            }
            
            $conditionValid = false;
            foreach ($conditionsToValidate as $conditionToValidate) {
                $conditionValid = $conditionToValidate->isValid(['chat' => $chat, 'replace_array' => ($params['args']['replace_array'] ?? [])]);
            }
            
            return $negative ? !$conditionValid : $conditionValid;
        };
        
        // Recursively evaluate expression with support for &&, ||, and parentheses
        $evaluateExpression = function($expr) use ($evaluateCondition, &$evaluateExpression) {
            $expr = trim($expr);
            
            // Handle parentheses first (recursively for first level)
            while (preg_match('/\(([^()]+)\)/', $expr, $matches)) {
                $innerResult = $evaluateExpression($matches[1]);
                // Replace parenthesized expression with placeholder
                $placeholder = $innerResult ? '__TRUE__' : '__FALSE__';
                $expr = str_replace($matches[0], $placeholder, $expr);
            }
            
            // Split by || (OR has lower precedence)
            $orParts = preg_split('/\s*\|\|\s*/', $expr);
            
            foreach ($orParts as $orPart) {
                // Split by && (AND has higher precedence)
                $andParts = preg_split('/\s*&&\s*/', $orPart);
                $andResult = true;
                
                foreach ($andParts as $andPart) {
                    $andPart = trim($andPart);
                    
                    // Check if it's a placeholder from parentheses evaluation
                    if ($andPart === '__TRUE__') {
                        $partResult = true;
                    } elseif ($andPart === '__FALSE__') {
                        $partResult = false;
                    } else {
                        $partResult = $evaluateCondition($andPart);
                    }
                    
                    if (!$partResult) {
                        $andResult = false;
                        break;
                    }
                }
                
                if ($andResult) {
                    return true; // At least one OR branch is true
                }
            }
            
            return false; // All OR branches are false
        };
        
        return $evaluateExpression($conditionExpression);
    }

    public static function logAudit($chat, $forceLog = false)
    {
        static $logEnabled = null;

        if (!($chat->id > 0) || empty(self::$triggerNameDebug)) {
            return;
        }

        if ($logEnabled === null) {
            $logEnabled = str_contains((string)$chat->chat_variables,'"gbot_debug":1');
        }

        if ($logEnabled == false && $forceLog === false) {
            return;
        }

        erLhcoreClassLog::write(json_encode(erLhcoreClassGenericBotWorkflow::$triggerNameDebug,JSON_PRETTY_PRINT),
            ezcLog::SUCCESS_AUDIT,
            array(
                'source' => 'lhc',
                'category' => self::$auditCategory,
                'line' => 0,
                'file' => 'worker-'. (erLhcoreClassSystem::instance()->backgroundMode == true ? 'background' : 'web') .'.php',
                'object_id' => $chat->id
            )
        );

        self::$triggerNameDebug = [];

    }

    public static function processTrigger($chat, $trigger, $setLastMessageId = false, $params = array())
    {
        static $recursion_counter = 0;

        $recursion_counter++;

        // Limit calls only for web calls
        if (($recursion_counter > 50 && erLhcoreClassSystem::instance()->backgroundMode === false) || $recursion_counter > 100000) {
            throw new Exception('To many calls to process trigger! C_ID [' . $chat->id . '] T_ID [' . $trigger->id  . ']');
        }

        // Delete pending event if same even is executing already
        if ($chat->id > 0 && $trigger->id > 0) {
            $db = ezcDbInstance::get();
            $stmt = $db->prepare('SELECT `id` FROM `lh_generic_bot_pending_event` WHERE `chat_id` = :chat_id AND `trigger_id` = :trigger_id');
            $stmt->bindValue(':chat_id', $chat->id,PDO::PARAM_INT);
            $stmt->bindValue(':trigger_id', $trigger->id,PDO::PARAM_INT);
            $stmt->execute();
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (!empty($ids)) {
                $stmt = $db->prepare('DELETE FROM `lh_generic_bot_pending_event` WHERE `id` IN (' . implode(',', $ids) . ')');
                $stmt->execute();
            }
        }

        self::$triggerName[] = $trigger->name;

        $message = null;
        foreach ($trigger->actions_front as $action) {

            $forceContinue = false;

            if (isset($params['trigger_action_id']) && !empty($params['trigger_action_id'])) {
                if (isset($action['_id']) && $params['trigger_action_id'] == $action['_id']) {
                    $forceContinue = true;
                } else {
                    // Ignore all other triggers except the one
                    continue;
                }
            }

            // Response needs to be skipped
            if ($forceContinue == false && isset($action['skip_resp']) && $action['skip_resp'] == true) {
                continue;
            }

            // Check does conditions match
            if (!empty($action['content']['trigger_condition'])) {
                if (!self::evaluateTriggerCondition($action['content']['trigger_condition'], $chat, $params)) {
                    continue;
                }
            }

            self::$triggerNameDebug[] = $trigger->name . ' [Trigger ID - ' . $trigger->id . '] ' . ucfirst($action['type']) . (isset($action['_id']) ?  ' [Action ID - ' . $action['_id'] . ']' : '[Action ID - N/A]');

            $messageNew = call_user_func_array("erLhcoreClassGenericBotAction" . ucfirst($action['type']).'::process',array($chat, $action, $trigger, (isset($params['args']) ? $params['args'] : array())));

            self::logAudit($chat);

            if ($messageNew instanceof erLhcoreClassModelmsg) {

                $message = $messageNew;

                if ($messageNew->id > 0 && $messageNew->id > $chat->last_msg_id) {
                    $chat->last_msg_id = $messageNew->id;
                }

            } elseif (is_array($messageNew) && isset($messageNew['status']) && ($messageNew['status'] == 'stop' || $messageNew['status'] == 'continue' || $messageNew['status'] == 'continue_all')) {

                $continue = false;
                if (isset($messageNew['trigger_id']) && is_numeric($messageNew['trigger_id'])) {
                    $trigger = erLhcoreClassModelGenericBotTrigger::fetch($messageNew['trigger_id']);

                    // Pass custom arguments if any
                    if (isset($messageNew['validation_args']) && !empty($messageNew['validation_args'])) {
                        if (isset($params['args']['validation_args'])) {
                            $params['args']['validation_args'] = array_merge($params['args']['validation_args'],$messageNew['validation_args']);
                        } else {
                            $params['args']['validation_args'] = $messageNew['validation_args'];
                        }
                    }

                    if (isset($messageNew['replace_array'])) {
                        $params['args']['replace_array'] = $messageNew['replace_array'];
                    }
                    
                    if (isset($messageNew['meta_msg'])) {
                        $params['args']['meta_msg'] = $messageNew['meta_msg'];
                    }

                    if (isset($messageNew['trigger_action_id']) && !empty($messageNew['trigger_action_id'])) {
                        $params['trigger_action_id'] = $messageNew['trigger_action_id'];
                    }

                    if (!isset($params['args'])) {
                        $params['args'] = [];
                    }

                    $response = self::processTrigger($chat, $trigger, $setLastMessageId, $params);

                    if ($messageNew['status'] == 'continue_all' || (is_array($response) && isset($response['status']) && $response['status'] == 'stop' && $messageNew['status'] == 'continue')) {
                        $continue = true;
                    } else {
                        return array(
                            'status' => 'stop',
                            'response' => $response
                        );
                    }

                } elseif (isset($messageNew['response']) && $messageNew['response'] instanceof erLhcoreClassModelmsg) {
                    $message = $messageNew['response'];

                    if ($message->id > 0 && $message->id > $chat->last_msg_id) {
                        $chat->last_msg_id = $message->id;
                    }

                } elseif (isset($messageNew['ignore_trigger']) && $messageNew['ignore_trigger'] == true) {
                    return array(
                        'status' => 'stop',
                        'ignore_trigger' => true
                    );
                }

                if ($continue == false) {
                    return $messageNew;
                    break;
                }
            }
        }

        if (isset($message) && $message instanceof erLhcoreClassModelmsg && $message->id > 0) {
            if ($setLastMessageId === true) {
                self::setLastMessageId($chat, $message->id, true, (isset($params['args']) ? $params['args'] : []));
            } elseif (isset($params['set_last_msg_id']) && $params['set_last_msg_id'] === true) {
                // Webhooks in the background will update last_msg_id if it's older than present.
                // Required for operators to refresh result
                $db = ezcDbInstance::get();
                $stmt = $db->prepare("UPDATE `lh_chat` SET `last_msg_id` = :last_msg_id WHERE `id` = :id AND `last_msg_id` < :last_msg_id_2");
                $chat->last_msg_id = max($message->id, $chat->last_msg_id);
                $stmt->bindValue(':id',$chat->id,PDO::PARAM_INT);
                $stmt->bindValue(':last_msg_id',$message->id,PDO::PARAM_INT);
                $stmt->bindValue(':last_msg_id_2',$message->id,PDO::PARAM_INT);
                $stmt->execute();
            }
        }

        return $message;
    }

    public static function processTriggerPreview($chat, $trigger, $params = array())
    {
        $messages = array();
        foreach ($trigger->actions_front as $action) {
            $messageNew = call_user_func_array("erLhcoreClassGenericBotAction" . ucfirst($action['type']).'::process',array($chat, $action, $trigger, (isset($params['args']) ? $params['args'] : array())));

            if ($messageNew instanceof erLhcoreClassModelmsg) {
                $messages[] = $messageNew;
            } elseif (is_array($messageNew) && isset($messageNew['status']) && ($messageNew['status'] == 'stop' || $messageNew['status'] == 'continue' || $messageNew['status'] == 'continue_all')) {

                $continue = false;

                if (isset($messageNew['trigger_id']) && is_numeric($messageNew['trigger_id'])) {
                    $trigger = erLhcoreClassModelGenericBotTrigger::fetch($messageNew['trigger_id']);

                    // Pass custom arguments if any
                    if (isset($messageNew['validation_args']) && !empty($messageNew['validation_args'])) {
                        if (isset($params['args']['validation_args'])) {
                            $params['args']['validation_args'] = array_merge($params['args']['validation_args'],$messageNew['validation_args']);
                        } else {
                            $params['args']['validation_args'] = $messageNew['validation_args'];
                        }
                    }

                    if (isset($messageNew['replace_array'])) {
                        $params['args']['replace_array'] = $messageNew['replace_array'];
                    }

                    if (isset($messageNew['meta_msg'])) {
                        $params['args']['meta_msg'] = $messageNew['meta_msg'];
                    }

                    if (isset($messageNew['trigger_action_id']) && !empty($messageNew['trigger_action_id'])) {
                        $params['trigger_action_id'] = $messageNew['trigger_action_id'];
                    }

                    $response = self::processTriggerPreview($chat, $trigger, array('args' => array('presentation' => true, 'do_not_save' => true)));

                    if (isset($response[0])) {
                        $response[0]->id = $trigger->id;
                    }

                    return $response;
                }

            } else if (is_array($messageNew)) {
                $messages = array_merge($messages, $messageNew);
            }
        }

        return $messages;
    }

    public static function getClickName($metaData, $payload, $returnAll = false, $paramsExecution = array())
    {
        if (isset($metaData['content']['quick_replies'])) {
            foreach ($metaData['content']['quick_replies'] as $reply) {
                if ($reply['content']['payload'] == $payload && (!isset($paramsExecution['payload_hash']) || $paramsExecution['payload_hash'] == '' || str_starts_with(md5($reply['content']['name']), $paramsExecution['payload_hash']))) {
                    return $returnAll == false ? $reply['content']['name'] : $reply['content'];
                }
            }
        } elseif (isset($metaData['content']['buttons_generic'])) {
            foreach ($metaData['content']['buttons_generic'] as $reply) {
                if ($reply['content']['payload'] == $payload && (!isset($paramsExecution['payload_hash']) || $paramsExecution['payload_hash'] == '' || str_starts_with(md5($reply['content']['name']), $paramsExecution['payload_hash']))) {
                    return $returnAll == false ? $reply['content']['name'] : $reply['content'];
                }
            }
        } elseif (isset($metaData['content']['list']['items'])) {

            foreach ($metaData['content']['list']['items'] as $item) {
                if (isset($item['buttons'])){
                    foreach ($item['buttons'] as $reply){
                        if ($reply['content']['payload'] == $payload && (!isset($paramsExecution['payload_hash']) || $paramsExecution['payload_hash'] == '' || str_starts_with(md5($reply['content']['name']), $paramsExecution['payload_hash']))) {
                            return $returnAll == false ? $reply['content']['name'] : $reply['content'];
                        }
                    }
                }
            }

            if (isset($metaData['content']['list']['list_quick_replies'])) {
                foreach ($metaData['content']['list']['list_quick_replies'] as $item) {
                    if ($item['content']['payload'] == $payload && (!isset($paramsExecution['payload_hash']) || $paramsExecution['payload_hash'] == '' || str_starts_with(md5($item['content']['name']), $paramsExecution['payload_hash']))) {
                        return $returnAll == false ? $item['content']['name'] : $item['content'];
                    }
                }
            }

        } elseif (isset($metaData['content']['generic']['items'])) {
            foreach ($metaData['content']['generic']['items'] as $item) {
                if (isset($item['buttons'])) {
                    foreach ($item['buttons'] as $reply) {
                        if ($reply['content']['payload'] == $payload && (!isset($paramsExecution['payload_hash']) || $paramsExecution['payload_hash'] == '' || str_starts_with(md5($reply['content']['name']), $paramsExecution['payload_hash']))) {
                            return $returnAll == false ? $reply['content']['name'] : $reply['content'];
                        }
                    }
                }
            }
        }
    }

    /**
     * Compares a stored button/option value with a visitor supplied one.
     *
     * Visitor values come from JSON, so never compare them with `==`: JSON `true` loosely equals any
     * non empty string and numeric strings are compared as numbers (`"0e1..." == "0"`), which matters
     * for md5 prefixes. Both values must be strings or numbers and are compared as strings.
     *
     * @param mixed $known stored value
     * @param mixed $user visitor supplied value
     * @return bool
     */
    public static function isSameClickValue($known, $user)
    {
        if (!is_scalar($known) || !is_scalar($user) || is_bool($known) || is_bool($user)) {
            return false;
        }

        return (string)$known === (string)$user;
    }

    public static function getClickPayload($metaData, $payload, $paramsExecution = array())
    {
        if (isset($metaData['content']['quick_replies'])) {
            foreach ($metaData['content']['quick_replies'] as $reply) {
                if ((self::isSameClickValue(substr(md5($reply['content']['payload']),0,16), $payload) || $reply['content']['payload'] === $payload) && self::isSameClickValue(substr(md5($reply['content']['name']),0,16), $paramsExecution['payload_hash'])) {
                    return $reply['content']['payload'];
                }
            }
        } elseif (isset($metaData['content']['buttons_generic'])) {
            foreach ($metaData['content']['buttons_generic'] as $reply) {
                if ((self::isSameClickValue(substr(md5($reply['content']['payload']),0,16), $payload) || $reply['content']['payload'] === $payload) && self::isSameClickValue(substr(md5($reply['content']['name']),0,16), $paramsExecution['payload_hash'])) {
                    return $reply['content']['payload'];
                }
            }
        } elseif (isset($metaData['content']['list']['items'])) {
            foreach ($metaData['content']['list']['items'] as $item) {
                if (isset($item['buttons'])){
                    foreach ($item['buttons'] as $reply){
                        if ((self::isSameClickValue(substr(md5($reply['content']['payload']),0,16), $payload) || $reply['content']['payload'] === $payload) && self::isSameClickValue(substr(md5($reply['content']['name']),0,16), $paramsExecution['payload_hash'])) {
                            return $reply['content']['payload'];
                        }
                    }
                }
            }
            if (isset($metaData['content']['list']['list_quick_replies'])) {
                foreach ($metaData['content']['list']['list_quick_replies'] as $item) {
                    if ((self::isSameClickValue(substr(md5($item['content']['payload']),0,16), $payload) || $item['content']['payload'] === $payload) && self::isSameClickValue(substr(md5($item['content']['name']),0,16), $paramsExecution['payload_hash'])) {
                        return $item['content']['payload'];
                    }
                }
            }
        } elseif (isset($metaData['content']['generic']['items'])) {
            foreach ($metaData['content']['generic']['items'] as $item) {
                if (isset($item['buttons'])) {
                    foreach ($item['buttons'] as $reply) {
                        if ((self::isSameClickValue(substr(md5($reply['content']['payload']),0,16), $payload) || $reply['content']['payload'] === $payload) && self::isSameClickValue(substr(md5($reply['content']['name']),0,16), $paramsExecution['payload_hash'])) {
                            return $reply['content']['payload'];
                        }
                    }
                }
            }
        }

        return null;
    }

    public static function processStepEdit($chat, $messageContext, $payload, $params = array())
    {
        if (isset($chat->gbot_id)) {

            // Try to find current workflow first
            $workflow = erLhcoreClassModelGenericBotChatWorkflow::findOne(array('filterin' => array('status' => array(0,1)), 'filter' => array('chat_id' => $chat->id)));
            if ($workflow instanceof erLhcoreClassModelGenericBotChatWorkflow) {

                $db = ezcDbInstance::get();

                try {

                    $db->beginTransaction();

                    $chat->syncAndLock();

                    $message = self::sendAsUser($chat, 'Edit - ' . '"'.$workflow->collected_data_array['steps'][$payload]['content']['name'] . '"');
                    self::setLastMessageId($chat, $message->id);

                    $workflow->collected_data_array['current_step'] = $workflow->collected_data_array['steps'][$payload];
                    $workflow->collected_data_array['step'] = $payload;
                    $workflow->collected_data_array['current_step']['content']['collectable_options']['go_to_summary'] = true;

                    erLhcoreClassGenericBotActionCollectable::processStep($chat, $workflow->collected_data_array['current_step']);

                    $workflow->collected_data = json_encode($workflow->collected_data_array);
                    $workflow->status = erLhcoreClassModelGenericBotChatWorkflow::STATUS_STARTED;
                    $workflow->saveThis();

                    $db->commit();

                } catch (Exception $e) {
                    $db->rollback();
                    throw $e;
                }
            }
        }
    }

    public static function processManualTrigger($chat, $payload) {
        if (isset($chat->gbot_id)) {
            $db = ezcDbInstance::get();
            try {

                $db->beginTransaction();

                $chat->syncAndLock();
                $trigger = erLhcoreClassModelGenericBotTrigger::fetch($payload);

                if (!($trigger instanceof erLhcoreClassModelGenericBotTrigger) || $trigger->as_argument != 1) {
                    throw new Exception('Trigger can not be passed as argument.');
                }

                $messageTrigger = self::processTrigger($chat, $trigger);

                if ($messageTrigger instanceof erLhcoreClassModelmsg) {
                    $message = $messageTrigger;
                }

                if (isset($message) && $message instanceof erLhcoreClassModelmsg) {
                    self::setLastMessageId($chat, $message->id);
                } else {
                    if (erConfigClassLhConfig::getInstance()->getSetting('site', 'debug_output') == true) {
                        self::sendAsBot($chat, erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat', 'Button action could not be found!'));
                    }
                }

                $db->commit();

            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
        }
    }

    public static function processTriggerClick($chat, $messageContext, $payload, $params = array()) {
        if (isset($chat->gbot_id)) {

            $db = ezcDbInstance::get();

            try {

                $db->beginTransaction();

                $chat->syncAndLock();

                $continueExecution = true;

                $payloadParams = explode('__',$payload);
                $payloadHash = isset($payloadParams[1]) ? $payloadParams[1] : null;
                $payload = self::getClickPayload($messageContext->meta_msg_array, $payloadParams[0], array('payload_hash' => $payloadHash));

                // Try to find current workflow first
                $workflow = erLhcoreClassModelGenericBotChatWorkflow::findOne(array('filterin' => array('status' => array(0,1)), 'filter' => array('chat_id' => $chat->id)));
                if ($workflow instanceof erLhcoreClassModelGenericBotChatWorkflow) {
                    self::processWorkflow($workflow, $chat, array('payload' => $payload));
                    $continueExecution = false;
                }

                if ($continueExecution == true)
                {

                    $messageClickData = self::getClickName($messageContext->meta_msg_array, $payload, true, array('payload_hash' => $payloadHash));

                    // Store click history
                    $messageContext->meta_msg_array['ch'] = $messageContext->meta_msg_array['ch'] ?? array();
                    $messageContext->meta_msg_array['ch'][] = $payloadHash;
                    $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                    $messageContext->updateThis(['update' => ['meta_msg']]);

                    $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_trigger_click', array(
                        'chat' => & $chat,
                        'msg' => $messageContext,
                        'payload' => $payload,
                        'payload_hash' => $payloadHash,
                        'button_payload' => $messageClickData
                    ));

                    $last_msg_id = $chat->last_msg_id;

                    if ($handler !== false) {
                        $trigger = $handler['trigger'];
                    } else {
                        $trigger = erLhcoreClassModelGenericBotTrigger::fetch($payload);

                        if (!($trigger instanceof erLhcoreClassModelGenericBotTrigger)){
                            self::sendAsBot($chat,erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Trigger could not be found!'));
                            $continueExecution = false;
                        }
                    }

                    if ($continueExecution == true)
                    {
                        $messageClick = '';

                        if (isset($messageClickData['name'])) {

                            $messageClick = $messageClickData['name'];

                            if (isset($messageClickData['as_variable']) && $messageClickData['as_variable'] == true) {
                                $chatAdditionalData = $chat->chat_variables_array;

                                if (isset($messageClickData['store_name']) && $messageClickData['store_name'] != '') {
                                    $hasStoreValue = false;
                                    if (isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') {
                                        $chatAdditionalData[$messageClickData['store_name']] = $messageClickData['store_value'];
                                        $hasStoreValue = true;
                                    } elseif (isset($chatAdditionalData[$messageClickData['store_name']])) {
                                        unset($chatAdditionalData[$messageClickData['store_name']]);
                                        $hasStoreValue = true;
                                    }

                                    if ($hasStoreValue == true) {
                                        $chat->chat_variables_array = $chatAdditionalData;
                                        $chat->chat_variables = json_encode($chatAdditionalData);
                                        $chat->updateThis(array('update' => array('chat_variables')));
                                    }
                                }

                            } else {
                                $chatAdditionalData = $chat->additional_data_array;

                                $updateAdditionalData = false;
                                if (isset($messageClickData['store_name']) && $messageClickData['store_name'] != '') {
                                    foreach ($chatAdditionalData as $dataItemIndex => $dataItem) {
                                        if ($dataItem['identifier'] == $messageClickData['store_name']) {
                                            $chatAdditionalData[$dataItemIndex]['value'] = (isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') ?  $messageClickData['store_value'] : $messageClick;
                                            $updateAdditionalData = true;
                                            break;
                                        }
                                    }

                                    if ($updateAdditionalData == false) {
                                        $chatAdditionalData[] = array(
                                            'identifier' => $messageClickData['store_name'],
                                            'key' => $messageClickData['store_name'],
                                            'value' => ((isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') ?  $messageClickData['store_value'] : $messageClick),
                                        );
                                    }

                                    $chat->additional_data_array = $chatAdditionalData;
                                    $chat->additional_data = json_encode($chatAdditionalData);
                                    $chat->updateThis(array('update' => array('additional_data')));
                                }
                            }
                        }

                        $messageUser = null;

                        if (!empty($messageClick)) {
                            if ((isset($params['processed']) && $params['processed'] == true) || !isset($params['processed'])){
                                $messageContext->meta_msg_array['processed'] = true;
                            }
                            $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                            $messageContext->saveThis();

                            if (!isset($messageClickData['no_name']) || $messageClickData['no_name'] === false) {
                                $messageUser = $message = self::sendAsUser($chat, $messageClick, ['meta_msg_meta' => (isset($params['meta_msg_meta']) ? $params['meta_msg_meta'] : [])]);
                                $chat->last_user_msg_time = $message->time;
                                $chat->last_msg_id = $message->id;
                                $chat->updateThis(['update' => ['last_user_msg_time','last_msg_id']]);
                            }
                        }

                        $argsTrigger =  array('msg' => $messageClick, 'chat' => $chat);

                        if (isset($messageClickData['render_args'])) {
                            $argsTrigger['arg_1'] = $messageClickData['render_args'];
                        }

                        $messageTrigger = self::processTrigger($chat, $trigger, true, array('args' => $argsTrigger));

                        if ($messageTrigger instanceof erLhcoreClassModelmsg) {
                            $chat->last_msg_id = $messageTrigger->id;
                            $chat->updateThis(['update' => ['last_msg_id']]);
                        }

                        if (!($messageTrigger instanceof erLhcoreClassModelmsg) && erConfigClassLhConfig::getInstance()->getSetting( 'site', 'debug_output' ) == true) {
                            self::sendAsBot($chat,erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Button action could not be found!'));
                        }
                    }
                }

                $db->commit();

                if ($continueExecution == true) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_trigger_click_processed', array(
                        'chat' => & $chat,
                        'msg' => $messageContext,
                        'msg_user' => $messageUser,
                        'last_msg_id' => $last_msg_id,
                        'payload' => $payload,
                        'payload_hash' => $payloadHash,
                        'button_payload' => $messageClickData
                    ));
                }

            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
        }
    }

    public static function processButtonClick($chat, $messageContext, $payload, $params = array()) {

        if (isset($chat->gbot_id)) {

            $db = ezcDbInstance::get();

            try {

                $db->beginTransaction();

                $chat->syncAndLock();

                $payloadParams = explode('__',$payload);
                $payloadHash = isset($payloadParams[1]) ? $payloadParams[1] : null;
                $payload = self::getClickPayload($messageContext->meta_msg_array, $payloadParams[0], array('payload_hash' => $payloadHash));

                if ($payload === null) {
                    throw new Exception('Payload could not be determined!');
                }

                $continueExecution = true;
                
                // Try to find current callback handler just
                $chatEvent = erLhcoreClassModelGenericBotChatEvent::findOne(array('filter' => array('chat_id' => $chat->id)));
                if ($chatEvent instanceof erLhcoreClassModelGenericBotChatEvent) {
                    self::$currentEvent = $chatEvent;
                    self::processEvent($chatEvent, $chat, array('payload' => $payload));
                    $continueExecution = false;
                }

                if ($continueExecution == true) {
                    // Try to find current workflow first
                    $workflow = erLhcoreClassModelGenericBotChatWorkflow::findOne(array('filterin' => array('status' => array(0, 1)), 'filter' => array('chat_id' => $chat->id)));
                    if ($workflow instanceof erLhcoreClassModelGenericBotChatWorkflow) {
                        self::processWorkflow($workflow, $chat, array('payload' => $payload));
                        $continueExecution = false;
                    }

                    if ($continueExecution == true)
                    {
                        $messageClickData = self::getClickName($messageContext->meta_msg_array, $payload, true, array('payload_hash' => $payloadHash));

                        // Store click history
                        $messageContext->meta_msg_array['ch'] = $messageContext->meta_msg_array['ch'] ?? array();
                        $messageContext->meta_msg_array['ch'][] = $payloadHash;
                        $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                        $messageContext->updateThis(['update' => ['meta_msg']]);

                        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_click', array(
                            'chat' => & $chat,
                            'msg' => $messageContext,
                            'payload' => $payload,
                            'payload_hash' => $payloadHash,
                            'button_payload' => $messageClickData
                        ));

                        if ($handler !== false) {
                            $event = $handler['event'];
                        } else {
                            $event = self::findEvent($payload, $chat->gbot_id, 1, array(), array('dep_id' => $chat->dep_id));
                        }

                        $messageClick = '';

                        if (isset($messageClickData['name'])) {

                            $messageClick = $messageClickData['name'];

                            if (isset($messageClickData['as_variable']) && $messageClickData['as_variable'] == true) {
                                $chatAdditionalData = $chat->chat_variables_array;

                                if (isset($messageClickData['store_name']) && $messageClickData['store_name'] != '') {
                                    $hasStoreValue = false;
                                    if (isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') {
                                        $chatAdditionalData[$messageClickData['store_name']] = $messageClickData['store_value'];
                                        $hasStoreValue = true;
                                    } elseif (isset($chatAdditionalData[$messageClickData['store_name']])) {
                                        unset($chatAdditionalData[$messageClickData['store_name']]);
                                        $hasStoreValue = true;
                                    }

                                    if ($hasStoreValue == true) {
                                        $chat->chat_variables_array = $chatAdditionalData;
                                        $chat->chat_variables = json_encode($chatAdditionalData);
                                        $chat->updateThis(array('update' => array('chat_variables')));
                                    }
                                }

                            } else {

                                $chatAdditionalData = $chat->additional_data_array;

                                $updateAdditionalData = false;
                                if (isset($messageClickData['store_name']) && $messageClickData['store_name'] != '') {
                                    foreach ($chatAdditionalData as $dataItemIndex => $dataItem) {
                                        if ($dataItem['identifier'] == $messageClickData['store_name']) {
                                            $chatAdditionalData[$dataItemIndex]['value'] = (isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') ? $messageClickData['store_value'] : $messageClick;
                                            $updateAdditionalData = true;
                                            break;
                                        }
                                    }

                                    if ($updateAdditionalData == false) {
                                        $chatAdditionalData[] = array(
                                            'identifier' => $messageClickData['store_name'],
                                            'key' => $messageClickData['store_name'],
                                            'value' => ((isset($messageClickData['store_value']) && $messageClickData['store_value'] != '') ? $messageClickData['store_value'] : $messageClick),
                                        );
                                    }

                                    $chat->additional_data_array = $chatAdditionalData;
                                    $chat->additional_data = json_encode($chatAdditionalData);
                                    $chat->updateThis(array('update' => array('additional_data')));
                                }
                            }

                        }

                        if (!empty($messageClick)) {
                            if ((isset($params['processed']) && $params['processed'] == true) || !isset($params['processed'])) {
                                $messageContext->meta_msg_array['processed'] = true;
                            }
                            $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                            $messageContext->saveThis();
                            
                            if (!isset($messageClickData['no_name']) || $messageClickData['no_name'] === false) {
                                $message = self::sendAsUser($chat, $messageClick, ['meta_msg_meta' => (isset($params['meta_msg_meta']) ? $params['meta_msg_meta'] : [])]);
                            }
                        }

                        if ($event instanceof erLhcoreClassModelGenericBotTriggerEvent) {
                            $message = self::processTrigger($chat, $event->trigger);
                        } else {

                            // Send default message for unknown button click
                            $bot = erLhcoreClassModelGenericBotBot::fetch($chat->gbot_id);

                            $trigger = erLhcoreClassModelGenericBotTrigger::findOne(array('filterin' => array('bot_id' => $bot->getBotIds()), 'filter' => array('default_unknown_btn' => 1)));

                            if ($trigger instanceof erLhcoreClassModelGenericBotTrigger) {
                                erLhcoreClassGenericBotWorkflow::processTrigger($chat, $trigger, true, array('args' => array('msg_text' => $payload)));
                            }
                        }

                        if (isset($message) && $message instanceof erLhcoreClassModelmsg) {
                            self::setLastMessageId($chat, $message->id);
                        } else {
                            if (erConfigClassLhConfig::getInstance()->getSetting('site', 'debug_output') == true) {
                                //self::sendAsBot($chat, erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat', 'Button action could not be found!'));
                            }
                        }
                    }
                }

                $db->commit();

                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_get_click_async', array(
                    'chat' => & $chat,
                    'msg' => $messageContext,
                    'payload' => $payload,
                ));

            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
        }
    }

    public static function processValueClick($chat, $messageContext, $payload, $params = array())
    {
        $db = ezcDbInstance::get();

        try {

            $db->beginTransaction();

            $chat->syncAndLock();

            // Try to find current workflow first
            $workflow = erLhcoreClassModelGenericBotChatWorkflow::findOne(array('filterin' => array('status' => array(0,1)), 'filter' => array('chat_id' => $chat->id)));
            
            if ($workflow instanceof erLhcoreClassModelGenericBotChatWorkflow) {                
                self::processWorkflow($workflow, $chat, array('payload' => $payload));                
            } else {
                $messageClick = null;
                $dropdown = isset($messageContext->meta_msg_array['content']['dropdown']) ? $messageContext->meta_msg_array['content']['dropdown'] : null;

                // Function name comes from the message, call it only if we have signed it
                if (isset($dropdown['verify_hash'], $dropdown['provider_dropdown']) && md5(json_encode([$dropdown['provider_arguments'] ?? null, $dropdown['provider_dropdown']]) . erConfigClassLhConfig::getInstance()->getSetting( 'site', 'secrethash' )) === $dropdown['verify_hash']) {
                    $messageClick = self::getValueName($messageContext->meta_msg_array, $payload);
                }

                if (!empty($messageClick)) {
                    if ((isset($params['processed']) && $params['processed'] == true) || !isset($params['processed'])){
                        $messageContext->meta_msg_array['processed'] = true;
                    }
                    $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                    $messageContext->saveThis();
                    self::sendAsUser($chat, $messageClick);
                }
            }

            $db->commit();

        } catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * Calls a function named in the metadata. Caller has to verify signature of the metadata coming from a message.
     */
    public static function getValueName($metaData, $payload)
    {
        if (isset($metaData['content']['dropdown'])) {
            $options = call_user_func_array($metaData['content']['dropdown']['provider_dropdown'], array());
            foreach ($options as $option) {
                if (self::isSameClickValue($option->{$metaData['content']['dropdown']['provider_id']}, $payload)) {
                    return $option->{$metaData['content']['dropdown']['provider_name']};
                }
            }
        }
    }
    /**
     * @desc generic update actions
     *
     * @param $chat
     * @param $messageContext
     * @param $payload
     */
    public static function processUpdateClick($chat, $messageContext, $payload)
    {
        if (isset($chat->gbot_id)) {

            if (is_callable('erLhcoreClassGenericBotUpdateActions::' . $payload . 'Action')){

                $messageClick = self::getClickName($messageContext->meta_msg_array, $payload, true);

                if (!empty($messageClick)) {
                    self::sendAsUser($chat, $messageClick['name']);
                }

                $message = call_user_func_array("erLhcoreClassGenericBotUpdateActions::" . $payload . 'Action', array($chat, $messageClick));

                $messageContext->meta_msg_array['processed'] = true;
                $messageContext->meta_msg = json_encode($messageContext->meta_msg_array);
                $messageContext->saveThis();

                if (isset($message) && $message instanceof erLhcoreClassModelmsg) {
                    self::setLastMessageId($chat, $message->id);
                }

            } else {
                self::sendAsBot($chat,erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Update actions could not be found!'));
            }
        }
    }

    /**
     * {rnumber_10}, {rnumber_5_10} and {random_5}. The same placeholder has the same value in the whole text.
     */
    private static function replaceRandomValues($message)
    {
        if (strpos($message, '{rnumber_') !== false) {
            $matchesCycle = array();
            preg_match_all('/{rnumber_([0-9]+)(?:_([0-9]+))?}/is', $message, $matchesCycle);
            if (isset($matchesCycle[0]) && is_array($matchesCycle[0])) {
                foreach ($matchesCycle[0] as $foreachCounter => $foreachCycle) {
                    $min = isset($matchesCycle[2][$foreachCounter]) && !empty($matchesCycle[2][$foreachCounter]) ? (int)$matchesCycle[1][$foreachCounter] : 1;
                    $max = isset($matchesCycle[2][$foreachCounter]) && !empty($matchesCycle[2][$foreachCounter]) ? (int)$matchesCycle[2][$foreachCounter] : (int)$matchesCycle[1][$foreachCounter];
                    $randomNumber = mt_rand($min, $max);
                    $message = str_replace($foreachCycle, $randomNumber, $message);
                }
            }
        }

        if (strpos($message,'{random_') !== false) {
            $matchesCycle = array();
            preg_match_all('/{random_([0-9]+)}/is', $message, $matchesCycle);
            if (isset($matchesCycle[0]) && is_array($matchesCycle[0])) {
                foreach ($matchesCycle[0] as $foreachCounter => $foreachCycle) {
                    $lengthRandom = $matchesCycle[1][$foreachCounter];
                    $message = str_replace($foreachCycle, erLhcoreClassChat::generateHash($lengthRandom), $message);
                }
            }
        }

        return $message;
    }

    /**
     * Hides braces of an inserted value, so it can't be parsed as a placeholder. Used only by translateMetaMessage()
     */
    private static function maskInsertedValue($value, $params)
    {
        return isset($params['brace_mask']) && is_string($value) ? str_replace('{', $params['brace_mask'], $value) : $value;
    }

    /**
     * Replaces placeholders in the meta_msg JSON.
     *
     * Never pass meta_msg JSON to translateMessage() directly. Visitor controls inserted values (nick, e-mail,
     * additional data, variables) and could add own blocks to the message. Here placeholders are replaced in each
     * string separately and JSON is encoded after that, so inserted value always stays a text of that string.
     *
     * @param string $metaMessage JSON
     * @param array $params the same as for translateMessage()
     * @return string JSON
     */
    public static function translateMetaMessage($metaMessage, $params = array())
    {
        // Random values are replaced first, because button name and payload can have the same placeholder
        $content = array(json_decode(self::replaceRandomValues($metaMessage), true));

        // Random, so visitor can't send it. Only letters and numbers, so it does not change in __escape
        $params['brace_mask'] = 'brace' . bin2hex(random_bytes(16));

        // The only text of the metadata which is shown as HTML
        $html = empty($content[0]['content']['html']['debug']) ? ($content[0]['content']['html']['content'] ?? null) : null;

        if (is_string($html)) {
            $html = str_replace($params['brace_mask'], '{', self::translateMessage($html, array('as_html' => true) + $params));
            $content[0]['content']['html']['content'] = '';
        }

        array_walk_recursive($content, function (& $value) use ($params) {
            if (is_string($value)) {
                $value = str_replace($params['brace_mask'], '{', self::translateMessage($value, $params));
            }
        });

        if (is_string($html)) {
            $content[0]['content']['html']['content'] = $html;
        }

        return json_encode($content[0], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Stands for "{" and "[" of a visitor value while the message is translated. Random, so visitor can't send it.
     * Only letters and numbers, so it does not change in JSON or HTML.
     */
    private static $visitorMask = null;

    /**
     * Attributes of a chat which are set by an operator, bot or API. They can have HTML.
     */
    private static $trustedAttributes = array(
        'chat_variables', 'chat_variables_array', 'chat_dynamic_array', 'mail_variables', 'mail_variables_array', 'online_attr_system', 'online_attr_system_array',
        'department', 'department_name', 'department_role', 'product', 'product_name', 'theme', 'mailbox', 'mailbox_front', 'iwh', 'incoming_chat',
        'user', 'user_name', 'plain_user_name', 'n_official', 'n_off_full', 'operator_typing_user', 'operator_user', 'operator_user_string', 'operator_user_send', 'operator_message', 'operator_message_front',
        'auto_responder', 'bot', 'bot_short_name', 'invitation', 'remarks', 'notes', 'notes_intro', 'subject_ids', 'subject_ids_list', 'aicons', 'aalert', 'screenshot'
    );

    /**
     * Is {args.*} path a value which comes from the visitor
     */
    private static function isVisitorPath($path, $params)
    {
        $parts = explode('.', explode('^', $path)[0]);

        if ($parts[0] === 'item') {
            return !empty($params['visitor_item']);
        }

        if ($parts[0] === 'msg') {
            return isset($params['args']['msg']->user_id) && $params['args']['msg']->user_id == 0;
        }

        if (in_array($parts[0], array('msg_text', 'chat_file'))) {
            return true;
        }

        if (!in_array($parts[0], array('chat', 'online_user', 'ou', 'mail', 'conversation'))) {
            return false;
        }

        foreach (array_slice($parts, 1) as $part) {
            // online_attr_system___json_text
            if (in_array(explode('___', $part)[0], self::$trustedAttributes)) {
                return false;
            }

            // Deeper are keys of the visitor data, e.g. chat.referrer_params.user
            if (!in_array($part, array('online_user', 'previous_chat', 'chat'))) {
                return true;
            }
        }

        return true;
    }

    /**
     * Visitor data inside a bot message always has to stay a text
     *
     * Text of the message supports [html] and placeholders. Removing them from the value is not enough, because
     * [ht{lhc.email}ml] becomes [html] when empty e-mail is inserted. So "{" and "[" are hidden until everything is
     * replaced, see restoreVisitorValues()
     */
    private static function visitorValue($value, $params)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::visitorValue($item, $params);
            }
            return $value;
        }

        if ($value instanceof \Stringable && empty($params['as_json'])) {
            $value = (string)$value;
        }

        if (!is_string($value) || $value === '') {
            return $value;
        }

        // Columns of a reaction are separated by "|" and reactions by a new line
        if (!empty($params['as_reaction'])) {
            $value = str_replace(array("\r", "\n", '|'), ' ', $value);
        }

        if (!empty($params['as_html'])) {
            // BBCode is also parsed in HTML, back slash and back tick matters only if author has put the value in a script
            return str_replace(array('{', '}', '[', ']', '`', '\\'), array('&#123;', '&#125;', '&#91;', '&#93;', '&#96;', '&#92;'), htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        if (!empty($params['as_js'])) {
            $flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;

            // JSON made by us can be used as an object, without quotes. Other values can't, ["+alert(1)+"] is also a JSON.
            $decoded = !empty($params['json_attribute']) ? json_decode($value) : null;
            if (is_array($decoded) || is_object($decoded)) {
                return str_replace(array('`', '$'), array('\u0060', '\u0024'), json_encode($decoded, $flags));
            }

            return str_replace(array('{', '`'), array('\u007b', '\u0060'), substr(json_encode($value, $flags | JSON_HEX_QUOT), 1, -1));
        }

        if (self::$visitorMask === null) {
            self::$visitorMask = 'visitor' . bin2hex(random_bytes(16));
        }

        return str_replace(array('{', '['), array(self::$visitorMask . 'brace', self::$visitorMask . 'bracket'), $value);
    }

    /**
     * Shows "{" and "[" of visitor values again. Has to be called after the last translateMessage() of the same text,
     * if it was called with keep_visitor_mask.
     *
     * @param bool $breakTags false only if caller removes [html] tags from the message after that
     */
    public static function restoreVisitorValues($message, $breakTags = true)
    {
        if (self::$visitorMask === null || !is_string($message)) {
            return $message;
        }

        // Tag is not written by the author of the bot
        if ($breakTags === true) {
            $message = preg_replace('/' . self::$visitorMask . 'bracket(?=\/?html)/i', '[ ', $message);
        }

        return str_replace(array(self::$visitorMask . 'brace', self::$visitorMask . 'bracket'), array('{', '['), $message);
    }

    /**
     * [html] blocks are shown as HTML, so visitor data has to be escaped there
     */
    private static function translateHtmlBlocks($message, $params)
    {
        if (!is_string($message) || !empty($params['as_html']) || stripos($message, '[html]') === false) {
            return $message;
        }

        $params['as_html'] = true;
        $params['keep_visitor_mask'] = true;

        // Block expression is the same as in erLhcoreClassBBCode::make_clickable(). Blocks inside a cycle are translated with its items.
        return preg_replace_callback('/\{foreach=.*?\{\/foreach\}|(\[html\](?:[^[]++|\[(?!\/?html\])|(?1))*\[\/html\])/ims', function ($matches) use ($params) {
            return isset($matches[1]) ? self::translateMessage($matches[0], $params) : $matches[0];
        }, $message) ?? $message;
    }

    /**
     * Replaces placeholders. Visitor values always stay a text, caller has to tell where the text is used if it's not a
     * text of the message.
     *
     * @param array $params
     *  as_html - text is HTML
     *  as_js - text is JavaScript or JSON and placeholders are inside its strings
     *  as_reaction - text is a list of reactions
     *  keep_visitor_mask - text will be translated again, caller calls restoreVisitorValues() after that
     */
    public static function translateMessage($message, $params = array())
    {

        if (is_numeric($message) || is_bool($message)) {
            return $message;
        }

        if (!is_array($params)) {
            $params = array();
        }

        $keepVisitorMask = !empty($params['keep_visitor_mask']);
        $params['keep_visitor_mask'] = true;

        $messageOriginal = $message;

        $depId = 0;
        $locale = null;
        if (isset($params['chat'])) {
            $depId = $params['chat']->dep_id;
            $locale = $params['chat']->chat_locale;
        } elseif (isset($params['online_user']) && is_object($params['online_user'])) {
            $depId = $params['online_user']->dep_id;
        }

        if ($locale === null) {
            $chatLocale = erLhcoreClassChatValidator::getVisitorLocale();
            if ($chatLocale !== null) {
                $locale = $chatLocale;
            }
        }

        if (isset($params['chat'])) {
            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.replace_before_message_bot', array('msg' => & $message, 'chat' => & $params['chat']));
        }

        $message = self::translateHtmlBlocks($message, $params);

        // We have foreach cycle
        if (strpos($message,'{foreach=content_') !== false || strpos($message,'{foreach=args[') !== false ) {
            $matchesCycle = array();
            preg_match_all('/{foreach=((content_[0-9])|args\[([a-z\._]+)\])}(.*?){\/foreach}/is', $message, $matchesCycle);
            if (isset($matchesCycle[4]) && is_array($matchesCycle[4])) {
                foreach ($matchesCycle[4] as $foreachCounter => $foreachCycle) {
                    $counter = 0;
                    $output = '';
                    if (isset($params['args']['replace_array']['{' . $matchesCycle[2][$foreachCounter] . '}']) && is_array($params['args']['replace_array']['{' . $matchesCycle[2][$foreachCounter] . '}'])) {
                        $totalElements = count($params['args']['replace_array']['{' . $matchesCycle[2][$foreachCounter] . '}']);
                        foreach ($params['args']['replace_array']['{' . $matchesCycle[2][$foreachCounter] . '}'] as $foreachItem) {
                            $paramsForeach = $params;
                            $paramsForeach['args']['item'] = $foreachItem;
                            $paramsForeach['visitor_item'] = false;
                            $foreachCycleParse = $foreachCycle;
                            if ($counter > 0 && $counter < $totalElements) {
                                $foreachCycleParse = trim(str_replace(['{separator}','{/separator}'],'', $foreachCycleParse));
                            } else {
                                $foreachCycleParse = preg_replace('/\{separator\}(.*?)\{\/separator\}/ms','', $foreachCycleParse);
                            }
                            $foreachCycleParse = str_replace('{index_element}',$counter + 1,$foreachCycleParse);

                            if (strpos($foreachCycleParse,'{as_json}') !== false) {
                                $foreachCycleParse = str_replace('{as_json}','',$foreachCycleParse);
                                $paramsForeach['as_json'] = true;
                            }
                            
                            $output .= self::translateMessage($foreachCycleParse, $paramsForeach);
                            $counter++;
                        }

                    } else if (isset($matchesCycle[3][$foreachCounter]) && !empty($matchesCycle[3][$foreachCounter])){
                        if (isset($params['chat'])) {
                            $params['args']['chat'] = $params['chat'];
                        }
                        $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute($params['args'],$matchesCycle[3][$foreachCounter], '.');
                        if ($valueAttribute['found'] == true && is_array($valueAttribute['value'])) {
                            $totalElements = count($valueAttribute['value']);
                            foreach ($valueAttribute['value'] as $foreachItem) {
                                $paramsForeach = $params;
                                $paramsForeach['args']['item'] = $foreachItem;
                                $paramsForeach['visitor_item'] = self::isVisitorPath($matchesCycle[3][$foreachCounter], $params);
                                $foreachCycleParse = $foreachCycle;
                                if ($counter > 0 && $counter < $totalElements) {
                                    $foreachCycleParse = trim(str_replace(['{separator}','{/separator}'],'', $foreachCycleParse));
                                } else {
                                    $foreachCycleParse = preg_replace('/\{separator\}(.*?)\{\/separator\}/ms','', $foreachCycleParse);
                                }
                                $foreachCycleParse = str_replace('{index_element}',$counter + 1,$foreachCycleParse);

                                if (strpos($foreachCycleParse,'{as_json}') !== false) {
                                    $foreachCycleParse = str_replace('{as_json}','',$foreachCycleParse);
                                    $paramsForeach['as_json'] = true;
                                }

                                $output .= self::translateMessage($foreachCycleParse, $paramsForeach);
                                $counter++;
                            }
                        }
                    }
                    $message = str_replace($matchesCycle[0][$foreachCounter], $output, $message);
                }
            }
        }

        // {if_condition_valid__identifier}content{/if_condition_valid__identifier}
        // {if_condition_not_valid__identifier}content{/if_condition_not_valid__identifier}
        // Content is printed only if condition with given identifier is valid/not valid
        if (str_contains($message, '{if_condition_')) {

            $conditionChat = (isset($params['chat']) && is_object($params['chat'])) ? $params['chat'] : null;

            if ($conditionChat === null) {
                // Caller may pass only online user, e.g. widget theme translation, so we build a dummy chat out of it
                $onlineUser = (isset($params['online_user']) && is_object($params['online_user'])) ? $params['online_user'] : ((isset($params['ou']) && is_object($params['ou'])) ? $params['ou'] : null);

                $conditionChat = new erLhcoreClassModelChat();

                if ($onlineUser !== null) {
                    $conditionChat->online_user_id = (int)$onlineUser->id;
                    $conditionChat->online_user = $onlineUser;

                    if ((int)$onlineUser->dep_id > 0) {
                        $conditionChat->dep_id = (int)$onlineUser->dep_id;
                    }

                    // Visitor attributes which are known even without a chat
                    $conditionChat->ip = (string)$onlineUser->ip;
                    $conditionChat->uagent = (string)$onlineUser->user_agent;
                    $conditionChat->device_type = (int)$onlineUser->device_type;
                    $conditionChat->user_tz_identifier = (string)$onlineUser->visitor_tz;
                    $conditionChat->country_code = (string)$onlineUser->user_country_code;
                    $conditionChat->country_name = (string)$onlineUser->user_country_name;
                    $conditionChat->city = (string)$onlineUser->city;
                    $conditionChat->lat = (string)$onlineUser->lat;
                    $conditionChat->lon = (string)$onlineUser->lon;
                    $conditionChat->referrer = (string)$onlineUser->referrer;

                    if ((string)$onlineUser->current_page != '') {
                        $conditionChat->session_referrer = (string)$onlineUser->current_page;
                    }

                    // Visitor attributes collected before chat exists, so lhc.add.* and chat variable conditions work
                    $conditionChat->additional_data = (string)$onlineUser->online_attr;
                    $conditionChat->chat_variables = json_encode($onlineUser->online_attr_system_array);
                }
            }

            $conditionParams = $params;
            $conditionParams['chat'] = $conditionChat;

            if (isset($params['args']['replace_array'])) {
                $conditionParams['replace_array'] = $params['args']['replace_array'];
            }

            // All conditions are loaded with a single query
            $conditionsFound = [];

            $matchesIdentifiers = [];
            preg_match_all('/\{if_condition_(?:valid|not_valid)__([A-Za-z0-9_\-]+)\}/is', $message, $matchesIdentifiers);

            if (!empty($matchesIdentifiers[1])) {
                foreach (\LiveHelperChat\Models\Bot\Condition::getList(array('limit' => false, 'filterin' => array('identifier' => array_unique($matchesIdentifiers[1])))) as $conditionItem) {
                    $conditionsFound[$conditionItem->identifier][] = $conditionItem;
                }
            }

            // Nested blocks are matched on the outer ones first, so we repeat while there are blocks left
            for ($passCondition = 0; $passCondition < 20; $passCondition++) {

                $matchesConditions = [];
                preg_match_all('/\{if_condition_(valid|not_valid)__([A-Za-z0-9_\-]+)\}(.*?)\{\/if_condition_\1__\2\}/is', $message, $matchesConditions);

                if (empty($matchesConditions[0])) {
                    break;
                }

                foreach ($matchesConditions[0] as $indexCondition => $conditionBlock) {

                    $conditionValid = false;

                    if (isset($conditionsFound[$matchesConditions[2][$indexCondition]])) {
                        foreach ($conditionsFound[$matchesConditions[2][$indexCondition]] as $conditionToValidate) {
                            if ($conditionToValidate->isValid($conditionParams) === true) {
                                $conditionValid = true;
                                break;
                            }
                        }
                    }

                    if ($matchesConditions[1][$indexCondition] == 'not_valid') {
                        $conditionValid = !$conditionValid;
                    }

                    $message = str_replace($conditionBlock, ($conditionValid === true ? $matchesConditions[3][$indexCondition] : ''), $message);
                }
            }
        }

        $message = self::replaceRandomValues($message);

        if (strpos($message,'{base_url}') !== false) {
            $message = str_replace('{base_url}',erLhcoreClassSystem::getHost(),$message);
        }

        $message = str_replace('{current_time_ts}',time(),$message);

        $matches = array();
        preg_match_all('~\{((?:[^\{\}]++|(?R))*)\}~',$message,$matches);

        if (isset($matches[0]) && !empty($matches[0]))
        {
            $matchesChild = array();
            preg_match_all('~\{((?:[^\{\}]++|(?R)))\}~',$message,$matchesChild);
            $matches[0] = array_merge($matches[0], $matchesChild[0]);
            $matches[1] = array_merge($matches[1], $matchesChild[1]);

            $identifiers = array();
            foreach ($matches[0] as $key => $match) {
                if (strpos($matches[1][$key],'__') !== false) {
                    $parts = explode('__',$matches[1][$key]);
                    if (isset($parts[0]) && !empty($parts[0]) && preg_match('/^[\p{L}\p{N}_-]+$/u', $parts[0])) {
                        $identifiers[$parts[0]] = array('search' => $matches[0][$key], 'replace' => $parts[1], 'args' => array_slice($parts,2));
                    }
                }
            }

            if (!empty($identifiers)) {
                $department = erLhcoreClassModelDepartament::fetch($depId,true);
                if ($department instanceof erLhcoreClassModelDepartament) {
                    $configuration = $department->bot_configuration_array;
                    if (isset($configuration['bot_tr_id']) && $configuration['bot_tr_id'] > 0 && !empty($identifiers)) {

                        $groupsFilter = array_filter(array_unique(array(
                            (int) $configuration['bot_tr_id'],
                            isset($configuration['bot_tr_id_2']) ? (int) $configuration['bot_tr_id_2'] : 0
                        )));

                        $items = erLhcoreClassModelGenericBotTrItem::getList(array(
                            'filterin' => array(
                                'identifier' => array_keys($identifiers),
                                'group_id' => $groupsFilter
                            )
                        ));

                        $identifiersTranslated = array();

                        foreach ($items as $item) {
                            $item->translateByChat($locale, $params);
                            $identifiers[$item->identifier]['replace'] = $item->translation_front;
                            $identifiersTranslated[$item->identifier] = true;
                        }

                        // Identifiers which are not present in the translation group are translated with the translation service
                        // if automatic translations are enabled for the action and for the translation group
                        $translationGroup = (isset($params['auto_translate']) && $params['auto_translate'] == true) ? erLhcoreClassModelGenericBotTrGroup::fetch((int)$configuration['bot_tr_id'], true) : null;

                        if (
                            $translationGroup instanceof erLhcoreClassModelGenericBotTrGroup &&
                            $translationGroup->use_translation_service == 1 &&
                            $translationGroup->bot_lang != '' &&
                            isset($params['chat']) && $params['chat'] instanceof erLhcoreClassModelChat
                        ) {
                            foreach ($identifiers as $identifier => $identifierData) {
                                if (isset($identifiersTranslated[$identifier]) || trim((string)$identifierData['replace']) === '') {
                                    continue;
                                }

                                $translationMessage = new erLhcoreClassModelmsg();
                                $translationMessage->msg = $identifierData['replace'];

                                erLhcoreClassTranslate::translateBotMessage($params['chat'], $translationMessage, $translationGroup);

                                if ($translationMessage->msg != '') {
                                    $identifiers[$identifier]['replace'] = $translationMessage->msg;
                                }
                            }
                        }
                    }
                }

                $replaceArray = array();
                foreach ($identifiers as $data) {
                    foreach ($data['args'] as $arg) {
                        $partArg = explode('[',$arg);

                        // Should we print this message
                        if ($partArg[0] == 't') {

                            $dayArgs = explode('||',$partArg[1]);

                            $startEnd = explode(':',str_replace(']','',$dayArgs[0]));

                            if (isset($params['chat']) && $params['chat']->user_tz_identifier != '') {
                                $date = new DateTime('now', new DateTimeZone($params['chat']->user_tz_identifier));
                            } else {
                                $date = new DateTime();
                            }

                            if (
                                !(
                                    ($startEnd[0] > $startEnd[1] &&
                                        (
                                                (int)$startEnd[0] <= $date->format('H')
                                            ||
                                                (int)$startEnd[1] > $date->format('H')
                                        )
                                    )
                                    ||
                                    ($startEnd[0] < $startEnd[1] && (int)$startEnd[0] <= $date->format('H') && (int)$startEnd[1] > $date->format('H'))
                                )
                                ||
                                    (isset($dayArgs[1]) && !in_array($date->format('N'),explode(',',$dayArgs[1])))
                            ) {
                                $data['replace'] = '';
                            }
                        } else if ($partArg[0] == 'c') {

                            // {cond__Condition text__c[["cashback_offered","eq","1"],["another_var","neq","0"]]}
                            // Remove 'c' prefix and parse whole arg as JSON
                            $argCleaned = substr($arg, 1);
                            $conditionArgs = json_decode($argCleaned, true);
                            
                            if (is_array($conditionArgs)) {
                                $conditionsRefactored = [];
                                
                                // Always expect array of conditions: [["var1", "eq", "val1"], ["var2", "neq", "val2"]]
                                foreach ($conditionArgs as $singleCondition) {
                                    if (is_array($singleCondition) && count($singleCondition) >= 3) {
                                        $conditionsRefactored[] = [
                                            'content' => [
                                                'attr' => $singleCondition[0],
                                                'attr_math' => $singleCondition[3] ?? false,
                                                'comp' => $singleCondition[1],
                                                'val' => $singleCondition[2],
                                                'val_math' => $singleCondition[4] ?? false
                                            ]
                                        ];
                                    }
                                }

                                if (!empty($conditionsRefactored)) {
                                    $conditionReplaceArray = [];
                                    if (isset($params['args']['replace_array']) && !empty($params['args']['replace_array'])){
                                        $conditionReplaceArray['replace_array'] = $params['args']['replace_array'];
                                    }

                                    $response = erLhcoreClassGenericBotActionConditions::process(
                                        $params['chat'],
                                        [
                                            'content' => [
                                                'conditions' => $conditionsRefactored
                                            ],
                                            'current_trigger' => null
                                        ],
                                        null,
                                        $conditionReplaceArray
                                    );
                                    
                                    if (!(isset($response['status']) && $response['status'] == 'stop')) {
                                        $data['replace'] = '';
                                    }
                                }
                            }

                        }
                    }
                    $replaceArray[$data['search']] = $data['replace'];
                }

                if (isset($params['as_json']) && $params['as_json'] == true) {
                    foreach ($replaceArray as $indexReplace => $replaceValue) {
                        $replaceArray[$indexReplace] = json_encode($replaceValue);
                    }
                } elseif (isset($params['escape_html']) && $params['escape_html'] === true) {
                    foreach ($replaceArray as $indexReplace => $replaceValue) {
                        if (is_string($replaceValue)) {
                            $replaceArray[$indexReplace] = htmlspecialchars($replaceValue, ENT_QUOTES, 'UTF-8');
                        }
                    }
                }

                if (isset($replaceArray) && is_array($replaceArray)) {
                    foreach ($replaceArray as $keyReplace => $valueReplace) {
                        if (is_object($valueReplace) || is_array($valueReplace)) {
                            $encoded = json_encode($valueReplace);
                            if (isset($params['escape_html']) && $params['escape_html'] === true) {
                                $encoded = htmlspecialchars($encoded, ENT_QUOTES, 'UTF-8');
                            }
                            $message = @str_replace($keyReplace, $encoded, $message);
                        } else {
                            $message = @str_replace($keyReplace, $valueReplace, $message);
                        }
                    }
                }

                // Translations can have their own [html] blocks
                $message = self::translateHtmlBlocks($message, $params);
            }
        }

        if (isset($params['chat']) && is_object($params['chat'])) {

            $replaceArray = array(
                '{lhc.nick}' => self::visitorValue($params['chat']->nick, $params),
                '{lhc.email}' => self::visitorValue($params['chat']->email, $params),
                '{lhc.department}' => (string)$params['chat']->department,
            );

            // Latest matched condition details. The {bot_condition.*} replacements are prepared by the
            // helper while setting. class_exists(..., false) does not trigger autoloading, so the helper
            // is only referenced when it was already loaded (i.e. a condition with expose_matching_vars matched).
            if (class_exists(\LiveHelperChat\Helpers\Bot\MatchedConditions::class, false) && !empty(\LiveHelperChat\Helpers\Bot\MatchedConditions::$botConditionReplace)) {
                $replaceArray = array_merge($replaceArray, self::visitorValue(\LiveHelperChat\Helpers\Bot\MatchedConditions::$botConditionReplace, $params));
            }

            $additionalDataArray = $params['chat']->additional_data_array;

            if (is_array($additionalDataArray)) {
                foreach ($additionalDataArray as $keyItem => $addItem) {
                    if (!is_string($addItem) || (is_string($addItem) && ($addItem != ''))) {
                        if (isset($addItem['identifier'])) {
                            if (is_string($addItem['value']) || is_numeric($addItem['value'])) {
                                $replaceArray['{lhc.add.' . $addItem['identifier'] . '}'] = self::visitorValue($addItem['value'], $params);
                            }
                        } else if (isset($addItem['key'])) {
                            if (is_string($addItem['value']) || is_numeric($addItem['value'])) {
                                $replaceArray['{lhc.add.' . $addItem['key'] . '}'] = self::visitorValue($addItem['value'], $params);
                            }
                        }
                    }
                }
            }

            $chatVariablesArray = $params['chat']->chat_variables_array;

            if (is_array($chatVariablesArray)) {
                foreach ($chatVariablesArray as $keyItem => $addItem) {
                    if (is_string($addItem) || is_numeric($addItem)) {
                        $replaceArray['{lhc.var.' . $keyItem . '}'] = $addItem;
                    }
                }
            }

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.replace_message_bot', array('scope' => ($params['scope'] ?? 'bot'),'msg' => & $message, 'chat' => & $params['chat']));

            if (isset($params['as_json']) && $params['as_json'] == true) {
                foreach ($replaceArray as $indexReplace => $replaceValue) {
                    $replaceArray[$indexReplace] = json_encode($replaceValue);
                }
            } elseif (isset($params['escape_html']) && $params['escape_html'] === true) {
                foreach ($replaceArray as $indexReplace => $replaceValue) {
                    if (is_string($replaceValue)) {
                        $replaceArray[$indexReplace] = htmlspecialchars($replaceValue, ENT_QUOTES, 'UTF-8');
                    }
                }
            }

            foreach ($replaceArray as $indexReplace => $replaceValue) {
                $replaceArray[$indexReplace] = self::maskInsertedValue($replaceValue, $params);
            }

            $message = str_replace(array_keys($replaceArray), array_values($replaceArray), $message);
        }

        // Dynamic args replacement
        if (isset($params['args'])) {
            if (isset($params['chat'])) {
                $params['args']['chat'] = $params['chat'];
            }
            $matchesValues = [];
            preg_match_all('~\{args\.((?:[^\{\}\}]++|(?R))*)\}~', $message,$matchesValues);
            if (!empty($matchesValues[0])) {
                foreach ($matchesValues[0] as $indexElement => $elementValue) {
                    $urlEncode = str_replace('__url','',$matchesValues[1][$indexElement]);
                    $urlEncodeOutput = false;
                    if ($urlEncode != $matchesValues[1][$indexElement]) {
                        $urlEncodeOutput = true;
                    }

                    $escapeOutput = str_replace('__escape','', $urlEncode);
                    $escapeProcess = false;
                    if ($escapeOutput != $urlEncode) {
                        $escapeProcess = true;
                    }

                    $jsonOutput = str_replace('__json','', $escapeOutput);
                    $jsonProcess = false;
                    if ($escapeOutput != $jsonOutput) {
                        $jsonProcess = true;
                    }

                    $jsonOutputPrevious = $jsonOutput;
                    $jsonOutput = str_replace('__direct','', $jsonOutput);
                    $directValue = false;
                    if ($jsonOutput != $jsonOutputPrevious) {
                        $directValue = true;
                    }

                    // Perhaps it want format output to date
                    $dateFormat = explode('__datef__', $jsonOutput);
                    $jsonOutput = $dateFormat[0];

                    // Not empty operator
                    $notEmpty = explode('__not_empty__', $jsonOutput);
                    $jsonOutput = $notEmpty[0];

                    // Not empty operator
                    $isEmpty = explode('__is_empty__', $jsonOutput);
                    $jsonOutput = $isEmpty[0];

                    // Multiple vars check
                    $varsCheck = explode('__or__', $jsonOutput);
                    $valueAttribute = ['found' => false, 'value' => ''];

                    // Loop through all possible OR conditions until we find one that works
                    foreach ($varsCheck as $varToCheck) {
                        if (str_starts_with($varToCheck,'string__')) {
                            $valueAttribute['found'] = true;
                            $valueAttribute['value'] = explode('string__',$varToCheck)[1];
                            break;
                        } else {
                            $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute($params['args'], $varToCheck, '.');

                            // URL encoded value does not have braces
                            if ($urlEncodeOutput === false) {
                                if ($valueAttribute['found'] === true && self::isVisitorPath($varToCheck, $params)) {
                                    $valueAttribute['value'] = self::visitorValue($valueAttribute['value'], array('json_attribute' => preg_match('/\.(additional_data|online_attr)$/', $varToCheck) === 1) + $params);
                                    // Do not escape it twice
                                    $escapeProcess = $escapeProcess && empty($params['as_html']);
                                }
                                $valueAttribute['value'] = self::maskInsertedValue($valueAttribute['value'], $params);
                            }

                            // If we found a valid value, break the loop
                            if ($valueAttribute['found'] === true && !empty($valueAttribute['value'])) {
                                break;
                            }
                        }
                    }

                    if (isset($dateFormat[1]) && $valueAttribute['found'] === true) {
                        $valueAttribute['value'] = date($dateFormat[1], (int)$valueAttribute['value']);
                    }

                    if (!empty($notEmpty[1]) && $valueAttribute['found'] === true && !empty($valueAttribute['value'])) {
                        $valueAttribute['value'] = $notEmpty[1];
                    }

                    if (!empty($isEmpty[1]) && ($valueAttribute['found'] === false || empty($valueAttribute['value']))) {
                        $valueAttribute['value'] = $isEmpty[1];
                        $valueAttribute['found'] = true;
                    }

                    // Print nothing if var does not exists
                    if (count($notEmpty) === 2 && $valueAttribute['found'] === false && empty($notEmpty[1])) {
                        $directValue = true;
                    }

                    $message = str_replace($elementValue,  $valueAttribute['found'] == true ? ((isset($params['as_json']) && $params['as_json'] == true) ?
                        ($jsonProcess ? json_encode(json_encode($valueAttribute['value'])) : ($directValue === true ? $valueAttribute['value'] : json_encode($valueAttribute['value']))) :
                        ($urlEncodeOutput === true ? rawurlencode($valueAttribute['value']) : (
                            ($escapeProcess === true || (isset($params['escape_html']) && $params['escape_html'] === true)) ? htmlspecialchars((string)$valueAttribute['value'], ENT_QUOTES, 'UTF-8') : $valueAttribute['value']
                        ))
                    ) : (isset($params['as_json']) && $params['as_json'] == true ? ($jsonProcess ? json_encode("null") : ($directValue === true ? '' : "null")) : ''), $message);
                }
            }
        }

        if (isset($params['chat'])) {
            $matchesValues = [];
            preg_match_all('/\{[A-Za-z0-9\_]+\}/is',$message, $matchesValues);
            $replaceCustomArgs = [];

            if (isset($matchesValues[0]) && !empty($matchesValues[0])) {
                $replaceCustomArgs = array_merge($replaceCustomArgs,$matchesValues[0]);
            }

            $replaceCustomArgs = array_unique($replaceCustomArgs);

            if (!empty($replaceCustomArgs)) {
                $identifiers = [];
                foreach ($replaceCustomArgs as $replaceArg) {
                    $identifiers[] = str_replace(['{','}'],'', $replaceArg);
                }
                //
                $replaceRules = erLhcoreClassModelCannedMsgReplace::getList(array(
                    'limit' => false,
                    'sort' => 'repetitiveness DESC', // Default translation will be the last one if more than one same identifier is found
                    'filterin' => array('identifier' => $identifiers)
                ));
                foreach ($replaceRules as $replaceRule) {
                    if ($replaceRule->is_active) {
                        $replacedVal = $replaceRule->getValueReplace(['chat' => $params['chat']] + array_intersect_key($params, array_flip(['as_html', 'as_js', 'as_reaction', 'keep_visitor_mask', 'brace_mask'])));
                        $message = str_replace(
                            '{' . $replaceRule->identifier . '}',
                            ((isset($params['as_json']) && $params['as_json'] == true) ?
                                (str_contains($messageOriginal,'{' . $replaceRule->identifier . '}') ? json_encode($replacedVal) : erLhcoreClassGenericBotActionRestapi::trimOnce(json_encode($replacedVal)))
                                : ((isset($params['escape_html']) && $params['escape_html'] === true && is_string($replacedVal)) ? htmlspecialchars($replacedVal, ENT_QUOTES, 'UTF-8') : $replacedVal))
                            ,$message);
                    }
                }
            }

            $matchesValues = [];
            preg_match_all('~\{condition\.((?:[^\{\}\}]++|(?R))*)\}~', $message,$matchesValues);

            if (!empty($matchesValues[0])) {
                foreach ($matchesValues[0] as $indexElement => $elementValue) {
                    $validConditions = true;

                    $conditionsToValidate = \LiveHelperChat\Models\Bot\Condition::getList(['filter' => ['identifier' => $matchesValues[1][$indexElement]]]);

                    if (empty($conditionsToValidate)) {

                        $commandResponse = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.condition_replace', array(
                            'identifier' => $matchesValues[1][$indexElement],
                            'element' => $elementValue,
                            'msg' => & $message,
                            'rule_value' => $params['rule_value'],
                            'chat' => & $params['chat']
                        ));

                        if (!(isset($commandResponse['processed']) && $commandResponse['processed'] == true)) {
                            $message = str_replace($elementValue,  'not_valid', $message);
                        }

                    } else {
                        foreach ($conditionsToValidate as $conditionToValidate) {
                            $message = str_replace($elementValue, ($conditionToValidate->isValid($params) ? 'valid' : 'not_valid'), $message);
                        }
                    }
                }
            }
        }

        return $keepVisitorMask ? $message : self::restoreVisitorValues($message);
    }

    public static function sendAsBot($chat, $message, $metaMessage = array())
    {      
        $msg = new erLhcoreClassModelmsg();
        $msg->msg = $message;
        $msg->chat_id = $chat->id;
        $msg->name_support = self::getDefaultNick($chat);
        $msg->user_id = -2;
        $msg->time = time() + 1;

        if (!empty($metaMessage)) {
            $msg->meta_msg = json_encode($metaMessage);
        }

        erLhcoreClassChat::getSession()->save($msg);

        self::setLastMessageId($chat, $msg->id, true);
    }

    public static function sendAsUser($chat, $messageText, $params = []) {
        $msg = new erLhcoreClassModelmsg();
        $msg->msg = trim($messageText);
        $msg->chat_id = $chat->id;
        $msg->user_id = 0;
        $msg->time = time();

        if ($chat->chat_locale != '' && $chat->chat_locale_to != '') {
            erLhcoreClassTranslate::translateChatMsgVisitor($chat, $msg);
        }

        if (isset($params['meta_msg_meta']) && is_array($params['meta_msg_meta']) && !empty($params['meta_msg_meta'])) {
            $msg->meta_msg = json_encode($params['meta_msg_meta']);
            $msg->meta_msg_array = $params['meta_msg_meta'];
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.before_msg_user_saved',array('msg' => & $msg, 'chat' => & $chat));

        erLhcoreClassChat::getSession()->save($msg);

        return $msg;
    }

    public static function setLastMessageId($chat, $messageId, $isBot = false, $params = []) {

        $db = ezcDbInstance::get();

        if (!(isset($params['ignore_times']) && $params['ignore_times'] === true)) {
            $attrLastMessageTime = $isBot === false ? 'last_user_msg_time' : 'last_op_msg_time';
            $chat->{$attrLastMessageTime} = time();
            $stmt = $db->prepare("UPDATE lh_chat SET {$attrLastMessageTime} = :last_user_msg_time, lsync = :lsync, last_msg_id = :last_msg_id, has_unread_messages = :has_unread_messages, unanswered_chat = :unanswered_chat WHERE id = :id");
        } else {
            $stmt = $db->prepare("UPDATE lh_chat SET lsync = :lsync, last_msg_id = :last_msg_id, has_unread_messages = :has_unread_messages, unanswered_chat = :unanswered_chat WHERE id = :id");
        }

        $chat->last_msg_id = max($messageId, $chat->last_msg_id);

        $stmt->bindValue(':id', $chat->id, PDO::PARAM_INT);
        $stmt->bindValue(':lsync', time(), PDO::PARAM_INT);
        $stmt->bindValue(':has_unread_messages', (($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT || (isset($params['ignore_times']) && $params['ignore_times'] === true)) ? 0 : 1), PDO::PARAM_INT);

        if (!(isset($params['ignore_times']) && $params['ignore_times'] === true)) {
            $stmt->bindValue(':last_user_msg_time', time(), PDO::PARAM_INT);
        }

        $stmt->bindValue(':unanswered_chat', 0, PDO::PARAM_INT);
        $stmt->bindValue(':last_msg_id',$messageId,PDO::PARAM_INT);
        $stmt->execute();
    }
}

?>