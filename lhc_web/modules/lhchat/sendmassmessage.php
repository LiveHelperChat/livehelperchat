<?php

if (isset($_GET['action']) && $_GET['action'] == 'usernames') {

    header ( 'content-type: application/json; charset=utf-8' );

    if (erLhcoreClassSearchHandler::isFile('file',array('csv'))) {

        $dir = 'var/tmpfiles/';
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('theme.temppath',array('dir' => & $dir));
        erLhcoreClassFileUpload::mkdirRecursive( $dir );
        $filename = erLhcoreClassSearchHandler::moveUploadedFile('file',$dir);

        $usernamesList = [];
        $row = 1;
        if (($handle = fopen($dir . $filename, "r")) !== FALSE) {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $usernamesList[] = $data[0];
            }
            fclose($handle);
        }
        unlink($dir . $filename);

        echo json_encode(['error' => false, 'content' => trim(implode("\n",$usernamesList))]);
    } else {
        echo json_encode(['error' => true, 'reason' => 'Only CSV files are supported!']);
    }

    exit;
}

$tpl = erLhcoreClassTemplate::getInstance( 'lhchat/sendmassmessage.tpl.php');

$currentUser = erLhcoreClassUser::instance();
$userDepartments = erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);
$userReadDepartments = erLhcoreClassUserDep::getUserReadDepartments($currentUser->getUserID(), $currentUser->cache_version);
$userReadDepartmentIds = array_map('intval', is_array($userReadDepartments) ? $userReadDepartments : array());

if (isset($_POST['receivesNotification'])) {

    sleep(5);
    
    $sendData = [];

    $validationFields = array();
    $validationFields['Message'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['RequiresEmail'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['RequiresUsername'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['RequiresPhone'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['AssignToMe'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['FullWidget'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['IgnoreAutoresponder'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
    $validationFields['CampaignId'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1) );

    $form = new ezcInputForm( INPUT_POST, $validationFields );
    $Errors = array();

    if ( !$form->hasValidData( 'Message' ) || $form->Message == '' ) {
        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your message');
    } elseif ($form->hasValidData( 'Message' )) {
        if (erLhcoreClassChatValidator::hasHtmlBBCode($form->Message) && !$currentUser->hasAccessTo('lhchat','htmlbbcodeenabled')) {
            $Errors[] = '[html] is disabled for you!';
        } else {
            $sendData['operator_message'] = $form->Message;
        }
    }

    if ($form->hasValidData( 'Message' ) && $form->Message != '' && mb_strlen($form->Message) > (int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value) {
        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum').' '.(int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value.' '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','characters for a message');
    }

    if ($form->hasValidData( 'RequiresEmail' ) && $form->RequiresEmail == true) {
        $sendData['requires_email'] = 1;
    } else {
        $sendData['requires_email'] = 0;
    }

    if ($form->hasValidData( 'RequiresUsername' ) && $form->RequiresUsername == true) {
        $sendData['requires_username'] = 1;
    } else {
        $sendData['requires_username'] = 0;
    }

    if ($form->hasValidData( 'RequiresPhone' ) && $form->RequiresPhone == true) {
        $sendData['requires_phone'] = 1;
    } else {
        $sendData['requires_phone'] = 0;
    }

    $attributesSet = [];
    $attributesRemove = [];

    if ($form->hasValidData( 'AssignToMe' ) && $form->AssignToMe == true) {
        $attributesSet['lhc_assign_to_me'] = 1;
    } elseif (isset($onlineAttrSystem['lhc_assign_to_me'])) {
        $attributesRemove[] = 'lhc_assign_to_me';
    }

    if ($form->hasValidData( 'IgnoreAutoresponder' ) && $form->IgnoreAutoresponder == true) {
        $attributesSet['lhc_ignore_autoresponder'] = 1;
    } elseif (isset($onlineAttrSystem['lhc_ignore_autoresponder'])) {
        $attributesRemove[] = 'lhc_ignore_autoresponder';
    }

    if (($form->hasValidData( 'FullWidget' ) && $form->FullWidget == true)) {
        $attributesSet['lhc_full_widget'] = 1;
    } elseif (isset($onlineAttrSystem['lhc_full_widget'])) {
        $attributesRemove[] = 'lhc_full_widget';
    }

    if (isset($onlineAttrSystem['qinv'])) {
        $attributesRemove[] = 'qinv';
    }

    if (isset($onlineAttrSystem['session_inv'])) {
        $attributesRemove[] = 'session_inv';
    }

    if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
        $Errors[] = 'Invalid CSRF token!';
    }

    if (!is_array($_POST['receivesNotification']) || empty($_POST['receivesNotification'])) {
        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat', 'Please select at least one visitor!');
    }

    $startChatMode = isset($_POST['SendMessage']) && $_POST['SendMessage'] == 2;
    $requestedDepId = isset($_POST['DepartmentID']) ? (int)$_POST['DepartmentID'] : 0;

    if (count($Errors) == 0 && $startChatMode && $requestedDepId > 0) {
        if ($userDepartments !== true) {
            $allowedDepartmentIds = array_map('intval', is_array($userDepartments) ? $userDepartments : array());
            if (!in_array($requestedDepId, $allowedDepartmentIds, true) || in_array($requestedDepId, $userReadDepartmentIds, true)) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat', 'You do not have permission to access the selected department!');
            }
        } elseif (in_array($requestedDepId, $userReadDepartmentIds, true)) {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat', 'You do not have permission to access the selected department!');
        }
    }

    $visitorsToProcess = [];
    if (count($Errors) == 0) {
        foreach ($_POST['receivesNotification'] as $visitorId) {
            $visitor = erLhcoreClassModelChatOnlineUser::fetch((int)$visitorId);

            if (!($visitor instanceof erLhcoreClassModelChatOnlineUser)) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat', 'Visitor was not found!');
                break;
            }

            if (!\LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($visitor, [
                'user_departments' => $userDepartments,
                'user_read_departments' => $userReadDepartments,
                'current_user' => $currentUser,
                'write' => true,
                'start_chat' => $startChatMode
            ])) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat', 'You do not have permission to access the current chat or visitor!');
                break;
            }

            $visitorsToProcess[] = $visitor;
        }
    }

    if (count($Errors) == 0) {

        $chatsStarted = [];
        $userData = $currentUser->getUserData();

        foreach ($visitorsToProcess as $visitor) {

            foreach ($sendData as $sendKey => $sendValue) {
                $visitor->{$sendKey} = $sendValue;
            }

            $onlineAttrSystem = $visitor->online_attr_system_array;

            foreach ($attributesRemove as $attrRemove) {
                if (isset($onlineAttrSystem[$attrRemove])) {
                    unset($onlineAttrSystem[$attrRemove]);
                }
            }

            foreach ($attributesSet as $keyAttribute => $attrValue) {
                $onlineAttrSystem[$keyAttribute] = $attrValue;
            }

            $visitor->online_attr_system_array = $onlineAttrSystem;
            $visitor->online_attr_system = json_encode($onlineAttrSystem);

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.sendnotice', array('errors' => & $Errors));

            $visitor->message_seen = 0;
            $visitor->invitation_id = -1;
            $visitor->operator_user_id = $currentUser->getUserID();

            $campaign = erLhAbstractModelProactiveChatCampaignConversion::findOne(array('filterin' => array('invitation_status' => array(
                erLhAbstractModelProactiveChatCampaignConversion::INV_SEND,
                erLhAbstractModelProactiveChatCampaignConversion::INV_SHOWN,
                erLhAbstractModelProactiveChatCampaignConversion::INV_SEEN
            )),'filter' => array('vid_id' => $visitor->id)));

            if (!($campaign instanceof erLhAbstractModelProactiveChatCampaignConversion)) {
                $campaign = new erLhAbstractModelProactiveChatCampaignConversion();
            }

            $campaign->vid_id = $visitor->id;
            $campaign->invitation_status = erLhAbstractModelProactiveChatCampaignConversion::INV_SEND;
            $campaign->ctime = time();
            $campaign->con_time = time();
            $campaign->department_id = $visitor->dep_id;

            $detect = new Mobile_Detect;
            $detect->setUserAgent($visitor->user_agent);
            $campaign->device_type = ($detect->isMobile() ? ($detect->isTablet() ? 2 : 1) : 0);

            if ($form->hasValidData( 'CampaignId' )) {
                $campaign->campaign_id = $form->CampaignId;
            }

            $campaign->saveThis();

            $visitor->conversion_id = $campaign->id;

            // Operator want's to start a chat
            if ($startChatMode) {
                $chatPast = erLhcoreClassModelChat::fetch($visitor->chat_id);
                if (!($chatPast instanceof erLhcoreClassModelChat) || !in_array($chatPast->status,array(erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,erLhcoreClassModelChat::STATUS_PENDING_CHAT)) || in_array($chatPast->status_sub,array(erLhcoreClassModelChat::STATUS_SUB_SURVEY_COMPLETED, erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW,erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT,erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM))) {

                    $chat = new erLhcoreClassModelChat();
                    $chat->hash = erLhcoreClassChat::generateHash();

                    if ($chatPast instanceof erLhcoreClassModelChat && erLhcoreClassChat::hasAccessToRead($chatPast)) {
                        $chat->nick = $chatPast->nick;
                        if (erLhcoreClassModelChatConfig::fetch('remember_phone_email')->current_value == 1) {
                            $chat->phone = $chatPast->phone;
                            $chat->email = $chatPast->email;
                        }
                    }

                    if (erLhcoreClassModelChatConfig::fetch('remember_username')->current_value == 1) {
                        if ($chat->nick == 'Visitor' || empty($chat->nick)) {
                            if ($visitor->nick && $visitor->has_nick) {
                                $chat->nick = $visitor->nick;
                            }
                        }
                    }

                    if (empty($chat->nick)) {
                        $chat->nick = 'Visitor';
                    }

                    $chat->time = $chat->pnd_time = time() - 1;
                    $chat->lsync = time();
                    $chat->ip = $visitor->ip;
                    $chat->online_user_id = $visitor->id;
                    $chat->user_tz_identifier = $visitor->visitor_tz;
                    $chat->device_type = $visitor->device_type - 1;
                    $chat->uagent = mb_substr($visitor->user_agent, 0, 250);
                    $chat->dep_id = $visitor->dep_id;
                    $chat->wait_time = 1;

                    erLhcoreClassModelChat::detectLocation($chat, $visitor->vid);

                    $attributesSystem = $onlineAttrSystem;
                    foreach ($visitor->additional_data_array as $keyItem => $additionalItem) {
                        $attributesSystem[$additionalItem['identifier']] = $additionalItem['value'];
                    }

                    $chat->saveThis();

                    erLhcoreClassChatValidator::validateJSVarsChat($chat, $attributesSystem);

                    $chatPast = $chat;
                    // Set new chat id
                    $visitor->chat_id = $chat->id;
                }

                $chatPast->user_id = $chatPast->user_id > 0 ? $chatPast->user_id : $currentUser->getUserID();

                if ($chatPast->dep_id == 0) {
                    $chatPast->dep_id = $requestedDepId;
                }

                if (erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $chatPast->dep_id))) == 0) {
                    $fallbackFilter = array('sort' => 'hidden ASC, priority ASC', 'limit' => 1,'filter' => array('disabled' => 0));
                    if ($userDepartments !== true) {
                        $writableDepartments = array_values(array_diff(
                            array_filter(array_map('intval', is_array($userDepartments) ? $userDepartments : array()), function ($depId) {
                                return $depId > 0;
                            }),
                            $userReadDepartmentIds
                        ));
                        $fallbackFilter['filterin']['id'] = !empty($writableDepartments) ? $writableDepartments : array(-1);
                    } elseif (!empty($userReadDepartmentIds)) {
                        $fallbackFilter['filternot']['id'] = $userReadDepartmentIds;
                    }
                    $department = erLhcoreClassModelDepartament::findOne($fallbackFilter);
                    if ($department instanceof erLhcoreClassModelDepartament) {
                        $chatPast->dep_id = $department->id;
                    }
                }

                // Save message as a chat message
                $msg = new erLhcoreClassModelmsg();
                $msg->msg = $visitor->operator_message;
                $msg->time = time() - 1;
                $msg->chat_id = $chatPast->id;
                $msg->user_id = $currentUser->getUserID();
                $msg->name_support = (string)$userData->name_support;
                $msg->saveThis();

                $chatPast->status_sub = erLhcoreClassModelChat::STATUS_SUB_DEFAULT;
                $chatPast->last_msg_id = $msg->id;
                $chatPast->updateThis();

                // During next check message from operator event fetch chat information
                $onlineAttrSystem['lhc_start_chat'] = $chatPast->id;

                $visitor->online_attr_system_array = $onlineAttrSystem;
                $visitor->online_attr_system = json_encode($onlineAttrSystem);

                $chatsStarted[] = $chatPast;
            }

            $visitor->saveThis();

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.proactive_send_invitation', array('ou' => & $visitor));
        }

        $tpl->set('message_saved',true);
        $tpl->set('chats_started', $chatsStarted);

    } else {
        $tpl->set('visitors_selected', is_array($_POST['receivesNotification']) ? $_POST['receivesNotification'] : []);
        $tpl->set('errors',$Errors);
    }
}

/**
 * Append user departments filter
 * */
$departmentParams = array();
if ($userDepartments !== true) {
    $departmentParams['filterin']['id'] = $userDepartments;
}

$departmentParams['sort'] = 'sort_priority ASC, name ASC';

$tpl->set('departmentParams',$departmentParams);

echo $tpl->fetch();
exit;
?>