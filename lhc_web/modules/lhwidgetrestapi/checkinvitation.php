<?php

erLhcoreClassRestAPIHandler::setHeaders();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

$ignorable_ip = erLhcoreClassModelChatConfig::fetch('ignorable_ip')->current_value;

$outputResponse = array('status' => true);

if (
    ($ignorable_ip != '' && erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(),explode(',',$ignorable_ip)))
    ||
    (erLhcoreClassModelChatConfig::fetch('track_online_visitors')->current_value != 1)
) {
    erLhcoreClassRestAPIHandler::outputResponse(array('status' => false));
    exit;
}

if (isset($_GET['dep']) && is_string($_GET['dep'])) {
    $parametersDepartment = erLhcoreClassChat::extractDepartment(explode(',',$_GET['dep']));
    $department = $parametersDepartment['system'];
} else {
    $department = false;
}

// Protected arguments have to be passed encrypted
$widgetStartData = erLhcoreClassChatValidator::getStartChatSettingsByDepartment(is_array($department) && !empty($department) ? reset($department) : 0);

if (isset($_GET['tag'])) {
    $_GET['tag'] = erLhcoreClassChatValidator::sanitizeWidgetTag((string)$_GET['tag'], $widgetStartData);
}

if (isset($_GET['idnt'])) {
    $_GET['idnt'] = erLhcoreClassChatValidator::sanitizeWidgetString('identifier', $_GET['idnt'], $widgetStartData);
}

if (isset($_GET['ua']) && is_string($_GET['ua'])) {
    $uarguments = explode(',',$_GET['ua']);
} else {
    $uarguments = false;
}

// Override language by user settings
if (isset($_GET['lang']) && in_array((string)$_GET['lang'],erConfigClassLhConfig::getInstance()->getSetting( 'site', 'available_site_access' ))) {
    $settings = erConfigClassLhConfig::getInstance()->getSetting( 'site_access_options', (string)$_GET['lang']);
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $settings['content_language'];
}

$proactiveInviteActive = erLhcoreClassModelChatConfig::fetch('pro_active_invite')->current_value;

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.chatcheckoperatormessage', array('proactive_active' => & $proactiveInviteActive));

$injectInvitation = array();

$paramsRequest = array(
    'inject_html' => & $injectInvitation,
    'tag' => isset($_GET['tag']) ? $_GET['tag'] : false,
    'uactiv' => (isset($_GET['uactiv']) ? 1 : 0),
    'wopen' => (isset($_GET['wopen']) ? 1 : 0),
    //'tpl' => & $tpl,
    'message_seen_timeout' => erLhcoreClassModelChatConfig::fetch('message_seen_timeout')->current_value,
    'department' => $department,
    'identifier' => (isset($_GET['idnt']) ? $_GET['idnt'] : ''),
    'pages_count' => false,
    'vid' => (string)($_GET['vid'] ?? ''),
    'check_message_operator' => true,
    'pro_active_limitation' =>  erLhcoreClassModelChatConfig::fetch('pro_active_limitation')->current_value,
    'pro_active_invite' => $proactiveInviteActive);

$userInstance = erLhcoreClassModelChatOnlineUser::handleRequest($paramsRequest);

// Exit if not required
$statusGeoAdjustment = erLhcoreClassChat::getAdjustment(erLhcoreClassModelChatConfig::fetch('geoadjustment_data')->data_value,'',false,$userInstance);

if ($statusGeoAdjustment['status'] == 'offline' || $statusGeoAdjustment['status'] == 'hidden' || $userInstance === false) {
    erLhcoreClassRestAPIHandler::outputResponse(array('status' => false));
    exit;
}

$outputResponse['vid_id'] = $userInstance->id;

if ($userInstance->invitation_id == -1) {
    $userInstance->invitation_id = 0;
    $userInstance->invitation_assigned = true;
    $userInstance->saveThis();
}

$dynamic = true;

$offeredInvitations = [];

if ($userInstance->reopen_chat == 1 && ($chat = $userInstance->chat) !== false && $chat->user_status == erLhcoreClassModelChat::USER_STATUS_PENDING_REOPEN) {
    $reopen_chat = $chat;
    $dynamic = false;
}

// If there is no assigned default proactive invitations find dynamic one triggers
$dynamicEveryTime = $userInstance->invitation instanceof erLhAbstractModelProactiveChatInvitation && $userInstance->invitation->dynamic_invitation == 1 && $userInstance->invitation->show_instant == 0;

if ($dynamic == true && $userInstance->message_seen == 0 && ($userInstance->operator_message == '' || $dynamicEveryTime == true) && !isset($_GET['wopen'])) {
    if (isset($_GET['init']) && $_GET['init'] == 1) {
        $dynamicProcessed = isset($_GET['dyn']) && is_string($_GET['dyn']) ? explode(',', $_GET['dyn']) : array();
        $dynamic_invitation = erLhcoreClassModelChatOnlineUser::getDynamicInvitation(array('online_user' => $userInstance, 'tag' => isset($_GET['tag']) ? $_GET['tag'] : false));
        foreach ($dynamic_invitation as $dynamicInvitation) {
            if (in_array($dynamicInvitation->id, $dynamicProcessed)) {
                continue; // Skip if particular invitation was already shown
            }

            $offeredInvitations[] = $dynamicInvitation->id;
            $outputResponse['dynamic'][] = array(
                'id' => $dynamicInvitation->id,
                'type' => $dynamicInvitation->event_type,
                'iddle_for' => $dynamicInvitation->iddle_for,
                'inject_html' => isset($dynamicInvitation->design_data_array['inject_html']) && $dynamicInvitation->design_data_array['inject_html'] != ''
            );
        }
    }
}

if (isset($reopen_chat)) {
    $outputResponse['reopen'] = array(
        'id' => $reopen_chat->id,
        'hash' => $reopen_chat->hash
    );
} elseif (
        (
            $userInstance->has_message_from_operator == true ||

            ($appendInvitation = ($userInstance->invitation instanceof erLhAbstractModelProactiveChatInvitation && ($userInstance->message_seen == 0 || (isset($userInstance->invitation->design_data_array['keep_after_close']) && $userInstance->invitation->design_data_array['keep_after_close'] == 1 && isset($userInstance->invitation->design_data_array['append_bot']) && $userInstance->invitation->design_data_array['append_bot'] == 1 && $userInstance->invitation->bot_id > 0 && $userInstance->invitation->trigger_id > 0)))) == true
        ) &&
        (!isset($dynamicEveryTime) || $dynamicEveryTime == false)
) {
    $outputResponse['status'] = false;

    if ($userInstance->invitation instanceof erLhAbstractModelProactiveChatInvitation && $userInstance->invitation->show_on_mobile == 1) {

        if (($userInstance->invitation_assigned == false && $userInstance->invitation->delay > 0) || $userInstance->invitation->delay_init > 0) {
            $outputResponse['delay'] = ($userInstance->invitation_assigned == true ? $userInstance->invitation->delay_init : $userInstance->invitation->delay) * 1000;
        }

        if (isset($userInstance->invitation->design_data_array['mobile_html']) && $userInstance->invitation->design_data_array['mobile_html'] != '') {

            if (isset($userInstance->invitation->design_data_array['mobile_style']) && $userInstance->invitation->design_data_array['mobile_style'] != '') {

                $replaceStyleArray = array();

                for ($i = 1; $i < 5; $i++) {
                    $replaceStyleArray['{proactive_img_' . $i . '}'] = erLhcoreClassSystem::getHost() . $userInstance->invitation->{'design_data_img_' . $i . '_url'};
                }

                $contentCSS = str_replace(array_keys($replaceStyleArray), array_values($replaceStyleArray), $userInstance->invitation->design_data_array['mobile_style']);
                $contentCSS = str_replace(array("\n", "\r"), '', $contentCSS);
                $outputResponse['site_css'] = json_encode($contentCSS);
            }

            $outputResponse['html_invitation'] = json_encode(str_replace(array("\n", "\r", '{readmessage}', '{hideInvitation}'), array('', '', "return lh_inst.showHTMLInvitation(lh_inst.invitationURL)", "return lh_inst.hideHTMLInvitation()"), $userInstance->invitation->design_data_array['mobile_html']));

        } else {
            $outputResponse['invitation'] = $userInstance->invitation->id;
        }

    } else {
        if ($userInstance->invitation instanceof erLhAbstractModelProactiveChatInvitation) {
            if (($userInstance->invitation_assigned == false && $userInstance->invitation->delay > 0) || $userInstance->invitation->delay_init > 0) {
                $outputResponse['delay'] = ($userInstance->invitation_assigned == true ? $userInstance->invitation->delay_init : $userInstance->invitation->delay) * 1000;
            }

            if (isset($userInstance->invitation->design_data_array['inject_html']) && $userInstance->invitation->design_data_array['inject_html'] != '') {
                $outputResponse['inject_html'] = true;
            }

            $outputResponse['invitation'] = $userInstance->invitation->id;
        } else {
            $outputResponse['invitation'] = true;
        }
    }
}

if ($userInstance->operation != '' && (int)$_GET['wopen'] == 0) {
    $outputResponse['operation'] = $userInstance->operation;
    $userInstance->operation = '';
    $userInstance->operation_chat = '';
    $userInstance->saveThis();
}

if (isset($_GET['init']) && $_GET['init'] == 1) {

    if ($userInstance->next_reschedule > 0) {
        $outputResponse['next_reschedule'] = ($userInstance->next_reschedule + 1) * 1000;
    }

    $injectInvitations = erLhcoreClassModelChatOnlineUser::getInjectHTMLInvitation(array('online_user' => $userInstance, 'tag' => isset($_GET['tag']) ? $_GET['tag'] : false));
    foreach ($injectInvitations as $injectInvitation) {
        $offeredInvitations[] = $injectInvitation->id;
        $outputResponse['dynamic'][] = array(
            'id' => $injectInvitation->id,
            'type' => $injectInvitation->event_type,
            'iddle_for' => $injectInvitation->iddle_for,
            'only_inject' => true,
            'inject_html' => true,
            'every_time' => !(!isset($injectInvitation->design_data_array['dynamic_everytime']) || $injectInvitation->design_data_array['dynamic_everytime'] == 0)
        );
    }
}


// `getinvitation` shows only invitations offered here or assigned server side
if (!empty($offeredInvitations) && $userInstance->rememberOfferedInvitations($offeredInvitations)) {
    $userInstance->updateThis(['update' => ['online_attr_system']]);
}

$outputResponse['qinv'] = isset($userInstance->online_attr_system_array['qinv']) || ($userInstance->has_message_from_operator == false && isset($appendInvitation) && $appendInvitation == true);

erLhcoreClassRestAPIHandler::outputResponse($outputResponse);
exit;

?>