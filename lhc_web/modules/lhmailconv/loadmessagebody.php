<?php

header ( 'content-type: application/json; charset=utf-8' );

try {

    if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
        throw new Exception('Invalid CSRF token!');
    }

    $db = ezcDbInstance::get();
    $db->beginTransaction();

    $conv = erLhcoreClassModelMailconvConversation::fetch($Params['user_parameters']['id_conv']);

    $is_archive = false;

    if (!($conv instanceof \erLhcoreClassModelMailconvConversation)) {
        $mailData = \LiveHelperChat\mailConv\Archive\Archive::fetchMailById($Params['user_parameters']['id_conv']);
        if (isset($mailData['mail'])) {
            $conv = $mailData['mail'];
            $is_archive = true;
            $message = \LiveHelperChat\Models\mailConv\Archive\Message::fetchAndLock($Params['user_parameters']['id']);
            // Message must belong to the archived conversation we check access for
            if (!($message instanceof erLhcoreClassModelMailconvMessage) || (int)$message->conversation_id !== (int)$conv->id) {
                $conv = false;
            }
        }
    } else {
        $message = erLhcoreClassModelMailconvMessage::fetchAndLock($Params['user_parameters']['id']);
        $conv = ($message instanceof erLhcoreClassModelMailconvMessage) ? $message->conversation : false;
    }

    if ($conv instanceof erLhcoreClassModelMailconvConversation && erLhcoreClassChat::hasAccessToRead($conv) )
    {

        $returnAttributes = [];

        erLhcoreClassChat::prefillGetAttributesObject($conv,
            erLhcoreClassMailconv::$conversationAttributes,
            erLhcoreClassMailconv::$conversationAttributesRemove
        );

        if (!erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','mail_see_unhidden_email')) {
            if ($conv->from_address == $conv->from_name) {
                $conv->from_name = \LiveHelperChat\Helpers\Anonymizer::maskEmail($conv->from_name);
            }
            $conv->from_address = \LiveHelperChat\Helpers\Anonymizer::maskEmail($conv->from_address);
        }

        if (isset($conv->phone)) {
            $conv->phone_front = $conv->phone;

            if ($conv->phone != '' && !erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','phone_see_unhidden')) {
                $conv->phone_front = \LiveHelperChat\Helpers\Anonymizer::maskPhone($conv->phone);
                if (!erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','have_phone_link')) {
                    $conv->phone = '';
                }
            }
        }

        $maskVisitorEmail = (int)erLhcoreClassModelChatConfig::fetch('guardrails_enabled')->current_value == 1 && !$currentUser->hasAccessTo('lhmailconv', 'see_sensitive_information');
        $maskParams = ['dep_id' => $conv->dep_id, 'type' => $conv->start_type == erLhcoreClassModelMailconvConversation::START_OUT ? \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::MSG_TYPE_OPERATOR_EMAIL : \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::MSG_TYPE_VISITOR_EMAIL];
        if ($maskVisitorEmail) {
            $conv->subject = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($conv->subject, $maskParams);
            $conv->body = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($conv->body, $maskParams);
        }

        $returnAttributes['conv'] = $conv;

        if (!erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','mail_see_unhidden_email')) {
            $message->setSensitive(true);
        }

        $mcOptions = erLhcoreClassModelChatConfig::fetch('mailconv_options');
        $mcOptionsData = (array)$mcOptions->data;

        if (isset($mcOptionsData['file_download_mode']) && $mcOptionsData['file_download_mode'] == 1 && $message->response_type !== erLhcoreClassModelMailconvMessage::RESPONSE_INTERNAL) {
            $message->setAttachementsRestrictions([
                'allowed_extensions_public' => $mcOptionsData['allowed_extensions_public'],
                'allowed_extensions_restricted' => $mcOptionsData['allowed_extensions_restricted'],
                'check_suspicious_pdf' => $mcOptionsData['check_suspicious_pdf'] ?: false,
                'download_restricted' => erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','download_restricted')
            ]);
        }

        erLhcoreClassChat::prefillGetAttributesObject($message,
            erLhcoreClassMailconv::$messagesAttributes,
            erLhcoreClassMailconv::$messagesAttributesRemove
        );

        if (!isset($message->body_front)) {
            $message->body_front = "";
        }

        if (!isset($message->body)) {
            $message->body = "";
        }

        if (!isset($message->alt_body)) {
            $message->alt_body = "";
        }

        if ($maskVisitorEmail) {
            $maskParams['type'] = $message->response_type == erLhcoreClassModelMailconvMessage::RESPONSE_INTERNAL ? \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::MSG_TYPE_OPERATOR_EMAIL : \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::MSG_TYPE_VISITOR_EMAIL;
            $message->subject = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($message->subject, $maskParams);
            $message->body_front = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessageHtml($message->body_front, $maskParams);
            $message->body = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($message->body, $maskParams);
            $message->alt_body = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($message->alt_body, $maskParams);
            $message->rfc822_body = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage($message->rfc822_body, $maskParams);
        }

        if (!erLhcoreClassUser::instance()->hasAccessTo('lhmailconv','mail_see_unhidden_email')) {
            if (!isset($message->response_type) || $message->response_type !== erLhcoreClassModelMailconvMessage::RESPONSE_INTERNAL) {
                $message->from_address = \LiveHelperChat\Helpers\Anonymizer::maskEmail($message->from_address);
            }
        }

        $requestPayload = json_decode(file_get_contents('php://input'),true);

        if (isset($requestPayload['keyword']) && !empty($requestPayload['keyword']) && is_array($requestPayload['keyword'])) {
            foreach ($requestPayload['keyword'] as $keyword) {
                $message->body_front = str_ireplace($keyword,'<span class="bg-warning text-dark rounded p-1 d-inline-block"><em><strong><span style="font-size:14pt;">'.$keyword.'</span></strong></em></span>',$message->body_front);
                $message->subject = str_ireplace($keyword,'🔍'.$keyword.'🔍',$message->subject);
            }
        }

        $returnAttributes['message'] = $message;

        $db->commit();

        echo json_encode($returnAttributes,\JSON_INVALID_UTF8_IGNORE);

    } else {
        throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconv','No permission to read conversation.'));
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(array(
        'error' => $e->getMessage()
    ));
}


exit;

?>