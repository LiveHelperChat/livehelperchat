<?php

/*$dummyPayload = json_decode('',true);*/

$dummyPayload = isset($dummyPayload) ? $dummyPayload : null;

try {

    $webhookIdentifier = $Params['user_parameters']['identifier'];

    // Empty identifier must never match a webhook saved without one
    if (!is_string($webhookIdentifier) || trim($webhookIdentifier) === '') {
        throw new Exception('Incoming webhook could not be found!');
    }

    $incomingWebhook = erLhcoreClassModelChatIncomingWebhook::findOne(array('filter' => array('identifier' => $webhookIdentifier)));

    // Same response for missing and disabled webhooks, so identifiers can not be enumerated
    if (!($incomingWebhook instanceof erLhcoreClassModelChatIncomingWebhook) || $incomingWebhook->disabled == 1) {
        $incomingWebhook = null;
        throw new Exception('Incoming webhook could not be found!');
    }

    if (!is_array($dummyPayload)) {
        if (isset($_POST) && is_array($_POST) && !empty($_POST)){
            $data = $_POST;
        } else {
            $data = json_decode(file_get_contents('php://input'), true);
        }
    } else {
        $data = $dummyPayload;
    }

    // [html] BBCode is rendered as raw HTML in the back office. Incoming payload
    // is untrusted input, so the tags are always removed before anything is processed.
    $data = erLhcoreClassChatWebhookIncoming::stripHtmlBBCode($data);

    if ($incomingWebhook->log_incoming == 1) {
        erLhcoreClassLog::write(json_encode($data,JSON_PRETTY_PRINT),
            ezcLog::SUCCESS_AUDIT,
            array(
                'source' => 'lhc',
                'category' => 'incoming_webhook',
                'line' => __LINE__,
                'file' => __FILE__,
                'object_id' => $incomingWebhook->id
            )
        );
    }
    
    if (erConfigClassLhConfig::getInstance()->getSetting( 'site', 'debug_output' ) == true) {
        erLhcoreClassLog::write(json_encode($data));
    }

    if (session_id()) session_write_close();

    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.webhook_incoming', array(
        'webhook' => & $incomingWebhook,
        'data' => & $data
    ));

    if (!(isset($_GET['output']) && $_GET['output'] == 'json')){
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

    erLhcoreClassChatWebhookIncoming::processEvent($incomingWebhook, $data);

    if (isset($_GET['output']) && $_GET['output'] == 'json') {
        header('Content-Type: application/json');
        echo erLhcoreClassRestAPIHandler::outputResponse(array(
            'error' => false,
            'result' => ['chat_id' => is_object(erLhcoreClassChatWebhookIncoming::$chatInstance) ? erLhcoreClassChatWebhookIncoming::$chatInstance->id : null]
        ));
    }

} catch (Exception $e) {
    if (erConfigClassLhConfig::getInstance()->getSetting( 'site', 'debug_output' ) == true){
        erLhcoreClassLog::write($e->getMessage().' | '. json_encode($data));
    }

    if (isset($data) && isset($incomingWebhook) && is_object($incomingWebhook) && $incomingWebhook->log_failed_parse== 1) {
        erLhcoreClassLog::write(json_encode($data,JSON_PRETTY_PRINT) . print_r($e, true),
            ezcLog::SUCCESS_AUDIT,
            array(
                'source' => 'lhc',
                'category' => 'incoming_webhook_parse',
                'line' => __LINE__,
                'file' => __FILE__,
                'object_id' => $incomingWebhook->id
            )
        );
    }

    if (isset($_GET['output']) && $_GET['output'] == 'json') {
        http_response_code(400);
        header('Content-Type: application/json');
        echo erLhcoreClassRestAPIHandler::outputResponse(array(
            'error' => true,
            'result' => $e->getMessage()
        ));
    }

}

exit;

?>